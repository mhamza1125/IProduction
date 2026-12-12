<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P25: the cheque register (received and issued, including post-dated), and
 * the cheque details typed on receipts and payments.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cheques', function (Blueprint $table) {
            $table->id();
            $table->string('direction', 10); // received | issued
            $table->string('cheque_no', 30);
            $table->string('bank_name', 100)->nullable(); // the drawer's bank (received)
            $table->date('cheque_date'); // the date written on the cheque: later than today = post-dated
            $table->decimal('amount', 18, 2);
            $table->string('currency_code', 3);
            $table->string('party_type')->nullable();
            $table->unsignedBigInteger('party_id')->nullable();
            $table->foreignId('receipt_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('money_account_id')->nullable()->constrained(); // received: the bank it was deposited into; issued: our bank
            $table->string('status', 20);
            $table->date('deposited_on')->nullable();
            $table->date('cleared_on')->nullable();
            $table->date('bounced_on')->nullable(); // also: returned / cancelled date
            $table->string('reason', 255)->nullable();
            $table->foreignId('clearing_journal_id')->nullable()->constrained('journals')->nullOnDelete();
            $table->foreignId('reversal_journal_id')->nullable()->constrained('journals')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['party_type', 'party_id']);
            $table->index(['status', 'cheque_date']);
            $table->unique(['direction', 'cheque_no', 'bank_name', 'party_type', 'party_id'], 'cheques_unique');
        });

        Schema::table('receipts', function (Blueprint $table) {
            $table->string('cheque_no', 30)->nullable()->after('reference');
            $table->string('cheque_bank', 100)->nullable()->after('cheque_no');
            $table->date('cheque_date')->nullable()->after('cheque_bank');
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->string('cheque_no', 30)->nullable()->after('reference');
            $table->date('cheque_date')->nullable()->after('cheque_no');
        });
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn(['cheque_no', 'cheque_date']));
        Schema::table('receipts', fn (Blueprint $table) => $table->dropColumn(['cheque_no', 'cheque_bank', 'cheque_date']));
        Schema::dropIfExists('cheques');
    }
};
