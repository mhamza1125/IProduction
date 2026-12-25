<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Payroll\Models\EmployeePayComponent;
use App\Modules\Payroll\Models\PayComponent;
use App\Modules\People\Models\Employee;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Allowance and deduction types (fixed or % of monthly salary, taxable or not) and their
 * assignment to employees with effective dates. Payroll itemizes each one on the payslip.
 */
class PayComponents
{
    /**
     * The components that apply to an employee in a month (an assignment effective on any day of it).
     *
     * @return list<array{label: string, kind: string, amount: string, taxable: bool}>
     */
    public function forMonth(Employee $employee, CarbonInterface $month, ?string $monthlySalary): array
    {
        $start = CarbonImmutable::instance($month)->startOfMonth();
        $end = $start->endOfMonth();
        $out = [];
        $assignments = EmployeePayComponent::query()->with('component')->where('employee_id', $employee->id)
            ->whereDate('effective_from', '<=', $end)->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $start))
            ->orderBy('id')->get();
        foreach ($assignments as $a) {
            $c = $a->component;
            if ($c === null || ! $c->is_active) {
                continue;
            }
            $value = (string) ($a->value ?? $c->value);
            $amount = $c->calc === 'percent'
                ? Decimal::round(Decimal::div(Decimal::mul($monthlySalary ?? '0', $value, 8), '100', 8))
                : Decimal::round($value);
            if (Decimal::compare($amount, '0') <= 0) {
                continue;
            }
            $label = $c->name.($c->calc === 'percent' ? ' ('.Decimal::round($value, 2).'% of salary)' : '').($c->kind === 'earning' && ! $c->taxable ? ' (not taxable)' : '');
            $out[] = ['label' => $label, 'kind' => $c->kind, 'amount' => $amount, 'taxable' => $c->taxable];
        }

        return $out;
    }

    /** @param  array<string, mixed>  $data */
    public function saveComponent(?PayComponent $component, array $data): PayComponent
    {
        if (! in_array($data['kind'] ?? null, array_keys(PayComponent::KINDS), true) || ! in_array($data['calc'] ?? null, array_keys(PayComponent::CALCS), true)) {
            throw new DocumentException('Choose the kind and how it is calculated.');
        }
        if (! is_numeric($data['value'] ?? null) || Decimal::isNegative((string) $data['value'])) {
            throw new DocumentException('Enter an amount or percentage of zero or more.');
        }
        if ($data['calc'] === 'percent' && Decimal::compare((string) $data['value'], '100') > 0) {
            throw new DocumentException('A percentage cannot be above 100.');
        }
        $component ??= new PayComponent;
        $component->fill(['name' => trim((string) $data['name']), 'kind' => $data['kind'], 'calc' => $data['calc'], 'value' => (string) $data['value'],
            'taxable' => (bool) ($data['taxable'] ?? true), 'is_active' => (bool) ($data['is_active'] ?? true)])->save();

        return $component;
    }

    /** Gives a component to an employee from a date; an open assignment of the same component ends the day before. */
    public function assign(Employee $employee, PayComponent $component, CarbonInterface $from, ?CarbonInterface $to = null, ?string $value = null): EmployeePayComponent
    {
        if (! $component->is_active) {
            throw new DocumentException("{$component->name} is inactive.");
        }
        if ($to !== null && $to->lessThan($from)) {
            throw new DocumentException('The end date is before the start date.');
        }
        if ($value !== null && $value !== '' && (! is_numeric($value) || Decimal::isNegative($value))) {
            throw new DocumentException('Enter an amount or percentage of zero or more.');
        }

        return DB::transaction(function () use ($employee, $component, $from, $to, $value) {
            EmployeePayComponent::query()->where('employee_id', $employee->id)->where('pay_component_id', $component->id)
                ->whereNull('effective_to')->whereDate('effective_from', '<', $from)->lockForUpdate()->get()
                ->each(fn ($open) => $open->update(['effective_to' => CarbonImmutable::instance($from)->subDay()->toDateString()]));

            return EmployeePayComponent::query()->create(['employee_id' => $employee->id, 'pay_component_id' => $component->id,
                'value' => $value === null || $value === '' ? null : $value, 'effective_from' => $from->format('Y-m-d'), 'effective_to' => $to?->format('Y-m-d')]);
        });
    }
}
