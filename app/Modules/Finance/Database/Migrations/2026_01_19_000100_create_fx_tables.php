<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Base-currency units per 1 unit of the currency, by date (P8).
        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->char('currency_code', 3);
            $table->foreign('currency_code')->references('code')->on('currencies');
            $table->date('rate_date');
            $table->decimal('rate', 18, 8);
            $table->string('source', 10)->default('manual'); // manual | import
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->unique(['currency_code', 'rate_date']);
        });

        Schema::table('journals', function (Blueprint $table) {
            // Rate used for the base-currency amounts (1 for base-currency journals); NULL = FX accounting was off.
            $table->decimal('exchange_rate', 18, 8)->nullable()->after('currency_code');
        });
        Schema::table('journal_lines', function (Blueprint $table) {
            $table->decimal('base_debit', 18, 2)->nullable()->after('credit');
            $table->decimal('base_credit', 18, 2)->nullable()->after('base_debit');
        });

        Schema::table('receipts', function (Blueprint $table) {
            $table->decimal('exchange_rate', 18, 8)->nullable()->after('currency_code'); // chosen rate (NULL = the table's rate)
        });

        Schema::create('fx_revaluations', function (Blueprint $table) {
            $table->id();
            $table->date('revaluation_date');
            $table->char('currency_code', 3);
            $table->decimal('rate', 18, 8);
            $table->decimal('adjustment', 18, 2); // + gain / − loss in the base currency
            $table->foreignId('journal_id')->nullable()->constrained('journals');
            $table->foreignId('reversal_journal_id')->nullable()->constrained('journals');
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->unique(['currency_code', 'revaluation_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fx_revaluations');
        Schema::table('receipts', fn (Blueprint $t) => $t->dropColumn('exchange_rate'));
        Schema::table('journal_lines', fn (Blueprint $t) => $t->dropColumn(['base_debit', 'base_credit']));
        Schema::table('journals', fn (Blueprint $t) => $t->dropColumn('exchange_rate'));
        Schema::dropIfExists('exchange_rates');
    }
};
