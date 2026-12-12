<?php

namespace App\Modules\Reports\Definitions\Hr;

use App\Modules\Reports\Support\Column;
use App\Modules\Reports\Support\Filter;
use App\Modules\Reports\Support\Report;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;

/** Provident fund per member and month with running balance (X1). */
class ProvidentFundStatement extends Report
{
    public function key(): string
    {
        return 'pf-statement';
    }

    public function title(): string
    {
        return 'Provident fund statement';
    }

    public function group(): string
    {
        return 'HR';
    }

    public function description(): string
    {
        return 'Employee and employer provident fund contributions per month, from posted payrolls, with the running balance per member.';
    }

    public function permissions(): array
    {
        return ['payroll.view', 'salary.view'];
    }

    public function filters(): array
    {
        return [new Filter('employee', 'Member', options: DB::table('pf_members as m')->join('employees as e', 'e.id', '=', 'm.employee_id')->orderBy('e.name')->pluck('e.name', 'e.id')->all())];
    }

    public function columns(): array
    {
        return [
            new Column('employee', 'Member'), new Column('member_no', 'Member no.'), new Column('month', 'Month'),
            new Column('own', 'Own share', 'money', total: true), new Column('employer', 'Employer share', 'money', total: true), new Column('balance', 'Balance', 'money'),
        ];
    }

    protected function build(array $filters): iterable
    {
        $rows = [];
        $running = [];
        $lines = DB::table('payroll_lines as l')->join('employees as e', 'e.id', '=', 'l.employee_id')->leftJoin('pf_members as m', 'm.employee_id', '=', 'l.employee_id')
            ->whereNotNull('l.posted_key')->where(fn ($q) => $q->where('l.pf_employee', '>', 0)->orWhere('l.pf_employer', '>', 0))
            ->when($filters['employee'] ?? null, fn ($q, $id) => $q->where('l.employee_id', $id))
            ->orderBy('e.name')->orderBy('l.month')->get(['l.employee_id', 'e.name', 'm.member_no', 'l.month', 'l.pf_employee', 'l.pf_employer']);
        foreach ($lines as $l) {
            $running[$l->employee_id] = Decimal::add($running[$l->employee_id] ?? '0', Decimal::add((string) $l->pf_employee, (string) $l->pf_employer));
            $rows[] = ['employee' => $l->name, 'member_no' => $l->member_no, 'month' => substr((string) $l->month, 0, 7),
                'own' => $l->pf_employee, 'employer' => $l->pf_employer, 'balance' => $running[$l->employee_id]];
        }

        return $rows;
    }
}
