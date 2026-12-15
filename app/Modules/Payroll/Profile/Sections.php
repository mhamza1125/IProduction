<?php

namespace App\Modules\Payroll\Profile;

use App\Modules\Payroll\Models\AttendanceDay;
use App\Modules\Payroll\Models\AttendanceSummary;
use App\Modules\Payroll\Models\EmployeeLoan;
use App\Modules\Payroll\Models\FinalSettlement;
use App\Modules\Payroll\Models\LeaveRequest;
use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\Payroll\Models\SalaryAdvance;
use App\Modules\People\Models\Employee;
use App\Support\Format;
use App\Support\Profiles\ProfileRows;
use App\Support\Profiles\ProfileSection;
use App\Support\Profiles\ProfileSections;
use Illuminate\Database\Eloquent\Model;

/** Pay, attendance, leave, loans and advances on employee profiles. Amounts need salary access. */
final class Sections
{
    public static function register(): void
    {
        $emp = [Employee::class];
        ProfileSections::register(new ProfileSection('payroll.pay', 'Pay', $emp, 'payroll.view',
            fn (Model $e) => PayrollLine::query()->with('run')->where('employee_id', $e->getKey()), 'month',
            fn (Model $l) => ['title' => $l->getAttribute('month')->format('M Y'), 'detail' => (string) $l->getAttribute('run')?->getAttribute('number'),
                'status' => (string) $l->getAttribute('run')?->getAttribute('status'), 'amount' => Format::money((string) $l->getAttribute('net_payable')),
                'url' => $l->getAttribute('run') ? route('payroll.runs.show', $l->getAttribute('run')) : null],
            'net_payable', null, 'salary.view', [], 50));
        ProfileSections::register(new ProfileSection('payroll.attendance', 'Monthly attendance', $emp, 'attendance.view',
            fn (Model $e) => AttendanceSummary::query()->where('employee_id', $e->getKey()), 'month',
            fn (Model $a) => ['title' => $a->getAttribute('month')->format('M Y'),
                'detail' => collect([
                    $a->getAttribute('days_present') !== null ? __(':n present', ['n' => Format::qty((string) $a->getAttribute('days_present'))]) : null,
                    (float) $a->getAttribute('paid_leaves') + (float) $a->getAttribute('unpaid_leaves') > 0 ? __(':n leave', ['n' => Format::qty((string) ((float) $a->getAttribute('paid_leaves') + (float) $a->getAttribute('unpaid_leaves')))]) : null,
                    (float) $a->getAttribute('late_count') > 0 ? __(':n late', ['n' => Format::qty((string) $a->getAttribute('late_count'))]) : null,
                    (float) $a->getAttribute('overtime_hours') > 0 ? __(':h h overtime', ['h' => Format::qty((string) $a->getAttribute('overtime_hours'))]) : null,
                ])->filter()->implode(' · '), 'url' => route('payroll.attendance', ['month' => $a->getAttribute('month')->format('Y-m')])], order: 51));
        ProfileSections::register(new ProfileSection('payroll.days', 'Daily attendance', $emp, 'attendance_devices.view',
            fn (Model $e) => AttendanceDay::query()->where('employee_id', $e->getKey()), 'work_date',
            fn (Model $d) => ['title' => substr((string) $d->getAttribute('first_in'), 0, 5).' – '.substr((string) $d->getAttribute('last_out'), 0, 5),
                'detail' => collect([$d->getAttribute('late_minutes') ? __(':m min late', ['m' => $d->getAttribute('late_minutes')]) : null,
                    $d->getAttribute('early_minutes') ? __(':m min early', ['m' => $d->getAttribute('early_minutes')]) : null,
                    $d->getAttribute('overtime_minutes') ? __(':m min overtime', ['m' => $d->getAttribute('overtime_minutes')]) : null])->filter()->implode(' · ') ?: null,
                'status' => $d->getAttribute('status') === AttendanceDay::MISSING_PUNCH ? 'missing_punch' : null,
                'url' => route('payroll.attendance-days', ['month' => $d->getAttribute('work_date')->format('Y-m'), 'employee' => $d->getAttribute('employee_id')])], order: 52));
        ProfileSections::register(new ProfileSection('payroll.leave', 'Leave', $emp, 'leave.view',
            fn (Model $e) => LeaveRequest::query()->with('leaveType')->where('employee_id', $e->getKey()), 'from_date',
            fn (Model $r) => ProfileRows::document($r, null, null, $r->getAttribute('leaveType')?->getAttribute('name').' · '.__(':n days', ['n' => Format::qty((string) $r->getAttribute('days'))])), order: 53));
        ProfileSections::register(new ProfileSection('payroll.loans', 'Loans', $emp, 'loans.view',
            fn (Model $e) => EmployeeLoan::query()->where('employee_id', $e->getKey()), 'loan_date',
            fn (Model $l) => ProfileRows::document($l, 'amount'), 'amount', null, 'salary.view', ['cancelled', 'draft'], 54));
        ProfileSections::register(new ProfileSection('payroll.advances', 'Salary advances', $emp, 'advances.view',
            fn (Model $e) => SalaryAdvance::query()->where('employee_id', $e->getKey()), 'advance_date',
            fn (Model $a) => ProfileRows::document($a, 'amount'), 'amount', null, 'salary.view', ['cancelled', 'draft'], 55));
        ProfileSections::register(new ProfileSection('payroll.settlements', 'Final settlement', $emp, 'final_settlements.view',
            fn (Model $e) => FinalSettlement::query()->where('employee_id', $e->getKey()), 'exit_date',
            fn (Model $s) => ProfileRows::document($s, 'net_payable'), 'net_payable', null, 'salary.view', ['cancelled', 'draft'], 56));
    }
}
