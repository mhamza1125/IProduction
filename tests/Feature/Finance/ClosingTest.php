<?php

use App\Modules\Core\Services\FiscalYear;
use App\Modules\Core\Services\Settings;
use App\Modules\Finance\Livewire\MonthEnd\Index as MonthEndScreen;
use App\Modules\Finance\Models\CashClosing;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Services\CashClosings;
use App\Modules\Finance\Services\JournalEntry;
use App\Modules\Finance\Services\JournalPoster;
use App\Modules\Finance\Services\Ledgers;
use App\Modules\Finance\Services\MonthEnd;
use App\Modules\Finance\Services\YearEndClose;
use App\Modules\Reports\Services\Reports;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
 * Stage 4 of docs/STANDARDIZATION.md: cash book and its close, year-end close, the trial
 * balance and statements, the month-end checklist and lock.
 */

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $this->cash = MoneyAccount::cashBook();
    $this->ledgers = app(Ledgers::class);
});

function closingBook(string $date, Closure $build): void
{
    DB::transaction(function () use ($date, $build) {
        $entry = new JournalEntry(Carbon::parse($date), base_currency(), 'Test');
        $build($entry);
        app(JournalPoster::class)->post($entry);
    });
}

function closingReport(string $key, array $filters)
{
    return app(Reports::class)->find($key)->rows($filters);
}

it('counts the cash, lets a second person close it with the difference, and closes the cash book', function () {
    closingBook('2026-10-05', fn ($e) => $e->debit($this->cash, '10000')->credit('owner_capital', '10000'));
    closingBook('2026-10-20', fn ($e) => $e->debit('rent', '1500')->credit($this->cash, '1500'));

    $closings = app(CashClosings::class);
    $count = $closings->count($this->cash, Carbon::parse('2026-10-01'), '8400', 'Two notes missing');
    expect($count->book_balance)->toBe('8500.00')->and($count->difference)->toBe('-100.00');

    // The counter cannot close their own count.
    expect(fn () => $closings->close($count))->toThrow(DocumentException::class, 'Another person');
    approver(CashClosings::class)->close($count);

    expect($this->ledgers->moneyBalance($this->cash))->toBe('8400.00')
        ->and($this->ledgers->accountBalance(GlAccount::system('cash_over_short')))->toBe('100.00')
        ->and($count->fresh()->status)->toBe('closed');
    expect(fn () => closingBook('2026-10-31', fn ($e) => $e->debit('rent', '10')->credit($this->cash, '10')))->toThrow(DocumentException::class, 'closed up to');
    closingBook('2026-11-01', fn ($e) => $e->debit('rent', '10')->credit($this->cash, '10'));

    expect(fn () => $closings->reopen($count->fresh(), ''))->toThrow(DocumentException::class, 'reason');
    $closings->reopen($count->fresh(), 'Notes found in the drawer');
    expect($this->ledgers->accountBalance(GlAccount::system('cash_over_short')))->toBe('0.00')->and($count->fresh()->status)->toBe('reopened');
    closingBook('2026-10-31', fn ($e) => $e->debit('rent', '10')->credit($this->cash, '10'));
});

it('closes the year to Retained Earnings, keeps the year\'s P&L, closes late postings and reverses', function () {
    $fy = app(FiscalYear::class);
    $inYear = Carbon::parse('2026-03-01');
    $end = $fy->end($inYear)->toDateString();
    $start = $fy->start($inYear)->toDateString();
    closingBook('2026-03-01', fn ($e) => $e->debit($this->cash, '5000')->credit('sales', '5000'));
    closingBook('2026-03-02', fn ($e) => $e->debit('cogs', '2000')->credit('inventory', '2000'));
    closingBook('2026-03-03', fn ($e) => $e->debit('rent', '1000')->credit($this->cash, '1000'));

    $closing = app(YearEndClose::class)->close($inYear);
    $retained = GlAccount::system('retained_earnings');

    expect($this->ledgers->accountBalance($retained))->toBe('-2000.00')
        ->and($this->ledgers->accountBalance(GlAccount::system('sales')))->toBe('0.00')
        ->and($this->ledgers->accountBalance(GlAccount::system('rent')))->toBe('0.00');
    $pl = closingReport('profit-and-loss', ['from' => $start, 'to' => $end, 'currency' => base_currency(), 'compare' => 'none']);
    expect($pl->firstWhere('account', 'Gross profit')['amount'])->toBe('3000.00')
        ->and($pl->firstWhere('account', 'Net profit')['amount'])->toBe('2000.00');

    // A late posting is closed by running it again; nothing left is refused.
    closingBook($end, fn ($e) => $e->debit('rent', '300')->credit($this->cash, '300'));
    app(YearEndClose::class)->close($inYear);
    expect($this->ledgers->accountBalance($retained))->toBe('-1700.00')
        ->and(fn () => app(YearEndClose::class)->close($inYear))->toThrow(DocumentException::class, 'Nothing is left');

    app(YearEndClose::class)->reverse($closing->fresh(), 'Audit adjustments to come');
    expect($this->ledgers->accountBalance($retained))->toBe('0.00')
        ->and($this->ledgers->accountBalance(GlAccount::system('sales')))->toBe('-5000.00')
        ->and($closing->fresh()->status)->toBe('reversed');

    // The balance sheet balances whatever the state.
    $bs = closingReport('balance-sheet', ['to' => $end, 'currency' => base_currency(), 'compare' => 'none']);
    $line = fn (string $a) => $bs->firstWhere('account', $a)['amount'];
    expect(Decimal::compare($line('Total assets'), $line('Total liabilities and equity')))->toBe(0);
});

