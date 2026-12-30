<?php

use App\Modules\Finance\Models\GlAccount;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Control accounts (receivables, payables, advances, wages payable): every line on them
 * names the customer, vendor, employee or contractor, so party ledgers add up to the account.
 * The Contract Labour account added with it is created by the next migration (chart levels).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gl_accounts', function (Blueprint $table) {
            $table->boolean('is_control')->default(false)->after('system_key');
        });

        DB::table('gl_accounts')->whereIn('system_key', GlAccount::CONTROL_KEYS)->update(['is_control' => true]);
    }

    public function down(): void
    {
        Schema::table('gl_accounts', fn (Blueprint $table) => $table->dropColumn('is_control'));
    }
};
