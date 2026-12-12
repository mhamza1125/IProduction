<?php

use App\Modules\Finance\Livewire\BankReconciliation\Index as RecScreen;
use App\Modules\Finance\Models\BankStatementLine;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\Journal;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Services\BankReconciliations;
use App\Modules\Finance\Services\JournalEntry;
use App\Modules\Finance\Services\JournalPoster;
use App\Modules\Finance\Services\Ledgers;
use App\Modules\Finance\Services\MoneyAccounts;
use App\Support\Documents\DocumentException;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $this->bank = app(MoneyAccounts::class)->create(['name' => 'HBL Current', 'type' => MoneyAccount::BANK, 'currency_code' => 'PKR', 'allow_overdraft' => true]);
    $this->service = app(BankReconciliations::class);
    $this->service->saveMapping($this->bank, ['date' => 'Txn Date', 'description' => 'Narration', 'reference' => 'Ref', 'debit' => 'Withdrawal', 'credit' => 'Deposit', 'balance' => 'Balance'], 'd/m/Y');
});

function bookEntry(string $date, string $amount, string $memo, bool $in = true): Journal
{
    return DB::transaction(function () use ($date, $amount, $memo, $in) {
        $e = new JournalEntry(Carbon::parse($date), 'PKR', $memo);
        $in ? $e->debit(test()->bank, $amount)->credit('owner_capital', $amount) : $e->debit('rent', $amount)->credit(test()->bank, $amount);

        return app(JournalPoster::class)->post($e);
    });
}

function statementFile(array $rows): string
{
    $path = tempnam(sys_get_temp_dir(), 'stm').'.csv';
    $f = fopen($path, 'w');
    fputcsv($f, ['Txn Date', 'Narration', 'Ref', 'Withdrawal', 'Deposit', 'Balance']);
    foreach ($rows as $r) {
        fputcsv($f, $r);
    }
    fclose($f);

    return $path;
}

function novemberStatement(): string
{
    return statementFile([
        ['03/11/2026', 'Cheque deposit CHQ1234', 'CHQ1234', '', '50,000.00', '50,000.00'],
        ['06/11/2026', 'Rent November', '', '20,000.00', '', '30,000.00'],
        ['30/11/2026', 'Bank charges', '', '150.00', '', '29,850.00'],
    ]);
}

it('imports a statement with the bank\'s column mapping and refuses the same file twice', function () {
    $path = novemberStatement();
    $statement = $this->service->import($this->bank, $path, 'nov.csv');
    expect($statement->lines()->pluck('amount')->all())->toBe(['50000.00', '-20000.00', '-150.00'])
        ->and($statement->closing_balance)->toBe('29850.00')->and($statement->period_to->toDateString())->toBe('2026-11-30');
    expect(fn () => $this->service->import($this->bank, $path, 'again.csv'))->toThrow(DocumentException::class, 'already imported');
    expect(fn () => $this->service->import($this->bank, statementFile([['31/31/2026', 'Bad', '', '', '5', '']]), 'bad.csv'))->toThrow(DocumentException::class, 'date');
});

it('matches automatically by amount, date window and reference, and books bank charges from the statement', function () {
    bookEntry('2026-11-01', '50000', 'Deposit of CHQ1234');
    bookEntry('2026-11-20', '50000', 'Another deposit');      // same amount, outside the 7-day window of the 3rd? no: 17 days
    bookEntry('2026-11-05', '20000', 'Rent', false);
    $this->service->import($this->bank, novemberStatement(), 'nov.csv');

    expect($this->service->autoMatch($this->bank))->toBe(2);
    $open = $this->service->openStatementLines($this->bank);
    expect($open->pluck('description')->all())->toBe(['Bank charges']);

    // Not in the books yet: finalizing is refused until the charges are booked.
    expect(fn () => $this->service->finalize($this->bank, Carbon::parse('2026-11-30')))->toThrow(DocumentException::class, 'not in the books');
    $this->service->createEntry($open->first(), GlAccount::system('bank_charges'), 'November charges');
    expect(app(Ledgers::class)->accountBalance(GlAccount::system('bank_charges'), 'PKR'))->toBe('150.00');

    // The deposit of the 20th is in the books but not on the statement.
    $s = $this->service->statement($this->bank, Carbon::parse('2026-11-30'));
    expect($s)->toMatchArray(['statement_balance' => '29850.00', 'uncleared_deposits' => '50000.00', 'uncleared_payments' => '0.00', 'book_balance' => '79850.00', 'unrecorded' => '0.00', 'difference' => '0.00']);
    $rec = $this->service->finalize($this->bank, Carbon::parse('2026-11-30'));
    expect($rec->status)->toBe('finalized')->and(DB::table('journal_lines')->where('bank_reconciliation_id', $rec->id)->count())->toBe(3);
});

