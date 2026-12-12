<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Models\FxRevaluation as Revaluation;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\Journal;
use App\Modules\Finance\Models\MoneyAccount;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Month-end unrealized exchange revaluation (P8). For each foreign currency,
 * open receivables, customer advances (per customer) and money accounts are
 * revalued at the closing rate: the base-currency difference is posted to
 * Unrealized Exchange Gain or Loss, and reversed on the first day of the next
 * month (so the realized amount is booked in full on settlement).
 */
class FxRevaluation
{
    /** Accounts revalued per party. */
    public const PARTY_ACCOUNTS = ['accounts_receivable', 'customer_advances'];

    public function __construct(private readonly JournalPoster $journals, private readonly ExchangeRates $rates) {}

    /** @return list<Revaluation> one per currency revalued */
    public function run(CarbonInterface $date): array
    {
        if (! $this->rates->enabled()) {
            throw new DocumentException('Turn on FX accounting first (Finance › Exchange Rates).');
        }
        $date = $date->copy()->endOfMonth()->startOfDay();
        $currencies = DB::table('journal_lines')->where('currency_code', '!=', base_currency())->whereDate('line_date', '<=', $date)->distinct()->pluck('currency_code');
        $done = [];

        foreach ($currencies as $currency) {
            if (Revaluation::query()->where('currency_code', $currency)->whereDate('revaluation_date', $date)->exists()) {
                throw new DocumentException("{$currency} is already revalued for ".$date->format('M Y').'.');
            }
            $rate = $this->rates->requireRate((string) $currency, $date);
            $done[] = DB::transaction(function () use ($currency, $rate, $date) {
                $entry = (new JournalEntry($date, (string) $currency, "Unrealized exchange revaluation {$currency} at {$rate}"))->withRate($rate);
                $total = '0';

                // Money accounts.
                foreach (MoneyAccount::query()->where('currency_code', $currency)->get() as $money) {
                    $adj = $this->adjustment(DB::table('journal_lines')->where('money_account_id', $money->id), $rate, $date);
                    if (! Decimal::isZero($adj)) {
                        $entry->baseOnly($money, $adj, null, 'Revaluation');
                        $total = Decimal::add($total, $adj);
                    }
                }
                // Receivables and advances, per customer.
                foreach (self::PARTY_ACCOUNTS as $key) {
                    $account = GlAccount::system($key);
                    $parties = DB::table('journal_lines')->where('gl_account_id', $account->id)->where('currency_code', $currency)->whereNotNull('ledgerable_id')
                        ->select('ledgerable_type', 'ledgerable_id')->distinct()->get();
                    foreach ($parties as $p) {
                        $adj = $this->adjustment(DB::table('journal_lines')->where('gl_account_id', $account->id)->where('currency_code', $currency)
                            ->where('ledgerable_type', $p->ledgerable_type)->where('ledgerable_id', $p->ledgerable_id), $rate, $date);
                        if (! Decimal::isZero($adj)) {
                            $class = Relation::getMorphedModel((string) $p->ledgerable_type) ?? (string) $p->ledgerable_type;
                            $entry->baseOnly($key, $adj, $class::query()->find($p->ledgerable_id), 'Revaluation');
                            $total = Decimal::add($total, $adj);
                        }
                    }
                }

                $journal = null;
                $reversal = null;
                if (! Decimal::isZero($total)) {
                    $entry->baseOnly('fx_unrealized', Decimal::mul($total, '-1'), null, 'Unrealized exchange difference');
                    $journal = $this->journals->post($entry);
                    $reversal = $this->journals->reverse($journal, $date->copy()->addDay(), 'Automatic reversal of month-end revaluation');
                }

                return Revaluation::query()->create(['revaluation_date' => $date->format('Y-m-d'), 'currency_code' => $currency, 'rate' => $rate, 'adjustment' => $total,
                    'journal_id' => $journal?->id, 'reversal_journal_id' => $reversal?->id, 'created_by' => auth()->id()]);
            });
        }
        activity('journals')->event('created')->withProperties(['date' => $date->toDateString(), 'currencies' => count($done)])->log('Exchange revaluation');

        return $done;
    }

    /**
     * Base amount needed so the lines' base value equals currency balance × rate (+ = debit).
     *
     * @param  Builder  $lines
     */
    private function adjustment($lines, string $rate, CarbonInterface $date): string
    {
        $row = $lines->whereDate('line_date', '<=', $date)->selectRaw('COALESCE(SUM(debit - credit), 0) as balance, COALESCE(SUM(COALESCE(base_debit, 0) - COALESCE(base_credit, 0)), 0) as base')->first();
        $target = Decimal::round(Decimal::mul((string) $row->balance, $rate, 8));

        return Decimal::round(Decimal::sub($target, (string) $row->base));
    }

    /** Journals to which a revaluation belongs (for the screen). */
    public function journal(Revaluation $r): ?Journal
    {
        return $r->journal_id ? Journal::query()->find($r->journal_id) : null;
    }
}
