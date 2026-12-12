<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Budgets (X6): versions per fiscal year (one active), lines per GL account
 * and optional dimension values, with an amount per month of the year.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 100);
            $table->date('year_start')->index()->comment('First day of the fiscal year');
            $table->boolean('is_active')->default(false);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
        });

        Schema::create('budget_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('budget_id')->constrained()->cascadeOnDelete();
            $table->foreignId('gl_account_id')->constrained('gl_accounts');
            $table->foreignId('dimension1_id')->nullable()->constrained('dimension_values');
            $table->foreignId('dimension2_id')->nullable()->constrained('dimension_values');
            $table->string('line_key', 40)->comment('account:dimension1:dimension2, unique per budget');
            for ($m = 1; $m <= 12; $m++) {
                $table->decimal(sprintf('m%02d', $m), 18, 2)->default(0)->comment("Month {$m} of the fiscal year");
            }
            $table->timestamps();
            $table->unique(['budget_id', 'line_key']);
            $table->index(['gl_account_id', 'budget_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_lines');
        Schema::dropIfExists('budgets');
    }
};
