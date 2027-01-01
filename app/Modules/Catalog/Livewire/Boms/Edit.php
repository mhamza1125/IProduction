<?php

namespace App\Modules\Catalog\Livewire\Boms;

use App\Modules\Catalog\Models\AttributeValue;
use App\Modules\Catalog\Models\Bom;
use App\Modules\Catalog\Models\BomLine;
use App\Modules\Catalog\Models\Item;
use App\Modules\Catalog\Models\ItemVariant;
use App\Modules\Catalog\Services\BomExplosion;
use App\Modules\Catalog\Services\BomService;
use App\Modules\Core\Models\Stage;
use App\Modules\Core\Models\Unit;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One BOM version: header, component lines, variant overrides, approval and
 * an explosion preview. Only drafts can be edited.
 */
class Edit extends Component
{
    #[Locked]
    public Bom $bom;

    public ?string $effective_date = null;

    public string $output_quantity = '1';

    public string $notes = '';

    /** @var list<array{id: int|null, component_item_id: int|string|null, component_variant_id: int|string|null, quantity: string, unit_id: int|string|null, wastage_percent: string, stage_id: int|string|null, is_optional: bool, notes: string}> */
    public array $lines = [];

    // Override form
    public bool $showOverride = false;

    public string $match = '';            // "value:12" or "variant:34"

    public ?int $override_line_id = null;  // NULL = add a component

    public ?int $override_item_id = null;

    public ?int $override_variant_id = null;

    public string $override_quantity = '';

    public string $override_wastage = '';

    public bool $override_removes = false;

    // Variant quantity grid: columns by one attribute ("12" = attribute id) or "variant" (each variant).
    public string $gridBy = '';

    /**
     * Variant quantities typed in the components table, by row (same index as $lines) and
     * column ("value:12" or "variant:34"): "" = base quantity, a number = that quantity,
     * "0" = not used for that column.
     *
     * @var array<int, array<string, string>>
     */
    public array $cells = [];

    // Explosion preview
    public ?int $preview_variant_id = null;

    public string $preview_quantity = '100';

    /** @var list<array<string, mixed>> */
    public array $preview = [];

    public string $previewError = '';

    public function mount(Bom $bom): void
    {
        $this->bom = $bom;
        $this->effective_date = $bom->effective_date->format('Y-m-d');
        $this->output_quantity = rtrim(rtrim($bom->output_quantity, '0'), '.');
        $this->notes = (string) $bom->notes;
        $this->loadLines();
        $this->preview_variant_id = $bom->item->variants()->where('is_active', true)->value('id');
        // Open on the attribute with the most values (usually Size); each variant when there is none.
        $best = 'variant';
        $most = 1;
        foreach (array_keys($this->gridModes($bom->item)) as $mode) {
            if ($mode === 'variant') {
                continue;
            }
            $this->gridBy = (string) $mode;
            if (($n = count($this->gridColumns($bom->item))) > $most) {
                [$best, $most] = [(string) $mode, $n];
            }
        }
        $this->gridBy = $best;
        $this->loadCells();
    }

    /** The stored variant quantities of the saved lines, for the current columns. */
    private function loadCells(): void
    {
        $stored = $this->gridCells($this->gridColumns($this->bom->item))['cells'];
        $this->cells = array_map(fn (array $line) => array_map(fn (string $v) => $v === 'x' ? '0' : $v, $stored[$line['id'] ?? 0] ?? []), $this->lines);
    }

    /** Another column layout: show what is stored for it (unsaved figures of the old columns are dropped). */
    public function updatedGridBy(): void
    {
        $this->loadCells();
    }

    /** Copies one variant column into another (nothing is saved until Save). */
    public function copyColumn(string $from, string $to): void
    {
        $columns = $this->gridColumns($this->bom->item);
        if (! isset($columns[$from], $columns[$to]) || $from === $to) {
            return;
        }
        foreach (array_keys($this->lines) as $i) {
            $this->cells[$i][$to] = (string) ($this->cells[$i][$from] ?? '');
        }
    }

    /** Puts a variant column back on the base quantity (nothing is saved until Save). */
    public function clearColumn(string $column): void
    {
        if (! isset($this->gridColumns($this->bom->item)[$column])) {
            return;
        }
        foreach (array_keys($this->lines) as $i) {
            $this->cells[$i][$column] = '';
        }
    }

