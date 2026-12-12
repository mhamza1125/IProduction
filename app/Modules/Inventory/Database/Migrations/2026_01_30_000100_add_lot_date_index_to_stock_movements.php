<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P19: the last movement of each lot (idle stock, lot history) is read from
 * the index alone. It replaces the single-column lot index (same left prefix).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->index(['lot_id', 'movement_date']);
        });
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropIndex(['lot_id']);
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->index('lot_id');
        });
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropIndex(['lot_id', 'movement_date']);
        });
    }
};
