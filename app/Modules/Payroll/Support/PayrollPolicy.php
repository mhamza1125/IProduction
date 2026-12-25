<?php

namespace App\Modules\Payroll\Support;

use App\Modules\Core\Services\Settings;
use App\Modules\Payroll\Models\PayrollPolicy as PolicyModel;
use App\Modules\People\Services\SalaryHistory;
use App\Support\Decimal;

/**
 * The rules one payroll line is calculated with. The company default comes
 * from the `payroll.*` settings; named policies (payroll_policies) override it
 * for the employees they are assigned to. A posted payroll line keeps a
 * snapshot (toArray()) of the rules it used.
 */
final readonly class PayrollPolicy
{
    public const DAY_BASIS = ['fixed' => 'Fixed days per month', 'calendar' => 'Calendar days of the month'];

    public const LATE_METHODS = ['hourly' => 'Late hours × hourly rate', 'days_per_lates' => 'One day for every N late arrivals', 'none' => 'No deduction'];

    public const ROUNDING = ['0' => 'No rounding', '1' => 'Nearest 1', '5' => 'Nearest 5', '10' => 'Nearest 10', '100' => 'Nearest 100'];

    public const NEGATIVE_NET = ['carry_forward' => 'Carry forward to next month', 'zero' => 'Write off (pay zero)', 'block' => 'Block posting'];

    public const LOAN_PRIORITY = ['loan_first' => 'Loan installment first, then advances', 'advance_first' => 'Advances first, then loan installment (capped)'];

    /** Setting key => [property, default]; the defaults are the behaviour before policies existed. */
    public const SETTINGS = [
        'payroll.day_basis' => ['dayBasis', 'fixed'],
        'payroll.salary_day_basis' => ['salaryDayBasis', 30],
        'payroll.daily_hours' => ['dailyHours', '8'],
        'payroll.deduct_unpaid_days' => ['deductUnpaidDays', true],
        'payroll.deduct_late_hours' => ['deductLateHours', true],
        'payroll.deduct_early_leave' => ['deductEarlyLeave', false],
        'payroll.late_method' => ['lateMethod', 'hourly'],
        'payroll.late_grace_minutes' => ['lateGraceMinutes', 0],
        'payroll.lates_per_day' => ['latesPerDay', 3],
        'payroll.half_day_fraction' => ['halfDayFraction', '0.5'],
        'payroll.overtime_multiplier' => ['overtimeMultiplier', '1'],
        'payroll.rest_day_multiplier' => ['restDayMultiplier', '1'],
        'payroll.holiday_multiplier' => ['holidayMultiplier', '1'],
        'payroll.net_rounding' => ['netRounding', '0'],
        'payroll.negative_net' => ['negativeNet', 'carry_forward'],
        'payroll.loan_priority' => ['loanPriority', 'loan_first'],
        // When a pay change dated after the 1st applies (P23): next month, or split by days.
        'payroll.increase_timing' => ['increaseTiming', 'next_month'],
    ];

    public function __construct(
        public ?int $id,
        public string $name,
        public string $dayBasis = 'fixed',
        public int $salaryDayBasis = 30,
        public string $dailyHours = '8',
        public bool $deductUnpaidDays = true,
        public bool $deductLateHours = true,
        public bool $deductEarlyLeave = false,
        public string $lateMethod = 'hourly',
        public int $lateGraceMinutes = 0,
        public int $latesPerDay = 3,
        public string $halfDayFraction = '0.5',
        public string $overtimeMultiplier = '1',
        public string $restDayMultiplier = '1',
        public string $holidayMultiplier = '1',
        public string $netRounding = '0',
        public string $negativeNet = 'carry_forward',
        public string $loanPriority = 'loan_first',
        public string $increaseTiming = 'next_month',
    ) {}

    public static function companyDefault(): self
    {
        $settings = app(Settings::class);
        $values = [];
        foreach (self::SETTINGS as $key => [$property, $default]) {
            $values[$property] = $settings->get($key, $default) ?? $default;
        }

        return self::fromArray(null, (string) __('Company default'), $values);
    }

    public static function fromModel(PolicyModel $policy): self
    {
        return self::fromArray($policy->id, $policy->name, self::modelValues($policy));
    }

    /** The policy for an employee: their own, else the company default. */
    public static function for(?int $policyId): self
    {
        $model = $policyId ? PolicyModel::query()->find($policyId) : null;

        return $model ? self::fromModel($model) : self::companyDefault();
    }

    /** @param  array<string, mixed>  $v */
    public static function fromArray(?int $id, string $name, array $v): self
    {
        return new self(
            id: $id, name: $name,
            dayBasis: in_array($v['dayBasis'] ?? null, array_keys(self::DAY_BASIS), true) ? $v['dayBasis'] : 'fixed',
            salaryDayBasis: max(1, (int) ($v['salaryDayBasis'] ?? 30)),
            // Never zero: the hourly rate divides by it (a policy saved as 0.00 falls back to 8, like the day basis to 1).
            dailyHours: is_numeric($v['dailyHours'] ?? null) && Decimal::compare((string) $v['dailyHours'], '0') > 0 ? (string) $v['dailyHours'] : '8',
            deductUnpaidDays: (bool) ($v['deductUnpaidDays'] ?? true),
            deductLateHours: (bool) ($v['deductLateHours'] ?? true),
            deductEarlyLeave: (bool) ($v['deductEarlyLeave'] ?? false),
            lateMethod: in_array($v['lateMethod'] ?? null, array_keys(self::LATE_METHODS), true) ? $v['lateMethod'] : 'hourly',
            lateGraceMinutes: max(0, (int) ($v['lateGraceMinutes'] ?? 0)),
            latesPerDay: max(1, (int) ($v['latesPerDay'] ?? 3)),
            halfDayFraction: (string) ($v['halfDayFraction'] ?? '0.5'),
            overtimeMultiplier: (string) ($v['overtimeMultiplier'] ?? '1'),
            restDayMultiplier: (string) ($v['restDayMultiplier'] ?? '1'),
            holidayMultiplier: (string) ($v['holidayMultiplier'] ?? '1'),
            netRounding: array_key_exists((string) ($v['netRounding'] ?? '0'), self::ROUNDING) ? (string) ($v['netRounding'] ?? '0') : '0',
            negativeNet: in_array($v['negativeNet'] ?? null, array_keys(self::NEGATIVE_NET), true) ? $v['negativeNet'] : 'carry_forward',
            loanPriority: in_array($v['loanPriority'] ?? null, array_keys(self::LOAN_PRIORITY), true) ? $v['loanPriority'] : 'loan_first',
            increaseTiming: in_array($v['increaseTiming'] ?? null, array_keys(SalaryHistory::TIMING), true) ? $v['increaseTiming'] : 'next_month',
        );
    }

    /** @return array<string, mixed> property => value, stored on payroll lines as the rules used */
    public function toArray(): array
    {
        $out = ['id' => $this->id, 'name' => $this->name];
        foreach (array_column(self::SETTINGS, 0) as $property) {
            $out[$property] = $this->{$property};
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private static function modelValues(PolicyModel $policy): array
    {
        $out = [];
        foreach (PolicyModel::COLUMNS as $column => $property) {
            $out[$property] = $policy->getAttribute($column);
        }

        return $out;
    }
}
