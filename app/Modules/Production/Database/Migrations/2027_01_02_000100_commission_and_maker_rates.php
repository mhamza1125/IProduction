<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contractor commission and maker rates: the PTC's copy of the stage rates, a contractor's
 * own commission per piece, and the commission stored on each piece-work entry (so a rate
 * change never alters past pay). Existing rows have no commission.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ptc_stages', function (Blueprint $table) {
            $table->decimal('contractor_commission', 18, 4)->nullable()->after('contractor_rate');
            $table->decimal('maker_rate', 18, 4)->nullable()->after('contractor_commission');
        });
        Schema::table('worker_rates', function (Blueprint $table) {
            $table->decimal('commission', 18, 4)->nullable()->after('rate');
        });
        Schema::table('wage_work', function (Blueprint $table) {
            $table->decimal('commission_rate', 18, 4)->nullable()->after('rate');
        });
    }

    public function down(): void
    {
        Schema::table('ptc_stages', fn (Blueprint $table) => $table->dropColumn(['contractor_commission', 'maker_rate']));
        Schema::table('worker_rates', fn (Blueprint $table) => $table->dropColumn('commission'));
        Schema::table('wage_work', fn (Blueprint $table) => $table->dropColumn('commission_rate'));
    }
};
