<?php

use App\Modules\Core\Services\Settings;
use App\Modules\Finance\Models\BankStatement;
use App\Modules\Finance\Models\BankStatementLine;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Services\BankReconciliations;
use App\Modules\Finance\Services\JournalEntry;
use App\Modules\Finance\Services\JournalPoster;
use App\Modules\Finance\Services\Ledgers;
use App\Modules\Finance\Services\MoneyAccounts;
use App\Modules\People\Models\Customer;
use App\Modules\People\Models\Employee;
use App\Modules\People\Models\Vendor;
use App\Modules\Production\Services\WageWorks;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Tests\Fixtures\TestDocument;

/*
 * Stage 1 of docs/STANDARDIZATION.md: controls every posting route must obey,
 * enforced once in JournalPoster.
 */

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $this->cash = MoneyAccount::query()->where('system_key', 'cash_book')->sole();
    $this->vendor = Vendor::factory()->create();
});

function controlsJournal(string $date, Closure $build, ?TestDocument $source = null): void
{
    DB::transaction(function () use ($date, $build, $source) {
        $entry = new JournalEntry(Carbon::parse($date), base_currency(), 'Test', $source);
        $build($entry);
        app(JournalPoster::class)->post($entry);
    });
}

it('refuses any journal dated in a locked period, whichever route posts it', function () {
    app(Settings::class)->set('period_lock.date', '2026-10-31');
    $this->actingAs(userWith(['journals.view']));

    expect(fn () => controlsJournal('2026-10-20', fn ($e) => $e->debit('rent', '100')->credit('accounts_payable', '100', $this->vendor)))
        ->toThrow(DocumentException::class, 'locked');

    controlsJournal('2026-11-01', fn ($e) => $e->debit('rent', '100')->credit('accounts_payable', '100', $this->vendor));
    expect(DB::table('journals')->count())->toBe(1);
});

it('refuses a bank statement entry in a locked period (it posted around the lock before)', function () {
    $bank = app(MoneyAccounts::class)->create(['name' => 'HBL', 'type' => MoneyAccount::BANK, 'currency_code' => base_currency()]);
    $statement = BankStatement::query()->create(['money_account_id' => $bank->id, 'file_name' => 'stmt.csv', 'file_hash' => str_repeat('b', 64)]);
    $line = BankStatementLine::query()->create(['bank_statement_id' => $statement->id, 'money_account_id' => $bank->id, 'line_date' => '2026-10-15', 'description' => 'Charges', 'amount' => '-250']);
    app(Settings::class)->set('period_lock.date', '2026-10-31');
    $this->actingAs(userWith(['journals.view']));

    expect(fn () => app(BankReconciliations::class)->createEntry($line, GlAccount::system('bank_charges')))->toThrow(DocumentException::class, 'locked');
});

it('lets an approved override post the document and its journals, logging the override once', function () {
    app(Settings::class)->set('period_lock.date', '2026-10-31');
    $doc = DB::transaction(fn () => TestDocument::create(['number' => 'TD-1', 'document_date' => '2026-10-15', 'title' => 'Late bill', 'created_by' => auth()->id()]));
    approver(DocumentWorkflow::class)->approve($doc);

    app(DocumentWorkflow::class)->post($doc, function ($d) {
        app(JournalPoster::class)->post((new JournalEntry(Carbon::parse('2026-10-15'), base_currency(), 'Late bill', $d))
            ->debit('rent', '100')->credit('accounts_payable', '100', $this->vendor));
    }, 'Owner approved the late bill');

    expect($doc->fresh()->isPosted())->toBeTrue()
        ->and(DB::table('journals')->count())->toBe(1)
        ->and(Activity::query()->where('log_name', 'period_lock')->where('event', 'override')->count())->toBe(1);
});

