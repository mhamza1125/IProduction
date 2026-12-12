<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30);             // shared by all revisions
            $table->unsignedSmallInteger('revision')->default(0);
            $table->foreignId('previous_id')->nullable()->constrained('quotations'); // the revision this one replaced
            $table->string('status', 15)->default('draft'); // draft | sent | accepted | rejected | expired | revised
            $table->foreignId('customer_id')->constrained('customers');
            $table->char('currency_code', 3);
            $table->date('quote_date');
            $table->date('valid_until');
            $table->string('terms', 1000)->nullable();
            $table->text('notes')->nullable();
            $table->decimal('total', 18, 2)->default(0);
            $table->string('status_reason', 500)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->unique(['number', 'revision']);
            $table->index(['status', 'valid_until']);
        });

        Schema::create('quotation_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_variant_id')->constrained('item_variants');
            $table->string('description', 255)->nullable();
            $table->decimal('quantity', 18, 4);
            $table->decimal('unit_price', 18, 4);
            $table->decimal('tax_rate', 5, 2)->nullable();
            $table->decimal('line_total', 18, 2);
            $table->decimal('ordered_qty', 18, 4)->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // The link back: which quotation (line) an order (line) came from.
        Schema::table('sales_orders', function (Blueprint $table) {
            $table->foreignId('quotation_id')->nullable()->after('customer_id')->constrained('quotations');
        });
        Schema::table('sales_order_lines', function (Blueprint $table) {
            $table->foreignId('quotation_line_id')->nullable()->constrained('quotation_lines');
        });
    }

    public function down(): void
    {
        Schema::table('sales_order_lines', fn (Blueprint $t) => $t->dropConstrainedForeignId('quotation_line_id'));
        Schema::table('sales_orders', fn (Blueprint $t) => $t->dropConstrainedForeignId('quotation_id'));
        Schema::dropIfExists('quotation_lines');
        Schema::dropIfExists('quotations');
    }
};
