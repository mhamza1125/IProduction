<?php

namespace App\Modules\Reports\Definitions\Finance;

use App\Modules\Finance\Models\DimensionValue;
use App\Modules\Reports\Support\Column;
use App\Modules\Reports\Support\Filter;
use App\Modules\Reports\Support\Report;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;

/**
 * Two dimension values side by side, account by account (P11).
 */
class DimensionComparison extends Report
{
    public function key(): string
    {
        return 'dimension-comparison';
    }

    public function title(): string
    {
        return 'Dimension comparison';
    }

    public function group(): string
    {
        return 'Finance';
    }

    public function description(): string
    {
        return 'Income and spending of two departments, product lines or other dimension values, account by account.';
    }

    public function permissions(): array
    {
        return ['ledgers.view', 'profit.view'];
    }

    public function filters(): array
    {
        $values = DimensionValue::query()->with('dimension')->orderBy('dimension_id')->orderBy('code')->get()->mapWithKeys(fn ($v) => [$v->id => $v->dimension->name.': '.$v->code.' '.$v->name])->all();

        return [...$this->dateRange($this->fiscalYearStart()), new Filter('a', 'Value A', options: $values), new Filter('b', 'Value B', options: $values),
            new Filter('currency', 'Currency', options: DB::table('currencies')->where('is_active', true)->pluck('code', 'code')->all(), default: base_currency())];
    }

    public function columns(): array
    {
        return [new Column('code', 'Code'), new Column('account', 'Account'), new Column('a', 'Value A', 'money', total: true), new Column('b', 'Value B', 'money', total: true), new Column('difference', 'A − B', 'money', total: true)];
    }

    protected function build(array $filters): iterable
    {
        $ids = array_filter([(int) ($filters['a'] ?? 0), (int) ($filters['b'] ?? 0)]);
        if ($ids === []) {
            return [];
        }
        $rows = DB::table('journal_lines as l')->join('gl_accounts as a', 'a.id', '=', 'l.gl_account_id')
            ->whereNotExists(fn ($q) => $q->from('journals as jc')->whereColumn('jc.id', 'l.journal_id')->where('jc.is_closing', true)) // year-end closing entries
            ->whereIn('a.type', ['income', 'cost', 'expense'])->where('l.currency_code', $filters['currency'] ?: base_currency())
            ->whereBetween('l.line_date', [$this->from($filters)?->toDateString(), $this->to($filters)?->toDateString()])
            ->where(fn ($q) => $q->whereIn('l.dimension1_id', $ids)->orWhereIn('l.dimension2_id', $ids))
            ->groupBy('a.code', 'a.name')->orderBy('a.code')
            ->get(['a.code', 'a.name',
                DB::raw('SUM(CASE WHEN l.dimension1_id = '.(int) ($filters['a'] ?? 0).' OR l.dimension2_id = '.(int) ($filters['a'] ?? 0).' THEN l.credit - l.debit ELSE 0 END) as a'),
                DB::raw('SUM(CASE WHEN l.dimension1_id = '.(int) ($filters['b'] ?? 0).' OR l.dimension2_id = '.(int) ($filters['b'] ?? 0).' THEN l.credit - l.debit ELSE 0 END) as b')]);

        return $rows->map(fn ($r) => ['code' => $r->code, 'account' => $r->name, 'a' => Decimal::round((string) $r->a), 'b' => Decimal::round((string) $r->b),
            'difference' => Decimal::sub(Decimal::round((string) $r->a), Decimal::round((string) $r->b))])->all();
    }
}
