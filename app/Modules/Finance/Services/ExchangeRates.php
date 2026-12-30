<?php

namespace App\Modules\Finance\Services;

use App\Modules\Core\Models\Currency;
use App\Modules\Core\Services\Settings;
use App\Modules\Finance\Models\ExchangeRate;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use App\Support\Format;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Exchange rates (P8): entered by hand or imported from a CSV file
 * (currency,date,rate), offline. A document uses the latest rate on or before
 * its date unless a rate is chosen for it (permission exchange_rates.override).
 *
 * FX accounting (setting `finance.fx_accounting`, off by default) records
 * base-currency amounts on every journal line, realizes exchange gains and
 * losses on settlement and conversion, and revalues open balances at month
 * end. Off, foreign-currency books are kept as before (no rates).
 */
class ExchangeRates
{
    public function __construct(private readonly Settings $settings) {}

    public function enabled(): bool
    {
        return (bool) $this->settings->get('finance.fx_accounting', false);
    }

    /** Base units per 1 unit of the currency on the date (latest rate on or before it), or null. */
    public function rateOn(string $currency, CarbonInterface $date): ?string
    {
        if ($currency === base_currency()) {
            return '1';
        }
        $rate = ExchangeRate::query()->where('currency_code', $currency)->whereDate('rate_date', '<=', $date)->orderByDesc('rate_date')->value('rate');

        return $rate === null ? null : (string) $rate;
    }

    public function requireRate(string $currency, CarbonInterface $date): string
    {
        return $this->rateOn($currency, $date) ?? throw new DocumentException("No exchange rate for {$currency} on or before ".Format::date($date).'. Type the rate on the document, or add it in Finance › Finance Setup › Exchange rates.');
    }

    public function set(string $currency, CarbonInterface $date, string $rate, string $source = 'manual'): ExchangeRate
    {
        if ($currency === base_currency()) {
            throw new DocumentException('The base currency has no exchange rate.');
        }
        if (! Currency::query()->where('code', $currency)->exists()) {
            throw new DocumentException("Unknown currency {$currency}.");
        }
        if (! is_numeric($rate) || Decimal::compare($rate, '0') <= 0) {
            throw new DocumentException('A rate must be above zero.');
        }

        return ExchangeRate::query()->updateOrCreate(['currency_code' => $currency, 'rate_date' => $date->format('Y-m-d')],
            ['rate' => Decimal::round($rate, 8), 'source' => $source, 'created_by' => auth()->id()]);
    }