    private function loadLines(): void
    {
        $this->lines = $this->bom->lines()->get()->map(fn ($l) => [
            'id' => $l->id,
            'component_item_id' => $l->component_item_id,
            'component_variant_id' => $l->component_variant_id,
            'quantity' => rtrim(rtrim($l->quantity, '0'), '.') ?: '0',
            'unit_id' => $l->unit_id,
            'wastage_percent' => rtrim(rtrim($l->wastage_percent, '0'), '.') ?: '0',
            'stage_id' => $l->stage_id,
            'is_optional' => $l->is_optional,
            'notes' => (string) $l->notes,
        ])->all();
    }

    public function addLine(): void
    {
        $this->lines[] = ['id' => null, 'component_item_id' => null, 'component_variant_id' => null, 'quantity' => '0', 'unit_id' => null, 'wastage_percent' => '0', 'stage_id' => null, 'is_optional' => false, 'notes' => ''];
        $this->cells[] = [];
    }

    public function removeLine(int $index): void
    {
        unset($this->lines[$index], $this->cells[$index]);
        $this->lines = array_values($this->lines);
        $this->cells = array_values($this->cells);
    }

    /** Default the unit to the component's stock unit when the component changes. */
    /** $key is "2.item_variant_id" when one cell changes, null when the whole grid is replaced. */
    public function updatedLines(mixed $value, ?string $key = null): void
    {
        if ($key === null) {
            return;
        }
        if (str_ends_with($key, '.component_item_id')) {
            $index = (int) explode('.', $key)[0];
            $item = Item::query()->find((int) $value);
            $this->lines[$index]['unit_id'] = $item?->stock_unit_id;
            $this->lines[$index]['component_variant_id'] = $item && $item->variants()->count() === 1 ? $item->variants()->value('id') : null;
        }
    }

    public function save(BomService $boms): void
    {
        $this->authorize('boms.edit');
        $this->ensureDraft();

        $data = $this->validate([
            'effective_date' => ['required', 'date_format:Y-m-d'],
            'output_quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['array'],
            'lines.*.component_item_id' => ['required', Rule::exists('items', 'id')->where('is_active', true)->whereNull('deleted_at'), Rule::notIn([$this->bom->item_id])],
            'lines.*.component_variant_id' => ['nullable', Rule::exists('item_variants', 'id')->whereNull('deleted_at')],
            'lines.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:999999999', 'decimal:0,4'],
            'lines.*.unit_id' => ['required', Rule::exists('units', 'id')->whereNull('deleted_at')],
            'lines.*.wastage_percent' => ['required', 'numeric', 'min:0', 'max:1000', 'decimal:0,2'],
            'lines.*.stage_id' => ['nullable', Rule::exists('stages', 'id')],
            'lines.*.is_optional' => ['boolean'],
            'lines.*.notes' => ['nullable', 'string', 'max:255'],
        ], ['lines.*.component_item_id.not_in' => 'An item cannot be a component of itself.'], ['lines.*.component_item_id' => 'component', 'lines.*.quantity' => 'quantity']);

        foreach ($data['lines'] as $i => $line) {
            if ($line['component_variant_id'] && ItemVariant::query()->whereKey($line['component_variant_id'])->value('item_id') !== (int) $line['component_item_id']) {
                $this->addError("lines.$i.component_variant_id", __('This variant belongs to another item.'));

                return;
            }
        }

        try {
            $boms->assertNotCircular($this->bom->item_id, array_map(fn ($l) => (int) $l['component_item_id'], $data['lines']));
        } catch (DocumentException $e) {
            $this->addError('lines', $e->getMessage());

            return;
        }

        // Variant quantities: "" = base, 0 = not used, otherwise a quantity above zero.
        $columns = $this->gridColumns($this->bom->item);
        $cellChanges = [];
        foreach (array_keys($data['lines']) as $i) {
            foreach ($this->cells[$i] ?? [] as $key => $value) {
                if (! isset($columns[$key])) {
                    continue;   // a column of another layout: not shown, not saved
                }
                $value = trim((string) $value);
                if ($value !== '' && (! is_numeric($value) || (float) $value < 0 || (float) $value > 999999999 || ! preg_match('/^\d+(\.\d{1,4})?$/', $value))) {
                    $this->addError("cells.$i.$key", __('Enter a quantity (up to 4 decimals), 0 for not used, or leave it empty for the base quantity.'));

                    return;
                }
                $cellChanges[$i][$key] = $value === '' ? '' : (Decimal::isZero($value) ? 'x' : $value);
            }
        }

