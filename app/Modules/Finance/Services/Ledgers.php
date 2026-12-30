<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\JournalLine;
use App\Modules\Finance\Models\MoneyAccount;
use App\Support\Decimal;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Balances and ledgers, always calculated from posted journal lines.
 * Balance = debits − credits (positive: they owe us / we hold it;
 * negative: we owe them).
 */
class Ledgers
{
    /** Balance of a customer, vendor, employee or contractor profile, in its currency. */
    public function partyBalance(Model $profile, ?CarbonInterface $asOf = null): string
    {
        return $this->sum($this->profileLines($profile), $asOf);
    }

    /** Balance of a cash or bank account, in its currency. */
    public function moneyBalance(MoneyAccount $account, ?CarbonInterface $asOf = null): string
    {
        return $this->sum(JournalLine::query()->where('money_account_id', $account->id), $asOf);
    }

    /** Balance of a GL account in one currency. */
    public function accountBalance(GlAccount $account, ?string $currency = null, ?CarbonInterface $asOf = null): string
    {
        $currency ??= base_currency();

        return $this->sum(JournalLine::query()->where('gl_account_id', $account->id)->where('currency_code', $currency), $asOf);
    }

    /**
     * @return array{opening: string, rows: Collection<int, array{line: JournalLine, balance: string}>, closing: string, debits: string, credits: string}
     */
    public function partyLedger(Model $profile, ?CarbonInterface $from, ?CarbonInterface $to): array
    {
        return $this->ledger($this->profileLines($profile), $from, $to);
    }

    /**
     * @return array{opening: string, rows: Collection<int, array{line: JournalLine, balance: string}>, closing: string, debits: string, credits: string}
     */
    public function moneyLedger(MoneyAccount $account, ?CarbonInterface $from, ?CarbonInterface $to): array
    {
        return $this->ledger(JournalLine::query()->where('money_account_id', $account->id), $from, $to);
    }

    /**
     * @return array{opening: string, rows: Collection<int, array{line: JournalLine, balance: string}>, closing: string, debits: string, credits: string}
     */
    public function accountLedger(GlAccount $account, string $currency, ?CarbonInterface $from, ?CarbonInterface $to): array
    {
        return $this->ledger(JournalLine::query()->where('gl_account_id', $account->id)->where('currency_code', $currency), $from, $to);
    }

    /**
     * @param  Builder<JournalLine>  $lines
     * @return array{opening: string, rows: Collection<int, array{line: JournalLine, balance: string}>, closing: string, debits: string, credits: string}
     */
    private function ledger(Builder $lines, ?CarbonInterface $from, ?CarbonInterface $to): array
    {
        $opening = $from ? $this->sum((clone $lines)->where('line_date', '<', $from->format('Y-m-d')), null) : '0.00';

        $period = (clone $lines)->with(['journal.source', 'account'])
            ->when($from, fn ($q) => $q->where('line_date', '>=', $from->format('Y-m-d')))
            ->when($to, fn ($q) => $q->where('line_date', '<=', $to->format('Y-m-d')))
            ->orderBy('line_date')->orderBy('journal_id')->orderBy('id')
            ->get();

        $running = $opening;
        $rows = $period->map(function (JournalLine $line) use (&$running) {
            $running = Decimal::add($running, Decimal::sub($line->debit, $line->credit));

            return ['line' => $line, 'balance' => $running];
        });

        return [
            'opening' => $opening,
            'rows' => $rows,
            'closing' => $running,
            'debits' => Decimal::sum($period->pluck('debit')),
            'credits' => Decimal::sum($period->pluck('credit')),
        ];
    }

    /**
     * @return Builder<JournalLine>
     */
    private function profileLines(Model $profile): Builder
    {
        return JournalLine::query()->where('ledgerable_type', $profile->getMorphClass())->where('ledgerable_id', $profile->getKey());
    }

    /**
     * The lowest end-of-day balance of a cash or bank account on $from or any later day
     * (later movements included), so a backdated payment cannot overdraw a day already past.
     *
     * @return array{balance: string, date: string}
     */
    public function lowestMoneyBalanceFrom(MoneyAccount $account, CarbonInterface $from): array
    {
        $day = $from->format('Y-m-d');
        $running = $this->sum(JournalLine::query()->where('money_account_id', $account->id)->where('line_date', '<', $day), null);
        $rows = JournalLine::query()->where('money_account_id', $account->id)->where('line_date', '>=', $day)
            ->selectRaw('line_date, COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0) AS net')
            ->groupBy('line_date')->orderBy('line_date')->toBase()->get();

        $lowest = null;
        $lowestDate = $day;
        $sawFirstDay = false;
        foreach ($rows as $row) {
            $date = substr((string) $row->line_date, 0, 10);
            $sawFirstDay = $sawFirstDay || $date === $day;
            $running = Decimal::add($running, (string) $row->net);
            if ($lowest === null || Decimal::compare($running, $lowest) < 0) {
                [$lowest, $lowestDate] = [$running, $date];
            }
        }

        if (! $sawFirstDay) {
            // Nothing moves on the day itself: its closing balance is the balance brought forward.
            $opening = $this->sum(JournalLine::query()->where('money_account_id', $account->id)->where('line_date', '<', $day), null);
            if ($lowest === null || Decimal::compare($opening, $lowest) <= 0) {
                [$lowest, $lowestDate] = [$opening, $day];
            }
        }

        return ['balance' => (string) $lowest, 'date' => $lowestDate];
    }

    /**
     * Base-currency balance (debits − credits) of every account with postings, up to a date:
     * base amounts with FX accounting on, else the base-currency lines only.
     *
     * @return array<int, string> account id => balance
     */
    public function baseBalancesByAccount(?CarbonInterface $asOf = null): array
    {
        $fx = app(ExchangeRates::class)->enabled();
        $query = JournalLine::query()->when($asOf, fn ($q) => $q->where('line_date', '<=', $asOf->format('Y-m-d')))
            ->when(! $fx, fn ($q) => $q->where('currency_code', base_currency()))->groupBy('gl_account_id');
        $sum = $fx ? 'COALESCE(SUM(base_debit), 0) - COALESCE(SUM(base_credit), 0)' : 'COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0)';

        return $query->toBase()->selectRaw("gl_account_id, {$sum} AS b")->pluck('b', 'gl_account_id')
            ->map(fn ($b) => Decimal::round((string) $b))->all();
    }

    /**
     * @param  Builder<JournalLine>  $lines
     */
    private function sum(Builder $lines, ?CarbonInterface $asOf): string
    {
        $row = $lines->when($asOf, fn ($q) => $q->where('line_date', '<=', $asOf->format('Y-m-d')))
            ->selectRaw('COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c')->toBase()->first();

        return Decimal::sub((string) $row->d, (string) $row->c);
    }
}