it('finds a difference when the statement balance does not agree', function () {
    bookEntry('2026-11-01', '50000', 'Deposit');
    $s = $this->service->statement($this->bank, Carbon::parse('2026-11-30'), '49000');
    // Nothing on a statement yet: the deposit is uncleared, 49,000 + 50,000 − 50,000 book = 49,000.
    expect($s['difference'])->toBe('49000.00');
    // Once the deposit is on the statement and matched: 49,000 − 50,000.
    $this->service->import($this->bank, statementFile([['02/11/2026', 'Deposit', '', '', '50000', '50000']]), 's.csv');
    $this->service->autoMatch($this->bank);
    expect($this->service->statement($this->bank, Carbon::parse('2026-11-30'), '49000')['difference'])->toBe('-1000.00');
    expect(fn () => $this->service->finalize($this->bank, Carbon::parse('2026-11-30'), '49000'))->toThrow(DocumentException::class, 'does not agree');
});

it('matches one statement line with several book entries, and checks totals', function () {
    $a = bookEntry('2026-11-02', '10000', 'Cash in 1');
    $b = bookEntry('2026-11-02', '5000', 'Cash in 2');
    $this->service->import($this->bank, statementFile([['02/11/2026', 'Deposit', '', '', '15000', '15000']]), 's.csv');
    $line = BankStatementLine::query()->sole();
    $ids = fn ($j) => $j->lines()->where('money_account_id', $this->bank->id)->value('id');

    expect(fn () => $this->service->match($this->bank, [$line->id], [$ids($a)]))->toThrow(DocumentException::class, 'must be equal');
    $this->service->match($this->bank, [$line->id], [$ids($a), $ids($b)]);
    expect($this->service->openBookLines($this->bank))->toHaveCount(0)->and($line->isMatched())->toBeTrue();
});

it('locks reconciled entries until unreconciled with a reason', function () {
    $journal = bookEntry('2026-11-02', '15000', 'Deposit');
    $this->service->import($this->bank, statementFile([['02/11/2026', 'Deposit', '', '', '15000', '15000']]), 's.csv');
    $this->service->autoMatch($this->bank);
    $rec = $this->service->finalize($this->bank, Carbon::parse('2026-11-30'));

    expect(fn () => DB::transaction(fn () => app(JournalPoster::class)->reverse($journal, Carbon::parse('2026-12-01'), 'Mistake')))->toThrow(DocumentException::class, 'reconciliation')
        ->and(fn () => $this->service->unmatch(DB::table('bank_matches')->value('group')))->toThrow(DocumentException::class, 'unreconcile')
        ->and(fn () => $this->service->finalize($this->bank, Carbon::parse('2026-11-15')))->toThrow(DocumentException::class, 'already reconciled')
        ->and(fn () => $this->service->unreconcile($rec, ''))->toThrow(DocumentException::class, 'reason');

    $this->service->unreconcile($rec, 'Wrong statement balance');
    expect($rec->fresh()->status)->toBe('reopened');
    DB::transaction(fn () => app(JournalPoster::class)->reverse($journal, Carbon::parse('2026-12-01'), 'Mistake'));
    expect($journal->reversal()->exists())->toBeTrue();
});

it('works from the screen with permissions', function () {
    bookEntry('2026-11-02', '15000', 'Deposit');
    Livewire::test(RecScreen::class)->assertSet('accountId', $this->bank->id)
        ->set('file', UploadedFile::fake()->createWithContent('s.csv', (string) file_get_contents(statementFile([['02/11/2026', 'Deposit', '', '', '15000', '15000']]))))
        ->call('importFile')->assertHasNoErrors()
        ->call('autoMatch')
        ->set('as_of', '2026-11-30')->call('finalize')->assertHasNoErrors();
    expect(DB::table('bank_reconciliations')->where('status', 'finalized')->count())->toBe(1);
    Livewire::test(RecScreen::class)->set('columns.date', '')->call('saveMapping')->assertHasErrors('columns');

    $this->actingAs(userWith(['bank_reconciliations.view']));
    $this->get(route('finance.bank-reconciliation'))->assertOk()->assertSee('HBL Current');
    Livewire::test(RecScreen::class)->call('autoMatch')->assertForbidden();
    Livewire::test(RecScreen::class)->call('finalize')->assertForbidden();
    Livewire::test(RecScreen::class)->set('reason', 'x')->call('unreconcile', 1)->assertForbidden();
    $this->actingAs(userWith([]));
    $this->get(route('finance.bank-reconciliation'))->assertForbidden();
});
