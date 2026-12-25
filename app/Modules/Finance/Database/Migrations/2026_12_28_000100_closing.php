<?php

use App\Modules\Finance\Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Closing: monthly cash book close (count, over/short, second-person sign-off, reopen) and the
 * year-end close to Retained Earnings (journals flagged is_closing, left out of the P&L).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journals', function (Blueprint $table) {
            $table->boolean('is_closing')->default(false)->after('voucher_number');
        });

        Schema::create('cash_closings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('money_account_id')->constrained('money_accounts');
            $table->date('period_end');
            $table->decimal('book_balance', 18, 2);
            $table->decimal('counted', 18, 2);
            $table->decimal('difference', 18, 2); // counted − book: + over, − short
            $table->string('notes', 500)->nullable();
            $table->string('status', 20)->default('counted'); // counted | closed | reopened
            $table->foreignId('counted_by')->nullable()->constrained('users');
            $table->timestamp('counted_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users');
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('journal_id')->nullable()->constrained('journals');
            $table->foreignId('reopened_by')->nullable()->constrained('users');
            $table->timestamp('reopened_at')->nullable();
            $table->string('reopen_reason', 500)->nullable();
            $table->timestamps();
            $table->unique(['money_account_id', 'period_end']);
        });

        Schema::create('year_closings', function (Blueprint $table) {
            $table->id();
            $table->date('year_start');
            $table->date('year_end')->unique();
            $table->string('status', 20)->default('closed'); // closed | reversed
            $table->foreignId('closed_by')->nullable()->constrained('users');
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users');
            $table->timestamp('reversed_at')->nullable();
            $table->string('reverse_reason', 500)->nullable();
            $table->timestamps();
        });

        // New system account (Cash Over and Short) on installations that have a chart.
        if (DB::table('gl_accounts')->exists()) {
            (new ChartOfAccountsSeeder)->run();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('year_closings');
        Schema::dropIfExists('cash_closings');
        Schema::table('journals', fn (Blueprint $table) => $table->dropColumn('is_closing'));
    }
};