    /**
     * Fills base-currency amounts on journals posted while FX accounting was off, using the
     * rate on each journal's date (rounding difference on the largest line). Journals are
     * otherwise unchanged. Returns the currency/date pairs that still need a rate.
     *
     * @return array{filled: int, missing: list<string>}
     */
    public function backfill(): array
    {
        $filled = 0;
        $missing = [];
        DB::transaction(function () use (&$filled, &$missing) {
            $base = base_currency();
            // The rate on each journal's date: 1 for the base currency, else the latest rate on or before it.
            $rate = '(SELECT r.rate FROM exchange_rates r WHERE r.currency_code = journals.currency_code AND r.rate_date <= journals.journal_date ORDER BY r.rate_date DESC LIMIT 1)';
            $missing = DB::table('journals')->whereNull('exchange_rate')->where('currency_code', '!=', $base)->whereRaw("{$rate} IS NULL")
                ->orderBy('journal_date')->get(['currency_code', 'journal_date'])
                ->map(fn ($j) => $j->currency_code.' on or before '.substr((string) $j->journal_date, 0, 10))->unique()->values()->all();

            // Set-based, so even a large ledger is valued in one short request (no row-by-row loop).
            $ids = DB::table('journals')->whereNull('exchange_rate')->where(fn ($q) => $q->where('currency_code', $base)->orWhereRaw("{$rate} IS NOT NULL"))->pluck('id');
            foreach ($ids->chunk(1000) as $chunk) {
                $list = $chunk->all();
                DB::table('journals')->whereIn('id', $list)->where('currency_code', $base)->update(['exchange_rate' => 1]);
                DB::table('journals')->whereIn('id', $list)->where('currency_code', '!=', $base)->update(['exchange_rate' => DB::raw("ROUND({$rate}, 8)")]);
                DB::table('journal_lines')->join('journals', 'journals.id', '=', 'journal_lines.journal_id')->whereIn('journal_lines.journal_id', $list)
                    ->update(['journal_lines.base_debit' => DB::raw('ROUND(journal_lines.debit * journals.exchange_rate, 2)'), 'journal_lines.base_credit' => DB::raw('ROUND(journal_lines.credit * journals.exchange_rate, 2)')]);

                // Rounding: a journal whose base amounts do not balance takes the difference on its largest line.
                $uneven = DB::table('journal_lines')->whereIn('journal_id', $list)->groupBy('journal_id')
                    ->havingRaw('SUM(base_debit) <> SUM(base_credit)')->get(['journal_id', DB::raw('SUM(base_debit) - SUM(base_credit) AS diff')]);
                foreach ($uneven as $u) {
                    $diff = (string) $u->diff;
                    $side = Decimal::isNegative($diff) ? 'base_credit' : 'base_debit';
                    $line = DB::table('journal_lines')->where('journal_id', $u->journal_id)->orderByDesc($side)->first(['id', $side]);
                    DB::table('journal_lines')->where('id', $line->id)->update([$side => Decimal::sub((string) $line->{$side}, ltrim($diff, '-'))]);
                }
                $filled += count($list);
            }
        });

        return ['filled' => $filled, 'missing' => array_values($missing)];
    }

    /** Turns FX accounting on after filling base amounts on earlier journals; refuses while rates are missing. */
    public function enable(): int
    {
        $result = $this->backfill();
        if ($result['missing'] !== []) {
            throw new DocumentException('Add exchange rates first for: '.implode(', ', array_slice($result['missing'], 0, 10)).(count($result['missing']) > 10 ? '…' : '').'.');
        }
        $this->settings->set('finance.fx_accounting', true);
        activity('settings')->event('updated')->withProperties(['attributes' => ['finance.fx_accounting' => true, 'backfilled' => $result['filled']]])->log('Turned on FX accounting');

        return $result['filled'];
    }

    /**
     * Imports a CSV file with the columns currency,date,rate (header row; date as YYYY-MM-DD).
     *
     * @return array{saved: int, errors: list<string>}
     */
    public function import(string $path): array
    {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new DocumentException('The file cannot be read.');
        }
        $header = array_map(fn ($h) => strtolower(trim((string) $h, " \t\n\r\0\x0B\xEF\xBB\xBF")), (array) fgetcsv($handle));
        if (array_diff(['currency', 'date', 'rate'], $header) !== []) {
            fclose($handle);
            throw new DocumentException('The file needs the columns currency, date and rate.');
        }
        $saved = 0;
        $errors = [];
        $line = 1;
        DB::transaction(function () use ($handle, $header, &$saved, &$errors, &$line) {
            while (($row = fgetcsv($handle)) !== false) {
                $line++;
                if ($row === [null] || count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                    continue;
                }
                $data = array_combine($header, array_pad($row, count($header), null));
                try {
                    $date = Carbon::createFromFormat('!Y-m-d', trim((string) $data['date']));
                    if ($date === null) {
                        throw new DocumentException('the date must be YYYY-MM-DD');
                    }
                    $this->set(strtoupper(trim((string) $data['currency'])), $date, trim((string) $data['rate']), 'import');
                    $saved++;
                } catch (\Throwable $e) {
                    $errors[] = "Line {$line}: ".($e instanceof DocumentException ? $e->getMessage() : 'the date must be YYYY-MM-DD');
                }
            }
        });
        fclose($handle);
        activity('settings')->event('created')->withProperties(['attributes' => ['saved' => $saved, 'errors' => count($errors)]])->log('Imported exchange rates');

        return ['saved' => $saved, 'errors' => $errors];
    }
}
