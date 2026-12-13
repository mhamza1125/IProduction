<?php

namespace App\Modules\Core\Services;

use App\Models\User;
use App\Modules\Core\Models\CustomField;
use App\Modules\Core\Models\CustomFieldValue;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use App\Support\Format;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Custom fields (Y1): extra fields administrators add to items, customers,
 * vendors, employees, orders, invoices, deliveries and PTCs without code.
 *
 * Modules register their entities (register()); forms, detail views, lists,
 * exports, imports and print templates read the fields through this class.
 * A field restricted to a sensitive-data permission is invisible (and left
 * unchanged on save) for users without it.
 */
class CustomFields
{
    /** @var array<string, array{label: string, class: class-string<Model>}> */
    private static array $entities = [];

    /** @var array<string, array<string, CustomFieldValue>> "class:id" => key => value row */
    private array $primed = [];

    /** @var array<string, Collection<int, CustomField>> */
    private array $fieldCache = [];

    /** @param  class-string<Model>  $class */
    public static function register(string $entity, string $label, string $class): void
    {
        self::$entities[$entity] = ['label' => $label, 'class' => $class];
    }

    /** @return array<string, string> entity => label */
    public function entities(): array
    {
        return array_map(fn ($e) => $e['label'], self::$entities);
    }

    /** @return class-string<Model>|null */
    public function classOf(string $entity): ?string
    {
        return self::$entities[$entity]['class'] ?? null;
    }

