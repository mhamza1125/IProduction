<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendor_bills', function (Blueprint $t) {
            // Input tax group: when set, the bill's tax is calculated from the goods amount.
            $t->foreignId('tax_group_id')->nullable()->after('goods_amount')->constrained();
        });
    }

    public function down(): void
    {
        Schema::table('vendor_bills', fn (Blueprint $t) => $t->dropConstrainedForeignId('tax_group_id'));
    }
};
