<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_policies', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('day_basis', 10)->default('fixed');
            $table->unsignedTinyInteger('salary_day_basis')->default(30);
            $table->decimal('daily_hours', 5, 2)->default(8);
            $table->boolean('deduct_unpaid_days')->default(true);
            $table->boolean('deduct_late_hours')->default(true);
            $table->string('late_method', 20)->default('hourly');
            $table->unsignedSmallInteger('late_grace_minutes')->default(0);
            $table->unsignedTinyInteger('lates_per_day')->default(3);
            $table->decimal('half_day_fraction', 4, 2)->default(0.5);
            $table->decimal('overtime_multiplier', 5, 2)->default(1);
            $table->decimal('rest_day_multiplier', 5, 2)->default(1);
            $table->decimal('holiday_multiplier', 5, 2)->default(1);
            $table->string('net_rounding', 5)->default('0');
            $table->string('negative_net', 20)->default('carry_forward');
            $table->string('loan_priority', 20)->default('loan_first');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Which policy an employee is paid by (none = the company default).
        Schema::create('employee_payroll_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->unique()->constrained('employees')->cascadeOnDelete();
            $table->foreignId('payroll_policy_id')->constrained('payroll_policies');
            $table->timestamps();
        });

        Schema::table('attendance_summaries', function (Blueprint $table) {
            $table->decimal('half_days', 5, 2)->nullable()->after('unpaid_leaves');
            $table->decimal('late_count', 5, 2)->nullable()->after('late_hours');
            $table->decimal('rest_day_overtime_hours', 8, 2)->nullable()->after('overtime_hours');
            $table->decimal('holiday_overtime_hours', 8, 2)->nullable()->after('rest_day_overtime_hours');
        });

        Schema::table('payroll_lines', function (Blueprint $table) {
            $table->foreignId('payroll_policy_id')->nullable()->after('employee_type')->constrained('payroll_policies');
            $table->json('policy')->nullable()->after('payroll_policy_id'); // the rules used (snapshot)
            $table->decimal('rounding', 18, 2)->default(0)->after('brought_forward');
            $table->decimal('written_off', 18, 2)->default(0)->after('carried_forward');
        });
    }

    public function down(): void
    {
        Schema::table('payroll_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payroll_policy_id');
            $table->dropColumn(['policy', 'rounding', 'written_off']);
        });
        Schema::table('attendance_summaries', function (Blueprint $table) {
            $table->dropColumn(['half_days', 'late_count', 'rest_day_overtime_hours', 'holiday_overtime_hours']);
        });
        Schema::dropIfExists('employee_payroll_policies');
        Schema::dropIfExists('payroll_policies');
    }
};
