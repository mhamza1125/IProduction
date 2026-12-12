<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P24: salary income tax tables (slabs by tax year), contribution schemes
 * (EOBI, provincial social security…), who belongs to which scheme, who is
 * exempt from income tax, and the deductions on each payroll line.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_tax_tables', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->date('effective_from')->unique(); // start of the tax year it applies to
            $table->json('slabs'); // [{from, to|null, fixed, rate %}]
            $table->decimal('surcharge_threshold', 18, 2)->nullable();
            $table->decimal('surcharge_rate', 7, 4)->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('contribution_schemes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 150);
            $table->decimal('employee_rate', 7, 4)->default(0);
            $table->decimal('employer_rate', 7, 4)->default(0);
            $table->string('base_type', 10)->default('fixed'); // fixed | gross
            $table->decimal('base_amount', 18, 2)->nullable(); // fixed base, or the cap on gross pay
            $table->decimal('max_wage', 18, 2)->nullable(); // only employees earning up to this (null = all)
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('employee_contribution_schemes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contribution_scheme_id')->constrained()->cascadeOnDelete();
            $table->string('registration_no', 50)->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'contribution_scheme_id'], 'employee_scheme_unique');
        });

        Schema::create('employee_tax_exemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('reason', 255);
            $table->timestamps();
        });

        Schema::table('payroll_lines', function (Blueprint $table) {
            $table->decimal('taxable_income', 18, 2)->default(0)->after('allowances');
            $table->decimal('income_tax', 18, 2)->default(0)->after('taxable_income');
            $table->decimal('employee_contributions', 18, 2)->default(0)->after('income_tax');
            $table->decimal('employer_contributions', 18, 2)->default(0)->after('employee_contributions');
            $table->json('statutory')->nullable()->after('employer_contributions'); // how tax and contributions were worked out
        });
    }

    public function down(): void
    {
        Schema::table('payroll_lines', fn (Blueprint $table) => $table->dropColumn(['taxable_income', 'income_tax', 'employee_contributions', 'employer_contributions', 'statutory']));
        Schema::dropIfExists('employee_tax_exemptions');
        Schema::dropIfExists('employee_contribution_schemes');
        Schema::dropIfExists('contribution_schemes');
        Schema::dropIfExists('payroll_tax_tables');
    }
};
