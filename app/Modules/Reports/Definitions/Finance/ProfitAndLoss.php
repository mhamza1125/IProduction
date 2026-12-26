<?php

namespace App\Modules\Reports\Definitions\Finance;

use App\Modules\Finance\Models\GlAccount;
use App\Modules\Reports\Support\Column;
use App\Modules\Reports\Support\Filter;
use App\Modules\Reports\Support\GlBalances;
use App\Modules\Reports\Support\Report;
use App\Support\Decimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Profit and loss in the usual layout: revenue, cost of sales, gross profit, expenses, net
 * profit, with a comparison column (the same dates a year earlier, or the period before).
 * Year-end closing entries are left out, so a closed year still shows its figures.
 */
class ProfitAndLoss extends Report
{
    public function key(): string
    {
        return 'profit-and-loss';
    }

    public function title(): string
    {
        return 'Profit and loss';
    }

    public function group(): string
    {
        return 'Finance';
    }

    public function description(): string
    {
        return 'Revenue, cost of sales, gross profit, expenses and net profit for a period, with a comparison, in one currency.';
    }

    public function permissions(): array
    {
        return ['ledgers.view', 'profit.view'];
    }

    public function filters(): array
    {
        return [
            ...$this->dateRange($this->fiscalYearStart()),
            new Filter('currency', 'Currency', options: DB::table('currencies')->where('is_active', true)->pluck('code', 'code')->all(), default: base_currency()),
            new Filter('compare', 'Compare with', options: ['previous_year' => 'Same dates a year earlier', 'previous_period' => 'The period before', 'none' => 'No comparison'], default: 'previous_year'),
            new Filter('detail', 'Show', options: ['accounts' => 'Each account', 'groups' => 'Totals by group'], default: 'accounts'),
        ];
    }

    public function columns(): array
    {
        return [
            new Column('section', 'Section'), new Column('code', 'Code', linkKey: 'url'), new Column('account', 'Account'),
            new Column('amount', 'This period', 'money'), new Column('previous', 'Comparison', 'money'),
        ];
    }

    protected function build(array $filters): iterable
    {
        $currency = $filters['currency'] ?: base_currency();
        $from = $this->from($filters)?->toDateString() ?? $this->fiscalYearStart();
        $to = $this->to($filters)?->toDateString() ?? now()->toDateString();
        [$pFrom, $pTo] = self::comparisonPeriod($from, $to, $filters['compare'] ?? 'previous_year');

        $now = GlBalances::between($currency, $from, $to, withClosing: false);
        $before = $pFrom === null ? [] : GlBalances::between($currency, $pFrom, $pTo, withClosing: false);
        $chart = GlBalances::accounts();
        $accounts = $chart->whereIn('type', ['income', 'cost', 'expense'])->where('is_group', false);
        if (($filters['detail'] ?? 'accounts') === 'groups') {
            // Levels: each account's amounts add up into its group under the top-level group.
            [$now, $before, $accounts] = self::toGroups($chart, $accounts, $now, $before);
        }

        $rows = collect();
        $total = [];
        foreach (['income' => 'Revenue', 'cost' => 'Cost of sales', 'expense' => 'Expenses'] as $type => $label) {
            $sign = $type === 'income' ? '-1' : '1'; // revenue is a credit balance
            $sum = ['now' => '0', 'before' => '0'];
            foreach ($accounts->where('type', $type) as $a) {
                $n = Decimal::mul($now[$a->id]['net'] ?? '0', $sign);
                $b = Decimal::mul($before[$a->id]['net'] ?? '0', $sign);
                if (Decimal::isZero($n) && Decimal::isZero($b)) {
                    continue;
                }
                $rows->push(['section' => $label, 'code' => $a->code, 'account' => $a->name, 'url' => $a->is_group ? null : GlBalances::ledgerUrl($a, $currency, $from, $to),
                    'amount' => Decimal::round($n), 'previous' => $pFrom === null ? null : Decimal::round($b)]);
                $sum = ['now' => Decimal::add($sum['now'], $n), 'before' => Decimal::add($sum['before'], $b)];
            }
            $total[$type] = $sum;
            $rows->push(['section' => $label, 'code' => '', 'account' => 'Total '.strtolower($label), 'url' => null, 'amount' => Decimal::round($sum['now']), 'previous' => $pFrom === null ? null : Decimal::round($sum['before'])]);
            if ($type === 'cost') {
                $rows->push(['section' => 'Gross profit', 'code' => '', 'account' => 'Gross profit', 'url' => null,
                    'amount' => Decimal::round(Decimal::sub($total['income']['now'], $sum['now'])),
                    'previous' => $pFrom === null ? null : Decimal::round(Decimal::sub($total['income']['before'], $sum['before']))]);
            }
        }
        $net = fn (string $k) => Decimal::round(Decimal::sub(Decimal::sub($total['income'][$k], $total['cost'][$k]), $total['expense'][$k]));
        $rows->push(['section' => 'Result', 'code' => '', 'account' => 'Net profit', 'url' => null, 'amount' => $net('now'), 'previous' => $pFrom === null ? null : $net('before')]);

        return $rows;
    }

    /**
     * Balances moved onto each account's group (level 1), for "Totals by group".
     *
     * @param  Collection<int, GlAccount>  $chart
     * @param  Collection<int, GlAccount>  $accounts
     * @param  array<int, array{debit: string, credit: string, net: string}>  $now
     * @param  array<int, array{debit: string, credit: string, net: string}>  $before
     * @return array{0: array<int, array{net: string}>, 1: array<int, array{net: string}>, 2: Collection<int, GlAccount>}
     */
    public static function toGroups($chart, $accounts, array $now, array $before): array
    {
        $rep = GlBalances::representatives($chart);
        $n = $b = [];
        $shown = [];
        foreach ($accounts as $a) {
            $r = $rep[$a->id];
            $shown[$r->id] = $r;
            $n[$r->id]['net'] = Decimal::add($n[$r->id]['net'] ?? '0', $now[$a->id]['net'] ?? '0');
            $b[$r->id]['net'] = Decimal::add($b[$r->id]['net'] ?? '0', $before[$a->id]['net'] ?? '0');
        }

        return [$n, $b, collect($shown)->sortBy('code')->values()];
    }

    /** @return array{0: string|null, 1: string|null} */
    public static function comparisonPeriod(string $from, string $to, string $mode): array
    {
        $f = Carbon::parse($from);
        $t = Carbon::parse($to);

        return match ($mode) {
            'previous_year' => [$f->copy()->subYear()->toDateString(), $t->copy()->subYear()->toDateString()],
            'previous_period' => [$f->copy()->subDays($f->diffInDays($t) + 1)->toDateString(), $f->copy()->subDay()->toDateString()],
            default => [null, null],
        };
    }

    public function note(): ?string
    {
        return 'Year-end closing entries are left out. Without FX accounting, foreign income reaches '.base_currency().' only when converted (Foreign Receipts Realized); choose a currency to see its own figures.';
    }
}
