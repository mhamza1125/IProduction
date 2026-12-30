<?php

namespace App\Modules\Reports\Definitions\Finance;

use App\Modules\Finance\Models\Dimension;
use App\Modules\Reports\Support\Column;
use App\Modules\Reports\Support\Filter;
use App\Modules\Reports\Support\Report;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;

/**
 * Profit and loss by dimension value (P11): income, cost, expenses and profit
 * for each value of the chosen dimension, plus "(none)" for lines without one,
 * so the rows add up to the whole profit and loss.
 */
class ProfitByDimension extends Report
{
    public function key(): string
    {
        return 'profit-by-dimension';
    }

    public function title(): string
    {
        return 'Profit and loss by dimension';
    }

    public function group(): string
    {
        return 'Finance';
    }

    public function description(): string
    {
        return 'Income, cost, expenses and profit for each department, product line or other dimension value.';
    }

    public function permissions(): array
    {
        return ['ledgers.view', 'profit.view'];
    }

    public function filters(): array
    {
        $dims = Dimension::query()->orderBy('slot')->pluck('name', 'slot')->all();

        return [...$this->dateRange($this->fiscalYearStart()),
            new Filter('slot', 'Dimension', options: $dims ?: [1 => 'Dimension 1'], default: '1'),
            new Filter('currency', 'Currency', options: DB::table('currencies')->where('is_active', true)->pluck('code', 'code')->all(), default: base_currency())];
    }

    public function columns(): array
    {
        return [new Column('value', 'Value'), new Column('income', 'Income', 'money', total: true), new Column('cost', 'Cost', 'money', total: true),
            new Column('expense', 'Expenses', 'money', total: true), new Column('profit', 'Profit', 'money', total: true)];
    }

    protected function build(array $filters): iterable
    {
        $slot = ($filters['slot'] ?? '1') === '2' ? 2 : 1;
        $col = 'l.dimension'.$slot.'_id';
        $rows = DB::table('journal_lines as l')->join('gl_accounts as a', 'a.id', '=', 'l.gl_account_id')
            ->whereNotExists(fn ($q) => $q->from('journals as jc')->whereColumn('jc.id', 'l.journal_id')->where('jc.is_closing', true)) // year-end closing entries
            ->leftJoin('dimension_values as v', 'v.id', '=', $col)
            ->whereIn('a.type', ['income', 'cost', 'expense'])->where('l.currency_code', $filters['currency'] ?: base_currency())
            ->whereBetween('l.line_date', [$this->from($filters)?->toDateString(), $this->to($filters)?->toDateString()])
            ->groupBy('v.id', 'v.code', 'v.name', 'a.type')
            ->get(['v.id', 'v.code', 'v.name', 'a.type', DB::raw('SUM(l.credit) - SUM(l.debit) as net')]);

        $out = [];
        foreach ($rows as $r) {
            $key = $r->id === null ? 'zzz' : (string) $r->code;
            $out[$key] ??= ['value' => $r->id === null ? '(none)' : $r->code.' '.$r->name, 'income' => '0', 'cost' => '0', 'expense' => '0', 'profit' => '0'];
            $net = Decimal::round((string) $r->net);
            // Income as a positive amount, cost and expenses as positive amounts; profit = income − cost − expenses.
            $out[$key][$r->type] = Decimal::add($out[$key][$r->type], $r->type === 'income' ? $net : Decimal::mul($net, '-1'));
            $out[$key]['profit'] = Decimal::add($out[$key]['profit'], $net);
        }
        ksort($out);

        return array_values($out);
    }
}
