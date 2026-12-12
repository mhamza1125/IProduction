<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P23: pay history with effective dates (monthly salary or daily rate), and
 * the daily rate of daily-wage employees. Existing salaries become the first
 * revision, effective from the joining date, so every history is complete.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->decimal('daily_rate', 18, 2)->nullable()->after('monthly_salary');
        });

        Schema::create('salary_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('basis', 10); // monthly | daily
            $table->decimal('amount', 18, 2);
            $table->date('effective_from');
            $table->string('reason', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'basis', 'effective_from']);
            $table->index(['employee_id', 'effective_from']);
        });

        $now = now();
        DB::table('employees')->whereNotNull('monthly_salary')->orderBy('id')->chunkById(500, function ($employees) use ($now) {
            DB::table('salary_revisions')->insert($employees->map(fn ($e) => [
                'employee_id' => $e->id, 'basis' => 'monthly', 'amount' => $e->monthly_salary, 'effective_from' => $e->join_date,
                'reason' => 'Salary when pay history started', 'created_at' => $now, 'updated_at' => $now,
            ])->all());
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_revisions');
        Schema::table('employees', fn (Blueprint $table) => $table->dropColumn('daily_rate'));
    }
};
