<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['invoices', 'credit_notes'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->boolean('prices_include_tax')->default(false)->after('currency_code');
            });
        }
        Schema::table('invoice_lines', function (Blueprint $t) {
            $t->foreignId('tax_group_id')->nullable()->after('discount')->constrained();
        });
        Schema::table('credit_note_lines', function (Blueprint $t) {
            $t->foreignId('tax_group_id')->nullable()->after('amount')->constrained();
        });
    }

    public function down(): void
    {
        Schema::table('credit_note_lines', fn (Blueprint $t) => $t->dropConstrainedForeignId('tax_group_id'));
        Schema::table('invoice_lines', fn (Blueprint $t) => $t->dropConstrainedForeignId('tax_group_id'));
        foreach (['invoices', 'credit_notes'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('prices_include_tax'));
        }
    }
};
