<?php

namespace App\Modules\Finance\Services;

use App\Modules\Core\Services\FiscalYear;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\Journal;
use App\Modules\Finance\Models\YearClosing;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use App\Support\Documents\PeriodLock;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Year-end close (ERPNext's period closing voucher, Odoo's year-end entry): one journal per
 * currency dated the last day of the fiscal year moves every income, cost and expense balance
 * of the year to Retained Earnings. The journals are flagged is_closing, so the P&L of that year
 * still shows its figures. Running it again closes only what is left (late postings); reversing
 * posts the mirror of every closing journal of the year. It does not lock the period: the
 * month-end checklist does that.
 */
class YearEndClose
{
    public function __construct(private readonly JournalPoster $journals, private readonly FiscalYear $fiscalYear, private readonly ExchangeRates $rates) {}

    /** @return array{start: CarbonImmutable, end: CarbonImmutable} */
    public function yearOf(CarbonInterface $date): array
    {
        return ['start' => $this->fiscalYear->start($date)->startOfDay(), 'end' => $this->fiscalYear->end($date)->startOfDay()];
    }

    public function close(CarbonInterface $anyDateInYear, ?string $overrideReason = null): YearClosing
    {
        ['start' => $start, 'end' => $end] = $this->yearOf($anyDateInYear);
        if ($end->isAfter(now())) {
            throw new DocumentException('The fiscal year ending '.$end->format('d-m-Y').' has not ended yet.');
        }

        return DB::transaction(fn () => app(PeriodLock::class)->overriding($overrideReason, function () use ($start, $end) {
            $closing = YearClosing::query()->whereDate('year_end', $end)->lockForUpdate()->first()
                ?? YearClosing::query()->create(['year_start' => $start->format('Y-m-d'), 'year_end' => $end->format('Y-m-d'), 'status' => 'closed']);
            $retained = GlAccount::system('retained_earnings');
            $fx = $this->rates->enabled();

            $balances = DB::table('journal_lines as l')->join('gl_accounts as a', 'a.id', '=', 'l.gl_account_id')
                ->whereIn('a.type', ['income', 'cost', 'expense'])->whereBetween('l.line_date', [$start->format('Y-m-d'), $end->format('Y-m-d')])
                ->groupBy('l.currency_code', 'l.gl_account_id')
                ->get(['l.currency_code', 'l.gl_account_id', DB::raw('SUM(l.debit) - SUM(l.credit) as net'), DB::raw('COALESCE(SUM(l.base_debit), 0) - COALESCE(SUM(l.base_credit), 0) as base_net')]);

            $posted = 0;
            foreach ($balances->groupBy('currency_code') as $currency => $rows) {
                $entry = new JournalEntry($end, (string) $currency, 'Year-end close '.$this->fiscalYear->label($end).': income and expenses to Retained Earnings', $closing);
                $entry->closing = true;
                $net = '0';
                $baseNet = '0';
                foreach ($rows as $r) {
                    $amount = Decimal::round((string) $r->net);
                    $base = $fx ? Decimal::round((string) $r->base_net) : null;
                    if (Decimal::isZero($amount) && ($base === null || Decimal::isZero($base))) {
                        continue;
                    }
                    $account = GlAccount::query()->findOrFail($r->gl_account_id);
                    // The opposite of the year's balance brings the account to zero.
                    if (Decimal::isZero($amount)) {
                        $entry->baseOnly($account, Decimal::mul((string) $base, '-1'), null, 'Year-end close');
                    } elseif (Decimal::isNegative($amount)) {
                        $entry->debit($account, ltrim($amount, '-'), null, 'Year-end close', $base === null ? null : ltrim($base, '-'));
                    } else {
                        $entry->credit($account, $amount, null, 'Year-end close', $base);
                    }
                    $net = Decimal::add($net, $amount);
                    $baseNet = Decimal::add($baseNet, $base ?? '0');
                }
                if (Decimal::isZero($net) && Decimal::isZero($baseNet)) {
                    continue;
                }
                // The year's profit (credit) or loss (debit) on Retained Earnings.
                if (Decimal::isZero($net)) {
                    $entry->baseOnly($retained, $baseNet, null, 'Year-end close');
                } elseif (Decimal::isNegative($net)) {
                    $entry->credit($retained, ltrim($net, '-'), null, 'Profit for the year', $fx ? ltrim($baseNet, '-') : null);
                } else {
                    $entry->debit($retained, $net, null, 'Loss for the year', $fx ? $baseNet : null);
                }
                $this->journals->post($entry);
                $posted++;
            }

            if ($posted === 0 && $closing->wasRecentlyCreated === false && $closing->status === 'closed') {
                throw new DocumentException('Nothing is left to close for '.$this->fiscalYear->label($end).'.');
            }
            $closing->forceFill(['status' => 'closed', 'closed_by' => auth()->id(), 'closed_at' => now(), 'reversed_by' => null, 'reversed_at' => null, 'reverse_reason' => null])->save();

            return $closing;
        }));
    }

    public function reverse(YearClosing $closing, string $reason, ?string $overrideReason = null): YearClosing
    {
        if (trim($reason) === '') {
            throw new DocumentException('Give a reason to reverse the year-end close.');
        }

        return DB::transaction(fn () => app(PeriodLock::class)->overriding($overrideReason, function () use ($closing, $reason) {
            $c = YearClosing::query()->lockForUpdate()->findOrFail($closing->id);
            if ($c->status !== 'closed') {
                throw new DocumentException('This year-end close is already reversed.');
            }
            $journals = Journal::query()->where('source_type', $c->getMorphClass())->where('source_id', $c->id)
                ->whereNull('reverses_journal_id')->whereDoesntHave('reversal')->get();
            foreach ($journals as $journal) {
                $reversal = $this->journals->reverse($journal, $c->year_end, 'Year-end close reversed: '.$reason, $c);
                DB::table('journals')->where('id', $reversal->id)->update(['is_closing' => true]);
            }
            $c->forceFill(['status' => 'reversed', 'reversed_by' => auth()->id(), 'reversed_at' => now(), 'reverse_reason' => mb_substr($reason, 0, 500)])->save();

            return $c;
        }));
    }
}
