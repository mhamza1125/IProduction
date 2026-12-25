<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Models\CashClosing;
use App\Modules\Finance\Models\Journal;
use App\Modules\Finance\Models\MoneyAccount;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Monthly cash book close. Someone counts the cash at month end (book balance and count are
 * stored); a second person closes it: any difference is posted to Cash Over and Short and the
 * cash book is closed up to that date (JournalPoster refuses postings dated on or before it).
 * The next month starts from the closing balance. Reopening needs a reason and reverses the
 * over/short entry.
 */
class CashClosings
{
    public function __construct(private readonly Ledgers $ledgers, private readonly JournalPoster $journals) {}

    /** Last day of the latest closed month for the account, or NULL. */
    public function closedUntil(MoneyAccount $account): ?CarbonImmutable
    {
        $date = CashClosing::query()->where('money_account_id', $account->id)->where('status', 'closed')->max('period_end');

        return $date ? CarbonImmutable::parse((string) $date) : null;
    }

    public function count(MoneyAccount $account, CarbonInterface $month, string $counted, ?string $notes = null): CashClosing
    {
        if ($account->type !== MoneyAccount::CASH) {
            throw new DocumentException("{$account->name} is a bank account; banks are closed by bank reconciliation.");
        }
        if (! is_numeric($counted) || Decimal::isNegative($counted)) {
            throw new DocumentException('Enter the cash counted (zero or more).');
        }
        $end = CarbonImmutable::instance($month)->endOfMonth()->startOfDay();
        if ($end->isAfter(now()->endOfMonth())) {
            throw new DocumentException('A month can be counted once it has started.');
        }

        return DB::transaction(function () use ($account, $end, $counted, $notes) {
            $closing = CashClosing::query()->where('money_account_id', $account->id)->whereDate('period_end', $end)->lockForUpdate()->first();
            if ($closing?->status === 'closed') {
                throw new DocumentException("{$account->name} is already closed for ".$end->format('M Y').'; reopen it first.');
            }
            $book = $this->ledgers->moneyBalance($account, $end);
            $closing ??= new CashClosing(['money_account_id' => $account->id, 'period_end' => $end->format('Y-m-d')]);
            $closing->fill([
                'book_balance' => $book, 'counted' => Decimal::round($counted), 'difference' => Decimal::sub(Decimal::round($counted), $book),
                'notes' => $notes ?: null, 'status' => 'counted', 'counted_by' => auth()->id(), 'counted_at' => now(),
            ])->save();

            return $closing;
        });
    }

    /** The second person's sign-off: posts the difference and closes the cash book to month end. */
    public function close(CashClosing $closing): CashClosing
    {
        return DB::transaction(function () use ($closing) {
            $c = CashClosing::query()->with('moneyAccount')->lockForUpdate()->findOrFail($closing->id);
            if ($c->status !== 'counted') {
                throw new DocumentException('Count the cash first.');
            }
            if ($c->counted_by === auth()->id()) {
                throw new DocumentException('Another person must close the cash count (separation of duties).');
            }
            $account = $c->moneyAccount;
            // Anything posted after the count changes the book balance: count again.
            if (Decimal::compare($this->ledgers->moneyBalance($account, $c->period_end), (string) $c->book_balance) !== 0) {
                throw new DocumentException('Postings changed the cash book after the count; count the cash again.');
            }
            $earlier = CashClosing::query()->where('money_account_id', $account->id)->where('period_end', '<', $c->period_end->format('Y-m-d'))->latest('period_end')->first();
            if ($earlier !== null && $earlier->status !== 'closed') {
                throw new DocumentException('Close '.$earlier->period_end->format('M Y').' first.');
            }

            $difference = (string) $c->difference;
            $journal = null;
            if (! Decimal::isZero($difference)) {
                $amount = Decimal::round(ltrim($difference, '-'));
                $entry = new JournalEntry($c->period_end, $account->currency_code, ($difference[0] === '-' ? 'Cash short' : 'Cash over').' at count, '.$account->name.' '.$c->period_end->format('M Y'), $c);
                Decimal::isNegative($difference)
                    ? $entry->debit('cash_over_short', $amount, null, 'Cash short')->credit($account, $amount)
                    : $entry->debit($account, $amount)->credit('cash_over_short', $amount, null, 'Cash over');
                $journal = $this->journals->post($entry);
            }
            $c->forceFill(['status' => 'closed', 'closed_by' => auth()->id(), 'closed_at' => now(), 'journal_id' => $journal?->id])->save();

            return $c;
        });
    }

    public function reopen(CashClosing $closing, string $reason): CashClosing
    {
        if (trim($reason) === '') {
            throw new DocumentException('Give a reason to reopen the cash book.');
        }

        return DB::transaction(function () use ($closing, $reason) {
            $c = CashClosing::query()->lockForUpdate()->findOrFail($closing->id);
            if ($c->status !== 'closed') {
                throw new DocumentException('Only a closed month can be reopened.');
            }
            if (CashClosing::query()->where('money_account_id', $c->money_account_id)->where('status', 'closed')->where('period_end', '>', $c->period_end->format('Y-m-d'))->exists()) {
                throw new DocumentException('A later month is closed; reopen that first.');
            }
            // Reopen first, so the reversal is not refused by this close.
            $c->forceFill(['status' => 'reopened', 'reopened_by' => auth()->id(), 'reopened_at' => now(), 'reopen_reason' => mb_substr($reason, 0, 500)])->save();
            if ($c->journal_id !== null) {
                $this->journals->reverse(Journal::query()->findOrFail($c->journal_id), $c->period_end, 'Cash book reopened: '.$reason, $c);
            }

            return $c;
        });
    }

    /** @throws DocumentException when a cash account's book is closed on that date */
    public function assertOpen(MoneyAccount $account, CarbonInterface $date): void
    {
        if ($account->type !== MoneyAccount::CASH) {
            return;
        }
        $until = $this->closedUntil($account);
        if ($until !== null && ! $date->isAfter($until->endOfDay())) {
            throw new DocumentException("The cash book of {$account->name} is closed up to ".Format::date($until).'. Date it later, or reopen the month in Finance › Month-end Close.');
        }
    }
}