    public function entityOf(Model $model): ?string
    {
        foreach (self::$entities as $key => $e) {
            if ($model instanceof $e['class']) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Active fields the user may see, in display order.
     *
     * @return Collection<int, CustomField>
     */
    public function fields(string $entity, ?User $user = null): Collection
    {
        $user ??= auth()->user();
        $all = $this->fieldCache[$entity] ??= CustomField::query()->where('entity', $entity)->where('is_active', true)->orderBy('sort_order')->orderBy('label')->get();

        return $all->filter(fn (CustomField $f) => $f->permission === null || ($user?->can($f->permission) ?? false))->values();
    }

    public function forget(): void
    {
        $this->fieldCache = [];
        $this->primed = [];
    }

    /**
     * Loads the values of many records at once (lists, exports).
     *
     * @param  iterable<Model>  $models
     */
    public function prime(iterable $models): void
    {
        $byType = [];
        foreach ($models as $m) {
            $byType[$m->getMorphClass()][] = $m->getKey();
        }
        foreach ($byType as $type => $ids) {
            foreach (array_chunk($ids, 500) as $chunk) {
                foreach ($chunk as $id) {
                    $this->primed[$type.':'.$id] = [];
                }
                CustomFieldValue::query()->with('field')->where('entity_type', $type)->whereIn('entity_id', $chunk)->get()
                    ->each(function (CustomFieldValue $v) use ($type) {
                        $this->primed[$type.':'.$v->entity_id][$v->field->key] = $v;
                    });
            }
        }
    }

    /** @return array<string, CustomFieldValue> key => stored row */
    private function rows(Model $model): array
    {
        $cacheKey = $model->getMorphClass().':'.$model->getKey();
        if (! isset($this->primed[$cacheKey])) {
            $this->prime([$model]);
        }

        return $this->primed[$cacheKey];
    }

    /** The stored value in form shape: string, bool, list of choices, or null. */
    public function value(Model $model, CustomField $field): mixed
    {
        $row = $model->exists ? ($this->rows($model)[$field->key] ?? null) : null;
        if ($row === null) {
            return null;
        }

        return match ($field->type) {
            'long_text' => $row->value_text,
            'number' => $row->value_number === null ? null : (string) (int) round((float) $row->value_number),
            'decimal' => $row->value_number === null ? null : rtrim(rtrim((string) $row->value_number, '0'), '.'),
            'boolean' => $row->value_number === null ? null : Decimal::compare((string) $row->value_number, '0') !== 0,
            'date' => $row->value_date?->format('Y-m-d'),
            'multi_choice' => $row->value_string === null ? [] : array_values(array_filter(explode('|', $row->value_string), fn ($v) => $v !== '')),
            default => $row->value_string,
        };
    }

    /** The value as text for screens, exports and printouts. */
    public function display(Model $model, CustomField $field): string
    {
        $value = $this->value($model, $field);

        return match (true) {
            $value === null => '',
            $field->type === 'boolean' => $value ? (string) __('Yes') : (string) __('No'),
            $field->type === 'date' => Format::date(Carbon::parse((string) $value)),
            is_array($value) => implode(', ', $value),
            default => (string) $value,
        };
    }

    /**
     * Label => display value of every visible field (detail views, print templates).
     *
     * @return array<string, string>
     */
    public function displayAll(Model $model): array
    {
        $entity = $this->entityOf($model);
        if ($entity === null) {
            return [];
        }

        return $this->fields($entity)->mapWithKeys(fn (CustomField $f) => [$f->label => $this->display($model, $f)])->all();
    }

    /**
     * Form values: the stored value, or the default for a new record.
     *
     * @return array<string, mixed>
     */
    public function formValues(string $entity, ?Model $model): array
    {
        $out = [];
        foreach ($this->fields($entity) as $f) {
            $value = $model?->exists ? $this->value($model, $f) : null;
            if ($value === null && ! $model?->exists) {
                $value = $this->defaultFor($f);
            }
            $out[$f->key] = $value ?? match ($f->type) {
                'boolean' => false, 'multi_choice' => [], default => '',
            };
        }

        return $out;
    }

    private function defaultFor(CustomField $f): mixed
    {
        $d = $f->default_value;
        if ($d === null || $d === '') {
            return null;
        }

        return match ($f->type) {
            'boolean' => in_array(mb_strtolower($d), ['1', 'yes', 'true'], true),
            'multi_choice' => array_values(array_intersect(array_map('trim', explode(',', $d)), $f->options ?? [])),
            default => $d,
        };
    }

    /**
     * Validation rules for the visible fields under $prefix (e.g. "custom").
     *
     * @return array<string, list<mixed>>
     */
    public function rules(string $entity, string $prefix = 'custom'): array
    {
        $rules = [];
        foreach ($this->fields($entity) as $f) {
            $base = $f->is_required ? ['required'] : ['nullable'];
            $rules["$prefix.{$f->key}"] = match ($f->type) {
                'text' => [...$base, 'string', 'max:191'],
                'long_text' => [...$base, 'string', 'max:5000'],
                'number' => [...$base, 'integer', 'between:-9999999999999999,9999999999999999'],
                'decimal' => [...$base, 'numeric', 'between:-9999999999999999,9999999999999999', 'decimal:0,6'],
                'date' => [...$base, 'date_format:Y-m-d'],
                'boolean' => ['boolean'],
                'choice' => [...$base, Rule::in($f->options ?? [])],
                'multi_choice' => [...($f->is_required ? ['required'] : ['nullable']), 'array'],
                default => ['nullable'],
            };
            if ($f->type === 'multi_choice') {
                $rules["$prefix.{$f->key}.*"] = [Rule::in($f->options ?? [])];
            }
        }

        return $rules;
    }

    /** @return array<string, string> attribute names for validation messages */
    public function attributeNames(string $entity, string $prefix = 'custom'): array
    {
        return $this->fields($entity)->mapWithKeys(fn (CustomField $f) => ["$prefix.{$f->key}" => mb_strtolower($f->label)])->all();
    }

    /**
     * Saves the visible fields from $input (key => value). Fields the user
     * cannot see and inactive fields keep their stored values. Changes are
     * written to the record's activity log.
     *
     * @param  array<string, mixed>  $input
     */
    public function save(Model $model, array $input): void
    {
        $entity = $this->entityOf($model) ?? throw new DocumentException('This record has no custom fields.');
        $old = [];
        $new = [];
        foreach ($this->fields($entity) as $f) {
            if (! array_key_exists($f->key, $input)) {
                continue;
            }
            $before = $this->display($model, $f);
            $columns = ['value_string' => null, 'value_text' => null, 'value_number' => null, 'value_date' => null];
            $value = $input[$f->key];
            $empty = $value === null || $value === '' || $value === [];
            if (! $empty) {
                match ($f->type) {
                    'long_text' => $columns['value_text'] = (string) $value,
                    'number', 'decimal' => $columns['value_number'] = (string) $value,
                    'boolean' => $columns['value_number'] = filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0',
                    'date' => $columns['value_date'] = (string) $value,
                    'multi_choice' => $columns['value_string'] = '|'.implode('|', array_values(array_intersect($f->options ?? [], (array) $value))).'|',
                    default => $columns['value_string'] = mb_substr((string) $value, 0, 191),
                };
            }
            $where = ['custom_field_id' => $f->id, 'entity_type' => $model->getMorphClass(), 'entity_id' => $model->getKey()];
            if ($empty && $f->type !== 'boolean') {
                CustomFieldValue::query()->where($where)->delete();
            } else {
                CustomFieldValue::query()->updateOrCreate($where, $columns);
            }
            unset($this->primed[$model->getMorphClass().':'.$model->getKey()]);
            $after = $this->display($model, $f);
            if ($before !== $after) {
                $old[$f->label] = $before;
                $new[$f->label] = $after;
            }
        }
        if ($new !== []) {
            activity()->performedOn($model)->event('updated')->withProperties(['attributes' => $new, 'old' => $old])->log('Custom fields changed');
        }
    }

    /**
     * Filters $query (rows of $entity) by custom field values: key => value.
     * Text matches the start of the value, choices and numbers match exactly.
     *
     * The query is changed in place.
     *
     * @param  Builder<covariant Model>  $query
     * @param  array<string, mixed>  $filters
     */
    public function filter(Builder $query, string $entity, array $filters): void
    {
        $class = $this->classOf($entity);
        if ($class === null) {
            return;
        }
        $type = (new $class)->getMorphClass();
        $table = $query->getModel()->getTable();
        foreach ($this->fields($entity)->keyBy('key') as $key => $f) {
            $value = $filters[$key] ?? null;
            if ($value === null || $value === '' || $value === []) {
                continue;
            }
            $query->whereExists(function ($q) use ($f, $type, $table, $value) {
                $q->selectRaw('1')->from('custom_field_values as cfv')->where('cfv.custom_field_id', $f->id)->where('cfv.entity_type', $type)
                    ->whereColumn('cfv.entity_id', "$table.id");
                match ($f->type) {
                    'text' => $q->where('cfv.value_string', 'like', addcslashes((string) $value, '%_\\').'%'),
                    'long_text' => $q->where('cfv.value_text', 'like', '%'.addcslashes((string) $value, '%_\\').'%'),
                    'number', 'decimal' => is_numeric($value) ? $q->where('cfv.value_number', (string) $value) : $q->whereRaw('1 = 0'),
                    'boolean' => $q->where('cfv.value_number', filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 1 : 0),
                    'date' => $q->where('cfv.value_date', (string) $value),
                    'multi_choice' => $q->where('cfv.value_string', 'like', '%|'.addcslashes((string) $value, '%_\\').'|%'),
                    default => $q->where('cfv.value_string', (string) $value),
                };
            });
        }
    }

    /**
     * Fields shown as list columns.
     *
     * @return Collection<int, CustomField>
     */
    public function listFields(string $entity): Collection
    {
        return $this->fields($entity)->filter(fn (CustomField $f) => $f->show_in_list)->values();
    }

    /**
     * Export columns for every visible field: label => fn (Model) => string.
     *
     * @return array<string, callable(Model): string>
     */
    public function exportColumns(string $entity): array
    {
        $out = [];
        foreach ($this->fields($entity) as $f) {
            $out[$f->label] = fn (Model $m) => $this->display($m, $f);
        }

        return $out;
    }

    /** Import column heading of a field. */
    public static function importColumn(CustomField $field): string
    {
        return 'cf_'.$field->key;
    }
}
