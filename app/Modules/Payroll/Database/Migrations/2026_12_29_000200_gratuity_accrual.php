<?php

use App\Modules\Finance\Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Monthly gratuity accrual (IAS 19, when switched on): each posted payroll line records the
 * gratuity earned that month (Dr Gratuity, Cr Gratuity Provision); the final settlement uses it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_lines', function (Blueprint $table) {
            $table->decimal('gratuity_accrual', 18, 2)->default(0);
        });

        if (DB::table('gl_accounts')->exists()) {
            (new ChartOfAccountsSeeder)->run();
        }
    }

    public function down(): void
    {
        Schema::table('payroll_lines', fn (Blueprint $table) => $table->dropColumn('gratuity_accrual'));
    }
};
