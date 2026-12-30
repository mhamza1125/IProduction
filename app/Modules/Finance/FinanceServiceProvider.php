<?php

namespace App\Modules\Finance;

use App\Modules\Core\Models\Lookup;
use App\Modules\Core\Services\NotificationPreferences;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\Journal;
use App\Modules\Finance\Models\JournalLine;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Printing\PaymentVoucherTemplate;
use App\Modules\Finance\Services\JournalEntry;
use App\Modules\Finance\Services\JournalPoster;
use App\Modules\Finance\Services\Ledgers;
use App\Modules\Finance\Services\MoneyAccounts;
use App\Modules\Finance\Services\MoneyMovements;
use App\Modules\Finance\Services\Payables;
use App\Modules\Finance\Services\Receipts;
use App\Modules\Finance\Services\Receivables;
use App\Modules\Inventory\Actions\PostStockAdjustment;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\People\Models\Contractor;
use App\Modules\People\Models\Customer;
use App\Modules\People\Models\Employee;
use App\Modules\People\Models\Vendor;
use App\Support\Decimal;
use App\Support\Documents\ApprovalLimits;
use App\Support\Documents\DocumentWorkflow;
use App\Support\Imports\MasterImports;
use App\Support\Modules\DocumentType;
use App\Support\Modules\ModuleServiceProvider;
use App\Support\Modules\NavItem;
use App\Support\Modules\PermissionSet;
use App\Support\Printing\Templates\PrintTemplates;
use App\Support\Regional\Regional;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Finance: chart of accounts, cash and bank accounts, journals and ledgers.
 * Other modules post accounting through JournalPoster; nobody edits a balance.
 */
class FinanceServiceProvider extends ModuleServiceProvider
{
    public function name(): string
    {
        return 'Finance';
    }

    public function register(): void
    {
        parent::register();

        $this->app->singleton(JournalPoster::class);
        $this->app->singleton(Ledgers::class);
        $this->app->singleton(MoneyAccounts::class);
        $this->app->singleton(Services\BudgetControl::class);
        $this->app->singleton(Payables::class);
        $this->app->singleton(Receivables::class);
        $this->app->singleton(Receipts::class);
        $this->app->singleton(MoneyMovements::class);
    }

