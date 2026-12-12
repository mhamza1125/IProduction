<?php

namespace App\Support\Barcodes;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Label printing (P14). Modules register the things labels are printed for
 * (entity key, the fields a template may show, how to load records, the
 * permission to view them); templates in label_templates choose size, fields
 * and barcode.
 */
class Labels
{
    /** @var array<string, array{label: string, fields: array<string, string>, load: Closure(list<int>): list<array{code: string, values: array<string, string>}>, permission: string, module: string}> */
    private static array $entities = [];

    /**
     * @param  array<string, string>  $fields  field key => label
     * @param  Closure(list<int>): list<array{code: string, values: array<string, string>}>  $load
     */
    public static function entity(string $key, string $label, array $fields, Closure $load, string $permission, string $module): void
    {
        self::$entities[$key] = ['label' => $label, 'fields' => $fields, 'load' => $load, 'permission' => $permission, 'module' => $module];
    }

    /** @return array<string, array{label: string, fields: array<string, string>, load: Closure(list<int>): list<array{code: string, values: array<string, string>}>, permission: string, module: string}> */
    public function entities(): array
    {
        return array_filter(self::$entities, fn ($e) => modules()->enabled($e['module']));
    }

    /**
     * Labels to print: each record's code and chosen field values, repeated $copies times.
     *
     * @param  list<int>  $ids
     * @return list<array{code: string, lines: list<string>}>
     */
    public function build(object $template, array $ids, int $copies = 1): array
    {
        $entity = $this->entities()[$template->entity] ?? abort(404);
        $fields = (array) json_decode((string) $template->fields, true);
        $out = [];
        foreach (($entity['load'])($ids) as $rec) {
            $lines = [];
            foreach ($fields as $f) {
                if (($rec['values'][$f] ?? '') !== '') {
                    $lines[] = (string) $rec['values'][$f];
                }
            }
            for ($i = 0; $i < max(1, min($copies, 500)); $i++) {
                $out[] = ['code' => $rec['code'], 'lines' => $lines];
            }
        }

        return $out;
    }

    public function template(int $id): ?object
    {
        return DB::table('label_templates')->where('id', $id)->first();
    }

    /** First active template for an entity (for "print labels" buttons). */
    public function defaultTemplate(string $entity): ?int
    {
        $id = DB::table('label_templates')->where('entity', $entity)->where('is_active', true)->orderBy('id')->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * @param  Model|iterable<Model>  $records
     * @return list<int>
     */
    public static function ids(Model|iterable $records): array
    {
        $records = $records instanceof Model ? [$records] : $records;
        $out = [];
        foreach ($records as $r) {
            $out[] = (int) $r->getKey();
        }

        return $out;
    }
}
