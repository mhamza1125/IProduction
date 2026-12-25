<?php

namespace App\Modules\Reports\Definitions\Finance;

use App\Modules\Reports\Support\Column;
use App\Modules\Reports\Support\Report;
use Illuminate\Support\Facades\DB;

class ExpenseReport extends Report
{
    public function key(): string
    {
        return 'expenses';
    }

    public function title(): string
    {
        return 'Expense report';
    }

    public function group(): string
    {
        return 'Finance';
    }

    public function description(): string
    {
        return 'Expenses by head for a period ('.base_currency().').';
    }

    public function permissions(): array
    {
        // Company expenses: finance staff, not everyone who can see a party ledger.
        return ['ledgers.view', 'expenses.view'];
    }

    public function filters(): array
    {
        return [...$this->dateRange()];
    }

    public function columns(): array
    {
        return [
            new Column('code', 'Code'), new Column('head', 'Expense head'), new Column('amount', 'Amount ('.base_currency().')', 'money', total: true),
        ];
    }

    protected function build(array $filters): iterable
    {
        return DB::table('journal_lines as l')->join('gl_accounts as a', 'a.id', '=', 'l.gl_account_id')
            ->whereNotExists(fn ($q) => $q->from('journals as jc')->whereColumn('jc.id', 'l.journal_id')->where('jc.is_closing', true)) // year-end closing entries
            ->where('a.type', 'expense')->where('l.currency_code', base_currency())
            ->whereBetween('l.line_date', [$this->from($filters)?->toDateString(), $this->to($filters)?->toDateString()])
            ->groupBy('a.code', 'a.name')->orderBy('a.code')
            ->get(['a.code', 'a.name as head', DB::raw('SUM(l.debit) - SUM(l.credit) as amount')])->map(fn ($r) => (array) $r);
    }
}
