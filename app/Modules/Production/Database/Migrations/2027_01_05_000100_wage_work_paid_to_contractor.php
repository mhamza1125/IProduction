<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Piece work of a team member is paid to their team head (a contractor): stored on the
 * entry when it is recorded, so moving the employee to another team later never changes
 * who was owed for past work.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wage_work', function (Blueprint $table) {
            $table->foreignId('paid_to_contractor_id')->nullable()->after('contractor_id')->constrained('contractors');
        });
    }

    public function down(): void
    {
        Schema::table('wage_work', function (Blueprint $table) {
            $table->dropConstrainedForeignId('paid_to_contractor_id');
        });
    }
};
