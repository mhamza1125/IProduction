<?php

namespace App\Modules\Reports\Definitions\Hr;

use App\Modules\Reports\Support\Column;
use App\Modules\Reports\Support\Filter;
use App\Modules\Reports\Support\Report;
use App\Support\Decimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Salary sheet (salary register) for a month: every employee's pay, allowances, deductions and
 * net, grouped by department with a subtotal for each and a grand total.
 */
class SalarySheet extends Report
{
    private const AMOUNTS = ['basic', 'overtime', 'allowances', 'attendance', 'deductions', 'statutory', 'recoveries', 'net'];

    public function key(): string
    {
        return 'salary-sheet';
    }

    public function title(): string
    {
        return 'Salary sheet by department';
    }

    public function group(): string
    {
        return 'HR';
    }

    public function description(): string
    {
        return 'Pay, allowances, deductions and net for a month, by department with subtotals.';
    }

    public function permissions(): array
    {
        return ['payroll.view', 'salary.view'];
    }

    public function filters(): array
    {
        return [new Filter('month', 'Month (first day)', 'date', default: now()->subMonthNoOverflow()->startOfMonth()->toDateString()),
            new Filter('posted', 'Payroll', options: ['posted' => 'Posted only', 'all' => 'Drafts too'], default: 'posted')];
    }

    public function columns(): array
    {
        return [
            new Column('department', 'Department'), new Column('employee', 'Employee'),
            new Column('basic', 'Salary / wages', 'money'), new Column('overtime', 'Overtime and arrears', 'money'), new Column('allowances', 'Allowances', 'money'),
            new Column('attendance', 'Attendance deduction', 'money'), new Column('deductions', 'Other deductions', 'money'),
            new Column('statutory', 'Tax, contributions, PF', 'money'), new Column('recoveries', 'Loans and advances', 'money'), new Column('net', 'Net pay', 'money'),
        ];
    }

    protected function build(array $filters): iterable
    {
        $month = Carbon::parse($filters['month'] ?? now()->subMonthNoOverflow()->startOfMonth())->startOfMonth()->toDateString();
        $lines = DB::table('payroll_lines as l')->join('payroll_runs as r', 'r.id', '=', 'l.payroll_run_id')->join('employees as e', 'e.id', '=', 'l.employee_id')
            ->leftJoin('lookups as d', 'd.id', '=', 'e.department_id')
            ->whereDate('l.month', $month)->whereNull('r.cancelled_at')
            ->when(($filters['posted'] ?? 'posted') === 'posted', fn ($q) => $q->whereNotNull('l.posted_key'))
            ->orderByRaw('d.name IS NULL, d.name')->orderBy('e.name')
            ->get(['d.name as department', 'e.name as employee', 'l.earnings', 'l.overtime', 'l.arrears', 'l.allowances', 'l.component_earnings', 'l.component_deductions',
                'l.attendance_deduction', 'l.fines', 'l.income_tax', 'l.employee_contributions', 'l.pf_employee', 'l.loan_installment', 'l.advance_deduction', 'l.brought_forward', 'l.net_payable']);

        $rows = [];
        $grand = array_fill_keys(self::AMOUNTS, '0');
        foreach ($lines->groupBy(fn ($l): string => (string) ($l->department ?? __('No department'))) as $department => $group) {
            $sub = array_fill_keys(self::AMOUNTS, '0');
            foreach ($group as $l) {
                $row = [
                    'basic' => (string) $l->earnings,
                    'overtime' => Decimal::add((string) $l->overtime, (string) $l->arrears),
                    'allowances' => Decimal::add((string) $l->allowances, (string) $l->component_earnings),
                    'attendance' => (string) $l->attendance_deduction,
                    'deductions' => Decimal::add(Decimal::add((string) $l->component_deductions, (string) $l->fines), (string) $l->brought_forward),
                    'statutory' => Decimal::add(Decimal::add((string) $l->income_tax, (string) $l->employee_contributions), (string) $l->pf_employee),
                    'recoveries' => Decimal::add((string) $l->loan_installment, (string) $l->advance_deduction),
                    'net' => (string) $l->net_payable,
                ];
                $rows[] = ['department' => (string) $department, 'employee' => $l->employee] + array_map(fn ($v) => Decimal::round($v), $row);
                foreach (self::AMOUNTS as $k) {
                    $sub[$k] = Decimal::add($sub[$k], $row[$k]);
                }
            }
            $rows[] = ['department' => (string) $department, 'employee' => __('Subtotal (:n employees)', ['n' => $group->count()])] + array_map(fn ($v) => Decimal::round($v), $sub);
            foreach (self::AMOUNTS as $k) {
                $grand[$k] = Decimal::add($grand[$k], $sub[$k]);
            }
        }
        if ($rows !== []) {
            $rows[] = ['department' => __('All departments'), 'employee' => __('Total (:n employees)', ['n' => $lines->count()])] + array_map(fn ($v) => Decimal::round($v), $grand);
        }

        return $rows;
    }
}
