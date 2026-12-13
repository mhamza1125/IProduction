<?php

namespace App\Support\Printing\Templates;

use App\Modules\Core\Models\CustomField;
use App\Modules\Core\Models\PrintTemplate;
use App\Support\Documents\DocumentException;
use App\Support\Printing\Printer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Print templates (Y2): layouts kept as data and rendered by one Blade view
 * that escapes every value, so a template can never inject HTML or code.
 *
 * Existing print routes call respond(): with ?template=ID, or a default
 * template for the type, they print the designed layout; ?template=standard
 * (or no template) keeps the built-in printout.
 */
class PrintTemplates
{
    public const PAPERS = ['a4' => 'A4', 'a5' => 'A5', 'letter' => 'Letter', 'legal' => 'Legal'];

    public const LOGO = ['none' => 'No logo', 'left' => 'Left', 'center' => 'Centre', 'right' => 'Right'];

    public const FORMAT = 'iproduction-print-template';

    /** @var array<string, class-string<TemplateType>> */
    private static array $types = [];

    /** @param  class-string<TemplateType>  $class */
    public static function register(string $class): void
    {
        self::$types[app($class)->key()] = $class;
    }

    /** @return array<string, TemplateType> */
    public function types(): array
    {
        return array_map(fn ($c) => app($c), self::$types);
    }

    public function type(string $key): TemplateType
    {
        return isset(self::$types[$key]) ? app(self::$types[$key]) : throw new DocumentException("Unknown print template type {$key}.");
    }

    public function has(string $key): bool
    {
        return isset(self::$types[$key]);
    }

    /** @return Collection<int, PrintTemplate> */
    public function templates(string $type): Collection
    {
        return PrintTemplate::query()->where('type', $type)->orderByDesc('is_default')->orderBy('name')->get();
    }

    /** @return array<string, mixed> settings of a new template */
    public function defaults(TemplateType $type): array
    {
        return [
            'paper' => 'a4', 'orientation' => 'portrait', 'font_size' => 10, 'logo' => 'left', 'header_text' => '', 'footer_text' => '',
            'fields' => $type->defaultFields(), 'custom_fields' => [], 'columns' => $type->defaultColumns(), 'show_totals' => true,
            'terms' => '', 'signatures' => $type->defaultSignatures(),
        ];
    }

    /**
     * Cleans settings to the allowed values only (also for imported files).
     *
     * @param  array<string, mixed>  $s
     * @return array<string, mixed>
     */
    public function normalise(TemplateType $type, array $s): array
    {
        $d = $this->defaults($type);
        $list = fn ($v, array $allowed) => array_values(array_unique(array_filter(array_map('strval', is_array($v) ? $v : []), fn ($k) => in_array($k, $allowed, true))));
        $text = fn ($v, int $max) => mb_substr(trim(strip_tags((string) (is_scalar($v) ? $v : ''))), 0, $max);

        return [
            'paper' => array_key_exists((string) ($s['paper'] ?? ''), self::PAPERS) ? (string) $s['paper'] : $d['paper'],
            'orientation' => in_array($s['orientation'] ?? '', ['portrait', 'landscape'], true) ? (string) $s['orientation'] : 'portrait',
            'font_size' => max(7, min(14, (int) ($s['font_size'] ?? 10))),
            'logo' => array_key_exists((string) ($s['logo'] ?? ''), self::LOGO) ? (string) $s['logo'] : 'left',
            'header_text' => $text($s['header_text'] ?? '', 500),
            'footer_text' => $text($s['footer_text'] ?? '', 500),
            'fields' => $list($s['fields'] ?? [], array_keys($type->fields())),
            'custom_fields' => array_values(array_filter(array_map(fn ($k) => preg_replace('/[^a-z0-9_]/', '', (string) $k), is_array($s['custom_fields'] ?? null) ? $s['custom_fields'] : []))),
            'columns' => $list($s['columns'] ?? [], array_keys($type->columns())) ?: $d['columns'],
            'show_totals' => (bool) ($s['show_totals'] ?? true),
            'terms' => $text($s['terms'] ?? '', 3000),
            'signatures' => array_slice(array_values(array_filter(array_map(fn ($v) => $text($v, 40), is_array($s['signatures'] ?? null) ? $s['signatures'] : []), fn ($v) => $v !== '')), 0, 4),
        ];
    }

    /** @param  array<string, mixed>  $settings */
    public function save(?PrintTemplate $template, string $type, string $name, array $settings, bool $default): PrintTemplate
    {
        $t = $this->type($type);
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 100) {
            throw new DocumentException('Give the template a name of up to 100 characters.');
        }

        return DB::transaction(function () use ($template, $type, $t, $name, $settings, $default) {
            $template ??= new PrintTemplate(['type' => $type, 'created_by' => auth()->id()]);
            $template->fill(['name' => $name, 'settings' => $this->normalise($t, $settings), 'is_default' => $default])->save();
            if ($default) {
                PrintTemplate::query()->where('type', $type)->whereKeyNot($template->id)->where('is_default', true)->get()->each(fn ($o) => $o->update(['is_default' => false]));
            }

            return $template;
        });
    }

    /** @return array<string, mixed> the file content of an exported template */
    public function export(PrintTemplate $template): array
    {
        return ['format' => self::FORMAT, 'version' => 1, 'type' => $template->type, 'name' => $template->name, 'settings' => $template->settings];
    }

    public function import(string $json): PrintTemplate
    {
        $data = json_decode($json, true);
        if (! is_array($data) || ($data['format'] ?? null) !== self::FORMAT || ! is_string($data['type'] ?? null) || ! $this->has($data['type'])) {
            throw new DocumentException('This is not a print template file for a known document type.');
        }

        return $this->save(null, $data['type'], (string) ($data['name'] ?? 'Imported'), is_array($data['settings'] ?? null) ? $data['settings'] : [], false);
    }

    /**
     * The view data for a template and a document's data.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function viewData(TemplateType $type, array $settings, array $data): array
    {
        $custom = $data['custom'] ?? [];
        if ($settings['custom_fields'] !== []) {
            $labels = CustomField::query()->whereIn('key', $settings['custom_fields'])->pluck('label')->all();
            $custom = array_intersect_key($custom, array_flip($labels));
        } else {
            $custom = [];
        }

        return [
            's' => $settings, 'd' => $data, 'custom' => $custom,
            'fieldLabels' => $type->fields(), 'columnLabels' => $type->columns(),
        ];
    }

    /**
     * Prints $record with ?template=ID or the type's default template; null keeps the standard printout.
     */
    public function respond(Request $request, string $type, Model $record): ?Response
    {
        $choice = (string) $request->query('template', '');
        if ($choice === 'standard') {
            return null;
        }
        $template = $choice !== '' ? PrintTemplate::query()->where('type', $type)->find((int) $choice) : PrintTemplate::query()->where('type', $type)->where('is_default', true)->first();
        if ($template === null) {
            abort_if($choice !== '', 404);

            return null;
        }
        $t = $this->type($type);
        $settings = $this->normalise($t, $template->settings);
        $data = $t->data($record);

        return app(Printer::class)->respond($request, 'print.designed', $this->viewData($t, $settings, $data), $data['heading'].' '.$data['number'], $settings['orientation'], $settings['paper']);
    }
}
