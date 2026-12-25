<?php

namespace App\Modules\Reports\Definitions\Finance;

use App\Modules\Finance\Services\AccountTree;
use App\Modules\Reports\Support\Column;
use App\Modules\Reports\Support\Filter;
use App\Modules\Reports\Support\GlBalances;
use App\Modules\Reports\Support\Report;
use App\Support\Decimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Trial balance in the established layout: opening balance, the period's debits and credits,
 * and closing balance, each as Dr / Cr, for the chart's tree (groups add up the accounts under
 * them), in one currency. Defaults to the fiscal year to date.
 */
class TrialBalance extends Report
{
    public function key(): string
    {
        return 'trial-balance';
    }

    public function title(): string
    {
        return 'Trial balance';
    }

    public function group(): string
    {
        return 'Finance';
    }

    public function description(): string
    {
        return 'Opening, period and closing debits and credits of every account, by level of the chart, in one currency.';
    }

    public function permissions(): array
    {
        // Income and expense balances add up to the profit: same rule as the P&L.
        return ['ledgers.view', 'profit.view'];
    }

    public function filters(): array
    {
        return [
            ...$this->dateRange($this->fiscalYearStart(), now()->toDateString()),
            new Filter('currency', 'Currency', options: DB::table('currencies')->where('is_active', true)->pluck('code', 'code')->all(), default: base_currency()),
            new Filter('level', 'Levels', options: ['' => 'All levels', '1' => 'Level 1', '2' => 'Levels 1–2', '3' => 'Levels 1–3'], default: ''),
            new Filter('zero', 'Zero balances', options: ['hide' => 'Hide', 'show' => 'Show'], default: 'hide'),
        ];
    }

    public function columns(): array
    {
        return [
            new Column('code', 'Code', linkKey: 'url'), new Column('account', 'Account'),
            new Column('opening_dr', 'Opening Dr', 'money'), new Column('opening_cr', 'Opening Cr', 'money'),
            new Column('period_dr', 'Period Dr', 'money'), new Column('period_cr', 'Period Cr', 'money'),
            new Column('closing_dr', 'Closing Dr', 'money'), new Column('closing_cr', 'Closing Cr', 'money'),
        ];
    }

    protected function build(array $filters): iterable
    {
        $currency = $filters['currency'] ?: base_currency();
        $from = $this->from($filters)?->toDateString() ?? $this->fiscalYearStart();
        $to = $this->to($filters)?->toDateString() ?? now()->toDateString();
        $dayBefore = Carbon::parse($from)->subDay()->toDateString();
        $maxDepth = ($filters['level'] ?? '') === '' ? null : (int) $filters['level'] - 1;

        $opening = GlBalances::between($currency, null, $dayBefore);
        $period = GlBalances::between($currency, $from, $to);
        $amounts = [];
        foreach (array_unique([...array_keys($opening), ...array_keys($period)]) as $id) {
            $o = $opening[$id]['net'] ?? '0';
            $amounts[$id] = ['opening' => $o, 'pd' => $period[$id]['debit'] ?? '0', 'pc' => $period[$id]['credit'] ?? '0',
                'closing' => Decimal::add($o, $period[$id]['net'] ?? '0')];
        }
        $accounts = GlBalances::accounts();
        $totals = app(AccountTree::class)->rollUp($accounts, $amounts);

        $dr = fn (string $net) => Decimal::compare($net, '0') > 0 ? Decimal::round($net) : null;
        $cr = fn (string $net) => Decimal::isNegative($net) ? Decimal::round(ltrim($net, '-')) : null;
        $rows = [];
        $sum = ['opening_dr' => '0', 'opening_cr' => '0', 'period_dr' => '0', 'period_cr' => '0', 'closing_dr' => '0', 'closing_cr' => '0'];
        foreach (GlBalances::tree($accounts) as ['account' => $a, 'depth' => $depth]) {
            if ($maxDepth !== null && $depth > $maxDepth) {
                continue;
            }
            $t = $totals[$a->id] ?? ['opening' => '0', 'pd' => '0', 'pc' => '0', 'closing' => '0'];
            if (($filters['zero'] ?? 'hide') !== 'show' && Decimal::isZero($t['opening']) && Decimal::isZero($t['pd']) && Decimal::isZero($t['pc'])) {
                continue;
            }
            // A group cut off at the chosen level shows its total like an account.
            $leaf = ! $a->is_group || ($maxDepth !== null && $depth === $maxDepth);
            $row = [
                'code' => $a->code, 'account' => str_repeat('  ', $depth).$a->name.($a->is_group ? ' (group)' : ''),
                'url' => $a->is_group ? null : GlBalances::ledgerUrl($a, $currency, $from, $to),
                'opening_dr' => $dr($t['opening']), 'opening_cr' => $cr($t['opening']),
                'period_dr' => Decimal::isZero($t['pd']) ? null : Decimal::round($t['pd']), 'period_cr' => Decimal::isZero($t['pc']) ? null : Decimal::round($t['pc']),
                'closing_dr' => $dr($t['closing']), 'closing_cr' => $cr($t['closing']),
            ];
            $rows[] = $row;
            // Totals add only the accounts at the bottom of what is shown, so groups are not counted twice
            // (a group that took postings before it became a group adds its own part).
            $own = $amounts[$a->id] ?? null;
            $counted = $leaf ? $t : ($own ?? null);
            if ($counted !== null) {
                foreach (['opening_dr' => $dr($counted['opening']), 'opening_cr' => $cr($counted['opening']), 'period_dr' => $counted['pd'], 'period_cr' => $counted['pc'],
                    'closing_dr' => $dr($counted['closing']), 'closing_cr' => $cr($counted['closing'])] as $k => $v) {
                    $sum[$k] = Decimal::add($sum[$k], (string) ($v ?? '0'));
                }
            }
        }
        $rows[] = ['code' => '', 'account' => 'Total', 'url' => null] + array_map(fn ($v) => Decimal::round($v), $sum);

        return $rows;
    }

    public function note(): ?string
    {
        return 'Each currency is a separate trial balance; with FX accounting on, use "Trial balance (base currency)" for all currencies together. Debit and credit totals agree in every column pair.';
    }
}
