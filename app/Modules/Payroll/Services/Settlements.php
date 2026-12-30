<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Core\Services\DocumentNumber;
use App\Modules\Core\Services\Settings;
use App\Modules\Finance\Services\JournalEntry;
use App\Modules\Finance\Services\JournalPoster;
use App\Modules\Payroll\Models\EmployeeLoan;
use App\Modules\Payroll\Models\FinalSettlement;
use App\Modules\Payroll\Models\LeaveType;
use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\Payroll\Models\SalaryAdvance;
use App\Modules\Payroll\Support\PayrollPolicy;
use App\Modules\People\Models\Employee;
use App\Modules\People\Models\SalaryRevision;
use App\Modules\People\Services\EmployeeExits;
use App\Modules\People\Services\SalaryHistory;
use App\Support\Database\Atomic;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Final settlement when an employee leaves (P26).
 *
 *   + pay for the exit month up to the exit date (unless that month's payroll is posted)
 *   + leave encashment: unused days of encashable leave × daily rate
 *   + gratuity (when switched on): last salary ÷ 30 × gratuity days per year × years of service
 *   + other additions
 *   + provident fund: own share, and the employer share vested by years of service (X1)
 *   − loans and advances still outstanding − notice shortfall − other deductions
 *
 * Posting (base currency, on the exit date): pay and encashment Dr Salaries, gratuity
 * Dr Gratuity Provision (what payroll accrued) and Dr Gratuity (the rest), both Cr Wages Payable (the employee); recoveries Dr Wages Payable,
 * Cr Employee Loans / Employee Advances / Salaries. The employee is marked as left.
 * The net is paid with a normal payment allocated to the settlement.
 */
class Settlements
{
    /** Gratuity settings: key => default. */
    public const GRATUITY = [
        'payroll.gratuity_enabled' => false,
        'payroll.gratuity_days_per_year' => 30,
        'payroll.gratuity_min_years' => 1,
        'payroll.gratuity_pro_rata' => false,
        // Accrue it every month with payroll (IAS 19) instead of expensing it all at exit.
        'payroll.gratuity_accrual' => false,
    ];

    public function __construct(
        private readonly Settings $settings,
        private readonly DocumentNumber $numbers,
        private readonly DocumentWorkflow $workflow,
        private readonly JournalPoster $journals,
        private readonly Leave $leave,
        private readonly SalaryHistory $salaries,
        private readonly Attendance $attendance,
        private readonly EmployeeExits $exits,
    ) {}

    public function setting(string $key): mixed
    {
        return $this->settings->get($key, self::GRATUITY[$key]);
    }

    /**
     * Works out the settlement lines.
     *
     * @param  list<array{kind: string, description: string, amount: string}>  $manual  additions (+) and deductions (−, kind addition|deduction)
     * @return array{last_salary: string, service_years: string, lines: list<array<string, mixed>>, total_pay: string, total_recover: string, net_payable: string}
     */
    public function calculate(Employee $employee, Carbon $exitDate, string $noticeShortDays = '0', array $manual = []): array
    {
        if ($exitDate->lt($employee->join_date)) {
            throw new DocumentException('The exit date is before the joining date.');
        }
        $basis = SalaryHistory::basisFor($employee->employee_type);
        $rate = $basis ? (string) ($this->salaries->inForce($employee, $basis, $exitDate)->amount ?? ($basis === SalaryRevision::MONTHLY ? $employee->monthly_salary : $employee->daily_rate) ?? '0') : '0';
        $policy = PayrollPolicy::for(app(Payrolls::class)->policyIdFor($employee));
        $daily = $basis === SalaryRevision::DAILY ? BigDecimal::of($rate)
            : BigDecimal::of($rate)->dividedBy($policy->dayBasis === 'calendar' ? $exitDate->daysInMonth : $policy->salaryDayBasis, 10, RoundingMode::HalfUp);
        $money = fn (BigDecimal $d) => (string) $d->toScale(2, RoundingMode::HalfUp);
        $lines = [];

        // Pay for the exit month, unless its payroll is already posted.
        $month = $exitDate->copy()->startOfMonth();
        $posted = PayrollLine::query()->where('employee_id', $employee->id)->whereDate('month', $month)->whereNotNull('posted_key')->exists();
        if (! $posted && $basis !== null) {
            if ($basis === SalaryRevision::MONTHLY) {
                $from = $employee->join_date->max($month);
                $days = (int) $from->diffInDays($exitDate) + 1;
                $amount = $money(BigDecimal::of($rate)->multipliedBy($days)->dividedBy($month->daysInMonth, 10, RoundingMode::HalfUp));
                $lines[] = ['kind' => 'final_pay', 'description' => "Salary {$from->format('d')}–{$exitDate->format('d M Y')}: {$rate} × {$days}/{$month->daysInMonth} days", 'amount' => $amount];
            } else {
                $present = (string) ($this->attendance->for($employee->id, $month)->days_present ?? '0');
                $lines[] = ['kind' => 'final_pay', 'description' => 'Days present in '.$month->format('M Y').": {$present} × {$rate}", 'amount' => $money(BigDecimal::of($rate)->multipliedBy($present))];
            }
        }

        // Leave encashment.
        $year = $this->leave->yearOf($exitDate);
        foreach (LeaveType::query()->where('encashable', true)->orderBy('code')->get() as $type) {
            $balance = $this->leave->balance($employee, $type, $year);
            if (Decimal::compare($balance, '0') > 0 && $basis !== null) {
                $lines[] = ['kind' => 'leave_encashment', 'description' => "{$type->name}: {$balance} days × ".$money($daily), 'amount' => $money($daily->multipliedBy($balance))];
            }
        }

        // Gratuity.
        $serviceYears = (string) BigDecimal::of((int) $employee->join_date->diffInDays($exitDate) + 1)->dividedBy('365.25', 4, RoundingMode::Down);
        if ((bool) $this->setting('payroll.gratuity_enabled') && $basis !== null
            && Decimal::compare($serviceYears, (string) $this->setting('payroll.gratuity_min_years')) >= 0) {
            $years = (bool) $this->setting('payroll.gratuity_pro_rata') ? BigDecimal::of($serviceYears) : BigDecimal::of($serviceYears)->toScale(0, RoundingMode::Down);
            $perDay = $basis === SalaryRevision::DAILY ? BigDecimal::of($rate) : BigDecimal::of($rate)->dividedBy(30, 10, RoundingMode::HalfUp);
            $daysPerYear = (string) $this->setting('payroll.gratuity_days_per_year');
            $lines[] = ['kind' => 'gratuity', 'description' => "{$daysPerYear} days × ".$money($perDay).' × '.$years->toScale(2, RoundingMode::Down).' years of service',
                'amount' => $money($perDay->multipliedBy($daysPerYear)->multipliedBy($years))];
        }

        // Provident fund (X1): the member's own share, and the employer share vested by years of service.
        $pf = app(ProvidentFund::class);
        if ($pf->enabled() || DB::table('pf_members')->where('employee_id', $employee->id)->exists()) {
            $balance = $pf->balance($employee);
            if (Decimal::compare($balance['employee'], '0') > 0) {
                $lines[] = ['kind' => 'pf_employee', 'description' => 'Own contributions', 'amount' => $balance['employee']];
            }
            if (Decimal::compare($balance['employer'], '0') > 0) {
                $percent = $pf->vestedPercent($serviceYears);
                $vested = (string) BigDecimal::of($balance['employer'])->multipliedBy($percent)->dividedBy(100, 2, RoundingMode::HalfUp);
                $lines[] = ['kind' => 'pf_employer', 'description' => "{$percent}% vested of {$balance['employer']} after ".BigDecimal::of($serviceYears)->toScale(2, RoundingMode::Down).' years',
                    'amount' => $vested, 'forfeit' => Decimal::sub($balance['employer'], $vested)];
            }
        }

        // Recoveries.
        foreach (EmployeeLoan::query()->where('employee_id', $employee->id)->whereNotNull('posted_at')->whereColumn('recovered_amount', '<', 'amount')->get() as $loan) {
            $lines[] = ['kind' => 'loan', 'description' => "{$loan->number} balance", 'amount' => '-'.$loan->balance(), 'source_type' => $loan->getMorphClass(), 'source_id' => $loan->id];
        }
        foreach (SalaryAdvance::query()->where('employee_id', $employee->id)->whereNotNull('posted_at')->whereColumn('recovered_amount', '<', 'amount')->get() as $advance) {
            $lines[] = ['kind' => 'advance', 'description' => "{$advance->number} not yet recovered", 'amount' => '-'.$advance->balance(), 'source_type' => $advance->getMorphClass(), 'source_id' => $advance->id];
        }
        if (Decimal::compare($noticeShortDays, '0') > 0 && $basis !== null) {
            $lines[] = ['kind' => 'notice', 'description' => "Notice period short by {$noticeShortDays} days × ".$money($daily), 'amount' => '-'.$money($daily->multipliedBy($noticeShortDays))];
        }
        foreach ($manual as $m) {
            $amount = Decimal::round((string) $m['amount']);
            if (Decimal::isZero($amount) || trim((string) $m['description']) === '') {
                continue;
            }
            $kind = $m['kind'] === 'deduction' ? 'deduction' : 'addition';
            $lines[] = ['kind' => $kind, 'description' => mb_substr(trim((string) $m['description']), 0, 200), 'amount' => $kind === 'deduction' ? '-'.ltrim($amount, '-') : ltrim($amount, '-')];
        }

        $pay = Decimal::sum(array_map(fn ($l) => Decimal::isNegative($l['amount']) ? '0' : $l['amount'], $lines));
        $recover = Decimal::sum(array_map(fn ($l) => Decimal::isNegative($l['amount']) ? Decimal::mul($l['amount'], '-1') : '0', $lines));

        return ['last_salary' => Decimal::round($rate), 'service_years' => $serviceYears, 'lines' => $lines,
            'total_pay' => $pay, 'total_recover' => $recover, 'net_payable' => Decimal::sub($pay, $recover)];
    }

    /**
     * @param  array{employee_id: int, exit_date: string, exit_reason: string, notice_short_days?: string|null, notes?: string|null}  $data
     * @param  list<array{kind: string, description: string, amount: string}>  $manual
     */
    public function save(?FinalSettlement $settlement, array $data, array $manual = []): FinalSettlement
    {
        if ($settlement && ! $settlement->isDraft()) {
            throw new DocumentException("{$settlement->number} is {$settlement->status} and cannot be edited.");
        }
        $employee = Employee::query()->findOrFail($data['employee_id']);
        $open = FinalSettlement::query()->where('employee_id', $employee->id)->whereNull('cancelled_at')
            ->when($settlement, fn ($q) => $q->whereKeyNot($settlement->id))->value('number');
        if ($open) {
            throw new DocumentException("{$employee->name} already has final settlement {$open}.");
        }
        if (! array_key_exists($data['exit_reason'], FinalSettlement::REASONS)) {
            throw new DocumentException('Choose the reason for leaving.');
        }
        $exit = Carbon::parse($data['exit_date'])->startOfDay();
        $result = $this->calculate($employee, $exit, (string) (($data['notice_short_days'] ?? '') ?: '0'), $manual);

        return Atomic::save(function () use ($settlement, $employee, $exit, $data, $result) {
            $settlement ??= new FinalSettlement(['number' => $this->numbers->next('final_settlement', $exit), 'created_by' => auth()->id()]);
            $settlement->fill($result + ['employee_id' => $employee->id, 'exit_date' => $exit->toDateString(), 'exit_reason' => $data['exit_reason'],
                'notes' => trim((string) ($data['notes'] ?? '')) ?: null])->save();

            return $settlement;
        }, retry: $settlement === null);
    }

    public function post(FinalSettlement $settlement, ?string $overrideReason = null): FinalSettlement
    {
        return $this->workflow->post($settlement, function (FinalSettlement $s) {
            $employee = $s->employee()->firstOrFail();
            if (PayrollLine::query()->where('employee_id', $employee->id)->whereDate('month', '>', $s->exit_date->copy()->startOfMonth())->whereNotNull('posted_key')->exists()) {
                throw new DocumentException("{$employee->name} has payroll posted after the exit month; check the exit date.");
            }
            $entry = (new JournalEntry($s->exit_date, base_currency(), "{$s->number} final settlement {$employee->name}", $s))
                ->withDimensions($employee->dimension1_id, $employee->dimension2_id);
            foreach ($s->lines as $line) {
                $amount = Decimal::round((string) $line['amount']);
                $abs = Decimal::isNegative($amount) ? Decimal::mul($amount, '-1') : $amount;
                if (Decimal::isZero($abs)) {
                    continue;
                }
                $label = FinalSettlement::KINDS[$line['kind']] ?? $line['kind'];
                match ($line['kind']) {
                    'final_pay', 'leave_encashment', 'addition' => $entry->debit('salaries', $abs, null, $label)->credit('wages_payable', $abs, $employee, $label),
                    'gratuity' => $this->gratuity($entry, $employee, $abs, $label),
                    'pf_employee', 'pf_employer' => $entry->debit('provident_fund', $abs, $employee, $label)->credit('wages_payable', $abs, $employee, $label),
                    'loan' => $this->recover(EmployeeLoan::class, (int) $line['source_id'], $abs, $entry, 'employee_loans', $employee),
                    'advance' => $this->recover(SalaryAdvance::class, (int) $line['source_id'], $abs, $entry, 'employee_advances', $employee),
                    default => $entry->debit('wages_payable', $abs, $employee, $label)->credit('salaries', $abs, null, $label),
                };
            }
            // The employer share not vested goes back to the employer (X1).
            foreach ($s->lines as $line) {
                $forfeit = Decimal::round((string) ($line['forfeit'] ?? '0'));
                if (Decimal::compare($forfeit, '0') > 0) {
                    $entry->debit('provident_fund', $forfeit, $employee, 'Employer share not vested')->credit('employer_pf', $forfeit, null, 'Forfeited provident fund');
                }
            }
            if ($entry->lines !== []) {
                $this->journals->post($entry);
            }
            $this->exits->leave($employee, $s->exit_date);
            app(ProvidentFund::class)->markLeft($employee, $s->exit_date);
        }, $overrideReason);
    }

    /** @param  class-string<EmployeeLoan|SalaryAdvance>  $class */
    /**
     * Gratuity paid at exit: from the provision accrued with payroll first (when accrual is on),
     * the rest as gratuity expense now.
     */
    private function gratuity(JournalEntry $entry, Employee $employee, string $amount, string $label): void
    {
        $accrued = Decimal::round((string) PayrollLine::query()->where('employee_id', $employee->id)->whereNotNull('posted_key')->sum('gratuity_accrual'));
        $fromProvision = Decimal::compare($accrued, $amount) > 0 ? $amount : $accrued;
        $expense = Decimal::sub($amount, $fromProvision);
        if (Decimal::compare($fromProvision, '0') > 0) {
            $entry->debit('gratuity_provision', $fromProvision, null, $label.' (accrued)');
        }
        if (Decimal::compare($expense, '0') > 0) {
            $entry->debit('gratuity', $expense, null, $label);
        }
        $entry->credit('wages_payable', $amount, $employee, $label);
    }

    private function recover(string $class, int $id, string $amount, JournalEntry $entry, string $account, Employee $employee): void
    {
        $doc = $class::query()->lockForUpdate()->findOrFail($id);
        if (Decimal::compare($amount, $doc->balance()) > 0) {
            throw new DocumentException("{$doc->number} now has less outstanding than this settlement recovers; recalculate it.");
        }
        $doc->forceFill(['recovered_amount' => Decimal::add($doc->recovered_amount, $amount)])->save();
        $entry->debit('wages_payable', $amount, $employee, "{$doc->number} recovered")->credit($account, $amount, $employee);
    }
}
