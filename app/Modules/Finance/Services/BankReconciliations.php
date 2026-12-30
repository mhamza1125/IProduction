<?php

namespace App\Modules\Finance\Services;

use App\Modules\Core\Services\Settings;
use App\Modules\Finance\Models\BankReconciliation;
use App\Modules\Finance\Models\BankStatement;
use App\Modules\Finance\Models\BankStatementLine;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\JournalLine;
use App\Modules\Finance\Models\MoneyAccount;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use App\Support\Imports\RowsImport;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Bank statements, matching and reconciliation (P9).
 *
 * Statement amounts are + money in, − money out, the same sign as the bank's
 * book lines (debit − credit on the money account). A reconciliation at a date:
 *   adjusted bank = statement balance + uncleared deposits − uncleared payments
 *   difference    = adjusted bank − (book balance + statement lines not in the books)
 * Finalizing needs difference 0 and every statement line up to the date in the
 * books; it locks the cleared journal lines (no reversal until unreconciled).
 */
class BankReconciliations
{
    public const FIELDS = ['date' => 'Date', 'description' => 'Description', 'reference' => 'Reference', 'debit' => 'Withdrawal (debit)', 'credit' => 'Deposit (credit)', 'amount' => 'Signed amount', 'balance' => 'Balance'];

    public function __construct(private readonly JournalPoster $journals, private readonly Settings $settings) {}

    /** @param  array<string, string|null>  $columns  field => heading in the file */
    public function saveMapping(MoneyAccount $account, array $columns, string $dateFormat): void
    {
        $columns = array_filter(array_intersect_key($columns, self::FIELDS), fn ($v) => $v !== null && trim((string) $v) !== '');
        if (! isset($columns['date']) || (! isset($columns['amount']) && ! isset($columns['debit']) && ! isset($columns['credit']))) {
            throw new DocumentException('Map at least the date and either the signed amount or the withdrawal and deposit columns.');
        }
        DB::table('bank_column_maps')->updateOrInsert(['money_account_id' => $account->id], ['columns' => json_encode($columns), 'date_format' => $dateFormat, 'updated_at' => now(), 'created_at' => now()]);
        activity('settings')->event('updated')->withProperties(['attributes' => ['money_account_id' => $account->id, 'columns' => $columns]])->log('Saved bank statement columns');
    }

    /** @return array{columns: array<string, string>, date_format: string}|null */
    public function mapping(MoneyAccount $account): ?array
    {
        $row = DB::table('bank_column_maps')->where('money_account_id', $account->id)->first();

        return $row ? ['columns' => (array) json_decode((string) $row->columns, true), 'date_format' => (string) $row->date_format] : null;
    }

    public function import(MoneyAccount $account, string $path, string $fileName): BankStatement
    {
        $map = $this->mapping($account) ?? throw new DocumentException('Set up the columns of this bank\'s statement first.');
        $hash = (string) hash_file('sha256', $path);
        if (BankStatement::query()->where('money_account_id', $account->id)->where('file_hash', $hash)->exists()) {
            throw new DocumentException('This statement file was already imported for this account.');
        }
        $import = new RowsImport;
        Excel::import($import, $path);
        $key = fn (string $field) => isset($map['columns'][$field]) ? Str::slug($map['columns'][$field], '_') : null;
        $rows = [];
        foreach ($import->rows as $i => $raw) {
            $r = collect($raw)->all();
            if (array_filter($r, fn ($v) => $v !== null && trim((string) $v) !== '') === []) {
                continue;
            }
            $line = $i + 2;
            $date = $this->date($r[$key('date')] ?? null, $map['date_format']) ?? throw new DocumentException("Line {$line}: the date is missing or not in the format {$map['date_format']}.");
            if ($key('amount') !== null) {
                $amount = $this->number($r[$key('amount')] ?? null);
            } else {
                $amount = Decimal::sub($this->number($r[$key('credit')] ?? null), $this->number($r[$key('debit')] ?? null));
            }
            if (Decimal::isZero($amount)) {
                continue;
            }
            $balance = $key('balance') !== null && ($r[$key('balance')] ?? null) !== null && trim((string) $r[$key('balance')]) !== '' ? $this->number($r[$key('balance')]) : null;
            $rows[] = ['line_date' => $date->format('Y-m-d'), 'description' => $key('description') ? mb_substr(trim((string) ($r[$key('description')] ?? '')), 0, 500) ?: null : null,
                'reference' => $key('reference') ? mb_substr(trim((string) ($r[$key('reference')] ?? '')), 0, 100) ?: null : null, 'amount' => $amount, 'balance' => $balance];
        }
        if ($rows === []) {
            throw new DocumentException('The file has no statement lines.');
        }

        return DB::transaction(function () use ($account, $rows, $fileName, $hash) {
            $dates = array_column($rows, 'line_date');
            $withBalance = array_values(array_filter($rows, fn ($r) => $r['balance'] !== null));
            $statement = BankStatement::query()->create(['money_account_id' => $account->id, 'period_from' => min($dates), 'period_to' => max($dates),
                'closing_balance' => $withBalance === [] ? null : end($withBalance)['balance'], 'file_name' => $fileName, 'file_hash' => $hash, 'created_by' => auth()->id()]);
            foreach ($rows as $r) {
                $statement->lines()->create($r + ['money_account_id' => $account->id]);
            }

            return $statement;
        });
    }

