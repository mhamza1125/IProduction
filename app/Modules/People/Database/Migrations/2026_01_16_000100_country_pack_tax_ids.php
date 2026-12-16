<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tax and identity numbers become country-pack fields (P1): one JSON column
     * per record instead of Pakistan-specific columns. Existing values move over
     * under the Pakistan pack's keys (ntn, cnic, cnic_ntn).
     */
    private const MOVES = ['customers' => ['ntn'], 'vendors' => ['ntn'], 'employees' => ['cnic'], 'contractors' => ['cnic_ntn']];

    public function up(): void
    {
        foreach (self::MOVES as $table => $columns) {
            Schema::table($table, fn (Blueprint $t) => $t->json('tax_ids')->nullable()->after($columns[0]));
            foreach (DB::table($table)->get(['id', ...$columns]) as $row) {
                $ids = array_filter(array_map(fn ($c) => trim((string) $row->{$c}), array_combine($columns, $columns)), fn ($v) => $v !== '');
                if ($ids !== []) {
                    DB::table($table)->where('id', $row->id)->update(['tax_ids' => json_encode($ids)]);
                }
            }
            // Drop a column's unique index first: MySQL does it implicitly, SQLite refuses to drop an indexed column.
            foreach ($columns as $column) {
                if (Schema::hasIndex($table, "{$table}_{$column}_unique")) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropUnique("{$table}_{$column}_unique"));
                }
            }
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn($columns));
        }
    }

    public function down(): void
    {
        foreach (self::MOVES as $table => $columns) {
            Schema::table($table, function (Blueprint $t) use ($columns) {
                foreach ($columns as $c) {
                    $t->string($c, 30)->nullable();
                }
            });
            foreach (DB::table($table)->whereNotNull('tax_ids')->get(['id', 'tax_ids']) as $row) {
                $ids = json_decode((string) $row->tax_ids, true) ?: [];
                DB::table($table)->where('id', $row->id)->update(array_intersect_key($ids, array_flip($columns)));
            }
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('tax_ids'));
        }
    }
};
