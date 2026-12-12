<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quality inspection of received goods (X5). Goods of items that need
 * inspection are received as "Under inspection" stock; an inspection moves
 * the accepted part to Available and the rest to Rejected.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quality_inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goods_receipt_line_id')->unique()->constrained('goods_receipt_lines');
            $table->foreignId('goods_receipt_id')->constrained('goods_receipts');
            $table->foreignId('vendor_id')->constrained('vendors');
            $table->foreignId('item_variant_id')->constrained('item_variants');
            $table->foreignId('lot_id')->constrained('lots');
            $table->foreignId('location_id')->comment('Where the goods wait')->constrained('locations');
            $table->foreignId('target_location_id')->comment('Where accepted goods go')->constrained('locations');
            $table->foreignId('stage_id')->nullable()->constrained('stages');
            $table->decimal('quantity', 18, 4)->comment('Stock units to inspect');
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('inspector_id')->nullable()->constrained('users');
            $table->date('inspected_on')->nullable();
            $table->decimal('sample_size', 18, 4)->nullable();
            $table->decimal('accepted_qty', 18, 4)->default(0);
            $table->decimal('rejected_qty', 18, 4)->default(0);
            $table->json('rejection_reasons')->nullable()->comment('Lookup ids of type rejection_reason');
            $table->text('remarks')->nullable();
            $table->foreignId('purchase_return_id')->nullable()->constrained('purchase_returns')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quality_inspections');
    }
};
