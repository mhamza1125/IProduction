<?php

use App\Modules\Finance\Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Goods Received Not Invoiced: a goods receipt credits the GRNI clearing account; the vendor
 * bill moves the value to Accounts Payable. grni_open is what a receipt line still has in GRNI
 * (NULL: posted before this change, when the receipt credited Accounts Payable directly).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goods_receipt_lines', function (Blueprint $table) {
            $table->decimal('grni_open', 18, 2)->nullable()->after('value');
        });

        if (DB::table('gl_accounts')->exists()) {
            (new ChartOfAccountsSeeder)->run();
        }
    }

    public function down(): void
    {
        Schema::table('goods_receipt_lines', fn (Blueprint $table) => $table->dropColumn('grni_open'));
    }
};
