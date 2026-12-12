<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Default analytic dimension values for documents of this party (P11).
        foreach (['customers', 'vendors', 'employees'] as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->foreignId('dimension1_id')->nullable()->constrained('dimension_values');
                $table->foreignId('dimension2_id')->nullable()->constrained('dimension_values');
            });
        }
    }

    public function down(): void
    {
        foreach (['customers', 'vendors', 'employees'] as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->dropConstrainedForeignId('dimension1_id');
                $table->dropConstrainedForeignId('dimension2_id');
            });
        }
    }
};