    public function boot(): void
    {
        parent::boot();
        // Records shown on customer / vendor / employee / contractor profiles.
        Profile\Sections::register();
        // Print templates (Y2).
        PrintTemplates::register(PaymentVoucherTemplate::class);

        // Approval limits (X3) compare amounts in base currency at the document date's rate.
        ApprovalLimits::convertUsing(function (string $amount, string $currency, CarbonInterface $date): ?string {
            $rate = app(Services\ExchangeRates::class)->rateOn($currency, $date);

            return $rate === null ? null : Decimal::mul($amount, $rate);
        });

        // Stage 3: posted vouchers are corrected by a reversal (Support\Documents\Reversals).
        Services\VoucherReversals::register();

        MasterImports::register(Imports\BudgetLinesImport::class);
        // Budgets (X6): expenses and expense payments are checked against the active budget.
        Services\BudgetControl::source(Expense::class, fn ($e) => [$e->getAttribute('expense_account_id'), (string) $e->getAttribute('amount')]);
        Services\BudgetControl::source(Models\Payment::class, fn ($p) => [$p->getAttribute('expense_account_id'), (string) $p->getAttribute('amount')]);
        DocumentWorkflow::beforeApprove('finance.budget', fn ($doc) => app(Services\BudgetControl::class)->onApprove($doc));
        DocumentWorkflow::beforePost('finance.budget', fn ($doc) => app(Services\BudgetControl::class)->onPost($doc));

        // Cheques coming due (P25): in the app, or by email if the user chose so.
        NotificationPreferences::register('cheques_due', 'Cheques coming due (received to deposit, issued to be presented)', Notifications\ChequesDue::class);
        if ($this->app->runningInConsole()) {
            $this->commands([Console\RemindCheques::class]);
        }

        // Once anything is posted, the base currency of the books can no longer change.
        Regional::lockBaseCurrencyWhen('finance.journals', fn () => Journal::query()->exists());

        if ($this->app->runningInConsole()) {
            $this->commands([Console\RunDepreciation::class, Console\RevalueCurrencies::class]);
        }

        // Anything with journal lines can only be deactivated.
        foreach ([Customer::class, Vendor::class, Employee::class, Contractor::class] as $class) {
            $class::whenUsed('finance.journals', fn ($p) => JournalLine::query()->where('ledgerable_type', $p->getMorphClass())->where('ledgerable_id', $p->getKey())->exists());
        }
        GlAccount::whenUsed('finance.glaccount', fn (GlAccount $a) => JournalLine::query()->where('gl_account_id', $a->id)->exists() || MoneyAccount::query()->where('gl_account_id', $a->id)->exists());
        MoneyAccount::whenUsed('finance.moneyaccount', fn (MoneyAccount $a) => JournalLine::query()->where('money_account_id', $a->id)->exists());
        // Drafts and setup reference accounts too: a head used by any of them cannot be deleted (it would break their pages).
        GlAccount::whenUsed('finance.glaccount.refs', fn (GlAccount $a) => GlAccount::withTrashed()->where('parent_id', $a->id)->exists()
            || DB::table('expenses')->where('expense_account_id', $a->id)->exists()
            || DB::table('payments')->where('expense_account_id', $a->id)->exists()
            || DB::table('receipt_deductions')->where('gl_account_id', $a->id)->exists()
            || DB::table('journal_voucher_lines')->where('gl_account_id', $a->id)->exists()
            || DB::table('currency_conversions')->where('deduction_account_id', $a->id)->exists()
            || DB::table('tax_codes')->where('gl_account_id', $a->id)->exists()
            || DB::table('budget_lines')->where('gl_account_id', $a->id)->exists());
        Customer::whenUsed('finance.receipts', fn (Customer $c) => DB::table('receipts')->where('customer_id', $c->id)->exists());
        Lookup::whenUsed('finance.lookup', fn (Lookup $l) => DB::table('payments')->where('payment_method_id', $l->id)->exists());

        // Posting map: Stock Adjustment — Dr or Cr Inventory, against Stock Adjustment Loss or gain.
        // Expenses recorded as payable to a vendor are settled by payments.
        Payables::register('finance.expenses', fn ($payee) => $payee instanceof Vendor
            ? Expense::query()->where('vendor_id', $payee->id)->whereNull('money_account_id')->whereNotNull('posted_at')->whereColumn('paid_amount', '<', 'amount')->orderBy('expense_date')->get()
            : collect());

        PostStockAdjustment::afterStock('finance.journal', function (StockAdjustment $adjustment, array $values) {
            $net = Decimal::sum(array_column($values, 'value'));

            if (Decimal::isZero($net)) {
                return;
            }

            $entry = new JournalEntry($adjustment->adjustment_date, base_currency(), "{$adjustment->number} stock adjustment", $adjustment);
            $amount = Decimal::round(ltrim($net, '-'));

            Decimal::isNegative($net)
                ? $entry->debit('stock_adjustment', $amount)->credit('inventory', $amount)
                : $entry->debit('inventory', $amount)->credit('stock_adjustment', $amount);

            app(JournalPoster::class)->post($entry);
        });
    }

    public function permissions(): array
    {
        return [
            new PermissionSet('chart_of_accounts', 'Chart of accounts', PermissionSet::MASTER, 'Finance'),
            // override: choose a tax other than the default from the tax rules on a document line.
            // post: run the month-end revaluation; override: choose a rate other than the table's on a document.
            new PermissionSet('exchange_rates', 'Exchange rates', ['view', 'create', 'edit', 'delete', 'post', 'override'], 'Finance'),
            // post: finalize; override: unreconcile a finalized reconciliation (with a reason).
            new PermissionSet('bank_reconciliations', 'Bank reconciliation', ['view', 'create', 'edit', 'post', 'override'], 'Finance'),
            new PermissionSet('dimensions', 'Dimensions (cost centers)', ['view', 'create', 'edit', 'delete'], 'Finance'),
            new PermissionSet('budgets', 'Budgets (override = let an over-budget document through)', ['view', 'create', 'edit', 'delete', 'export', 'override'], 'Finance'),
            new PermissionSet('tax_codes', 'Tax codes, groups and rules', ['view', 'create', 'edit', 'delete', 'override'], 'Finance'),
            new PermissionSet('accounts', 'Cash and bank accounts', [...PermissionSet::MASTER, 'print'], 'Finance'),
            new PermissionSet('ledgers', 'Ledgers', ['view', 'print', 'export'], 'Finance'),
            new PermissionSet('journals', 'Journals and vouchers', ['view', 'print', 'export'], 'Finance'),
            // Month-end: view the checklist; post = count cash and close the year; approve = close a cash count
            // (a second person); override = reopen a cash count or reverse a year-end close.
            new PermissionSet('month_end', 'Month-end and year-end close', ['view', 'post', 'approve', 'override'], 'Finance'),
            new PermissionSet('payments', 'Payments', [...PermissionSet::DOCUMENT, 'reverse'], 'Finance'),
            // Cheque register (P25): deposit, clear, bounce, return, cancel.
            new PermissionSet('cheques', 'Cheques', ['view', 'edit', 'export'], 'Finance'),
            new PermissionSet('receipts', 'Customer receipts', [...PermissionSet::DOCUMENT, 'reverse'], 'Finance'),
            new PermissionSet('currency_conversions', 'Currency conversions', [...PermissionSet::DOCUMENT, 'reverse'], 'Finance'),
            new PermissionSet('transfers', 'Contra vouchers (transfers)', [...PermissionSet::DOCUMENT, 'reverse'], 'Finance'),
            new PermissionSet('expenses', 'Expense bills', [...PermissionSet::DOCUMENT, 'reverse'], 'Finance'),
            new PermissionSet('journal_vouchers', 'Journal and other vouchers', [...PermissionSet::DOCUMENT, 'reverse'], 'Finance'),
            new PermissionSet('assets', 'Asset register', [...PermissionSet::MASTER, 'post'], 'Finance'),
        ];
    }

