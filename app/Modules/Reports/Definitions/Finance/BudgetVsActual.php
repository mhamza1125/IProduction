<?php

namespace App\Modules\Reports\Definitions\Finance;

use App\Modules\Finance\Models\Budget;
use App\Modules\Finance\Models\BudgetLine;
use App\Modules\Finance\Models\DimensionValue;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Services\Budgets;
use App\Modules\Reports\Support\Column;
use App\Modules\Reports\Support\Filter;
use App\Modules\Reports\Support\Report;
use App\Support\Decimal;

/**
 * Budget vs actual by account (X6): the chosen month and the year to date,
 * with the variance (actual − budget) and actual as % of budget. Actuals are
 * posted journal lines in base currency; each account links to its ledger.
 */
class BudgetVsActual extends Report
{
    public function key(): string
    {
        return 'budget-vs-actual';
    }

    public function title(): string
    {
        return 'Budget vs actual';
    }

    public function group(): string
    {
        return 'Finance';
    }

    public function description(): string
    {
        return 'Budget and actual by account for a month and the year to date, with the difference (actual − budget) and actual as a percentage of budget. Only budgeted accounts are listed.';
    }

    public function permissions(): array
    {
        return ['budgets.view', 'ledgers.view'];
    }

    public function filters(): array
    {
        $active = app(Budgets::class)->active(now());
        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $months[(string) $m] = __('Month :n', ['n' => $m]).($active ? ' · '.$active->year_start->copy()->addMonthsNoOverflow($m - 1)->format('M Y') : '');
        }

        return [
            new Filter('budget', 'Budget', options: Budget::query()->orderByDesc('year_start')->orderBy('code')->get()->mapWithKeys(fn (Budget $b) => [$b->id => $b->code.($b->is_active ? ' ('.__('active').')' : '')])->all(), default: $active ? (string) $active->id : null),
            new Filter('month', 'Up to month', options: $months, default: $active ? (string) max(1, min(12, app(Budgets::class)->monthIndex($active, now()))) : '12'),
            new Filter('dimension1', 'Dimension 1', options: DimensionValue::query()->whereHas('dimension', fn ($d) => $d->where('slot', 1))->orderBy('code')->pluck('code', 'id')->all()),
            new Filter('dimension2', 'Dimension 2', options: DimensionValue::query()->whereHas('dimension', fn ($d) => $d->where('slot', 2))->orderBy('code')->pluck('code', 'id')->all()),
        ];
    }

    public function columns(): array
    {
        return [
            new Column('account', 'Account', linkKey: 'url'), new Column('type', 'Type'),
            new Column('m_budget', 'Month budget', 'money', total: true), new Column('m_actual', 'Month actual', 'money', total: true),
            new Column('m_variance', 'Month difference', 'money', total: true), new Column('m_pct', 'Month %'),
            new Column('y_budget', 'YTD budget', 'money', total: true), new Column('y_actual', 'YTD actual', 'money', total: true),
            new Column('y_variance', 'YTD difference', 'money', total: true), new Column('y_pct', 'YTD %'),
        ];
    }

    protected function build(array $filters): iterable
    {
        $budget = Budget::query()->find((int) ($filters['budget'] ?? 0));
        if ($budget === null) {
            return [];
        }
        $month = max(1, min(12, (int) ($filters['month'] ?? 12)));
        $d1 = ($filters['dimension1'] ?? null) ? (int) $filters['dimension1'] : null;
        $d2 = ($filters['dimension2'] ?? null) ? (int) $filters['dimension2'] : null;
        $actuals = app(Budgets::class)->actualsByMonth($budget, $d1, $d2);
        $from = $budget->year_start->toDateString();
        $to = $budget->year_start->copy()->addMonthsNoOverflow($month - 1)->endOfMonth()->toDateString();

        return $budget->lines()->with('account')->when($d1, fn ($q) => $q->where('dimension1_id', $d1))->when($d2, fn ($q) => $q->where('dimension2_id', $d2))->get()
            ->groupBy('gl_account_id')
            ->map(function ($lines, $accountId) use ($actuals, $month, $from, $to) {
                /** @var BudgetLine $first */
                $first = $lines->first();
                $mBudget = Decimal::sum($lines->map(fn (BudgetLine $l) => $l->sumMonths($month, $month)));
                $yBudget = Decimal::sum($lines->map(fn (BudgetLine $l) => $l->sumMonths(1, $month)));
                $mActual = Decimal::round($actuals[(string) $accountId][$month] ?? '0');
                $yActual = '0';
                for ($i = 1; $i <= $month; $i++) {
                    $yActual = Decimal::add($yActual, $actuals[(string) $accountId][$i] ?? '0');
                }

                return [
                    'account' => $first->account->code.' '.$first->account->name, 'type' => __(GlAccount::TYPES[$first->account->type] ?? $first->account->type),
                    'url' => route('finance.ledgers', ['type' => 'gl', 'id' => $accountId, 'from' => $from, 'to' => $to]),
                    'code' => $first->account->code,
                    'm_budget' => $mBudget, 'm_actual' => $mActual, 'm_variance' => Decimal::sub($mActual, $mBudget), 'm_pct' => self::pct($mActual, $mBudget),
                    'y_budget' => $yBudget, 'y_actual' => $yActual, 'y_variance' => Decimal::sub($yActual, $yBudget), 'y_pct' => self::pct($yActual, $yBudget),
                ];
            })->sortBy('code')->values();
    }

    private static function pct(string $actual, string $budget): string
    {
        return Decimal::isZero($budget) ? '' : Decimal::round(Decimal::div(Decimal::mul($actual, '100', 6), $budget, 6), 1).'%';
    }
}
