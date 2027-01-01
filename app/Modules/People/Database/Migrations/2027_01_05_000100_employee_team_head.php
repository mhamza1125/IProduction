<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Team head: a wage employee who works under a contractor. Their piece work is still
 * recorded employee by employee, but it is owed to the contractor (labour plus the
 * stage commission) and stays out of payroll.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->foreignId('team_contractor_id')->nullable()->after('employee_type')->constrained('contractors');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropConstrainedForeignId('team_contractor_id');
        });
    }
};
