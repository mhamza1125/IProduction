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
            foreach (DB::table('journals')->whereNull('exchange_rate')->orderBy('id')->get(['id', 'currency_code', 'journal_date']) as $j) {
                $rate = $this->rateOn($j->currency_code, Carbon::parse($j->journal_date));
                if ($rate === null) {
                    $missing[$j->currency_code.' '.$j->journal_date] = $j->currency_code.' on or before '.$j->journal_date;

                    continue;
                }
                $lines = DB::table('journal_lines')->where('journal_id', $j->id)->get(['id', 'debit', 'credit']);
                $base = [];
                $diff = '0';
                foreach ($lines as $l) {
                    $bd = Decimal::round(Decimal::mul((string) $l->debit, $rate, 8));
                    $bc = Decimal::round(Decimal::mul((string) $l->credit, $rate, 8));
                    $base[$l->id] = [$bd, $bc];
                    $diff = Decimal::add($diff, Decimal::sub($bd, $bc));
                }
                if (! Decimal::isZero($diff)) {
                    $side = Decimal::isNegative($diff) ? 1 : 0;
                    $largest = collect($base)->sortByDesc(fn ($b) => (float) $b[$side])->keys()->first();
                    $base[$largest][$side] = Decimal::sub($base[$largest][$side], ltrim($diff, '-'));
                }
                foreach ($base as $id => [$bd, $bc]) {
                    DB::table('journal_lines')->where('id', $id)->update(['base_debit' => $bd, 'base_credit' => $bc]);
                }
                DB::table('journals')->where('id', $j->id)->update(['exchange_rate' => Decimal::round($rate, 8)]);
                $filled++;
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
