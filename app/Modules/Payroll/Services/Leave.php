<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Core\Services\DocumentNumber;
use App\Modules\Core\Services\Settings;
use App\Modules\Payroll\Models\AttendanceSummary;
use App\Modules\Payroll\Models\LeaveAdjustment;
use App\Modules\Payroll\Models\LeaveRequest;
use App\Modules\Payroll\Models\LeaveType;
use App\Modules\People\Models\Employee;
use App\Support\Database\Atomic;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentStatus;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Leave (P26). Balances are worked out, never stored:
 *   balance = carried forward from last year (up to the type's cap)
 *           + this year's entitlement (pro-rated by months in the joining year)
 *           + adjustments − approved leave taken this year.
 * Approved requests fill paid / unpaid leave days in the monthly attendance
 * (applyToAttendance), which payroll already uses.
 */
class Leave
{
    public function __construct(private readonly Settings $settings, private readonly DocumentNumber $numbers, private readonly Attendance $attendance) {}

    public function yearStartMonth(): int
    {
        return max(1, min(12, (int) $this->settings->get('payroll.leave_year_start_month', 1)));
    }

    /** The leave year (its starting calendar year) a date falls in. */
    public function yearOf(CarbonInterface $date): int
    {
        $d = Carbon::parse($date);

        return $d->month >= $this->yearStartMonth() ? $d->year : $d->year - 1;
    }

    public function yearStart(int $year): Carbon
    {
        return Carbon::create($year, $this->yearStartMonth(), 1)->startOfDay();
    }

    /** @return Builder<LeaveRequest> approved, not cancelled */
    private function approved(): Builder
    {
        return LeaveRequest::query()->whereNotNull('approved_at')->whereNull('cancelled_at');
    }

    public function entitlement(Employee $employee, LeaveType $type, int $year): string
    {
        $start = $this->yearStart($year);
        $end = $start->copy()->addYear()->subDay();
        if ($employee->join_date->gt($end)) {
            return '0.00';
        }
        if ($employee->join_date->lte($start)) {
            return Decimal::round((string) $type->yearly_days);
        }
        // Joined during the year: whole months left, including the joining month.
        $months = 12 - (int) $start->diffInMonths($employee->join_date->copy()->startOfMonth());

        return (string) BigDecimal::of((string) $type->yearly_days)->multipliedBy($months)->dividedBy(12, 1, RoundingMode::HalfUp)
            ->multipliedBy(2)->dividedBy(1, 0, RoundingMode::HalfUp)->dividedBy(2, 2); // to the nearest half day
    }

    public function taken(Employee $employee, LeaveType $type, int $year): string
    {
        $start = $this->yearStart($year);

        return Decimal::sum($this->approved()->where('employee_id', $employee->id)->where('leave_type_id', $type->id)
            ->whereDate('from_date', '>=', $start)->whereDate('from_date', '<', $start->copy()->addYear())->pluck('days'));
    }

    public function adjusted(Employee $employee, LeaveType $type, int $year): string
    {
        return Decimal::sum(LeaveAdjustment::query()->where('employee_id', $employee->id)->where('leave_type_id', $type->id)->where('year', $year)->pluck('days'));
    }

    /** Unused days of last year taken into this one (up to the type's cap). */
    public function carried(Employee $employee, LeaveType $type, int $year): string
    {
        if ($type->carry_forward_max === null || Decimal::compare((string) $type->carry_forward_max, '0') <= 0 || $year <= $this->yearOf($employee->join_date)) {
            return '0.00';
        }
        $previous = $this->balance($employee, $type, $year - 1);
        if (Decimal::compare($previous, '0') <= 0) {
            return '0.00';
        }

        return Decimal::compare($previous, (string) $type->carry_forward_max) > 0 ? Decimal::round((string) $type->carry_forward_max) : $previous;
    }

    public function balance(Employee $employee, LeaveType $type, int $year): string
    {
        return Decimal::sub(Decimal::add(Decimal::add($this->carried($employee, $type, $year), $this->entitlement($employee, $type, $year)),
            $this->adjusted($employee, $type, $year)), $this->taken($employee, $type, $year));
    }

    /**
     * @param  array{employee_id: int, leave_type_id: int, from_date: string, to_date: string, days: string, reason?: string|null}  $data
     */
    public function save(?LeaveRequest $request, array $data): LeaveRequest
    {
        if ($request && ! $request->isDraft()) {
            throw new DocumentException("{$request->number} is {$request->status} and cannot be edited.");
        }
        $employee = Employee::query()->findOrFail($data['employee_id']);
        $type = LeaveType::query()->findOrFail($data['leave_type_id']);
        if (! $type->is_active) {
            throw new DocumentException("{$type->name} is inactive.");
        }
        $from = Carbon::parse($data['from_date'])->startOfDay();
        $to = Carbon::parse($data['to_date'])->startOfDay();
        if ($to->lt($from)) {
            throw new DocumentException('The leave cannot end before it starts.');
        }
        $span = (int) $from->diffInDays($to) + 1;
        $days = Decimal::round((string) $data['days']);
        if (Decimal::compare($days, '0') <= 0 || Decimal::compare($days, (string) $span) > 0
            || ! BigDecimal::of($days)->multipliedBy(2)->isEqualTo(BigDecimal::of($days)->multipliedBy(2)->toScale(0, RoundingMode::Down))) {
            throw new DocumentException("Days must be in half days, more than zero and at most {$span} (the dates chosen).");
        }
        $overlap = LeaveRequest::query()->where('employee_id', $employee->id)->whereNull('cancelled_at')
            ->when($request, fn ($q) => $q->whereKeyNot($request->id))
            ->whereDate('from_date', '<=', $to)->whereDate('to_date', '>=', $from)->value('number');
        if ($overlap) {
            throw new DocumentException("{$employee->name} already has leave {$overlap} in these dates.");
        }

        return Atomic::save(function () use ($request, $employee, $type, $from, $to, $days, $data) {
            $request ??= new LeaveRequest(['number' => $this->numbers->next('leave_request', $from), 'created_by' => auth()->id()]);
            $request->fill(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'from_date' => $from->toDateString(), 'to_date' => $to->toDateString(),
                'days' => $days, 'reason' => trim((string) ($data['reason'] ?? '')) ?: null])->save();

            return $request;
        }, retry: $request === null);
    }

    /**
     * Refuses approving more paid leave than the balance, unless the approver
     * may override (leave.override). Called before approval (DocumentWorkflow hook).
     */
    public function checkBalance(LeaveRequest $request): void
    {
        $type = $request->leaveType()->firstOrFail();
        if (! $type->is_paid || Decimal::compare((string) $type->yearly_days, '0') <= 0) {
            return;
        }
        $employee = $request->employee()->firstOrFail();
        $balance = $this->balance($employee, $type, $this->yearOf($request->from_date));
        if (Decimal::compare((string) $request->days, $balance) > 0 && ! auth()->user()?->can('leave.override')) {
            throw new DocumentException("{$employee->name} has {$balance} days of {$type->name} left; this request is for {$request->days}.");
        }
    }

    /** Days of an approved request that fall in a month (spread by calendar days, to the nearest half day). */
    public function daysInMonth(LeaveRequest $request, CarbonInterface $month): string
    {
        $start = Carbon::parse($month)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $from = $request->from_date->max($start);
        $to = $request->to_date->min($end);
        if ($to->lt($from)) {
            return '0.00';
        }
        $span = (int) $request->from_date->diffInDays($request->to_date) + 1;
        $overlap = (int) $from->diffInDays($to) + 1;
        if ($overlap === $span) {
            return Decimal::round((string) $request->days);
        }

        return (string) BigDecimal::of((string) $request->days)->multipliedBy($overlap * 2)->dividedBy($span, 0, RoundingMode::HalfUp)->dividedBy(2, 2);
    }

    /**
     * Paid and unpaid leave days per employee for a month from approved requests.
     *
     * @return array<int, array{paid: string, unpaid: string}>
     */
    public function monthTotals(CarbonInterface $month): array
    {
        $start = Carbon::parse($month)->startOfMonth();
        $out = [];
        $requests = $this->approved()->with('leaveType')->whereDate('from_date', '<=', $start->copy()->endOfMonth())->whereDate('to_date', '>=', $start)->get();
        foreach ($requests as $r) {
            $key = $r->leaveType->is_paid ? 'paid' : 'unpaid';
            $out[$r->employee_id] ??= ['paid' => '0.00', 'unpaid' => '0.00'];
            $out[$r->employee_id][$key] = Decimal::add($out[$r->employee_id][$key], $this->daysInMonth($r, $start));
        }

        return $out;
    }

    /** Sets paid and unpaid leave in the month's attendance from approved requests; other fields are kept. */
    public function applyToAttendance(CarbonInterface $month): int
    {
        $month = Carbon::parse($month)->startOfMonth();
        $totals = $this->monthTotals($month);
        $rows = [];
        foreach ($totals as $employeeId => $t) {
            if ($this->attendance->locked($employeeId, $month)) {
                continue;
            }
            $existing = AttendanceSummary::query()->where('employee_id', $employeeId)->whereDate('month', $month)->first();
            $row = $existing ? $existing->only([...AttendanceSummary::FIELDS, 'notes']) : [];
            $row['paid_leaves'] = Decimal::isZero($t['paid']) ? null : $t['paid'];
            $row['unpaid_leaves'] = Decimal::isZero($t['unpaid']) ? null : $t['unpaid'];
            $rows[$employeeId] = array_map(fn ($v) => $v === null ? '' : (string) $v, $row);
        }

        return $rows === [] ? 0 : $this->attendance->saveMonth($month, $rows);
    }

    /** Adds days to (or removes them from) a balance, with a reason. */
    public function adjust(Employee $employee, LeaveType $type, int $year, string $days, string $reason): LeaveAdjustment
    {
        if (trim($reason) === '') {
            throw new DocumentException('Give a reason.');
        }
        if (Decimal::isZero($days)) {
            throw new DocumentException('Enter the days to add (or a negative number to remove).');
        }

        return LeaveAdjustment::query()->create(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'year' => $year,
            'days' => Decimal::round($days), 'reason' => mb_substr(trim($reason), 0, 255), 'created_by' => auth()->id()]);
    }

    /** Whether a status counts as approved leave. */
    public static function isApproved(LeaveRequest $request): bool
    {
        return $request->approved_at !== null && $request->status !== DocumentStatus::CANCELLED;
    }
}
