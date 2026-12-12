<?php

namespace App\Modules\Reports\Definitions\Hr;

use App\Modules\Reports\Support\Column;
use App\Modules\Reports\Support\Filter;
use App\Modules\Reports\Support\Report;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;

/** EOBI / social security contributions per scheme, employee and month (P24): the basis of the monthly returns. */
class Contributions extends Report
{
    public function key(): string
    {
        return 'contributions';
    }

    public function title(): string
    {
        return 'Contributions (EOBI, social security)';
    }

    public function group(): string
    {
        return 'HR';
    }

    public function description(): string
    {
        return 'Employee and employer contributions per scheme, from posted payrolls, with registration numbers.';
    }

    public function permissions(): array
    {
        return ['payroll.view', 'salary.view'];
    }

    public function filters(): array
    {
        return [...$this->dateRange(now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()),
            new Filter('scheme', 'Scheme', options: DB::table('contribution_schemes')->orderBy('code')->pluck('name', 'code')->all())];
    }

    public function columns(): array
    {
        return [
            new Column('month', 'Month'), new Column('scheme', 'Scheme'), new Column('employee', 'Employee'), new Column('registration', 'Registration no.'),
            new Column('base', 'Base', 'money'), new Column('employee_share', 'Employee', 'money', total: true), new Column('employer_share', 'Employer', 'money', total: true),
            new Column('total', 'Total', 'money', total: true),
        ];
    }

    protected function build(array $filters): iterable
    {
        $rows = [];
        $lines = DB::table('payroll_lines as l')->join('employees as e', 'e.id', '=', 'l.employee_id')->whereNotNull('l.posted_key')->whereNotNull('l.statutory')
            ->whereBetween('l.month', [$this->from($filters)?->startOfMonth()->toDateString(), $this->to($filters)?->toDateString()])
            ->orderBy('l.month')->orderBy('e.name')->get(['l.month', 'e.name', 'l.statutory']);
        foreach ($lines as $l) {
            foreach (json_decode((string) $l->statutory, true)['contributions'] ?? [] as $c) {
                if (($filters['scheme'] ?? null) && $c['code'] !== $filters['scheme']) {
                    continue;
                }
                $rows[] = ['month' => substr((string) $l->month, 0, 7), 'scheme' => $c['code'], 'employee' => $l->name, 'registration' => $c['registration_no'],
                    'base' => $c['base'], 'employee_share' => $c['employee'], 'employer_share' => $c['employer'], 'total' => Decimal::add($c['employee'], $c['employer'])];
            }
        }

        return $rows;
    }
}
