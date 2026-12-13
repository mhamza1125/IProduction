<?php

namespace App\Support\Imports;

use App\Modules\Core\Services\CustomFields;
use App\Support\Documents\DocumentException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/**
 * Master-data import (P13): a dry run validates every row and shows what
 * would be created or updated (nothing is saved); the import then saves the
 * whole file in one transaction (all or nothing) and logs who imported what.
 * Types register themselves keyed, from their module's provider.
 */
class MasterImports
{
    /** @var array<string, class-string<ImportType>> */
    private static array $types = [];

    /** @param  class-string<ImportType>  $class */
    public static function register(string $class): void
    {
        self::$types[app($class)->key()] = $class;
    }

    /** @return array<string, ImportType> types the current user may import (enabled modules only) */
    public function available(): array
    {
        $out = [];
        foreach (self::$types as $key => $class) {
            $type = app($class);
            if (modules()->enabled($type->module()) && auth()->user()?->can($type->permission())) {
                $out[$key] = $type;
            }
        }
        ksort($out);

        return $out;
    }

    /**
     * The type's columns plus its custom fields (Y1) as cf_<key> columns.
     *
     * @return array<string, string>
     */
    public function columns(ImportType $type): array
    {
        $entity = $type instanceof BaseImportType ? $type->customFieldEntity() : null;
        $extra = [];
        if ($entity !== null) {
            foreach (app(CustomFields::class)->fields($entity) as $f) {
                $extra[CustomFields::importColumn($f)] = $f->label.(in_array($f->type, ['choice', 'multi_choice'], true) ? ' ('.implode(' / ', $f->options ?? []).($f->type === 'multi_choice' ? ', several separated by ;' : '').')' : '');
            }
        }

        return $type->columns() + $extra;
    }

    /**
     * Errors in the custom field columns of a row, keyed by column.
     *
     * @param  array<string, string|null>  $row
     * @return array<string, string>
     */
    private function customErrors(ImportType $type, array $row): array
    {
        $entity = $type instanceof BaseImportType ? $type->customFieldEntity() : null;
        if ($entity === null) {
            return [];
        }
        $fields = app(CustomFields::class);
        $input = $this->customInput($type, $row);
        $exists = $type->exists($row);
        $validator = Validator::make(['custom' => $input], array_filter($fields->rules($entity), fn ($k) => ! $exists || array_key_exists(explode('.', $k)[1] ?? '', $input), ARRAY_FILTER_USE_KEY));
        $errors = [];
        foreach ($validator->errors()->messages() as $key => $messages) {
            $errors['cf_'.explode('.', $key)[1]] = (string) $messages[0];
        }

        return $errors;
    }

    /**
     * Custom field values from a row, for the columns present in the file.
     *
     * @param  array<string, string|null>  $row
     * @return array<string, mixed>
     */
    private function customInput(ImportType $type, array $row): array
    {
        $entity = $type instanceof BaseImportType ? $type->customFieldEntity() : null;
        if ($entity === null) {
            return [];
        }
        $out = [];
        foreach (app(CustomFields::class)->fields($entity) as $f) {
            $column = CustomFields::importColumn($f);
            if (! array_key_exists($column, $row)) {
                continue;
            }
            $v = trim((string) $row[$column]);
            $out[$f->key] = match ($f->type) {
                'boolean' => $v === '' ? null : in_array(mb_strtolower($v), ['yes', 'y', '1', 'true'], true),
                'multi_choice' => $v === '' ? [] : array_values(array_filter(array_map('trim', explode(';', $v)), fn ($o) => $o !== '')),
                default => $v,
            };
        }

        return $out;
    }

    public function type(string $key): ImportType
    {
        return isset(self::$types[$key]) ? app(self::$types[$key]) : throw new DocumentException("Unknown import type {$key}.");
    }

    /**
     * @return array{rows: list<array{line: int, code: string, action: string, data: array<string, string|null>, errors: array<string, string>}>, creates: int, updates: int, errors: int}
     */
    public function dryRun(string $key, string $path): array
    {
        $type = $this->type($key);
        $import = new RowsImport;
        try {
            Excel::import($import, $path);
        } catch (Throwable) {
            throw new DocumentException('The file cannot be read. Use the CSV or Excel template.');
        }
        $raw = $import->rows->map(fn ($r) => collect($r)->map(fn ($v) => $v === null ? null : trim((string) $v))->all())
            ->filter(fn ($r) => array_filter($r, fn ($v) => $v !== null && $v !== '') !== [])->values();
        if ($raw->isEmpty()) {
            throw new DocumentException('The file has no rows. Keep the heading row of the template.');
        }
        $missing = array_diff($type->required(), array_keys($raw->first()));
        if ($missing !== []) {
            throw new DocumentException('Missing columns: '.implode(', ', $missing).'. Download the template for this type.');
        }

        $rows = [];
        $seen = [];
        $counts = ['creates' => 0, 'updates' => 0, 'errors' => 0];
        foreach ($raw as $i => $r) {
            $data = array_intersect_key($r, $this->columns($type));
            $errors = $type->validate($data, $seen);
            if ($errors === []) {
                $errors = $this->customErrors($type, $data);
            }
            $code = $type->code($data);
            $action = $errors !== [] ? 'error' : ($type->exists($data) ? 'update' : 'create');
            if ($code !== '') {
                $seen[mb_strtolower($code)] = true;
            }
            $counts[$action === 'error' ? 'errors' : $action.'s']++;
            $rows[] = ['line' => $i + 2, 'code' => $code, 'action' => $action, 'data' => $data, 'errors' => $errors];
        }

        return ['rows' => $rows] + $counts;
    }

    /** @param  array<string, string|null>  $row */
    private function saveCustom(ImportType $type, array $row): void
    {
        $entity = $type instanceof BaseImportType ? $type->customFieldEntity() : null;
        $class = $entity ? app(CustomFields::class)->classOf($entity) : null;
        $input = $this->customInput($type, $row);
        if ($class === null || $input === []) {
            return;
        }
        $model = $class::query()->where('code', $type->code($row))->first();
        if ($model) {
            app(CustomFields::class)->save($model, $input);
        }
    }

    /** @return array{creates: int, updates: int} */
    public function commit(string $key, string $path, string $fileName): array
    {
        $type = $this->type($key);
        $plan = $this->dryRun($key, $path);
        if ($plan['errors'] > 0) {
            throw new DocumentException("{$plan['errors']} rows have errors; nothing was imported. Fix them and run the check again.");
        }

        DB::transaction(function () use ($type, $plan, $key, $fileName, $path) {
            foreach ($plan['rows'] as $row) {
                try {
                    $type->save($row['data']);
                    $this->saveCustom($type, $row['data']);
                } catch (DocumentException $e) {
                    throw new DocumentException("Line {$row['line']}: {$e->getMessage()} Nothing was imported.");
                }
            }
            DB::table('master_imports')->insert(['type' => $key, 'file_name' => mb_substr($fileName, 0, 255), 'file_hash' => (string) hash_file('sha256', $path),
                'created_count' => $plan['creates'], 'updated_count' => $plan['updates'], 'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
            activity('imports')->event('imported')->withProperties(['type' => $key, 'file' => $fileName, 'created' => $plan['creates'], 'updated' => $plan['updates']])->log("Imported {$type->label()}");
        });

        return ['creates' => $plan['creates'], 'updates' => $plan['updates']];
    }
}
