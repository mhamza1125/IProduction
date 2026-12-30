<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vendor bills take expense and service lines with no goods receipt (an expense account and a
 * description), so a bill for rent, repairs or freight is an ordinary vendor bill. They replace
 * the separate payable "expense bill"; those already saved stay as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendor_bill_lines', function (Blueprint $table) {
            $table->foreignId('goods_receipt_line_id')->nullable()->change();
            $table->foreignId('item_variant_id')->nullable()->change();
            $table->foreignId('gl_account_id')->nullable()->after('item_variant_id')->constrained('gl_accounts');
            $table->string('description', 255)->nullable()->after('gl_account_id');
        });
    }

    public function down(): void
    {
        Schema::table('vendor_bill_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('gl_account_id');
            $table->dropColumn('description');
        });
    }
};
