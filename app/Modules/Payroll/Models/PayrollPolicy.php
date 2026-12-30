<?php

namespace App\Modules\Payroll\Models;

use App\Modules\People\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A named set of payroll rules (e.g. "Staff", "Factory workers"), assigned to
 * employees. Employees without one are paid by the company default
 * (Settings > Payroll). Used policies are deactivated, never deleted.
 *
 * @property int $id
 * @property string $name
 * @property bool $is_active
 */
class PayrollPolicy extends Model
{
    use LogsActivity;

    /** Column => property of App\Modules\Payroll\Support\PayrollPolicy. */
    public const COLUMNS = [
        'day_basis' => 'dayBasis', 'salary_day_basis' => 'salaryDayBasis', 'daily_hours' => 'dailyHours',
        'deduct_unpaid_days' => 'deductUnpaidDays', 'deduct_late_hours' => 'deductLateHours', 'deduct_early_leave' => 'deductEarlyLeave', 'late_method' => 'lateMethod',
        'late_grace_minutes' => 'lateGraceMinutes', 'lates_per_day' => 'latesPerDay', 'half_day_fraction' => 'halfDayFraction',
        'overtime_multiplier' => 'overtimeMultiplier', 'rest_day_multiplier' => 'restDayMultiplier', 'holiday_multiplier' => 'holidayMultiplier',
        'net_rounding' => 'netRounding', 'negative_net' => 'negativeNet', 'loan_priority' => 'loanPriority',
        'increase_timing' => 'increaseTiming',
    ];

    protected $guarded = ['id'];

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return [
            'deduct_unpaid_days' => 'boolean', 'deduct_late_hours' => 'boolean', 'is_active' => 'boolean',
            'daily_hours' => 'decimal:2', 'half_day_fraction' => 'decimal:2',
            'overtime_multiplier' => 'decimal:2', 'rest_day_multiplier' => 'decimal:2', 'holiday_multiplier' => 'decimal:2',
        ];
    }

    /** @return BelongsToMany<Employee, $this> */
    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'employee_payroll_policies')->withTimestamps();
    }

    public function isUsed(): bool
    {
        return $this->employees()->exists() || PayrollLine::query()->where('payroll_policy_id', $this->id)->exists();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logUnguarded()->logOnlyDirty()->useLogName('settings');
    }
}