        DB::transaction(function () use ($data, $cellChanges) {
            $this->bom->update([
                'effective_date' => $data['effective_date'],
                'output_quantity' => $data['output_quantity'],
                'notes' => $data['notes'] ?: null,
            ]);

            $keep = [];
            foreach (array_values($data['lines']) as $i => $line) {
                $attributes = [
                    'component_item_id' => $line['component_item_id'],
                    'component_variant_id' => $line['component_variant_id'] ?: null,
                    // Empty = 0: the component is used only where the variant grid gives a quantity.
                    'quantity' => ($line['quantity'] ?? '') === '' || $line['quantity'] === null ? '0' : $line['quantity'],
                    'unit_id' => $line['unit_id'],
                    'wastage_percent' => $line['wastage_percent'],
                    'stage_id' => $line['stage_id'] ?: null,
                    'is_optional' => $line['is_optional'],
                    'notes' => $line['notes'] ?: null,
                    'sort_order' => $i,
                ];
                $id = $this->lines[$i]['id'] ?? null;
                $model = $id ? $this->bom->lines()->findOrFail($id) : $this->bom->lines()->make();
                $model->fill($attributes)->save();
                $keep[] = $model->id;
                foreach ($cellChanges[$i] ?? [] as $key => $value) {
                    $this->applyCell($model, $key, $value);
                }
            }

            $this->bom->lines()->whereNotIn('id', $keep)->get()->each->delete();
        });

