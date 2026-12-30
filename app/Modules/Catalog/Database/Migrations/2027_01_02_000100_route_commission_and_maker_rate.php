<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A stage's standard contractor commission per piece and its maker rate (copied onto PTCs). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('route_stages', function (Blueprint $table) {
            $table->decimal('contractor_commission', 18, 4)->nullable()->after('contractor_rate');
            $table->decimal('maker_rate', 18, 4)->nullable()->after('contractor_commission');
        });
    }

    public function down(): void
    {
        Schema::table('route_stages', fn (Blueprint $table) => $table->dropColumn(['contractor_commission', 'maker_rate']));
    }
};