    /**
     * Book lines on the account not matched yet.
     *
     * @return Collection<int, JournalLine>
     */
    public function openBookLines(MoneyAccount $account): Collection
    {
        return JournalLine::query()->with('journal')->where('money_account_id', $account->id)
            ->whereNotIn('id', DB::table('bank_matches')->whereNotNull('journal_line_id')->select('journal_line_id'))
            ->orderBy('line_date')->orderBy('id')->get();
    }

    /** @return Collection<int, BankStatementLine> */
    public function openStatementLines(MoneyAccount $account): Collection
    {
        return BankStatementLine::query()->where('money_account_id', $account->id)
            ->whereNotIn('id', DB::table('bank_matches')->whereNotNull('bank_statement_line_id')->select('bank_statement_line_id'))
            ->orderBy('line_date')->orderBy('id')->get();
    }

    /**
     * Candidate book lines for a statement line, best first: same signed amount, within the
     * date window (setting bank.match_days, default 7); a reference found in the journal text ranks first.
     *
     * @param  Collection<int, JournalLine>|null  $book
     * @return Collection<int, JournalLine>
     */
    public function suggestions(BankStatementLine $line, ?Collection $book = null): Collection
    {
        $days = (int) ($this->settings->get('bank.match_days') ?? 7);
        $book ??= $this->openBookLines(MoneyAccount::query()->findOrFail($line->money_account_id));

        return $book->filter(fn (JournalLine $j) => Decimal::compare(Decimal::sub($j->debit, $j->credit), $line->amount) === 0
            && abs($j->line_date->diffInDays($line->line_date, false)) <= $days)
            ->sortBy(fn (JournalLine $j) => [$this->referenceHit($line, $j) ? 0 : 1, abs($j->line_date->diffInDays($line->line_date, false)), $j->id])
            ->values();
    }

    /** Matches every statement line that has one clear candidate. Returns how many were matched. */
    public function autoMatch(MoneyAccount $account): int
    {
        $taken = [];
        $count = 0;
        DB::transaction(function () use ($account, &$taken, &$count) {
            // One match run at a time per account, reading the open lines under the lock.
            MoneyAccount::query()->whereKey($account->id)->lockForUpdate()->first();
            // Book lines grouped by signed amount: each statement line only looks at lines of its own amount.
            $byAmount = $this->openBookLines($account)->groupBy(fn (JournalLine $j) => Decimal::round(Decimal::sub($j->debit, $j->credit)));
            foreach ($this->openStatementLines($account) as $line) {
                $book = $byAmount->get(Decimal::round((string) $line->amount), collect());
                $candidates = $this->suggestions($line, $book)->reject(fn ($j) => isset($taken[$j->id]))->values();
                if ($candidates->isEmpty()) {
                    continue;
                }
                $first = $candidates->first();
                // Clear: only one candidate, or the first is the only one whose reference matches.
                $clear = $candidates->count() === 1 || ($this->referenceHit($line, $first) && ! $this->referenceHit($line, $candidates[1]));
                if ($clear) {
                    $this->link([$line->id], [$first->id]);
                    $taken[$first->id] = true;
                    $count++;
                }
            }
        });

        return $count;
    }