        $this->loadLines();
        $this->loadCells();
        $this->dispatch('toast', message: __('BOM saved.'));
    }

    public function approve(BomService $boms): void
    {
        $this->authorize('boms.approve');

        try {
            $this->bom = $boms->approve($this->bom);
        } catch (DocumentException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }

        $this->dispatch('toast', message: "Version {$this->bom->version} approved and active.");
    }

    public function newVersion(BomService $boms): void
    {
        $this->authorize('boms.create');

        try {
            $bom = $boms->newVersion($this->bom->item);
        } catch (DocumentException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }

        $this->redirectRoute('catalog.boms.edit', $bom, navigate: true);
    }

    public function deleteDraft(): void
    {
        $this->authorize('boms.delete');
        $this->ensureDraft();
        $itemId = $this->bom->item_id;
        $this->bom->delete();

        session()->flash('toast', __('Draft deleted.'));
        $this->redirectRoute('catalog.items.show', $itemId, navigate: true);
    }

    public function openOverride(): void
    {
        $this->authorize('boms.edit');
        $this->reset('match', 'override_line_id', 'override_item_id', 'override_variant_id', 'override_quantity', 'override_wastage', 'override_removes');
        $this->resetValidation();
        $this->showOverride = true;
    }

    public function saveOverride(): void
    {
        $this->authorize('boms.edit');
        $this->ensureDraft();

        $this->validate([
            'match' => ['required', 'regex:/^(value|variant):\d+$/'],
            'override_line_id' => ['nullable', Rule::exists('bom_lines', 'id')->where('bom_id', $this->bom->id)],
            'override_item_id' => [Rule::requiredIf($this->override_line_id === null), 'nullable', Rule::exists('items', 'id')->where('is_active', true), Rule::notIn([$this->bom->item_id])],
            'override_variant_id' => ['nullable', Rule::exists('item_variants', 'id')],
            'override_quantity' => [Rule::requiredIf($this->override_line_id === null), 'nullable', 'numeric', 'gt:0'],
            'override_wastage' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'override_removes' => ['boolean'],
        ], [], ['match' => 'applies to', 'override_item_id' => 'component', 'override_quantity' => 'quantity']);

        [$kind, $id] = explode(':', $this->match);

        if ($this->override_item_id) {
            try {
                app(BomService::class)->assertNotCircular($this->bom->item_id, [$this->override_item_id]);
            } catch (DocumentException $e) {
                $this->addError('override_item_id', $e->getMessage());

                return;
            }
        }

        $this->bom->overrides()->create([
            'match_attribute_value_id' => $kind === 'value' ? (int) $id : null,
            'match_variant_id' => $kind === 'variant' ? (int) $id : null,
            'bom_line_id' => $this->override_line_id,
            'component_item_id' => $this->override_item_id,
            'component_variant_id' => $this->override_variant_id,
            'quantity' => $this->override_quantity !== '' ? $this->override_quantity : null,
            'unit_id' => $this->override_item_id ? Item::query()->whereKey($this->override_item_id)->value('stock_unit_id') : null,
            'wastage_percent' => $this->override_wastage !== '' ? $this->override_wastage : null,
            'removes_line' => $this->override_line_id !== null && $this->override_removes,
        ]);

        $this->showOverride = false;
    }

    public function removeOverride(int $id): void
    {
        $this->authorize('boms.edit');
        $this->ensureDraft();
        $this->bom->overrides()->findOrFail($id)->delete();
    }

    /**
     * Stores one variant cell as the line's plain override for that column: "" removes it,
     * "x" marks the component not used, a quantity sets it. A column whose override swaps the
     * component or changes wastage belongs to the overrides list and is left alone.
     */
    private function applyCell(BomLine $line, string $key, string $value): void
    {
        [$kind, $id] = explode(':', $key);
        $match = fn ($q) => $q->where('bom_line_id', $line->id)
            ->where($kind === 'value' ? 'match_attribute_value_id' : 'match_variant_id', (int) $id)
            ->whereNull($kind === 'value' ? 'match_variant_id' : 'match_attribute_value_id');
        $simple = $this->bom->overrides()->where($match)->whereNull('component_item_id')->whereNull('component_variant_id')
            ->whereNull('wastage_percent')->whereNull('unit_id')->lockForUpdate()->first();
        $complex = $this->bom->overrides()->where($match)->where(fn ($q) => $q->whereNotNull('component_item_id')
            ->orWhereNotNull('component_variant_id')->orWhereNotNull('wastage_percent'))->exists();

        if ($value === '') {
            $simple?->delete();

            return;
        }
        if ($complex) {
            return;
        }
        $values = ['quantity' => $value === 'x' ? null : $value, 'removes_line' => $value === 'x'];
        if ($simple) {
            $simple->update($values);
        } else {
            $this->bom->overrides()->create($values + [
                'bom_line_id' => $line->id,
                'match_attribute_value_id' => $kind === 'value' ? (int) $id : null,
                'match_variant_id' => $kind === 'variant' ? (int) $id : null,
            ]);
        }
    }

    /**
     * How the grid can be laid out: one option per attribute the item's variants use, then each variant.
     *
     * @return array<string, string>
     */
    private function gridModes(Item $item): array
    {
        $modes = AttributeValue::query()->with('attribute')
            ->whereIn('id', DB::table('variant_attribute_values')->whereIn('item_variant_id', $item->variants()->select('id'))->select('attribute_value_id'))
            ->get()->pluck('attribute')->unique('id')->sortBy('name')
            ->mapWithKeys(fn ($a) => [(string) $a->id => __('Each :attribute', ['attribute' => $a->name])])->all();

        return $modes + ['variant' => __('Each variant')];
    }

    /**
     * The grid's columns for the chosen layout: "value:ID" => label, or "variant:ID" => label.
     *
     * @return array<string, string>
     */
    private function gridColumns(Item $item): array
    {
        if ($this->gridBy !== 'variant' && ctype_digit($this->gridBy)) {
            return AttributeValue::query()->where('attribute_id', (int) $this->gridBy)
                ->whereIn('id', DB::table('variant_attribute_values')->whereIn('item_variant_id', $item->variants()->select('id'))->select('attribute_value_id'))
                ->orderBy('sort_order')->orderBy('id')->get()
                ->mapWithKeys(fn (AttributeValue $v) => ['value:'.$v->id => $v->value])->all();
        }

        return $item->variants()->where('is_active', true)->orderBy('label')->get()
            ->mapWithKeys(fn (ItemVariant $v) => ['variant:'.$v->id => $v->label !== '' ? $v->label : $v->sku])->all();
    }

    /**
     * Current cell values ("" base, quantity, "x" not used) and the cells an override that
     * changes the component or wastage controls (shown read-only, edited in the overrides list).
     *
     * @param  array<string, string>  $columns
     * @return array{cells: array<int, array<string, string>>, locked: array<int, array<string, bool>>}
     */
    private function gridCells(array $columns): array
    {
        $cells = $locked = [];
        $overrides = $this->bom->overrides()->whereNotNull('bom_line_id')->get();
        foreach ($this->bom->lines()->pluck('id') as $lineId) {
            foreach (array_keys($columns) as $key) {
                [$kind, $id] = explode(':', $key);
                $mine = $overrides->filter(fn ($o) => $o->bom_line_id === $lineId
                    && ($kind === 'value' ? $o->match_attribute_value_id === (int) $id && $o->match_variant_id === null : $o->match_variant_id === (int) $id));
                $simple = $mine->first(fn ($o) => $o->component_item_id === null && $o->component_variant_id === null && $o->wastage_percent === null && $o->unit_id === null);
                $cells[$lineId][$key] = $simple === null ? '' : ($simple->removes_line ? 'x' : rtrim(rtrim((string) $simple->quantity, '0'), '.'));
                $locked[$lineId][$key] = $mine->contains(fn ($o) => $o->component_item_id !== null || $o->component_variant_id !== null || $o->wastage_percent !== null);
            }
        }

        return ['cells' => $cells, 'locked' => $locked];
    }

    public function explode(BomExplosion $explosion): void
    {
        $this->previewError = '';
        $this->preview = [];
        $this->validate(['preview_variant_id' => ['required'], 'preview_quantity' => ['required', 'numeric', 'gt:0']]);

        $variant = $this->bom->item->variants()->findOrFail($this->preview_variant_id);

        try {
            $rows = $explosion->explode($variant, (string) $this->preview_quantity, true, $this->bom);
        } catch (DocumentException $e) {
            $this->previewError = $e->getMessage();

            return;
        }

        $stages = Stage::query()->pluck('name', 'id');
        $this->preview = array_map(fn (array $r) => [
            'level' => $r['level'],
            'label' => $r['variant']->fullLabel(),
            'quantity' => $r['quantity'],
            'unit' => $r['variant']->item->stockUnit->symbol,
            'wastage' => $r['wastage_percent'],
            'stage' => $r['stage_id'] ? ($stages[$r['stage_id']] ?? '') : '',
            'optional' => $r['optional'],
            'has_bom' => $r['has_bom'],
        ], $rows);
    }

    private function ensureDraft(): void
    {
        if (! $this->bom->fresh()?->isDraft()) {
            throw new DocumentException("Version {$this->bom->version} is approved and cannot be edited. Create a new version.");
        }
    }

    public function render(): View
    {
        $item = $this->bom->item;
        $componentIds = collect($this->lines)->pluck('component_item_id')->filter()->map(fn ($id) => (int) $id)
            ->push($this->override_item_id)->filter()->unique()->all();

        $gridModes = $this->gridModes($item);
        if (! isset($gridModes[$this->gridBy])) {
            $this->gridBy = (string) array_key_first($gridModes);
        }
        $gridColumns = $this->gridColumns($item);

        return view('catalog::livewire.boms.edit', [
            'item' => $item,
            'gridModes' => $gridModes,
            'gridColumns' => $gridColumns,
            'grid' => $this->gridCells($gridColumns),
            'variantCount' => $item->variants()->where('is_active', true)->count(),
            'components' => Item::query()->where('is_active', true)->whereKeyNot($item->id)->orderBy('code')->get()
                ->mapWithKeys(fn (Item $i) => [$i->id => $i->label()]),
            'variantsByItem' => ItemVariant::query()->whereIn('item_id', $componentIds)->where('is_active', true)->orderBy('label')->get()
                ->groupBy('item_id')->map(fn ($vs) => $vs->mapWithKeys(fn (ItemVariant $v) => [$v->id => $v->label !== '' ? $v->label : $v->sku])),
            'units' => Unit::query()->orderBy('name')->pluck('symbol', 'id'),
            'stages' => Stage::query()->ordered()->pluck('name', 'id'),
            'parentVariants' => $item->variants()->where('is_active', true)->orderBy('label')->get()
                ->mapWithKeys(fn (ItemVariant $v) => [$v->id => $v->label !== '' ? $v->label : $v->sku]),
            'matchOptions' => $this->matchOptions($item),
            'overrides' => $overrides = $this->bom->overrides()->with(['matchAttributeValue.attribute', 'matchVariant', 'line.componentItem', 'line.unit', 'unit', 'componentItem', 'componentVariant'])->get(),
            'productVariants' => $productVariants = $item->variants()->where('is_active', true)->with('attributeValues')->orderBy('label')->get(),
            // Which of the product's variants each override applies to (for the "Show for" filter).
            'overrideTargets' => $overrides->mapWithKeys(fn ($o) => [$o->id => $o->match_variant_id !== null
                ? [$o->match_variant_id]
                : $productVariants->filter(fn ($v) => $v->attributeValues->contains('id', $o->match_attribute_value_id))->pluck('id')->values()->all()]),
            'savedLines' => $this->bom->lines()->with('componentItem')->get(),
            'editable' => $this->bom->isDraft() && (auth()->user()?->can('boms.edit') ?? false),
        ])->title(__('BOM :code v:version', ['code' => $item->code, 'version' => $this->bom->version]));
    }

    /**
     * @return array<string, string>
     */
    private function matchOptions(Item $item): array
    {
        $options = [];
        $values = AttributeValue::query()->with('attribute')
            ->whereIn('id', DB::table('variant_attribute_values')->whereIn('item_variant_id', $item->variants()->select('id'))->select('attribute_value_id'))
            ->get();

        foreach ($values as $value) {
            $options['value:'.$value->id] = "All {$value->attribute->name} = {$value->value}";
        }

        foreach ($item->variants()->where('label', '!=', '')->orderBy('label')->get() as $variant) {
            $options['variant:'.$variant->id] = "Only {$variant->label}";
        }

        return $options;
    }
}
