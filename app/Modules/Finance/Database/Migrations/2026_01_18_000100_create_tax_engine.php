<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 100);
            // output | input | extra (further tax on sales) | wht_sales (withheld by customers) | wht_purchases (we withhold)
            $table->string('type', 15);
            $table->decimal('rate', 7, 4);
            $table->boolean('is_compound')->default(false); // charged on the amount plus the taxes before it
            $table->foreignId('gl_account_id')->nullable()->constrained('gl_accounts'); // NULL = the type's system account
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('tax_groups', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('tax_group_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tax_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tax_code_id')->constrained();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->unique(['tax_group_id', 'tax_code_id']);
        });

        // Default tax group by direction, party tax status and item tax category (NULL = any).
        Schema::create('tax_rules', function (Blueprint $table) {
            $table->id();
            $table->string('direction', 10); // sales | purchases
            $table->string('party_status', 15)->nullable();
            $table->string('item_category', 30)->nullable();
            $table->foreignId('tax_group_id')->nullable()->constrained(); // NULL = no tax
            $table->timestamps();
        });

        // Tax on a document line (or a whole document, or a payment/receipt for withholding).
        Schema::create('tax_lines', function (Blueprint $table) {
            $table->id();
            $table->morphs('taxable');
            $table->foreignId('tax_code_id')->constrained();
            $table->decimal('rate', 7, 4);
            $table->decimal('base', 18, 2);
            $table->decimal('amount', 18, 2);
            $table->timestamps();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('withholding_tax_code_id')->nullable()->after('amount')->constrained('tax_codes');
            $table->decimal('withholding_amount', 18, 2)->default(0)->after('withholding_tax_code_id');
        });
        Schema::table('receipt_deductions', function (Blueprint $table) {
            $table->foreignId('tax_code_id')->nullable()->after('gl_account_id')->constrained();
        });
    }

    public function down(): void
    {
        Schema::table('receipt_deductions', fn (Blueprint $t) => $t->dropConstrainedForeignId('tax_code_id'));
        Schema::table('payments', function (Blueprint $t) {
            $t->dropConstrainedForeignId('withholding_tax_code_id');
            $t->dropColumn('withholding_amount');
        });
        Schema::dropIfExists('tax_lines');
        Schema::dropIfExists('tax_rules');
        Schema::dropIfExists('tax_group_codes');
        Schema::dropIfExists('tax_groups');
        Schema::dropIfExists('tax_codes');
    }
};
