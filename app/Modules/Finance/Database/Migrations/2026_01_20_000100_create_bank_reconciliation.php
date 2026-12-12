<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // How a bank's statement file is laid out (one per money account).
        Schema::create('bank_column_maps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('money_account_id')->unique()->constrained('money_accounts');
            $table->json('columns'); // field => heading: date, description, reference, debit, credit, amount, balance
            $table->string('date_format', 20)->default('d/m/Y');
            $table->timestamps();
        });

        Schema::create('bank_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('money_account_id')->constrained('money_accounts');
            $table->date('reconciliation_date');
            $table->decimal('statement_balance', 18, 2);
            $table->decimal('book_balance', 18, 2)->default(0);
            $table->decimal('uncleared_deposits', 18, 2)->default(0);
            $table->decimal('uncleared_payments', 18, 2)->default(0);
            $table->decimal('unrecorded', 18, 2)->default(0); // statement lines not in the books
            $table->decimal('difference', 18, 2)->default(0);
            $table->string('status', 15)->default('draft'); // draft | finalized
            $table->timestamp('finalized_at')->nullable();
            $table->foreignId('finalized_by')->nullable()->constrained('users');
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
        });

        Schema::create('bank_statements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('money_account_id')->constrained('money_accounts');
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->decimal('opening_balance', 18, 2)->nullable();
            $table->decimal('closing_balance', 18, 2)->nullable();
            $table->string('file_name', 255);
            $table->string('file_hash', 64);
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->unique(['money_account_id', 'file_hash']);
        });

        Schema::create('bank_statement_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_statement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('money_account_id')->constrained('money_accounts');
            $table->date('line_date')->index();
            $table->string('description', 500)->nullable();
            $table->string('reference', 100)->nullable();
            $table->decimal('amount', 18, 2); // + money in, − money out
            $table->decimal('balance', 18, 2)->nullable();
            $table->foreignId('bank_reconciliation_id')->nullable()->constrained('bank_reconciliations');
            $table->timestamps();
        });

        // Statement lines ↔ journal lines (one-to-many and many-to-one matches share a group).
        Schema::create('bank_matches', function (Blueprint $table) {
            $table->id();
            $table->uuid('group');
            $table->foreignId('bank_statement_line_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('journal_line_id')->nullable()->constrained('journal_lines');
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->index('group');
        });

        Schema::table('journal_lines', function (Blueprint $table) {
            $table->foreignId('bank_reconciliation_id')->nullable()->after('money_account_id')->constrained('bank_reconciliations');
        });
    }

    public function down(): void
    {
        Schema::table('journal_lines', fn (Blueprint $t) => $t->dropConstrainedForeignId('bank_reconciliation_id'));
        Schema::dropIfExists('bank_matches');
        Schema::dropIfExists('bank_statement_lines');
        Schema::dropIfExists('bank_statements');
        Schema::dropIfExists('bank_reconciliations');
        Schema::dropIfExists('bank_column_maps');
    }
};
