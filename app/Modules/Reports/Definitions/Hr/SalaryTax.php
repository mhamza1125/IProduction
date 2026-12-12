<?php

namespace App\Modules\Reports\Definitions\Hr;

use App\Modules\Reports\Support\Column;
use App\Modules\Reports\Support\Report;
use Illuminate\Support\Facades\DB;

/** Income tax withheld from salaries per employee and month (P24): the basis of the withholding statement. */
class SalaryTax extends Report
{
    public function key(): string
    {
        return 'salary-tax';
    }

    public function title(): string
    {
        return 'Salary tax withheld';
    }

    public function group(): string
    {
        return 'HR';
    }

    public function description(): string
    {
        return 'Taxable pay and income tax withheld per employee and month, from posted payrolls.';
    }

    public function permissions(): array
    {
        return ['payroll.view', 'salary.view'];
    }

    public function filters(): array
    {
        return $this->dateRange(now()->startOfYear()->toDateString(), now()->endOfMonth()->toDateString());
    }

    public function columns(): array
    {
        $first = regional()->pack()->taxIdFields('employee')[0] ?? null;
        $idLabel = $first !== null ? $first->label : 'Tax ID';

        return [
            new Column('month', 'Month'), new Column('employee', 'Employee'), new Column('code', 'Code'), new Column('tax_id', $idLabel),
            new Column('taxable', 'Taxable pay', 'money', total: true), new Column('tax', 'Income tax', 'money', total: true),
        ];
    }

    protected function build(array $filters): iterable
    {
        $first = regional()->pack()->taxIdFields('employee')[0] ?? null;
        $idKey = $first?->key;

        return DB::table('payroll_lines as l')->join('employees as e', 'e.id', '=', 'l.employee_id')->whereNotNull('l.posted_key')
            ->whereBetween('l.month', [$this->from($filters)?->startOfMonth()->toDateString(), $this->to($filters)?->toDateString()])
            ->where('l.taxable_income', '>', 0)->orderBy('l.month')->orderBy('e.name')
            ->get(['l.month', 'e.name', 'e.code', 'e.tax_ids', 'l.taxable_income', 'l.income_tax'])
            ->map(fn ($r) => ['month' => substr((string) $r->month, 0, 7), 'employee' => $r->name, 'code' => $r->code,
                'tax_id' => $idKey ? (json_decode((string) $r->tax_ids, true)[$idKey] ?? null) : null, 'taxable' => $r->taxable_income, 'tax' => $r->income_tax]);
    }
}
