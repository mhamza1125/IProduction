<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Core\Services\Settings;
use App\Modules\Payroll\Models\ContributionScheme;
use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\Payroll\Models\PayrollTaxTable;
use App\Modules\People\Models\Employee;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Deductions required by law (P24): salary income tax and contributions such
 * as EOBI and provincial social security. Both are off until switched on in
 * Payroll › Statutory (payroll.income_tax, payroll.contributions).
 *
 * Income tax, monthly by annual projection (the usual employer method):
 *   projected = taxable income already posted this tax year + this month
 *               + regular pay × the months still to come after this one
 *   this month = (tax on projected − tax already deducted this year) ÷ months left including this one
 * rounded to whole currency units, never negative. Tax on an annual income =
 * fixed + rate % of the part above the slab start, plus a surcharge % of the
 * tax when the income is above the threshold.
 *
 * Contributions: for each active scheme the employee belongs to, employee and
 * employer rate × base (a fixed amount, or gross pay capped at the base amount).
 */
class Statutory
{
    public function __construct(private readonly Settings $settings) {}

    public function incomeTaxOn(): bool
    {
        return (bool) $this->settings->get('payroll.income_tax', false);
    }

    public function contributionsOn(): bool
    {
        return (bool) $this->settings->get('payroll.contributions', false);
    }

    public function taxYearStartMonth(): int
    {
        $default = (int) (regional()->pack()->payrollStatutory()['tax_year_start_month'] ?? 1);

        return max(1, min(12, (int) $this->settings->get('payroll.tax_year_start_month', $default)));
    }

    public function taxYearStart(CarbonInterface $month): Carbon
    {
        $m = Carbon::parse($month)->startOfMonth();
        $start = $m->copy()->month($this->taxYearStartMonth())->startOfMonth();

        return $start->gt($m) ? $start->subYear() : $start;
    }

    public function tableFor(CarbonInterface $month): ?PayrollTaxTable
    {
        return PayrollTaxTable::query()->whereDate('effective_from', '<=', Carbon::parse($month)->endOfMonth())->orderByDesc('effective_from')->first();
    }

    /** Tax on an annual income by the table's slabs, plus surcharge. */
    public function annualTax(string $income, PayrollTaxTable $table): string
    {
        $income = BigDecimal::of($income);
        $tax = BigDecimal::zero();
        foreach ($table->slabs as $slab) {
            $from = BigDecimal::of($slab['from']);
            $to = $slab['to'] === null || $slab['to'] === '' ? null : BigDecimal::of($slab['to']);
            if ($income->isGreaterThan($from) && ($to === null || $income->isLessThanOrEqualTo($to))) {
                $tax = BigDecimal::of($slab['fixed'] ?: '0')->plus($income->minus($from)->multipliedBy($slab['rate'] ?: '0')->dividedBy(100, 4, RoundingMode::HalfUp));
                break;
            }
        }
        if ($table->surcharge_threshold !== null && $table->surcharge_rate !== null && $income->isGreaterThan($table->surcharge_threshold)) {
            $tax = $tax->plus($tax->multipliedBy($table->surcharge_rate)->dividedBy(100, 4, RoundingMode::HalfUp));
        }

        return (string) $tax->toScale(2, RoundingMode::HalfUp);
    }

    public function isExempt(Employee $employee): bool
    {
        return DB::table('employee_tax_exemptions')->where('employee_id', $employee->id)->exists();
    }

    /**
     * This month's income tax.
     *
     * @param  string  $taxable  this month's taxable pay
     * @param  string  $regular  the regular monthly pay expected for the rest of the tax year
     * @return array{tax: string, detail: array<string, string|int|null>}|null null when not applicable
     */
    public function monthlyTax(Employee $employee, CarbonInterface $month, string $taxable, string $regular): ?array
    {
        if (! $this->incomeTaxOn() || $this->isExempt($employee)) {
            return null;
        }
        $month = Carbon::parse($month)->startOfMonth();
        $table = $this->tableFor($month);
        if ($table === null) {
            return null;
        }
        $yearStart = $this->taxYearStart($month);
        $monthsLeft = 12 - (int) $yearStart->diffInMonths($month); // including this month
        $posted = PayrollLine::query()->where('employee_id', $employee->id)->whereNotNull('posted_key')
            ->whereDate('month', '>=', $yearStart)->whereDate('month', '<', $month);
        $ytdTaxable = Decimal::sum((clone $posted)->pluck('taxable_income'));
        $ytdTax = Decimal::sum((clone $posted)->pluck('income_tax'));

        $regular = Decimal::isNegative($regular) ? '0.00' : $regular;
        $projected = Decimal::add(Decimal::add($ytdTaxable, $taxable), Decimal::mul($regular, (string) ($monthsLeft - 1)));
        $annual = $this->annualTax($projected, $table);
        $due = BigDecimal::of(Decimal::sub($annual, $ytdTax))->dividedBy($monthsLeft, 0, RoundingMode::HalfUp);
        $tax = $due->isNegative() ? '0.00' : (string) $due->toScale(2);

        return ['tax' => $tax, 'detail' => ['table' => $table->name, 'projected_annual' => $projected, 'annual_tax' => $annual,
            'deducted_this_year' => $ytdTax, 'months_left' => $monthsLeft]];
    }

