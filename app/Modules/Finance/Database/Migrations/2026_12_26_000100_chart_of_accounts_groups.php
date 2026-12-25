<?php

use App\Modules\Finance\Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Chart of accounts levels: group accounts organise the chart and add up the accounts
 * under them; only accounts that are not groups take postings. Existing parents become
 * groups, top-level groups per type are added, and every other account goes under one.
 * Running the seeder also adds system accounts new in this version (Contract Labour).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gl_accounts', function (Blueprint $table) {
            $table->boolean('is_group')->default(false)->after('parent_id');
        });

        $parents = DB::table('gl_accounts')->whereNotNull('parent_id')->distinct()->pluck('parent_id');
        DB::table('gl_accounts')->whereIn('id', $parents)->update(['is_group' => true]);

        if (DB::table('gl_accounts')->exists()) {
            (new ChartOfAccountsSeeder)->run();
        }
    }

    public function down(): void
    {
        Schema::table('gl_accounts', fn (Blueprint $table) => $table->dropColumn('is_group'));
    }
};
