<?php

namespace App\Modules\People\Services;

use App\Modules\People\Models\Employee;
use App\Modules\People\Models\SalaryRevision;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Pay history with effective dates (P23). An employee's monthly salary
 * (salary type) or daily rate (daily-wage type) is a list of revisions, each
 * in force from its date until the next one. The rate in force today is
 * copied onto the employee (monthly_salary / daily_rate) for screens and
 * exports; payroll asks rateForMonth(), which applies the payroll policy's
 * rule for a change in the middle of a month:
 *   next_month  a change dated after the 1st applies from the next month;
 *   prorate     the month is split by calendar days between the rates.
 * Employees without any revision (created before P23 by code) fall back to
 * the rate stored on the employee.
 */
class SalaryHistory
{
    public const TIMING = ['next_month' => 'From the next month (a change dated the 1st applies that month)', 'prorate' => 'Split the month by days'];

    /** The pay basis of an employee type: monthly salary, daily rate, or none (piece-rate wage). */
    public static function basisFor(string $employeeType): ?string
    {
        return match ($employeeType) {
            Employee::TYPE_SALARY => SalaryRevision::MONTHLY,
            Employee::TYPE_DAILY => SalaryRevision::DAILY,
            default => null,
        };
    }

    /**
     * Records a pay rate from a date: an increase, a decrease or a correction.
     * A date before the employee's latest posted payroll is allowed (back-dated
     * increase): the difference is paid as arrears in the next payroll.
     */
    public function add(Employee $employee, string $basis, string $amount, CarbonInterface $effectiveFrom, ?string $reason = null): SalaryRevision
    {
        if (! array_key_exists($basis, SalaryRevision::BASES)) {
            throw new DocumentException('Unknown pay basis.');
        }
        if (! is_numeric($amount) || Decimal::compare($amount, '0') <= 0) {
            throw new DocumentException('The amount must be more than zero.');
        }
        if (Decimal::compare(Decimal::round($amount), $amount) !== 0) {
            throw new DocumentException('Use at most 2 decimals.');
        }
        $from = Carbon::parse($effectiveFrom)->startOfDay();
        if ($from->lt($employee->join_date->copy()->startOfDay())) {
            throw new DocumentException('A pay rate cannot start before the joining date ('.$employee->join_date->format('d-m-Y').').');
        }

        return DB::transaction(function () use ($employee, $basis, $amount, $from, $reason) {
            $exists = SalaryRevision::query()->where('employee_id', $employee->id)->where('basis', $basis)
                ->whereDate('effective_from', $from)->lockForUpdate()->exists();
            if ($exists) {
                throw new DocumentException('There is already a '.strtolower(SalaryRevision::BASES[$basis]).' starting '.$from->format('d-m-Y').'. Delete it first or choose another date.');
            }
            $revision = SalaryRevision::query()->create([
                'employee_id' => $employee->id, 'basis' => $basis, 'amount' => Decimal::round($amount), 'effective_from' => $from->toDateString(),
                'reason' => ($reason = trim((string) $reason)) === '' ? null : mb_substr($reason, 0, 255), 'created_by' => auth()->id(),
            ]);
            $this->sync($employee);

            return $revision;
        });
    }

    /** Deletes a revision no posted payroll used (a mistake); otherwise record a new one instead. */
    public function remove(SalaryRevision $revision): void
    {
        DB::transaction(function () use ($revision) {
            $employee = $revision->employee()->firstOrFail();
            if ($revision->isInUse()) {
                throw new DocumentException('This pay rate was used by a posted payroll and stays in the history. Record a new rate instead.');
            }
            $revision->delete();
            $this->sync($employee);
        });
    }

    /**
     * Revisions, newest first.
     *
     * @return Collection<int, SalaryRevision>
     */
    public function history(Employee $employee, ?string $basis = null): Collection
    {
        return SalaryRevision::query()->with('creator')->where('employee_id', $employee->id)
            ->when($basis, fn ($q) => $q->where('basis', $basis))
            ->orderByDesc('effective_from')->orderByDesc('id')->get();
    }

    public function inForce(Employee $employee, string $basis, CarbonInterface $on): ?SalaryRevision
    {
        return SalaryRevision::query()->where('employee_id', $employee->id)->where('basis', $basis)
            ->whereDate('effective_from', '<=', $on)->orderByDesc('effective_from')->orderByDesc('id')->first();
    }

