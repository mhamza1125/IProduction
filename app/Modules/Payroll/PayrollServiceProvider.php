<?php

namespace App\Modules\Payroll;

use App\Modules\Core\Models\Lookup;
use App\Modules\Finance\Services\Payables;
use App\Modules\Finance\Services\VoucherReversals;
use App\Modules\Payroll\Attendance\SpreadsheetDriver;
use App\Modules\Payroll\Attendance\ZktecoLogDriver;
use App\Modules\Payroll\Models\AttendanceSummary;
use App\Modules\Payroll\Models\EmployeeLoan;
use App\Modules\Payroll\Models\FinalSettlement;
use App\Modules\Payroll\Models\LeaveRequest;
use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\Payroll\Models\SalaryAdvance;
use App\Modules\Payroll\Printing\PayslipTemplate;
use App\Modules\Payroll\Services\Attendance;
use App\Modules\Payroll\Services\AttendanceDevices;
use App\Modules\Payroll\Services\Leave;
use App\Modules\Payroll\Services\LoansAndAdvances;
use App\Modules\Payroll\Services\Payrolls;
use App\Modules\People\Models\Employee;
use App\Modules\People\Models\SalaryRevision;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use App\Support\Documents\Reversals;
use App\Support\Modules\DocumentType;
use App\Support\Modules\ModuleServiceProvider;
use App\Support\Modules\NavItem;
use App\Support\Modules\PermissionSet;
use App\Support\Printing\Templates\PrintTemplates;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Attendance and payroll (specification, Module 11).
 */
class PayrollServiceProvider extends ModuleServiceProvider
{
    public function name(): string
    {
        return 'Payroll';
    }

    public function required(): bool
    {
        return false;
    }

    public function register(): void
    {
        parent::register();

        foreach ([Attendance::class, LoansAndAdvances::class, Payrolls::class] as $service) {
            $this->app->singleton($service);
        }
    }

    public function boot(): void
    {
        parent::boot();
        // Reversal (Support\Documents\Reversals): a loan or advance paid by mistake, while nothing is recovered yet.
        foreach ([EmployeeLoan::class, SalaryAdvance::class] as $class) {
            Reversals::register($class, function (Model $doc, CarbonInterface $date, string $why): void {
                $inPayroll = Models\PayrollLineItem::query()->where('source_type', $doc->getMorphClass())->where('source_id', $doc->getKey())
                    ->whereHas('line.run', fn ($q) => $q->whereNull('cancelled_at'))->exists();
                if (Decimal::compare((string) $doc->getAttribute('recovered_amount'), '0') > 0 || $inPayroll) {
                    throw new DocumentException("{$doc->getAttribute('number')} is already being recovered through payroll; it cannot be reversed. Settle it with a voucher instead.");
                }
                app(VoucherReversals::class)->journalsOf($doc, $date, $why);
            });
        }
        // Records shown on customer / vendor / employee / contractor profiles.
        Profile\Sections::register();
        if ($this->app->runningInConsole()) {
            $this->commands([Console\ImportAttendance::class]);
        }
        // Attendance device drivers (Y4).
        AttendanceDevices::driver(SpreadsheetDriver::class);
        AttendanceDevices::driver(ZktecoLogDriver::class);
        // Print templates (Y2).
        PrintTemplates::register(PayslipTemplate::class);

        // Payments to an employee can be allocated to posted payroll lines.
        Payables::register('payroll.lines', fn ($payee) => $payee instanceof Employee
            ? PayrollLine::query()->where('employee_id', $payee->id)->whereNotNull('posted_key')->whereColumn('paid_amount', '<', 'net_payable')->orderBy('month')->get()
            : collect());

        Employee::whenUsed('payroll.employee', fn (Employee $e) => PayrollLine::query()->where('employee_id', $e->id)->exists()
            || EmployeeLoan::query()->where('employee_id', $e->id)->exists() || SalaryAdvance::query()->where('employee_id', $e->id)->exists()
            || AttendanceSummary::query()->where('employee_id', $e->id)->exists());

        // Final settlements are paid like payroll lines (P26); paid leave cannot exceed the balance without leave.override.
        Payables::register('payroll.settlements', fn ($payee) => $payee instanceof Employee
            ? FinalSettlement::query()->where('employee_id', $payee->id)->whereNotNull('posted_at')->whereColumn('paid_amount', '<', 'net_payable')->get()
            : collect());
        DocumentWorkflow::beforeApprove('payroll.leave_balance', function ($doc) {
            if ($doc instanceof LeaveRequest) {
                app(Leave::class)->checkBalance($doc);
            }
        });

        // A pay rate is "used" once a payroll posted after it was recorded covers its month (P23).
        SalaryRevision::whenUsed('payroll.lines', fn (SalaryRevision $r) => PayrollLine::query()->where('employee_id', $r->employee_id)
            ->whereNotNull('posted_key')->whereDate('month', '>=', $r->effective_from->copy()->startOfMonth())
            ->whereHas('run', fn ($q) => $q->where('posted_at', '>=', $r->created_at))->exists());
        Lookup::whenUsed('payroll.lookup', fn (Lookup $l) => DB::table('payroll_runs')->where('department_id', $l->id)->exists());
    }

