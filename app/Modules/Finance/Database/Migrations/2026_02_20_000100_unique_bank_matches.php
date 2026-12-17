<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A bank statement line or a book line can be matched once. The service already locks the
 * account while matching; this index makes the database refuse a second match as well.
 *
 * Existing data is never changed here: if a line is already matched twice, the migration
 * stops and lists them, so they can be unmatched (Finance › Bank Reconciliation) first.
 */
return new class extends Migration
{
    public function up(): void
    {
        $duplicates = [];
        foreach (['bank_statement_line_id' => 'statement line', 'journal_line_id' => 'book line'] as $column => $label) {
            foreach (DB::table('bank_matches')->whereNotNull($column)->groupBy($column)->havingRaw('COUNT(*) > 1')->pluck($column) as $id) {
                $duplicates[] = "{$label} #{$id}";
            }
        }
        if ($duplicates !== []) {
            throw new RuntimeException('These lines are matched more than once; unmatch them in Bank Reconciliation, then run the migration again: '.implode(', ', $duplicates));
        }

        Schema::table('bank_matches', function (Blueprint $table) {
            $table->unique('bank_statement_line_id');
            $table->unique('journal_line_id');
        });
    }

    public function down(): void
    {
        Schema::table('bank_matches', function (Blueprint $table) {
            $table->dropUnique(['bank_statement_line_id']);
            $table->dropUnique(['journal_line_id']);
        });
    }
};