    /**
     * The employee's contributions this month.
     *
     * @return list<array{scheme: ContributionScheme, registration_no: string|null, base: string, employee: string, employer: string}>
     */
    public function contributions(Employee $employee, string $gross): array
    {
        if (! $this->contributionsOn()) {
            return [];
        }
        $out = [];
        $schemes = ContributionScheme::query()->where('is_active', true)
            ->join('employee_contribution_schemes as m', 'm.contribution_scheme_id', '=', 'contribution_schemes.id')
            ->where('m.employee_id', $employee->id)->orderBy('contribution_schemes.code')
            ->get(['contribution_schemes.*', 'm.registration_no']);
        foreach ($schemes as $scheme) {
            if ($scheme->max_wage !== null && Decimal::compare($gross, (string) $scheme->max_wage) > 0) {
                continue;
            }
            $base = $scheme->base_type === 'fixed'
                ? (string) $scheme->base_amount
                : ($scheme->base_amount !== null && Decimal::compare($gross, (string) $scheme->base_amount) > 0 ? (string) $scheme->base_amount : $gross);
            if (Decimal::compare($base ?: '0', '0') <= 0) {
                continue;
            }
            $part = fn (string $rate) => (string) BigDecimal::of($base)->multipliedBy($rate)->dividedBy(100, 0, RoundingMode::HalfUp)->toScale(2);
            $out[] = ['scheme' => $scheme, 'registration_no' => $scheme->getAttribute('registration_no'), 'base' => Decimal::round($base),
                'employee' => $part((string) $scheme->employee_rate), 'employer' => $part((string) $scheme->employer_rate)];
        }

        return $out;
    }

    /**
     * Loads the country pack's tax table and schemes (only those not there yet).
     *
     * @return array{tables: int, schemes: int}
     */
    public function loadCountryDefaults(): array
    {
        $data = regional()->pack()->payrollStatutory();
        $tables = 0;
        $schemes = 0;
        DB::transaction(function () use ($data, &$tables, &$schemes) {
            $tax = $data['income_tax'] ?? null;
            if (is_array($tax) && ! PayrollTaxTable::query()->whereDate('effective_from', $tax['effective_from'])->exists()) {
                $this->validateSlabs($tax['slabs']);
                PayrollTaxTable::query()->create(['name' => $tax['name'], 'effective_from' => $tax['effective_from'], 'slabs' => $tax['slabs'],
                    'surcharge_threshold' => $tax['surcharge_threshold'] ?? null, 'surcharge_rate' => $tax['surcharge_rate'] ?? null,
                    'notes' => 'Country pack starting values: verify with your tax adviser.']);
                $tables++;
            }
            foreach ($data['schemes'] ?? [] as $s) {
                if (! ContributionScheme::query()->where('code', $s['code'])->exists()) {
                    ContributionScheme::query()->create($s);
                    $schemes++;
                }
            }
            if (! $this->settings->get('payroll.tax_year_start_month') && isset($data['tax_year_start_month'])) {
                $this->settings->set('payroll.tax_year_start_month', (int) $data['tax_year_start_month']);
            }
        });

        return ['tables' => $tables, 'schemes' => $schemes];
    }

