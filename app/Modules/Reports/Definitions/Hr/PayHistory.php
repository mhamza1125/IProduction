<?php

namespace App\Modules\Reports\Definitions\Hr;

use App\Modules\People\Models\SalaryRevision;
use App\Modules\Reports\Support\Column;
use App\Modules\Reports\Support\Filter;
use App\Modules\Reports\Support\Report;
use App\Support\Decimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/** Salary and daily-rate changes with their effective dates (P23). */
class PayHistory extends Report
{
    public function key(): string
    {
        return 'pay-history';
    }

    public function title(): string
    {
        return 'Pay history';
    }

    public function group(): string
    {
        return 'HR';
    }

    public function description(): string
    {
        return 'Salary and daily-rate changes taking effect in the period, with the previous rate and the change.';
    }

    public function permissions(): array
    {
        return ['employees.view', 'salary.view'];
    }

    public function filters(): array
    {
        return [...$this->dateRange(now()->startOfYear()->toDateString(), now()->endOfYear()->toDateString()),
            new Filter('department', 'Department', options: DB::table('lookups')->where('type', 'department')->orderBy('name')->pluck('name', 'id')->all())];
    }

    public function columns(): array
    {
        return [
            new Column('effective', 'Effective from', 'date'), new Column('employee', 'Employee', linkKey: 'url'), new Column('department', 'Department'),
            new Column('basis', 'Basis'), new Column('previous', 'Previous', 'money'), new Column('amount', 'New', 'money'), new Column('change', 'Change %'),
            new Column('reason', 'Reason'), new Column('recorded', 'Recorded', 'date'),
        ];
    }

    protected function build(array $filters): iterable
    {
        $previous = '(select p.amount from salary_revisions p where p.employee_id = r.employee_id and p.basis = r.basis
            and (p.effective_from < r.effective_from or (p.effective_from = r.effective_from and p.id < r.id)) order by p.effective_from desc, p.id desc limit 1)';

        return DB::table('salary_revisions as r')->join('employees as e', 'e.id', '=', 'r.employee_id')->leftJoin('lookups as d', 'd.id', '=', 'e.department_id')
            ->whereBetween('r.effective_from', [$this->from($filters)?->toDateString(), $this->to($filters)?->toDateString()])
            ->when($filters['department'] ?? null, fn ($q, $d) => $q->where('e.department_id', $d))
            ->orderBy('r.effective_from')->orderBy('e.name')
            ->get(['r.effective_from', 'e.id as employee_id', 'e.name', 'd.name as department', 'r.basis', 'r.amount', 'r.reason', 'r.created_at', DB::raw("{$previous} as previous")])
            ->map(fn ($r) => ['effective' => $r->effective_from, 'employee' => $r->name, 'url' => route('people.employees.show', $r->employee_id), 'department' => $r->department,
                'basis' => SalaryRevision::BASES[$r->basis] ?? $r->basis, 'previous' => $r->previous, 'amount' => $r->amount,
                'change' => $r->previous !== null && ! Decimal::isZero((string) $r->previous)
                    ? Decimal::round((string) Decimal::of(Decimal::sub((string) $r->amount, (string) $r->previous))->multipliedBy(100)->dividedBy((string) $r->previous, 1, RoundingMode::HalfUp), 1).'%'
                    : null,
                'reason' => $r->reason, 'recorded' => substr((string) $r->created_at, 0, 10)]);
    }
}