    /**
     * Manual match: one or more statement lines with one or more book lines of equal total.
     *
     * @param  list<int>  $statementLineIds
     * @param  list<int>  $journalLineIds
     */
    public function match(MoneyAccount $account, array $statementLineIds, array $journalLineIds): void
    {
        if ($statementLineIds === [] || $journalLineIds === []) {
            throw new DocumentException('Choose statement lines and book entries to match.');
        }
        DB::transaction(function () use ($account, $statementLineIds, $journalLineIds) {
            // One match at a time per account, checked under the lock, so a line is never matched twice.
            MoneyAccount::query()->whereKey($account->id)->lockForUpdate()->first();
            $statement = $this->openStatementLines($account)->whereIn('id', $statementLineIds);
            $book = $this->openBookLines($account)->whereIn('id', $journalLineIds);
            if ($statement->count() !== count(array_unique($statementLineIds)) || $book->count() !== count(array_unique($journalLineIds))) {
                throw new DocumentException('A chosen line is already matched or belongs to another account.');
            }
            $a = Decimal::sum($statement->pluck('amount'));
            $b = Decimal::sum($book->map(fn ($j) => Decimal::sub($j->debit, $j->credit)));
            if (Decimal::compare($a, $b) !== 0) {
                throw new DocumentException("The statement lines total {$a} and the book entries {$b}: they must be equal.");
            }
            $this->link($statement->pluck('id')->all(), $book->pluck('id')->all());
        });
    }

    public function unmatch(string $group): void
    {
        $rows = DB::table('bank_matches')->where('group', $group)->get();
        $reconciled = JournalLine::query()->whereIn('id', $rows->pluck('journal_line_id')->filter())->whereNotNull('bank_reconciliation_id')->exists()
            || BankStatementLine::query()->whereIn('id', $rows->pluck('bank_statement_line_id')->filter())->whereNotNull('bank_reconciliation_id')->exists();
        if ($reconciled) {
            throw new DocumentException('This match is part of a finalized reconciliation; unreconcile it first.');
        }
        DB::table('bank_matches')->where('group', $group)->delete();
    }

    /** Books a statement line that is not in the books yet (e.g. bank charges, profit) and matches it. */
    public function createEntry(BankStatementLine $line, GlAccount $head, ?string $memo = null): void
    {
        DB::transaction(function () use ($line, $head, $memo) {
            // Lock the account and check again: two clicks must not book the same bank line twice.
            $money = MoneyAccount::query()->lockForUpdate()->findOrFail($line->money_account_id);
            if ($line->isMatched()) {
                throw new DocumentException('This statement line is already matched.');
            }
            $amount = ltrim((string) $line->amount, '-');
            $entry = new JournalEntry($line->line_date, $money->currency_code, mb_substr('Bank statement: '.($memo ?: $line->description ?: $line->reference ?: 'entry'), 0, 500), $line);
            $entry->allowOverdraft(); // the bank already did it
            Decimal::isNegative((string) $line->amount)
                ? $entry->debit($head, $amount, null, $memo)->credit($money, $amount)
                : $entry->debit($money, $amount)->credit($head, $amount, null, $memo);
            $journal = $this->journals->post($entry);
            $bankLine = $journal->lines()->where('money_account_id', $money->id)->firstOrFail();
            $this->link([$line->id], [$bankLine->id]);
        });
    }

