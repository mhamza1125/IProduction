<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Voucher types and numbers on journals: every journal that moves cash or bank money is a
 * cash or bank payment (CPV, BPV), receipt (CRV, BRV) or contra voucher (CV) with a number
 * from that type's series; journals from journal vouchers are JVs under the voucher's number.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journals', function (Blueprint $table) {
            $table->string('voucher_type', 4)->nullable()->after('number');
            $table->string('voucher_number', 40)->nullable()->after('voucher_type');
            $table->index(['voucher_type', 'journal_date']);
            $table->index('voucher_number');
        });
    }

    public function down(): void
    {
        Schema::table('journals', function (Blueprint $table) {
            $table->dropIndex(['voucher_type', 'journal_date']);
            $table->dropIndex(['voucher_number']);
            $table->dropColumn(['voucher_type', 'voucher_number']);
        });
    }
};