    public function hasHistory(Employee $employee, string $basis): bool
    {
        return SalaryRevision::query()->where('employee_id', $employee->id)->where('basis', $basis)->exists();
    }

    /**
     * The rate for a payroll month under the given timing rule: amount is the
     * month's salary (monthly) or the average daily rate (daily); parts are the
     * rates in force and their days.
     *
     * @return array{amount: string, parts: list<array{from: Carbon, to: Carbon, amount: string, days: int}>}
     */
    public function rateForMonth(Employee $employee, string $basis, CarbonInterface $month, string $timing = 'next_month'): array
    {
        $start = Carbon::parse($month)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $days = $start->daysInMonth;
        $fallback = (string) ($basis === SalaryRevision::MONTHLY ? $employee->monthly_salary : $employee->daily_rate) ?: '0.00';

        if (! $this->hasHistory($employee, $basis)) {
            return ['amount' => Decimal::round($fallback), 'parts' => [['from' => $start, 'to' => $end, 'amount' => Decimal::round($fallback), 'days' => $days]]];
        }

        if ($timing !== 'prorate') {
            // A change dated after the 1st applies from the next month.
            $revision = SalaryRevision::query()->where('employee_id', $employee->id)->where('basis', $basis)
                ->where(fn ($q) => $q->whereDate('effective_from', '<', $start)->orWhereDate('effective_from', $start))
                ->orderByDesc('effective_from')->orderByDesc('id')->first()
                // Joined during this month: their first rate applies from the joining date.
                ?? $this->inForce($employee, $basis, $end);
            $amount = $revision ? (string) $revision->amount : '0.00';

            return ['amount' => $amount, 'parts' => [['from' => $start, 'to' => $end, 'amount' => $amount, 'days' => $days]]];
        }

        // Split the month at every revision dated inside it.
        $parts = [];
        $cursor = $start->copy();
        $current = $this->inForce($employee, $basis, $start);
        $changes = SalaryRevision::query()->where('employee_id', $employee->id)->where('basis', $basis)
            ->whereDate('effective_from', '>', $start)->whereDate('effective_from', '<=', $end)->orderBy('effective_from')->get();
        foreach ($changes as $change) {
            $until = $change->effective_from->copy()->subDay();
            if ($current !== null) {
                $parts[] = ['from' => $cursor->copy(), 'to' => $until, 'amount' => (string) $current->amount, 'days' => (int) $cursor->diffInDays($until) + 1];
            }
            $cursor = $change->effective_from->copy();
            $current = $change;
        }
        if ($current !== null) {
            $parts[] = ['from' => $cursor->copy(), 'to' => $end, 'amount' => (string) $current->amount, 'days' => (int) $cursor->diffInDays($end) + 1];
        }
        if ($parts === []) {
            return ['amount' => '0.00', 'parts' => []];
        }

        // Weighted by days: for a monthly salary, days before the first rate (joined mid-month) earn nothing.
        $total = BigDecimal::zero();
        foreach ($parts as $p) {
            $total = $total->plus(BigDecimal::of($p['amount'])->multipliedBy($p['days']));
        }
        $paidDays = array_sum(array_column($parts, 'days'));
        $divisor = $basis === SalaryRevision::MONTHLY ? $days : $paidDays;

        return ['amount' => (string) $total->dividedBy($divisor, 2, RoundingMode::HalfUp), 'parts' => $parts];
    }

    /** Copies the rate in force today onto the employee (screens, exports, reports). */
    public function sync(Employee $employee): void
    {
        $values = [];
        foreach ([SalaryRevision::MONTHLY => 'monthly_salary', SalaryRevision::DAILY => 'daily_rate'] as $basis => $column) {
            if ($this->hasHistory($employee, $basis)) {
                $values[$column] = $this->inForce($employee, $basis, now())?->amount;
            }
        }
        $employee->refresh();
        $employee->fill($values);
        if ($employee->isDirty()) {
            $employee->save();
        }
    }

    /** Daily: rates that took effect today become the employee's current rate. */
    public function syncAll(): int
    {
        $count = 0;
        Employee::query()->whereIn('id', SalaryRevision::query()->select('employee_id'))->chunkById(200, function ($employees) use (&$count) {
            foreach ($employees as $employee) {
                $before = [$employee->monthly_salary, $employee->daily_rate];
                $this->sync($employee);
                $count += $before !== [$employee->monthly_salary, $employee->daily_rate] ? 1 : 0;
            }
        });

        return $count;
    }
}