    /**
     * The reconciliation figures at a date (statement balance: given, else the latest statement balance).
     *
     * @return array{statement_balance: string, book_balance: string, uncleared_deposits: string, uncleared_payments: string, unrecorded: string, adjusted: string, difference: string}
     */
    public function statement(MoneyAccount $account, CarbonInterface $date, ?string $statementBalance = null): array
    {
        $d = $date->format('Y-m-d');
        $statementBalance ??= (string) (BankStatementLine::query()->where('money_account_id', $account->id)->whereDate('line_date', '<=', $d)->whereNotNull('balance')
            ->orderByDesc('line_date')->orderByDesc('id')->value('balance') ?? '0');
        $book = (string) (JournalLine::query()->where('money_account_id', $account->id)->whereDate('line_date', '<=', $d)->selectRaw('COALESCE(SUM(debit - credit), 0) as b')->value('b'));

        // Book lines up to the date not cleared by a statement line up to the date.
        $cleared = DB::table('bank_matches as m')->join('bank_statement_lines as s', 's.id', '=', 'm.bank_statement_line_id')
            ->whereDate('s.line_date', '<=', $d)->where('s.money_account_id', $account->id)->pluck('m.group');
        $clearedLines = DB::table('bank_matches')->whereIn('group', $cleared)->whereNotNull('journal_line_id')->pluck('journal_line_id');
        $uncleared = JournalLine::query()->where('money_account_id', $account->id)->whereDate('line_date', '<=', $d)->whereNotIn('id', $clearedLines)
            ->toBase()->selectRaw('COALESCE(SUM(debit), 0) as dr, COALESCE(SUM(credit), 0) as cr')->first();
        // Statement lines up to the date not in the books (not matched to a book line up to the date).
        $inBooks = DB::table('bank_matches as m')->join('journal_lines as j', 'j.id', '=', 'm.journal_line_id')->whereDate('j.line_date', '<=', $d)->pluck('m.group');
        $unrecorded = (string) (BankStatementLine::query()->where('money_account_id', $account->id)->whereDate('line_date', '<=', $d)
            ->whereNotIn('id', DB::table('bank_matches')->whereIn('group', $inBooks)->whereNotNull('bank_statement_line_id')->select('bank_statement_line_id'))
            ->selectRaw('COALESCE(SUM(amount), 0) as a')->value('a'));

        $deposits = Decimal::round((string) $uncleared->dr);
        $payments = Decimal::round((string) $uncleared->cr);
        $adjusted = Decimal::sub(Decimal::add(Decimal::round($statementBalance), $deposits), $payments);

        return ['statement_balance' => Decimal::round($statementBalance), 'book_balance' => Decimal::round($book), 'uncleared_deposits' => $deposits, 'uncleared_payments' => $payments,
            'unrecorded' => Decimal::round($unrecorded), 'adjusted' => $adjusted, 'difference' => Decimal::sub($adjusted, Decimal::add(Decimal::round($book), Decimal::round($unrecorded)))];
    }

    public function finalize(MoneyAccount $account, CarbonInterface $date, ?string $statementBalance = null): BankReconciliation
    {
        $last = BankReconciliation::query()->where('money_account_id', $account->id)->where('status', 'finalized')->orderByDesc('reconciliation_date')->first();
        if ($last && $last->reconciliation_date->gte($date)) {
            throw new DocumentException("{$account->name} is already reconciled up to ".$last->reconciliation_date->format('Y-m-d').'.');
        }
        $s = $this->statement($account, $date, $statementBalance);
        if (! Decimal::isZero($s['unrecorded'])) {
            throw new DocumentException("Statement lines of {$s['unrecorded']} are not in the books yet: match them or create their entries.");
        }
        if (! Decimal::isZero($s['difference'])) {
            throw new DocumentException("The reconciliation does not agree: difference {$s['difference']}.");
        }

        return DB::transaction(function () use ($account, $date, $s) {
            $rec = BankReconciliation::query()->create(['money_account_id' => $account->id, 'reconciliation_date' => $date->format('Y-m-d'), 'statement_balance' => $s['statement_balance'],
                'book_balance' => $s['book_balance'], 'uncleared_deposits' => $s['uncleared_deposits'], 'uncleared_payments' => $s['uncleared_payments'], 'unrecorded' => $s['unrecorded'],
                'difference' => $s['difference'], 'status' => 'finalized', 'finalized_at' => now(), 'finalized_by' => auth()->id(), 'created_by' => auth()->id()]);
            $groups = DB::table('bank_matches as m')->join('bank_statement_lines as s', 's.id', '=', 'm.bank_statement_line_id')
                ->where('s.money_account_id', $account->id)->whereDate('s.line_date', '<=', $date->format('Y-m-d'))->pluck('m.group');
            $rows = DB::table('bank_matches')->whereIn('group', $groups)->get();
            JournalLine::query()->whereIn('id', $rows->pluck('journal_line_id')->filter())->whereNull('bank_reconciliation_id')->update(['bank_reconciliation_id' => $rec->id]);
            BankStatementLine::query()->whereIn('id', $rows->pluck('bank_statement_line_id')->filter())->whereNull('bank_reconciliation_id')->update(['bank_reconciliation_id' => $rec->id]);

            return $rec;
        });
    }

