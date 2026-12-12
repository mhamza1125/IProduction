<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P26: leave types, leave requests (approved through the document workflow),
 * balance adjustments, and final settlements when an employee leaves.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 100);
            $table->boolean('is_paid')->default(true);
            $table->decimal('yearly_days', 5, 2)->default(0); // entitlement per leave year (0 = no limit tracked, e.g. unpaid)
            $table->decimal('carry_forward_max', 5, 2)->nullable(); // unused days taken into next year (null = none)
            $table->boolean('encashable')->default(false); // unused days paid out in a final settlement
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->documentWorkflow();
            $table->foreignId('employee_id')->constrained('employees');
            $table->foreignId('leave_type_id')->constrained('leave_types');
            $table->date('from_date');
            $table->date('to_date');
            $table->decimal('days', 5, 2);
            $table->string('reason', 500)->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'from_date']);
        });

        Schema::create('leave_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->foreignId('leave_type_id')->constrained('leave_types');
            $table->unsignedSmallInteger('year'); // leave year (starting year)
            $table->decimal('days', 6, 2); // + added, − removed (e.g. opening balance at go-live)
            $table->string('reason', 255);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('final_settlements', function (Blueprint $table) {
            $table->id();
            $table->documentWorkflow();
            $table->foreignId('employee_id')->constrained('employees');
            $table->date('exit_date');
            $table->string('exit_reason', 20); // resignation | termination | retirement | death | contract_end
            $table->decimal('last_salary', 18, 2)->default(0); // monthly salary (or daily rate) used
            $table->decimal('service_years', 8, 4)->default(0);
            $table->json('lines'); // [{kind, description, amount (+ pay / − recover), source?}]
            $table->decimal('total_pay', 18, 2)->default(0);
            $table->decimal('total_recover', 18, 2)->default(0);
            $table->decimal('net_payable', 18, 2)->default(0);
            $table->decimal('paid_amount', 18, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('final_settlements');
        Schema::dropIfExists('leave_adjustments');
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('leave_types');
    }
};
