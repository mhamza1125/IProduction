<?php

namespace App\Support\Imports;

use App\Support\Documents\DocumentException;
use Illuminate\Support\Facades\DB;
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
            $data = array_intersect_key($r, $type->columns());
            $errors = $type->validate($data, $seen);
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
