<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contractors are either contractors (a team leader paid labour plus a commission per piece)
 * or makers (an outside workshop paid its own rate, no commission). Both work on the
 * company's material and are paid through Contractor Payable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contractors', function (Blueprint $table) {
            $table->string('kind', 12)->default('contractor')->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('contractors', fn (Blueprint $table) => $table->dropColumn('kind'));
    }
};