    /** Reopens the latest finalized reconciliation of an account (reason required, logged). */
    public function unreconcile(BankReconciliation $rec, string $reason): void
    {
        if (trim($reason) === '') {
            throw new DocumentException('A reason is required.');
        }
        if (! $rec->isFinalized()) {
            throw new DocumentException('This reconciliation is not finalized.');
        }
        if (BankReconciliation::query()->where('money_account_id', $rec->money_account_id)->where('status', 'finalized')->where('reconciliation_date', '>', $rec->reconciliation_date)->exists()) {
            throw new DocumentException('Unreconcile the later reconciliations first.');
        }
        DB::transaction(function () use ($rec, $reason) {
            JournalLine::query()->where('bank_reconciliation_id', $rec->id)->update(['bank_reconciliation_id' => null]);
            BankStatementLine::query()->where('bank_reconciliation_id', $rec->id)->update(['bank_reconciliation_id' => null]);
            $rec->update(['status' => 'reopened']);
            activity('documents')->performedOn($rec)->event('reopened')->withProperties(['reason' => $reason])->log('Unreconciled');
        });
    }

    /**
     * @param  list<int>  $statementLineIds
     * @param  list<int>  $journalLineIds
     */
    private function link(array $statementLineIds, array $journalLineIds): void
    {
        $group = (string) Str::uuid();
        foreach ($statementLineIds as $id) {
            DB::table('bank_matches')->insert(['group' => $group, 'bank_statement_line_id' => $id, 'journal_line_id' => null, 'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach ($journalLineIds as $id) {
            DB::table('bank_matches')->insert(['group' => $group, 'bank_statement_line_id' => null, 'journal_line_id' => $id, 'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function referenceHit(BankStatementLine $line, JournalLine $j): bool
    {
        $text = mb_strtolower(($j->journal->description ?? '').' '.($j->memo ?? ''));
        foreach (array_filter([$line->reference, ...preg_split('/\s+/', (string) $line->description) ?: []]) as $token) {
            $token = mb_strtolower(trim((string) $token));
            if (mb_strlen($token) >= 4 && preg_match('/\d/', $token) && str_contains($text, $token)) {
                return true;
            }
        }

        return false;
    }

    private function date(mixed $value, string $format): ?Carbon
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        if (is_numeric($value) && (float) $value > 20000 && (float) $value < 80000) {
            return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->startOfDay();
        }
        try {
            $d = Carbon::createFromFormat('!'.$format, trim((string) $value));
        } catch (\Throwable) {
            return null;
        }

        // Strict: 31/31/2026 must not roll over into another month.
        return $d && $d->format($format) === trim((string) $value) ? $d : null;
    }

    private function number(mixed $value): string
    {
        $s = trim((string) $value);
        if ($s === '') {
            return '0';
        }
        $negative = str_starts_with($s, '(') && str_ends_with($s, ')') || str_starts_with($s, '-') || str_ends_with(strtoupper($s), 'DR');
        $s = preg_replace('/[^0-9.]/', '', $s) ?? '';
        if ($s === '' || ! is_numeric($s)) {
            throw new DocumentException("\"{$value}\" is not an amount.");
        }

        return $negative ? Decimal::mul($s, '-1') : Decimal::round($s);
    }
}