    public function permissions(): array
    {
        return [
            new PermissionSet('attendance', 'Attendance', ['view', 'create', 'edit', 'export'], 'HR'),
            new PermissionSet('attendance_devices', 'Attendance devices and punches (edit = correct punches, with a reason)', ['view', 'create', 'edit', 'export'], 'HR'),
            new PermissionSet('loans', 'Employee loans', [...PermissionSet::DOCUMENT, 'override', 'reverse'], 'HR'),
            new PermissionSet('advances', 'Salary advances', [...PermissionSet::DOCUMENT, 'reverse'], 'HR'),
            new PermissionSet('payroll', 'Payroll', [...PermissionSet::DOCUMENT, 'override'], 'HR'),
            new PermissionSet('payroll_policies', 'Payroll policies', ['view', 'create', 'edit', 'delete'], 'HR'),
            new PermissionSet('pay_setup', 'Pay setup: allowances and deductions, shifts, holidays', ['view', 'create', 'edit', 'delete'], 'HR'),
            // Income tax tables, contribution schemes and their members (P24).
            new PermissionSet('payroll_statutory', 'Payroll taxes and contributions', ['view', 'edit'], 'HR'),
            // Leave and final settlement (P26). leave.override approves more paid leave than the balance.
            new PermissionSet('leave', 'Leave requests', ['view', 'create', 'edit', 'delete', 'approve', 'cancel', 'export', 'override'], 'HR'),
            new PermissionSet('leave_types', 'Leave types and balances', ['view', 'create', 'edit'], 'HR'),
            new PermissionSet('final_settlements', 'Final settlements', PermissionSet::DOCUMENT, 'HR'),
            // Salary transfer file layouts per bank (X2).
            new PermissionSet('bank_file_templates', 'Bank file layouts', ['view', 'create', 'edit', 'delete'], 'HR'),
        ];
    }

    public function documentTypes(): array
    {
        return [
            new DocumentType('payroll', 'Payroll', 'PRL', table: 'payroll_runs'),
            new DocumentType('employee_loan', 'Employee Loan', 'LN', table: 'employee_loans'),
            new DocumentType('salary_advance', 'Salary Advance', 'ADV', table: 'salary_advances'),
            new DocumentType('leave_request', 'Leave Request', 'LV', table: 'leave_requests'),
            new DocumentType('final_settlement', 'Final Settlement', 'FS', table: 'final_settlements'),
        ];
    }

    public function navigation(): array
    {
        return [
            new NavItem('Attendance', 'payroll.attendance', 'calendar', 'attendance.view', 'HR', 700),
            new NavItem('Payroll', 'payroll.runs.index', 'banknotes', 'payroll.view', 'HR', 710, 'payroll.runs.*'),
            new NavItem('Payroll Policies', 'payroll.policies', 'list', 'payroll_policies.view', 'HR', 715),
            new NavItem('Pay Setup', 'payroll.pay-setup', 'cog', 'pay_setup.view', 'HR', 714),
            new NavItem('Taxes & Contributions', 'payroll.statutory', 'scale', 'payroll_statutory.view', 'HR', 716),
            new NavItem('Leave', 'payroll.leave.index', 'calendar', 'leave.view', 'HR', 702, 'payroll.leave.*'),
            new NavItem('Final Settlements', 'payroll.settlements.index', 'briefcase', 'final_settlements.view', 'HR', 735, 'payroll.settlements.*'),
            new NavItem('Attendance Devices', 'payroll.devices', 'clock', 'attendance_devices.view', 'HR', 701),
            new NavItem('Daily Attendance', 'payroll.attendance-days', 'calendar', 'attendance_devices.view', 'HR', 703),
            new NavItem('Bank File Layouts', 'payroll.bank-files', 'banknotes', 'bank_file_templates.view', 'HR', 740),
            new NavItem('Loans', 'payroll.loans.index', 'briefcase', 'loans.view', 'HR', 720, 'payroll.loans.*'),
            new NavItem('Salary Advances', 'payroll.advances.index', 'currency', 'advances.view', 'HR', 730, 'payroll.advances.*'),
        ];
    }
}
