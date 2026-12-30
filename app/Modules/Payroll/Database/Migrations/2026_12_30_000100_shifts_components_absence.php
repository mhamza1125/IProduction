<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll and attendance setup in the usual form:
 *  - shifts (start, end, late and early-leave grace, overtime threshold; a shift ending before it
 *    starts runs overnight), resolved employee → department → company default;
 *  - public holidays, so absence = working days − present − leave;
 *  - pay components (allowances and deductions: fixed or % of salary, taxable or not) assigned to
 *    employees with effective dates;
 *  - early leaving in monthly attendance, deducted when the payroll policy says so.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedSmallInteger('late_grace_minutes')->default(0);
            $table->unsignedSmallInteger('early_grace_minutes')->default(0);
            $table->unsignedSmallInteger('overtime_after_minutes')->default(30);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->foreignId('shift_id')->nullable()->constrained('shifts');
        });

        Schema::create('department_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->unique()->constrained('lookups');
            $table->foreignId('shift_id')->constrained('shifts');
            $table->timestamps();
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('holiday_date')->unique();
            $table->string('name', 100);
            $table->timestamps();
        });

        Schema::create('pay_components', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('kind', 10); // earning | deduction
            $table->string('calc', 10)->default('fixed'); // fixed | percent (of monthly salary)
            $table->decimal('value', 18, 4)->default(0);
            $table->boolean('taxable')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('employee_pay_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('pay_component_id')->constrained('pay_components');
            $table->decimal('value', 18, 4)->nullable(); // NULL: the component's own value
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'effective_from']);
        });

        Schema::table('attendance_summaries', function (Blueprint $table) {
            $table->decimal('early_hours', 8, 2)->nullable();
            $table->decimal('early_count', 8, 2)->nullable();
            $table->decimal('absent_days', 8, 2)->nullable();
        });

        Schema::table('payroll_policies', function (Blueprint $table) {
            // Existing policies keep their results; new ones deduct early leaving (see the policy form).
            $table->boolean('deduct_early_leave')->default(false)->after('deduct_late_hours');
        });

        Schema::table('payroll_lines', function (Blueprint $table) {
            $table->decimal('component_earnings', 18, 2)->default(0);
            $table->decimal('component_deductions', 18, 2)->default(0);
            $table->decimal('non_taxable_earnings', 18, 2)->default(0);
        });

        // The company's one shift so far (Settings › Attendance) becomes the default shift.
        $setting = fn (string $key, string $default) => (string) (json_decode((string) DB::table('settings')->where('key', $key)->value('value'), true) ?? $default);
        DB::table('shifts')->insert([
            'name' => 'General', 'start_time' => $setting('attendance.shift_start', '09:00'), 'end_time' => $setting('attendance.shift_end', '17:00'),
            'late_grace_minutes' => 0, 'early_grace_minutes' => (int) $setting('attendance.early_grace_minutes', '0'),
            'overtime_after_minutes' => (int) $setting('attendance.overtime_after_minutes', '30'), 'is_default' => true, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::table('payroll_lines', fn (Blueprint $table) => $table->dropColumn(['component_earnings', 'component_deductions', 'non_taxable_earnings']));
        Schema::table('payroll_policies', fn (Blueprint $table) => $table->dropColumn('deduct_early_leave'));
        Schema::table('attendance_summaries', fn (Blueprint $table) => $table->dropColumn(['early_hours', 'early_count', 'absent_days']));
        Schema::dropIfExists('employee_pay_components');
        Schema::dropIfExists('pay_components');
        Schema::dropIfExists('holidays');
        Schema::dropIfExists('department_shifts');
        Schema::table('employees', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shift_id');
        });
        Schema::dropIfExists('shifts');
    }
};
