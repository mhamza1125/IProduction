<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('debit_notes', function (Blueprint $table) {
            $table->id();
            $table->documentWorkflow();
            $table->foreignId('vendor_id')->constrained('vendors');
            $table->foreignId('vendor_bill_id')->nullable()->constrained('vendor_bills');
            $table->foreignId('purchase_return_id')->nullable()->constrained('purchase_returns');
            $table->date('note_date');
            $table->string('reason', 500);
            $table->decimal('subtotal', 18, 2)->default(0);
            $table->decimal('tax_total', 18, 2)->default(0);
            $table->decimal('total', 18, 2)->default(0);
            $table->decimal('applied_amount', 18, 2)->default(0);  // set against bills
            $table->decimal('refunded_amount', 18, 2)->default(0); // received back in money
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('debit_note_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('debit_note_id')->constrained()->cascadeOnDelete();
            $table->string('description', 255);
            $table->decimal('amount', 18, 2);
            $table->foreignId('tax_group_id')->nullable()->constrained();
            $table->decimal('tax_amount', 18, 2)->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('debit_note_lines');
        Schema::dropIfExists('debit_notes');
    }
};
