<?php

namespace App\Modules\Reports\Definitions\Finance;

use App\Modules\Core\Services\FiscalYear;
use App\Modules\Reports\Support\Column;
use App\Modules\Reports\Support\Filter;
use App\Modules\Reports\Support\GlBalances;
use App\Modules\Reports\Support\Report;
use App\Support\Decimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class BalanceSheet extends Report
{
    public function key(): string
    {
        return 'balance-sheet';
    }

    public function title(): string
    {
        return 'Balance sheet';
    }

    public function group(): string
    {
        return 'Finance';
    }

    public function description(): string
    {
        return 'Assets, liabilities and equity as of a date, in one currency.';
    }

    public function permissions(): array
    {
        return ['ledgers.view', 'profit.view'];
    }

    public function filters(): array
    {
        return [
            new Filter('to', 'As of', 'date', default: now()->toDateString()),
            new Filter('currency', 'Currency', options: DB::table('currencies')->where('is_active', true)->pluck('code', 'code')->all(), default: base_currency()),
            new Filter('compare', 'Compare with', options: ['previous_year' => 'Same date a year earlier', 'year_end' => 'End of the previous fiscal year', 'none' => 'No comparison'], default: 'previous_year'),
            new Filter('detail', 'Show', options: ['accounts' => 'Each account', 'groups' => 'Totals by group'], default: 'accounts'),
        ];
    }

    public function columns(): array
    {
        return [
            new Column('section', 'Section'), new Column('code', 'Code', linkKey: 'url'), new Column('account', 'Account'),
            new Column('amount', 'This date', 'money'), new Column('previous', 'Comparison', 'money'),
        ];
    }

    protected function build(array $filters): iterable
    {
        $currency = $filters['currency'] ?: base_currency();
        $to = $this->to($filters)?->toDateString() ?? now()->toDateString();
        $compareTo = match ($filters['compare'] ?? 'previous_year') {
            'previous_year' => Carbon::parse($to)->subYear()->toDateString(),
            'year_end' => app(FiscalYear::class)->start(Carbon::parse($to))->subDay()->toDateString(),
            default => null,
        };
        $now = GlBalances::between($currency, null, $to);
        $before = $compareTo === null ? [] : GlBalances::between($currency, null, $compareTo);
        $chart = GlBalances::accounts();
        $accounts = $chart->filter(fn ($a) => isset($now[$a->id]) || isset($before[$a->id]));
        if (($filters['detail'] ?? 'accounts') === 'groups') {
            // Levels: each account's balance adds up into its group under the top-level group.
            [$now, $before, $accounts] = ProfitAndLoss::toGroups($chart, $accounts, $now, $before);
        }

        $net = fn (array $balances, $list, string $sign) => Decimal::mul(Decimal::sum($list->map(fn ($a) => $balances[$a->id]['net'] ?? '0')->all()), $sign);
        $isAsset = fn ($a) => in_array($a->type, ['asset', 'clearing'], true);
        $pl = $accounts->whereIn('type', ['income', 'cost', 'expense']);
        $rows = collect();
        $push = function (string $section, $a, string $sign) use (&$rows, $now, $before, $compareTo, $currency, $to) {
            $n = Decimal::mul($now[$a->id]['net'] ?? '0', $sign);
            $b = Decimal::mul($before[$a->id]['net'] ?? '0', $sign);
            if (Decimal::isZero($n) && Decimal::isZero($b)) {
                return;
            }
            $rows->push(['section' => $section, 'code' => $a->code, 'account' => $a->name, 'url' => $a->is_group ? null : GlBalances::ledgerUrl($a, $currency, null, $to),
                'amount' => Decimal::round($n), 'previous' => $compareTo === null ? null : Decimal::round($b)]);
        };
        $subtotal = fn (string $section, string $label, $list, string $sign) => $rows->push(['section' => $section, 'code' => '', 'account' => $label, 'url' => null,
            'amount' => Decimal::round($net($now, $list, $sign)), 'previous' => $compareTo === null ? null : Decimal::round($net($before, $list, $sign))]);

        // Assets and liabilities in current and non-current groups, each with a subtotal.
        $groups = [
            ['Assets', 'Current assets', $accounts->filter(fn ($a) => $isAsset($a) && $a->term !== 'non_current'), '1'],
            ['Assets', 'Non-current assets', $accounts->filter(fn ($a) => $isAsset($a) && $a->term === 'non_current'), '1'],
            ['Liabilities', 'Current liabilities', $accounts->filter(fn ($a) => $a->type === 'liability' && $a->term !== 'non_current'), '-1'],
            ['Liabilities', 'Non-current liabilities', $accounts->filter(fn ($a) => $a->type === 'liability' && $a->term === 'non_current'), '-1'],
        ];
        foreach (['Assets', 'Liabilities'] as $section) {
            foreach (array_filter($groups, fn ($g) => $g[0] === $section) as [, $label, $list, $sign]) {
                if ($list->isEmpty()) {
                    continue;
                }
                foreach ($list as $a) {
                    $push($label, $a, $sign);
                }
                $subtotal($label, 'Total '.strtolower($label), $list, $sign);
            }
            $subtotal($section, 'Total '.strtolower($section), $section === 'Assets' ? $accounts->filter($isAsset) : $accounts->where('type', 'liability'), $section === 'Assets' ? '1' : '-1');
        }

        $equity = $accounts->where('type', 'equity');
        foreach ($equity as $a) {
            $push('Equity', $a, '-1');
        }
        // The profit of years not yet closed to Retained Earnings (income and expense balances).
        $subtotal('Equity', 'Profit not yet closed', $pl, '-1');
        $subtotal('Equity', 'Total equity', $equity->merge($pl), '-1');
        $subtotal('Equity', 'Total liabilities and equity', $accounts->where('type', 'liability')->merge($equity)->merge($pl), '-1');

        return $rows;
    }
}
