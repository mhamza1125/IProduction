<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Purchase requisitions (X4): store or production asks for items; approved
 * lines become purchase order lines (grouped by vendor), each PO line keeping
 * the requisition line it came from.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_requisitions', function (Blueprint $table) {
            $table->id();
            $table->documentWorkflow();
            $table->date('requisition_date')->index();
            $table->date('required_date')->nullable();
            $table->foreignId('department_id')->nullable()->constrained('lookups');
            $table->foreignId('sales_order_id')->nullable()->constrained('sales_orders');
            $table->foreignId('ptc_id')->nullable()->constrained('ptcs');
            $table->string('reason', 500);
            $table->decimal('estimated_total', 18, 2)->default(0);
            $table->timestamp('closed_at')->nullable();
            $table->string('close_reason', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_requisition_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_requisition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_variant_id')->constrained('item_variants');
            $table->string('description', 255)->nullable();
            $table->decimal('quantity', 18, 4);
            $table->foreignId('unit_id')->constrained('units');
            $table->decimal('unit_factor', 18, 6)->default(1);
            $table->decimal('estimated_rate', 18, 4)->nullable();
            $table->date('required_date')->nullable();
            $table->foreignId('preferred_vendor_id')->nullable()->constrained('vendors');
            $table->decimal('ordered_qty', 18, 4)->default(0)->comment('In this line\'s unit, from linked purchase order lines');
            $table->decimal('closed_qty', 18, 4)->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('purchase_order_lines', function (Blueprint $table) {
            $table->foreignId('requisition_line_id')->nullable()->after('stage_id')->constrained('purchase_requisition_lines')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_order_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('requisition_line_id');
        });
        Schema::dropIfExists('purchase_requisition_lines');
        Schema::dropIfExists('purchase_requisitions');
    }
};
