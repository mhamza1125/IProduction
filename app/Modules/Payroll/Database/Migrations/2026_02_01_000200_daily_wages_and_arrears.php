<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P23: days present (daily-wage workers), the rate snapshot and arrears on
 * payroll lines, and when a salary change in the middle of a month applies.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_summaries', function (Blueprint $table) {
            $table->decimal('days_present', 5, 2)->nullable()->after('working_days');
        });
        Schema::table('payroll_lines', function (Blueprint $table) {
            $table->decimal('daily_rate', 18, 2)->nullable()->after('monthly_salary');
            $table->decimal('days_paid', 5, 2)->nullable()->after('daily_rate');
            $table->decimal('arrears', 18, 2)->default(0)->after('earnings');
        });
        Schema::table('payroll_policies', function (Blueprint $table) {
            $table->string('increase_timing', 20)->default('next_month')->after('loan_priority');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_summaries', fn (Blueprint $table) => $table->dropColumn('days_present'));
        Schema::table('payroll_lines', fn (Blueprint $table) => $table->dropColumn(['daily_rate', 'days_paid', 'arrears']));
        Schema::table('payroll_policies', fn (Blueprint $table) => $table->dropColumn('increase_timing'));
    }
};