it('never lets a payment take cash below zero, backdated payments included', function () {
    controlsJournal('2026-11-10', fn ($e) => $e->debit($this->cash, '1000')->credit('owner_capital', '1000'));
    controlsJournal('2026-11-15', fn ($e) => $e->debit('rent', '800')->credit($this->cash, '800'));

    // Today's balance (200) would cover it, but on 15 November cash would be −300.
    expect(fn () => controlsJournal('2026-11-12', fn ($e) => $e->debit('rent', '500')->credit($this->cash, '500')))
        ->toThrow(DocumentException::class, 'cannot pay 500.00');
    expect(fn () => app(MoneyAccounts::class)->assertCanPay($this->cash, '500', Carbon::parse('2026-11-12')))
        ->toThrow(DocumentException::class, 'cannot pay');
    expect(fn () => controlsJournal('2026-11-09', fn ($e) => $e->debit('rent', '1')->credit($this->cash, '1')))
        ->toThrow(DocumentException::class, 'cannot pay');

    controlsJournal('2026-11-12', fn ($e) => $e->debit('rent', '200')->credit($this->cash, '200'));
    expect(app(Ledgers::class)->moneyBalance($this->cash))->toBe('0.00');
});

it('lets money received and paid on the same day net off', function () {
    controlsJournal('2026-11-10', fn ($e) => $e->debit($this->cash, '100')->credit('owner_capital', '100'));
    controlsJournal('2026-11-10', fn ($e) => $e->debit('rent', '100')->credit($this->cash, '100'));

    expect(app(Ledgers::class)->moneyBalance($this->cash))->toBe('0.00');
});

it('allows an overdraft only where the account allows it', function () {
    $this->cash->forceFill(['allow_overdraft' => true])->save();
    controlsJournal('2026-11-10', fn ($e) => $e->debit('rent', '100')->credit($this->cash->fresh(), '100'));

    expect(app(Ledgers::class)->moneyBalance($this->cash))->toBe('-100.00');
});

it('refuses a control account line without its party', function () {
    expect(fn () => controlsJournal('2026-11-10', fn ($e) => $e->debit('rent', '100')->credit('accounts_payable', '100')))
        ->toThrow(DocumentException::class, 'control account');
    expect(fn () => controlsJournal('2026-11-10', fn ($e) => $e->debit('accounts_receivable', '100')->credit('sales', '100')))
        ->toThrow(DocumentException::class, 'control account');

    controlsJournal('2026-11-10', fn ($e) => $e->debit('accounts_receivable', '100', Customer::factory()->create())->credit('sales', '100'));
    expect(GlAccount::system('accounts_receivable')->is_control)->toBeTrue()
        ->and(GlAccount::system('sales')->is_control)->toBeFalse();
});

it('refuses a cash or bank ledger posted without its cash or bank account, and group accounts', function () {
    controlsJournal('2026-11-10', fn ($e) => $e->debit($this->cash, '100')->credit('owner_capital', '100'));
    $cashLedger = $this->cash->glAccount;

    expect(fn () => controlsJournal('2026-11-11', fn ($e) => $e->debit($cashLedger, '50')->credit('owner_capital', '50')))
        ->toThrow(DocumentException::class, 'choose '.$this->cash->name);
    expect(fn () => controlsJournal('2026-11-11', fn ($e) => $e->debit('cash', '50')->credit('owner_capital', '50')))
        ->toThrow(DocumentException::class, 'group account');
});

it('books piece work outside production as a wage expense, not as stock', function () {
    $worker = Employee::factory()->create(['employee_type' => Employee::TYPE_WAGE, 'monthly_salary' => null]);
    $wages = app(WageWorks::class);
    approver(WageWorks::class)->approve($wages->recordManual($worker, Carbon::parse('2026-11-05'), 'Loading trucks', '10', '50'));

    $ledgers = app(Ledgers::class);
    expect($ledgers->accountBalance(GlAccount::system('inventory')))->toBe('0.00')
        ->and($ledgers->accountBalance(GlAccount::system('salaries')))->toBe('500.00')
        ->and($ledgers->partyBalance($worker))->toBe('-500.00');
});