    /**
     * Slabs must start at 0, follow each other without gaps, and only the last may be open-ended.
     *
     * @param  array<int, array<string, mixed>>  $slabs
     */
    public function validateSlabs(array $slabs): void
    {
        if ($slabs === []) {
            throw new DocumentException('Add at least one slab.');
        }
        $expected = '0';
        foreach (array_values($slabs) as $i => $slab) {
            foreach (['from', 'fixed', 'rate'] as $k) {
                if (! is_numeric($slab[$k] ?? null) || Decimal::isNegative((string) $slab[$k])) {
                    throw new DocumentException('Slab '.($i + 1).': '.$k.' must be a number, zero or more.');
                }
            }
            if (Decimal::compare((string) $slab['from'], $expected) !== 0) {
                throw new DocumentException('Slab '.($i + 1).' must start at '.Decimal::round($expected).' (where the previous one ends).');
            }
            if (Decimal::compare((string) $slab['rate'], '100') > 0) {
                throw new DocumentException('Slab '.($i + 1).': the rate is a percentage up to 100.');
            }
            $to = $slab['to'] ?? null;
            $last = $i === count($slabs) - 1;
            if ($to === null || $to === '') {
                if (! $last) {
                    throw new DocumentException('Only the last slab can have no upper limit.');
                }

                continue;
            }
            if (! is_numeric($to) || Decimal::compare((string) $to, (string) $slab['from']) <= 0) {
                throw new DocumentException('Slab '.($i + 1).': "to" must be more than "from".');
            }
            $expected = (string) $to;
        }
    }

    /**
     * Creates or updates a tax table.
     *
     * @param  array{name: string, effective_from: string, surcharge_threshold?: string|null, surcharge_rate?: string|null, notes?: string|null}  $data
     * @param  array<int, array<string, mixed>>  $slabs
     */
    public function saveTable(?PayrollTaxTable $table, array $data, array $slabs): PayrollTaxTable
    {
        $slabs = array_values(array_map(fn ($s) => ['from' => (string) ($s['from'] ?? ''), 'to' => ($s['to'] ?? '') === '' || ($s['to'] ?? null) === null ? null : (string) $s['to'],
            'fixed' => (string) (($s['fixed'] ?? '') === '' ? '0' : $s['fixed']), 'rate' => (string) (($s['rate'] ?? '') === '' ? '0' : $s['rate'])], $slabs));
        $this->validateSlabs($slabs);
        $table ??= new PayrollTaxTable;
        if ($table->exists && $this->tableUsed($table) && $table->effective_from->toDateString() !== Carbon::parse($data['effective_from'])->toDateString()) {
            throw new DocumentException('This table was used by posted payrolls; its start date cannot change. Add a new table for a new tax year.');
        }
        $table->fill(['name' => $data['name'], 'effective_from' => $data['effective_from'], 'slabs' => $slabs,
            'surcharge_threshold' => ($data['surcharge_threshold'] ?? '') ?: null, 'surcharge_rate' => ($data['surcharge_rate'] ?? '') ?: null, 'notes' => ($data['notes'] ?? '') ?: null])->save();

        return $table;
    }

    /** A table is used once a payroll for a month it covers is posted. */
    public function tableUsed(PayrollTaxTable $table): bool
    {
        $next = PayrollTaxTable::query()->whereDate('effective_from', '>', $table->effective_from)->orderBy('effective_from')->value('effective_from');

        return PayrollLine::query()->whereNotNull('posted_key')->where('income_tax', '>', 0)->whereDate('month', '>=', $table->effective_from)
            ->when($next, fn ($q) => $q->whereDate('month', '<', $next))->exists();
    }

    public function deleteTable(PayrollTaxTable $table): void
    {
        if ($this->tableUsed($table)) {
            throw new DocumentException('This table was used by posted payrolls and stays as a record. Add a new table for a new tax year.');
        }
        $table->delete();
    }

    /**
     * Sets the employees of a scheme: employee id => registration number ('' allowed).
     *
     * @param  array<int, string|null>  $members
     */
    public function setMembers(ContributionScheme $scheme, array $members): void
    {
        DB::transaction(function () use ($scheme, $members) {
            $ids = Employee::query()->whereIn('id', array_keys($members))->pluck('id')->all();
            $scheme->employees()->sync(collect($ids)->mapWithKeys(fn ($id) => [$id => ['registration_no' => trim((string) ($members[$id] ?? '')) ?: null]])->all());
            activity('payroll')->performedOn($scheme)->event('updated')->withProperties(['members' => count($ids)])->log('Changed scheme members');
        });
    }

    public function setExemption(Employee $employee, ?string $reason): void
    {
        if ($reason === null || trim($reason) === '') {
            DB::table('employee_tax_exemptions')->where('employee_id', $employee->id)->delete();
            activity('payroll')->performedOn($employee)->event('updated')->log('Income tax exemption removed');

            return;
        }
        DB::table('employee_tax_exemptions')->updateOrInsert(['employee_id' => $employee->id], ['reason' => mb_substr(trim($reason), 0, 255), 'updated_at' => now(), 'created_at' => now()]);
        activity('payroll')->performedOn($employee)->event('updated')->withProperties(['reason' => $reason])->log('Exempted from income tax');
    }
}
