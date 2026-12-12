<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Approval limits by amount (X3). Level 1 stays the existing "requires approval"
 * setting for every amount; approval_levels adds further levels above an amount
 * (base currency). document_approvals records each level given, with the amount
 * approved, so later increases send the document back for approval.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_levels', function (Blueprint $table) {
            $table->id();
            $table->string('document_type', 50);
            $table->decimal('min_amount', 18, 2)->comment('Needed when the amount in base currency is above this');
            $table->string('permission', 100);
            $table->string('label', 100);
            $table->timestamps();
            $table->unique(['document_type', 'min_amount']);
        });

        Schema::create('document_approvals', function (Blueprint $table) {
            $table->id();
            $table->morphs('approvable');
            $table->unsignedTinyInteger('level');
            $table->decimal('amount', 18, 2)->nullable()->comment('Base currency amount approved; NULL when unknown');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at');
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();
            $table->index(['approvable_type', 'approvable_id', 'voided_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_approvals');
        Schema::dropIfExists('approval_levels');
    }
};
