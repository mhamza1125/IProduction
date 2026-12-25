<?php

namespace App\Modules\Payroll\Support;

use App\Modules\People\Services\SalaryHistory;
use Illuminate\Validation\Rule;

/**
 * The payroll rule fields shared by Settings > Payroll (company default) and
 * the payroll policy screen. Property names match the payroll_policies columns.
 */
trait EditsPayrollRules
{
    public string $day_basis = 'fixed';

    public int $salary_day_basis = 30;

    public string $daily_hours = '8';

    public bool $deduct_unpaid_days = true;

    public bool $deduct_late_hours = true;

    /** Deduct early leaving (after the shift's early-leave grace) at the hourly rate. */
    public bool $deduct_early_leave = true;

    public string $late_method = 'hourly';

    public int $late_grace_minutes = 0;

    public int $lates_per_day = 3;

    public string $half_day_fraction = '0.5';

    public string $overtime_multiplier = '1';

    public string $rest_day_multiplier = '1';

    public string $holiday_multiplier = '1';

    public string $net_rounding = '0';

    public string $negative_net = 'carry_forward';

    public string $loan_priority = 'loan_first';

    public string $increase_timing = 'next_month';

    protected function fillRules(PayrollPolicy $policy): void
    {
        $this->day_basis = $policy->dayBasis;
        $this->salary_day_basis = $policy->salaryDayBasis;
        $this->daily_hours = $policy->dailyHours;
        $this->deduct_unpaid_days = $policy->deductUnpaidDays;
        $this->deduct_late_hours = $policy->deductLateHours;
        $this->deduct_early_leave = $policy->deductEarlyLeave;
        $this->late_method = $policy->lateMethod;
        $this->late_grace_minutes = $policy->lateGraceMinutes;
        $this->lates_per_day = $policy->latesPerDay;
        $this->half_day_fraction = $policy->halfDayFraction;
        $this->overtime_multiplier = $policy->overtimeMultiplier;
        $this->rest_day_multiplier = $policy->restDayMultiplier;
        $this->holiday_multiplier = $policy->holidayMultiplier;
        $this->net_rounding = $policy->netRounding;
        $this->negative_net = $policy->negativeNet;
        $this->loan_priority = $policy->loanPriority;
        $this->increase_timing = $policy->increaseTiming;
    }

    /** @return array<string, list<mixed>> */
    protected function payrollRuleValidation(): array
    {
        return [
            'day_basis' => ['required', Rule::in(array_keys(PayrollPolicy::DAY_BASIS))],
            'salary_day_basis' => ['required', 'integer', 'between:1,31'],
            'daily_hours' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:24'],
            'deduct_unpaid_days' => ['boolean'],
            'deduct_late_hours' => ['boolean'],
            'deduct_early_leave' => ['boolean'],
            'late_method' => ['required', Rule::in(array_keys(PayrollPolicy::LATE_METHODS))],
            'late_grace_minutes' => ['required', 'integer', 'between:0,240'],
            'lates_per_day' => ['required', 'integer', 'between:1,31'],
            'half_day_fraction' => ['required', 'numeric', 'between:0,1'],
            'overtime_multiplier' => ['required', 'numeric', 'min:0', 'max:5'],
            'rest_day_multiplier' => ['required', 'numeric', 'min:0', 'max:5'],
            'holiday_multiplier' => ['required', 'numeric', 'min:0', 'max:5'],
            'net_rounding' => ['required', Rule::in(array_map('strval', array_keys(PayrollPolicy::ROUNDING)))],
            'negative_net' => ['required', Rule::in(array_keys(PayrollPolicy::NEGATIVE_NET))],
            'loan_priority' => ['required', Rule::in(array_keys(PayrollPolicy::LOAN_PRIORITY))],
            'increase_timing' => ['required', Rule::in(array_keys(SalaryHistory::TIMING))],
        ];
    }

    /**
     * Validated rule values keyed by column name.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function ruleValues(array $data): array
    {
        $out = [];
        foreach (array_keys(\App\Modules\Payroll\Models\PayrollPolicy::COLUMNS) as $column) {
            $value = $data[$column];
            $out[$column] = is_bool($value) || is_int($value) ? $value : (string) $value;
        }

        return $out;
    }
}