it('shows the trial balance with opening, period and closing columns by level', function () {
    closingBook('2026-06-15', fn ($e) => $e->debit($this->cash, '9000')->credit('owner_capital', '9000'));
    closingBook('2026-07-10', fn ($e) => $e->debit('rent', '1000')->credit($this->cash, '1000'));

    $rows = closingReport('trial-balance', ['from' => '2026-07-01', 'to' => '2026-07-31', 'currency' => base_currency(), 'zero' => 'hide']);
    $rent = $rows->firstWhere('code', GlAccount::system('rent')->code);
    $total = $rows->firstWhere('account', 'Total');

    expect($rent['opening_dr'])->toBeNull()->and($rent['period_dr'])->toBe('1000.00')->and($rent['closing_dr'])->toBe('1000.00')
        ->and($rent['url'])->toContain('ledgers')
        ->and($total['opening_dr'])->toBe($total['opening_cr'])->and($total['opening_dr'])->toBe('9000.00')
        ->and($total['period_dr'])->toBe($total['period_cr'])->and($total['closing_dr'])->toBe($total['closing_cr']);

    $top = closingReport('trial-balance', ['from' => '2026-07-01', 'to' => '2026-07-31', 'currency' => base_currency(), 'level' => '1']);
    expect($top->pluck('account')->filter(fn ($a) => $a !== 'Total')->every(fn ($a) => str_ends_with($a, '(group)')))->toBeTrue()
        ->and($top->firstWhere('account', 'Total')['closing_dr'])->toBe($top->firstWhere('account', 'Total')['closing_cr']);
});

it('shows the cash book with opening, receipts, payments and closing, agreeing with the ledger', function () {
    closingBook('2026-10-31', fn ($e) => $e->debit($this->cash, '700')->credit('owner_capital', '700'));
    closingBook('2026-11-03', fn ($e) => $e->debit($this->cash, '500')->credit('sales', '500'));
    closingBook('2026-11-04', fn ($e) => $e->debit('rent', '200')->credit($this->cash, '200'));

    $rows = closingReport('cash-book', ['account' => (string) $this->cash->id, 'from' => '2026-11-01', 'to' => '2026-11-30', 'view' => 'detail']);
    expect($rows->first()['balance'])->toBe('700.00')
        ->and($rows->last()['receipts'])->toBe('500.00')->and($rows->last()['payments'])->toBe('200.00')
        ->and($rows->last()['balance'])->toBe($this->ledgers->moneyBalance($this->cash, Carbon::parse('2026-11-30')))
        ->and($rows->firstWhere('narration', 'Test')['voucher'])->toStartWith('CRV-');

    $monthly = closingReport('cash-book', ['account' => (string) $this->cash->id, 'from' => '2026-10-01', 'to' => '2026-11-30', 'view' => 'month']);
    expect($monthly->pluck('date')->all())->toContain('2026-10', '2026-11');
});

it('runs the month-end checklist and locks the period', function () {
    closingBook('2026-10-05', fn ($e) => $e->debit($this->cash, '100')->credit('owner_capital', '100'));
    $items = collect(app(MonthEnd::class)->checklist(Carbon::parse('2026-10-01')));

    expect($items->firstWhere('key', 'cash:'.$this->cash->id)['ok'])->toBeFalse()
        ->and($items->firstWhere('key', 'trial_balance')['ok'])->toBeTrue();

    Livewire::test(MonthEndScreen::class, ['month' => '2026-10'])->assertSee('Cash count')
        ->set('counted.'.$this->cash->id, '100')->call('countCash', $this->cash->id)
        ->set('reason', 'October closed')->call('lockPeriod');

    expect(CashClosing::query()->sole()->status)->toBe('counted')
        ->and(app(Settings::class)->get('period_lock.date'))->toBe('2026-10-31')
        ->and(fn () => app(MonthEnd::class)->lock(Carbon::parse('2026-09-01'), 'Back'))->toThrow(DocumentException::class, 'already locked');
});

it('shows the P&L and balance sheet by group as well as by account', function () {
    $office = GlAccount::query()->create(['code' => '6800', 'name' => 'Office', 'type' => 'expense', 'is_group' => true, 'parent_id' => GlAccount::system('expenses')->id]);
    $tea = GlAccount::query()->create(['code' => '6810', 'name' => 'Tea', 'type' => 'expense', 'parent_id' => $office->id]);
    closingBook('2026-11-02', fn ($e) => $e->debit($this->cash, '5000')->credit('owner_capital', '5000'));
    closingBook('2026-11-03', fn ($e) => $e->debit($tea->fresh(), '300')->credit($this->cash, '300'));
    closingBook('2026-11-04', fn ($e) => $e->debit('rent', '700')->credit($this->cash, '700'));

    $byGroup = closingReport('profit-and-loss', ['from' => '2026-11-01', 'to' => '2026-11-30', 'currency' => base_currency(), 'compare' => 'none', 'detail' => 'groups']);
    expect($byGroup->firstWhere('account', 'Office')['amount'])->toBe('300.00')
        ->and($byGroup->firstWhere('account', 'Rent')['amount'])->toBe('700.00')
        ->and($byGroup->firstWhere('account', 'Tea'))->toBeNull()
        ->and($byGroup->firstWhere('account', 'Net profit')['amount'])->toBe('-1000.00');

    $bs = closingReport('balance-sheet', ['to' => '2026-11-30', 'currency' => base_currency(), 'compare' => 'none', 'detail' => 'groups']);
    expect($bs->firstWhere('account', 'Cash')['amount'])->toBe('4000.00')
        ->and($bs->firstWhere('account', 'Total assets')['amount'])->toBe($bs->firstWhere('account', 'Total liabilities and equity')['amount']);
});