    public function documentTypes(): array
    {
        return [
            new DocumentType('journal', 'Journal (automatic)', 'JNL', approvable: false, table: 'journals'),
            new DocumentType('payment', 'Payment', 'PAY', table: 'payments'),
            new DocumentType('receipt', 'Customer Receipt', 'RCV', table: 'receipts'),
            new DocumentType('currency_conversion', 'Currency Conversion', 'CNV', table: 'currency_conversions'),
            new DocumentType('transfer', 'Contra (transfer)', 'TRF', table: 'transfers'),
            new DocumentType('expense', 'Expense bill', 'EXP', table: 'expenses'),
            new DocumentType('journal_voucher', 'Journal Voucher', 'JV', table: 'journal_vouchers'),
            // Voucher numbers of journals that move cash or bank money (Stage 3: vouchers).
            new DocumentType('voucher_cpv', 'Cash Payment Voucher', 'CPV', approvable: false, table: 'journals', column: 'voucher_number'),
            new DocumentType('voucher_bpv', 'Bank Payment Voucher', 'BPV', approvable: false, table: 'journals', column: 'voucher_number'),
            new DocumentType('voucher_crv', 'Cash Receipt Voucher', 'CRV', approvable: false, table: 'journals', column: 'voucher_number'),
            new DocumentType('voucher_brv', 'Bank Receipt Voucher', 'BRV', approvable: false, table: 'journals', column: 'voucher_number'),
            new DocumentType('voucher_cv', 'Contra Voucher', 'CV', approvable: false, table: 'journals', column: 'voucher_number'),
            new DocumentType('asset', 'Asset code', 'AST', approvable: false, yearFormat: 'none', table: 'assets', column: 'code'),
        ];
    }

    public function navigation(): array
    {
        return [
            // Stage 3: one Vouchers area (payments, receipts, contra, conversions, journal vouchers, expense bills)
            // and one Setup page (taxes, exchange rates, dimensions) instead of seventeen links.
            new NavItem('Vouchers', 'finance.journals.index', 'document', 'journals.view', 'Finance', 500,
                'finance.journals.*,finance.payments.*,finance.receipts.*,finance.transfers.*,finance.conversions.*,finance.vouchers.*,finance.expenses.*'),
            new NavItem('Cash and Bank Accounts', 'finance.accounts.index', 'banknotes', 'accounts.view', 'Finance', 505, 'finance.accounts.*'),
            new NavItem('Cheques', 'finance.cheques.index', 'clipboard', 'cheques.view', 'Finance', 512),
            new NavItem('Bank Reconciliation', 'finance.bank-reconciliation', 'scale', 'bank_reconciliations.view', 'Finance', 520),
            new NavItem('Ledgers', 'finance.ledgers', 'document', 'ledgers.view', 'Finance', 530),
            new NavItem('Chart of Accounts', 'finance.chart-of-accounts', 'list', 'chart_of_accounts.view', 'Finance', 540),
            new NavItem('Assets', 'finance.assets.index', 'building', 'assets.view', 'Finance', 550, 'finance.assets.*'),
            new NavItem('Budgets', 'finance.budgets.index', 'chart', 'budgets.view', 'Finance', 560, 'finance.budgets.*'),
            new NavItem('Month-end Close', 'finance.month-end', 'calendar', 'month_end.view', 'Finance', 570),
            new NavItem('Finance Setup', 'finance.setup', 'scale', 'tax_codes.view', 'Finance', 590, 'finance.taxes,finance.exchange-rates,finance.dimensions'),
        ];
    }
}
