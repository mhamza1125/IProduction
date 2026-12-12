<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** X1: provident fund members, the monthly shares on payroll lines, and loans against the fund. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pf_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('member_no', 50)->nullable();
            $table->date('joined_on');
            $table->date('left_on')->nullable();
            $table->timestamps();
        });
        Schema::table('payroll_lines', function (Blueprint $table) {
            $table->decimal('pf_employee', 18, 2)->default(0)->after('employer_contributions');
            $table->decimal('pf_employer', 18, 2)->default(0)->after('pf_employee');
        });
        Schema::table('employee_loans', function (Blueprint $table) {
            $table->boolean('is_pf_loan')->default(false)->after('installment');
        });
    }

    public function down(): void
    {
        Schema::table('employee_loans', fn (Blueprint $table) => $table->dropColumn('is_pf_loan'));
        Schema::table('payroll_lines', fn (Blueprint $table) => $table->dropColumn(['pf_employee', 'pf_employer']));
        Schema::dropIfExists('pf_members');
    }
};
