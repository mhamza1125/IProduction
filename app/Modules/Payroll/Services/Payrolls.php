<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Core\Services\DocumentNumber;
use App\Modules\Core\Services\Settings;
use App\Modules\Finance\Services\JournalEntry;
use App\Modules\Finance\Services\JournalPoster;
use App\Modules\Finance\Services\MoneyMovements;
use App\Modules\Payroll\Models\EmployeeLoan;
use App\Modules\Payroll\Models\LoanInstallment;
use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\Payroll\Models\PayrollLineItem;
use App\Modules\Payroll\Models\PayrollRun;
use App\Modules\Payroll\Models\SalaryAdvance;
use App\Modules\Payroll\Support\PayrollPolicy;
use App\Modules\People\Models\Employee;
use App\Modules\People\Models\SalaryRevision;
use App\Modules\People\Services\SalaryHistory;
use App\Modules\Production\Services\WageWorks;
use App\Support\Database\Atomic;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use App\Support\Format;
use Brick\Math\RoundingMode;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Payroll runs (specification, Module 11).
 *
 * Salary employee:   monthly salary + overtime (hours × hourly rate × multiplier)
 *                    − unpaid days × daily rate − late hours × hourly rate
 * Wage employee:     approved wage work not yet paid (no overtime, no attendance deduction)
 * Both:              + allowances − fines − income tax − employee contributions (P24) − loan installment − advance − amount brought forward
 *   daily rate = salary ÷ day basis (fixed days, or the month's calendar days); hourly rate = daily rate ÷ daily hours.
 * The rules come from the employee's payroll policy (PayrollPolicy), else the company default; each
 * line keeps a snapshot of the rules it used. A negative net is carried forward, written off or blocks
 * posting, as the policy says. Nothing permanent happens before posting.
 *
 * Posting (base currency):  salary + overtime + allowances − attendance + rounding + write-off: Dr Salaries, Cr Wages and Salaries Payable
 *                 loan installment: Dr Wages Payable, Cr Employee Loans
 *                 advance deducted: Dr Wages Payable, Cr Employee Advances
 *                 wage work was already posted when approved; it is marked paid by this line.
 */
class Payrolls
{
    public function __construct(
        private readonly DocumentNumber $numbers,
        private readonly DocumentWorkflow $workflow,
        private readonly JournalPoster $journals,
        private readonly Attendance $attendance,
        private readonly WageWorks $wageWorks,
        private readonly MoneyMovements $money,
        private readonly SalaryHistory $salaries,
        private readonly Statutory $statutory,
        private readonly ProvidentFund $providentFund,
    ) {}

    public function create(CarbonInterface $month, ?int $departmentId = null, ?string $employeeType = null, ?string $notes = null): PayrollRun
    {
        $month = $month->copy()->startOfMonth();

        return Atomic::save(function () use ($month, $departmentId, $employeeType, $notes) {
            $run = PayrollRun::query()->create([
                'number' => $this->numbers->next('payroll', $month), 'month' => $month->format('Y-m-d'),
                'department_id' => $departmentId, 'employee_type' => $employeeType, 'notes' => $notes, 'created_by' => auth()->id(),
            ]);

            return $this->generate($run->refresh());
        });
    }

    /** (Re)calculates every line of a draft run, keeping allowances and edited deductions. */
    public function generate(PayrollRun $run): PayrollRun
    {
        if (! $run->isDraft()) {
            throw new DocumentException("{$run->number} is {$run->status}; it can no longer be recalculated.");
        }

        return DB::transaction(function () use ($run) {
            $kept = $run->lines()->get()->keyBy('employee_id');
            $run->lines()->delete();

            $employees = Employee::query()->where('is_active', true)
                ->when($run->department_id, fn ($q) => $q->where('department_id', $run->department_id))
                ->when($run->employee_type, fn ($q) => $q->where('employee_type', $run->employee_type))
                ->whereNotIn('id', PayrollLine::query()->whereDate('month', $run->month)->whereNotNull('posted_key')->select('employee_id'))
                // An employee whose later month is already posted is left out: that payroll
                // already settled the balance carried forward, loan installments and advances,
                // and working out this month now would take them again.
                ->whereNotIn('id', PayrollLine::query()->whereDate('month', '>', $run->month)->whereNotNull('posted_key')->select('employee_id'))
                ->orderBy('name')->get();

            foreach ($employees as $employee) {
                $old = $kept->get($employee->id);
                $this->calculate($run, $employee, $old?->allowances, $old?->deduction_override_reason !== null ? $old->attendance_deduction : null, $old?->deduction_override_reason);
            }
            $this->refreshTotals($run);

            return $run->refresh();
        });
    }

    /** Edits a draft line: allowances, and the attendance deduction (needs payroll.override and a reason). */
    public function editLine(PayrollLine $line, string $allowances, ?string $attendanceDeduction = null, ?string $reason = null): PayrollLine
    {
        $run = $line->run()->firstOrFail();
        if (! $run->isDraft()) {
            throw new DocumentException("{$run->number} is {$run->status}; lines cannot change.");
        }
        if (Decimal::isNegative($allowances)) {
            throw new DocumentException('Allowances cannot be negative.');
        }
        $override = null;
        if ($attendanceDeduction !== null && Decimal::compare($attendanceDeduction, $line->calculated_attendance_deduction) !== 0) {
            if (! auth()->user()?->can('payroll.override')) {
                throw new DocumentException('Changing a calculated deduction needs permission.');
            }
            if (trim((string) $reason) === '') {
                throw new DocumentException('Give a reason for changing the deduction.');
            }
            if (Decimal::isNegative($attendanceDeduction)) {
                throw new DocumentException('Deductions cannot be negative.');
            }
            $override = $attendanceDeduction;
        }

        return DB::transaction(function () use ($line, $run, $allowances, $override, $reason) {
            $employee = $line->employee()->firstOrFail();
            $line->delete();
            $new = $this->calculate($run, $employee, $allowances, $override, $override !== null ? $reason : null);
            $this->refreshTotals($run);

            return $new;
        });
    }

    private function calculate(PayrollRun $run, Employee $employee, ?string $allowances, ?string $attendanceOverride, ?string $overrideReason): PayrollLine
    {
        $month = Carbon::parse($run->month)->startOfMonth();
        $end = $month->copy()->endOfMonth();
        $items = [];
        $isWage = $employee->employee_type === Employee::TYPE_WAGE;
        $policy = PayrollPolicy::for($this->policyIdFor($employee));
        $money = fn ($d) => (string) $d->toScale(2, RoundingMode::HalfUp);

        // Earnings.
        $earnings = '0.00';
        $overtime = '0.00';
        $calculatedAttendance = '0.00';
        $dailyRate = null;
        $daysPaid = null;
        $salaryUsed = null;
        $basis = SalaryHistory::basisFor($employee->employee_type);
        if ($isWage) {
            foreach ($this->wageWorks->unpaidFor($employee, $end) as $w) {
                $label = trim(($w->ptc->number ?? '').' '.($w->stage->name ?? '').' '.($w->description ?? ''));
                $items[] = ['kind' => 'wage_work', 'description' => Format::date($w->work_date)." {$label}: ".Decimal::round($w->quantity, 4)." × {$w->rate}", 'amount' => $w->amount, 'source' => $w];
                $earnings = Decimal::add($earnings, $w->amount);
            }
        } else {
            // The rate in force for the month (P23), split by days when the policy says so.
            $rate = $this->salaries->rateForMonth($employee, (string) $basis, $month, $policy->increaseTiming);
            $att = $this->attendance->for($employee->id, $month);

            if ($employee->employee_type === Employee::TYPE_DAILY) {
                // Daily wage: days present (+ paid leave, + half days at the part not deducted) × daily rate.
                $daily = Decimal::of($rate['amount']);
                $dailyRate = (string) $daily->toScale(2, RoundingMode::HalfUp);
                $dailyText = $money($daily).(count($rate['parts']) > 1 ? ' (average of '.implode(', ', array_map(fn ($p) => $p['amount'].' × '.$p['days'].' days', $rate['parts'])).')' : '');
                $present = Decimal::of($att->days_present ?? '0');
                $paidLeave = Decimal::of($att->paid_leaves ?? '0');
                $halfPaid = Decimal::of($att->half_days ?? '0')->multipliedBy(Decimal::of('1')->minus($policy->halfDayFraction));
                $daysPaid = (string) $present->plus($paidLeave)->plus($halfPaid)->toScale(2, RoundingMode::HalfUp);
                if ($att === null || $att->days_present === null) {
                    $items[] = ['kind' => 'daily_wage', 'description' => 'No days present entered in attendance for '.$month->format('M Y'), 'amount' => '0.00'];
                }
                foreach ([[$present, 'Days present'], [$paidLeave, 'Paid leave days'], [$halfPaid, 'Half days '.Decimal::round($att->half_days ?? '0', 2).' × '.Decimal::sub('1', $policy->halfDayFraction, 2)]] as [$qty, $label]) {
                    if ($qty->isPositive()) {
                        $amount = $money($daily->multipliedBy($qty));
                        $items[] = ['kind' => 'daily_wage', 'description' => "{$label} ".$qty->toScale(2, RoundingMode::HalfUp)." × {$dailyText}", 'amount' => $amount];
                        $earnings = Decimal::add($earnings, $amount);
                    }
                }
            } else {
                $salaryUsed = $rate['amount'];
                if (count($rate['parts']) > 1) {
                    foreach ($rate['parts'] as $p) {
                        $amount = $money(Decimal::of($p['amount'])->multipliedBy($p['days'])->dividedBy($month->daysInMonth, 10, RoundingMode::HalfUp));
                        $items[] = ['kind' => 'salary', 'description' => 'Salary '.$p['from']->format('d').'–'.$p['to']->format('d M').": {$p['amount']} × {$p['days']}/{$month->daysInMonth} days", 'amount' => $amount];
                        $earnings = Decimal::add($earnings, $amount);
                    }
                } else {
                    $earnings = Decimal::round($salaryUsed);
                    $items[] = ['kind' => 'salary', 'description' => 'Monthly salary', 'amount' => $earnings];
                }

                $basisDays = $policy->dayBasis === 'calendar' ? (string) $month->daysInMonth : (string) $policy->salaryDayBasis;
                $basisLabel = $policy->dayBasis === 'calendar' ? "{$basisDays} calendar days" : "{$basisDays} days";
                $daily = Decimal::of($salaryUsed)->dividedBy($basisDays, 10, RoundingMode::HalfUp);
                $dailyText = $money($daily)." (salary ÷ {$basisLabel})";

                if ($att && Decimal::compare($att->unpaid_leaves ?? '0', '0') > 0 && $policy->deductUnpaidDays) {
                    $amount = $money($daily->multipliedBy($att->unpaid_leaves));
                    $items[] = ['kind' => 'unpaid_days', 'description' => "Unpaid days {$att->unpaid_leaves} × {$dailyText}", 'amount' => '-'.$amount];
                    $calculatedAttendance = Decimal::add($calculatedAttendance, $amount);
                }
                // Absent: working days not present and not on leave (device attendance), unpaid like unpaid leave.
                if ($att && Decimal::compare($att->absent_days ?? '0', '0') > 0 && $policy->deductUnpaidDays) {
                    $amount = $money($daily->multipliedBy($att->absent_days));
                    $items[] = ['kind' => 'unpaid_days', 'description' => "Absent days {$att->absent_days} × {$dailyText}", 'amount' => '-'.$amount];
                    $calculatedAttendance = Decimal::add($calculatedAttendance, $amount);
                }
                if ($att && Decimal::compare($att->half_days ?? '0', '0') > 0 && Decimal::compare($policy->halfDayFraction, '0') > 0) {
                    $amount = $money($daily->multipliedBy($att->half_days)->multipliedBy($policy->halfDayFraction));
                    $items[] = ['kind' => 'half_days', 'description' => "Half days {$att->half_days} × {$policy->halfDayFraction} day × {$dailyText}", 'amount' => '-'.$amount];
                    $calculatedAttendance = Decimal::add($calculatedAttendance, $amount);
                }
            }

            // Late arrival and overtime: the same rules for salaried and daily-wage employees.
            $hourly = $daily->dividedBy($policy->dailyHours, 10, RoundingMode::HalfUp);
            $hourlyText = $money($hourly)." (daily ÷ {$policy->dailyHours} h)";
            if ($att && $policy->deductLateHours && $policy->lateMethod === 'hourly' && Decimal::compare($att->late_hours ?? '0', '0') > 0) {
                // Grace: the first N minutes of each late arrival are not deducted.
                $grace = Decimal::of($att->late_count ?? '0')->multipliedBy($policy->lateGraceMinutes)->dividedBy(60, 4, RoundingMode::HalfUp);
                $hours = Decimal::of($att->late_hours)->minus($grace);
                if ($hours->isPositive()) {
                    $graceText = $grace->isPositive() ? " (after {$policy->lateGraceMinutes} min grace × ".Decimal::round($att->late_count ?? '0', 0).' arrivals)' : '';
                    $amount = $money($hourly->multipliedBy($hours));
                    $items[] = ['kind' => 'late_hours', 'description' => 'Late hours '.$hours->toScale(2, RoundingMode::HalfUp)."{$graceText} × {$hourlyText}", 'amount' => '-'.$amount];
                    $calculatedAttendance = Decimal::add($calculatedAttendance, $amount);
                }
            }
            // Early leaving (after the shift's grace), when the policy deducts it: the hours at the hourly rate.
            if ($att && $policy->deductEarlyLeave && Decimal::compare($att->early_hours ?? '0', '0') > 0) {
                $amount = $money($hourly->multipliedBy($att->early_hours));
                $items[] = ['kind' => 'late_hours', 'description' => "Early leaving {$att->early_hours} h × {$hourlyText}", 'amount' => '-'.$amount];
                $calculatedAttendance = Decimal::add($calculatedAttendance, $amount);
            }
            if ($att && $policy->deductLateHours && $policy->lateMethod === 'days_per_lates' && Decimal::compare($att->late_count ?? '0', '0') > 0) {
                $days = intdiv((int) Decimal::round($att->late_count, 0), $policy->latesPerDay);
                if ($days > 0) {
                    $amount = $money($daily->multipliedBy($days));
                    $items[] = ['kind' => 'late_hours', 'description' => 'Late arrivals '.Decimal::round($att->late_count, 0)." ÷ {$policy->latesPerDay} = {$days} day(s) × {$dailyText}", 'amount' => '-'.$amount];
                    $calculatedAttendance = Decimal::add($calculatedAttendance, $amount);
                }
            }
            foreach ([['overtime_hours', $policy->overtimeMultiplier, 'Overtime'], ['rest_day_overtime_hours', $policy->restDayMultiplier, 'Rest-day overtime'], ['holiday_overtime_hours', $policy->holidayMultiplier, 'Holiday overtime']] as [$field, $multiplier, $label]) {
                $hours = $att?->{$field};
                if ($hours !== null && Decimal::compare($hours, '0') > 0 && Decimal::compare($multiplier, '0') > 0) {
                    $amount = $money($hourly->multipliedBy($hours)->multipliedBy($multiplier));
                    $items[] = ['kind' => 'overtime', 'description' => "{$label} {$hours} h × {$hourlyText} × {$multiplier}", 'amount' => $amount];
                    $overtime = Decimal::add($overtime, $amount);
                }
            }
        }

        // Arrears: a pay rate recorded after an earlier month was posted, but effective for it (P23).
        $arrears = '0.00';
        if (! $isWage) {
            foreach ($this->arrearsFor($employee, (string) $basis, $month, $policy) as $a) {
                $items[] = ['kind' => 'arrears', 'description' => 'Arrears for '.$a['line']->month->format('M Y').": {$a['due']} due, {$a['paid']} paid", 'amount' => $a['amount'], 'source' => $a['line']];
                $arrears = Decimal::add($arrears, $a['amount']);
            }
        }

        $allowances = Decimal::round($allowances ?? '0');
        if (Decimal::compare($allowances, '0') > 0) {
            $items[] = ['kind' => 'allowance', 'description' => 'Other allowances', 'amount' => $allowances];
        }

        // Pay components (allowance and deduction types assigned with effective dates), one line each.
        $componentEarnings = $componentDeductions = $nonTaxable = '0.00';
        foreach (app(PayComponents::class)->forMonth($employee, $month, $salaryUsed ?? null) as $c) {
            if ($c['kind'] === 'earning') {
                $items[] = ['kind' => 'allowance', 'description' => $c['label'], 'amount' => $c['amount']];
                $componentEarnings = Decimal::add($componentEarnings, $c['amount']);
                $nonTaxable = $c['taxable'] ? $nonTaxable : Decimal::add($nonTaxable, $c['amount']);
            } else {
                $items[] = ['kind' => 'deduction', 'description' => $c['label'], 'amount' => '-'.$c['amount']];
                $componentDeductions = Decimal::add($componentDeductions, $c['amount']);
            }
        }
        $attendanceDeduction = $attendanceOverride !== null ? Decimal::round($attendanceOverride) : $calculatedAttendance;
        if ($attendanceOverride !== null) {
            $items = array_values(array_filter($items, fn ($i) => ! in_array($i['kind'], ['unpaid_days', 'half_days', 'late_hours'], true)));
            $items[] = ['kind' => 'attendance_adjusted', 'description' => "Attendance deduction edited from {$calculatedAttendance}: {$overrideReason}", 'amount' => '-'.$attendanceDeduction];
        }

        // Deductions.
        $fines = '0.00';
        foreach ($this->money->payrollFines($employee, $end) as $f) {
            $items[] = ['kind' => 'fine', 'description' => "{$f->voucher->number} ".($f->memo ?? $f->voucher->description), 'amount' => '-'.$f->debit, 'source' => $f];
            $fines = Decimal::add($fines, $f->debit);
        }

        $previous = PayrollLine::query()->where('employee_id', $employee->id)->whereNotNull('posted_key')->whereDate('month', '<', $month)->orderByDesc('month')->first();
        $broughtForward = $previous ? Decimal::round($previous->carried_forward) : '0.00';
        if (Decimal::compare($broughtForward, '0') > 0) {
            $items[] = ['kind' => 'brought_forward', 'description' => 'Brought forward from '.$previous->month->format('M Y'), 'amount' => '-'.$broughtForward];
        }

        $gross = Decimal::add(Decimal::add(Decimal::add(Decimal::add($earnings, $arrears), $overtime), $allowances), $componentEarnings);

        // Deductions required by law (P24): income tax and contributions, before loans and advances.
        // Allowances marked not taxable stay out of the taxable income.
        $taxable = Decimal::sub(Decimal::sub(Decimal::sub($gross, $attendanceDeduction), $componentDeductions), $nonTaxable);
        $taxable = Decimal::isNegative($taxable) ? '0.00' : $taxable;
        $statutory = [];
        $incomeTax = '0.00';
        $regular = $salaryUsed !== null ? Decimal::round($salaryUsed) : $earnings;
        if (($tax = $this->statutory->monthlyTax($employee, $month, $taxable, $regular)) !== null) {
            $incomeTax = $tax['tax'];
            $statutory['income_tax'] = $tax['detail'];
            if (Decimal::compare($incomeTax, '0') > 0) {
                $items[] = ['kind' => 'income_tax', 'description' => 'Income tax (projected annual income '.Format::money($tax['detail']['projected_annual']).', '.$tax['detail']['months_left'].' months left)', 'amount' => '-'.$incomeTax];
            }
        }
        $employeeContributions = '0.00';
        $employerContributions = '0.00';
        foreach ($this->statutory->contributions($employee, $taxable) as $c) {
            $statutory['contributions'][] = ['scheme_id' => $c['scheme']->id, 'code' => $c['scheme']->code, 'registration_no' => $c['registration_no'],
                'base' => $c['base'], 'employee' => $c['employee'], 'employer' => $c['employer']];
            if (Decimal::compare($c['employee'], '0') > 0) {
                $items[] = ['kind' => 'contribution', 'description' => "{$c['scheme']->name}: {$c['scheme']->employee_rate}% of {$c['base']}", 'amount' => '-'.$c['employee'], 'source' => $c['scheme']];
            }
            $employeeContributions = Decimal::add($employeeContributions, $c['employee']);
            $employerContributions = Decimal::add($employerContributions, $c['employer']);
        }

        // Provident fund (X1): the member's share is deducted; the employer's share is posted with it.
        $pf = $this->providentFund->contribution($employee, $month, $earnings, $taxable);
        $pfEmployee = $pf['employee'] ?? '0.00';
        $pfEmployer = $pf['employer'] ?? '0.00';
        if ($pf !== null) {
            $statutory['provident_fund'] = $pf;
            if (Decimal::compare($pfEmployee, '0') > 0) {
                $items[] = ['kind' => 'provident_fund', 'description' => 'Provident fund '.$this->providentFund->setting('payroll.pf_employee_rate')."% of {$pf['base']}", 'amount' => '-'.$pfEmployee];
            }
        }

        $beforeRecoveries = Decimal::sub(Decimal::sub(Decimal::sub(Decimal::sub(Decimal::sub(Decimal::sub(Decimal::sub($gross, $attendanceDeduction), $componentDeductions), $fines), $broughtForward), $incomeTax), $employeeContributions), $pfEmployee);
        $loans = EmployeeLoan::query()->where('employee_id', $employee->id)->whereNotNull('posted_at')->whereColumn('recovered_amount', '<', 'amount')->orderBy('loan_date')->get();

        // Loan installments: in full first (default), or after advances and only from what is left.
        $loan = '0.00';
        $takeLoans = function (?string $room) use ($loans, $month, &$items, &$loan) {
            foreach ($loans as $l) {
                $due = $l->dueFor($month);
                $take = $due;
                if ($room !== null) {
                    $left = Decimal::sub($room, $loan);
                    $take = Decimal::compare($left, '0') <= 0 ? '0.00' : (Decimal::compare($due, $left) > 0 ? $left : $due);
                }
                if (Decimal::compare($take, '0') > 0) {
                    $text = Decimal::compare($take, $due) < 0 ? " ({$take} of {$due} due; the rest stays on the loan)" : '';
                    $items[] = ['kind' => 'loan', 'description' => "{$l->number} installment (balance {$l->balance()}){$text}", 'amount' => '-'.$take, 'source' => $l];
                    $loan = Decimal::add($loan, $take);
                }
            }
        };
        // Advances for this month (and earlier) reduce what is left; any unused part carries forward on the advance.
        $advance = '0.00';
        $takeAdvances = function (string $available) use ($employee, $month, &$items, &$advance) {
            foreach (SalaryAdvance::query()->where('employee_id', $employee->id)->whereNotNull('posted_at')->whereDate('salary_month', '<=', $month)
                ->whereColumn('recovered_amount', '<', 'amount')->orderBy('salary_month')->orderBy('id')->get() as $a) {
                $room = Decimal::sub($available, $advance);
                if (Decimal::compare($room, '0') <= 0) {
                    break;
                }
                $take = Decimal::compare($a->balance(), $room) < 0 ? $a->balance() : $room;
                $items[] = ['kind' => 'advance', 'description' => "{$a->number} advance of ".Format::date($a->advance_date), 'amount' => '-'.$take, 'source' => $a];
                $advance = Decimal::add($advance, $take);
            }
        };
        if ($policy->loanPriority === 'advance_first') {
            $takeAdvances($beforeRecoveries);
            $takeLoans(Decimal::sub($beforeRecoveries, $advance));
        } else {
            $takeLoans(null);
            $takeAdvances(Decimal::sub($beforeRecoveries, $loan));
        }

        $net = Decimal::sub(Decimal::sub($beforeRecoveries, $loan), $advance);
        $carried = '0.00';
        $writtenOff = '0.00';
        $rounding = '0.00';
        if (Decimal::isNegative($net)) {
            $deficit = Decimal::sub('0', $net);
            if ($policy->negativeNet === 'zero') {
                $writtenOff = $deficit;
                $items[] = ['kind' => 'written_off', 'description' => 'Negative net written off (policy)', 'amount' => $deficit];
            } else {
                // carry_forward, or block: kept visible here and refused at posting.
                $carried = $deficit;
            }
            $net = '0.00';
        } elseif ($policy->netRounding !== '0' && Decimal::compare($net, '0') > 0) {
            $step = $policy->netRounding;
            $rounded = (string) Decimal::of($net)->dividedBy($step, 0, RoundingMode::HalfUp)->multipliedBy($step)->toScale(2);
            $rounding = Decimal::sub($rounded, $net);
            if (! Decimal::isZero($rounding)) {
                $items[] = ['kind' => 'rounding', 'description' => "Net rounded to the nearest {$step}", 'amount' => $rounding];
                $net = $rounded;
            }
        }

        $line = PayrollLine::query()->create([
            'payroll_run_id' => $run->id, 'employee_id' => $employee->id, 'month' => $month->format('Y-m-d'), 'employee_type' => $employee->employee_type,
            'payroll_policy_id' => $policy->id, 'policy' => $policy->toArray(),
            'monthly_salary' => $salaryUsed, 'daily_rate' => $dailyRate, 'days_paid' => $daysPaid,
            'earnings' => $earnings, 'arrears' => $arrears, 'overtime' => $overtime, 'allowances' => $allowances,
            'component_earnings' => $componentEarnings, 'component_deductions' => $componentDeductions, 'non_taxable_earnings' => $nonTaxable,
            'taxable_income' => $taxable, 'income_tax' => $incomeTax, 'employee_contributions' => $employeeContributions,
            'employer_contributions' => $employerContributions, 'statutory' => $statutory === [] ? null : $statutory,
            'pf_employee' => $pfEmployee, 'pf_employer' => $pfEmployer,
            'attendance_deduction' => $attendanceDeduction, 'calculated_attendance_deduction' => $calculatedAttendance, 'deduction_override_reason' => $overrideReason,
            'fines' => $fines, 'loan_installment' => $loan, 'advance_deduction' => $advance, 'brought_forward' => $broughtForward, 'rounding' => $rounding,
            'net_payable' => $net, 'carried_forward' => $carried, 'written_off' => $writtenOff,
        ]);
        foreach ($items as $i) {
            $line->items()->create(['kind' => $i['kind'], 'description' => mb_substr($i['description'], 0, 255), 'amount' => $i['amount'],
                'source_type' => isset($i['source']) ? $i['source']->getMorphClass() : null, 'source_id' => isset($i['source']) ? $i['source']->getKey() : null]);
        }

        return $line;
    }

    /**
     * Earlier posted months whose base pay is now higher because a pay rate was
     * recorded after they were posted (a back-dated increase). Only the base pay
     * (salary, or days paid × daily rate) is re-worked; attendance deductions and
     * overtime of those months stay as posted. A back-dated decrease is not
     * recovered automatically. Looks back 24 months.
     *
     * @return list<array{line: PayrollLine, due: string, paid: string, amount: string}>
     */
    private function arrearsFor(Employee $employee, string $basis, Carbon $month, PayrollPolicy $policy): array
    {
        $newest = SalaryRevision::query()->where('employee_id', $employee->id)->where('basis', $basis)->max('created_at');
        if ($newest === null) {
            return [];
        }
        $out = [];
        $lines = PayrollLine::query()->with('run')->where('employee_id', $employee->id)->whereNotNull('posted_key')
            ->whereDate('month', '<', $month)->whereDate('month', '>=', $month->copy()->subMonths(24))->orderBy('month')->get();
        foreach ($lines as $line) {
            if ($line->employee_type !== $employee->employee_type || $line->run->posted_at === null || $line->run->posted_at->gte($newest)) {
                continue;
            }
            $rate = $this->salaries->rateForMonth($employee, $basis, $line->month, $line->policy['increaseTiming'] ?? $policy->increaseTiming);
            $due = $basis === SalaryRevision::DAILY
                ? Decimal::round((string) Decimal::of($rate['amount'])->multipliedBy($line->days_paid ?? '0'))
                : $this->salaryFor($rate, $line->month);
            $paid = Decimal::add($line->earnings, Decimal::sum(
                PayrollLineItem::query()->where('kind', 'arrears')->where('source_type', $line->getMorphClass())->where('source_id', $line->id)
                    ->whereHas('line', fn ($q) => $q->whereNotNull('posted_key'))->pluck('amount')
            ));
            $difference = Decimal::sub($due, $paid);
            if (Decimal::compare($difference, '0') > 0) {
                $out[] = ['line' => $line, 'due' => $due, 'paid' => $paid, 'amount' => $difference];
            }
        }

        return $out;
    }

    /**
     * A month's salary from its rate parts (the same sum the payslip shows).
     *
     * @param  array{amount: string, parts: list<array{from: Carbon, to: Carbon, amount: string, days: int}>}  $rate
     */
    private function salaryFor(array $rate, Carbon $month): string
    {
        if (count($rate['parts']) <= 1) {
            return Decimal::round($rate['amount']);
        }
        $total = '0.00';
        foreach ($rate['parts'] as $p) {
            $total = Decimal::add($total, (string) Decimal::of($p['amount'])->multipliedBy($p['days'])->dividedBy($month->daysInMonth, 2, RoundingMode::HalfUp));
        }

        return $total;
    }

    /** The policy assigned to an employee, or null for the company default. */
    public function policyIdFor(Employee $employee): ?int
    {
        $id = DB::table('employee_payroll_policies')->where('employee_id', $employee->id)->value('payroll_policy_id');

        return $id === null ? null : (int) $id;
    }

    public function post(PayrollRun $run, ?string $overrideReason = null): PayrollRun
    {
        try {
            return $this->workflow->post($run, function (PayrollRun $r) {
                $month = Carbon::parse($r->month);
                $date = $month->copy()->endOfMonth();
                foreach ($r->lines()->with(['employee', 'items'])->lockForUpdate()->get() as $line) {
                    $employee = $line->employee;
                    $key = $employee->id.'-'.$month->format('Y-m');
                    if (PayrollLine::query()->where('posted_key', $key)->exists()) {
                        throw new DocumentException("{$employee->name} already has a posted payroll for ".$month->format('M Y').'.');
                    }
                    if (PayrollLine::query()->where('employee_id', $employee->id)->whereDate('month', '>', $month)->whereNotNull('posted_key')->exists()) {
                        throw new DocumentException("{$employee->name} already has a later month's payroll posted; this month would take its carried-forward balance, loan and advance recoveries again. Remove them from this run (recalculate it).");
                    }

                    // Wage work and fines: refuse anything already paid / deducted.
                    $wageIds = $line->items->where('kind', 'wage_work')->pluck('source_id')->map(fn ($id) => (int) $id)->all();
                    if ($wageIds !== []) {
                        $this->wageWorks->markPaid($wageIds, $line->id);
                    }
                    $fineIds = $line->items->where('kind', 'fine')->pluck('source_id')->map(fn ($id) => (int) $id)->all();
                    if ($fineIds !== []) {
                        $this->money->deductFines($fineIds, $line->id, $employee, $date, $r);
                    }

                    if (($line->policy['negativeNet'] ?? null) === 'block' && Decimal::compare($line->carried_forward, '0') > 0) {
                        throw new DocumentException("{$employee->name}'s deductions are more than the pay by {$line->carried_forward}; the payroll policy does not allow a negative net. Reduce a deduction or change the policy, then recalculate.");
                    }

                    $entry = (new JournalEntry($date, base_currency(), "{$r->number} payroll ".$month->format('M Y')." {$employee->name}", $r))
                        ->withDimensions($employee->dimension1_id, $employee->dimension2_id); // the employee's department etc. (P11)
                    $salaryExpense = Decimal::sub(Decimal::add(Decimal::add(Decimal::add($line->employee_type === Employee::TYPE_WAGE ? '0' : $line->earnings, $line->arrears), $line->overtime), $line->allowances), $line->attendance_deduction);
                    // Pay components: allowances add to the pay cost, deductions (canteen, uniform…) reduce it.
                    $salaryExpense = Decimal::sub(Decimal::add($salaryExpense, (string) $line->component_earnings), (string) $line->component_deductions);
                    // Net rounding and a written-off negative net are part of the pay cost.
                    $salaryExpense = Decimal::add(Decimal::add($salaryExpense, $line->rounding), $line->written_off);
                    if (Decimal::compare($salaryExpense, '0') > 0) {
                        $entry->debit('salaries', $salaryExpense)->credit('wages_payable', $salaryExpense, $employee);
                    } elseif (Decimal::compare($salaryExpense, '0') < 0) {
                        // A piece-rate worker's net rounded down: the wages were already owed, so the cut reduces the cost.
                        $cut = Decimal::mul($salaryExpense, '-1');
                        $entry->debit('wages_payable', $cut, $employee, 'Net rounding')->credit('salaries', $cut);
                    }
                    // Statutory deductions (P24): withheld from the employee's pay; the employer's share is an expense.
                    if (Decimal::compare($line->income_tax, '0') > 0) {
                        $entry->debit('wages_payable', $line->income_tax, $employee, 'Income tax withheld')->credit('salary_tax_payable', $line->income_tax);
                    }
                    if (Decimal::compare($line->employee_contributions, '0') > 0) {
                        $entry->debit('wages_payable', $line->employee_contributions, $employee, 'Employee contributions')->credit('contributions_payable', $line->employee_contributions);
                    }
                    // Provident fund (X1): both shares are owed to the member, in the fund account tagged with them.
                    if (Decimal::compare($line->pf_employee, '0') > 0) {
                        $entry->debit('wages_payable', $line->pf_employee, $employee, 'Provident fund (own share)')->credit('provident_fund', $line->pf_employee, $employee);
                    }
                    if (Decimal::compare($line->pf_employer, '0') > 0) {
                        $entry->debit('employer_pf', $line->pf_employer)->credit('provident_fund', $line->pf_employer, $employee, 'Provident fund (employer share)');
                    }
                    if (Decimal::compare($line->employer_contributions, '0') > 0) {
                        $entry->debit('employer_contributions', $line->employer_contributions)->credit('contributions_payable', $line->employer_contributions);
                    }
                    // Gratuity earned this month (IAS 19 accrual, when switched on): salary ÷ 30 × days per year ÷ 12.
                    $accrual = $this->gratuityAccrual($line);
                    if (Decimal::compare($accrual, '0') > 0) {
                        $entry->debit('gratuity', $accrual, null, 'Gratuity accrued')->credit('gratuity_provision', $accrual, null, "Gratuity accrued: {$employee->name}");
                        $line->forceFill(['gratuity_accrual' => $accrual])->save();
                    }
                    foreach ($line->items->where('kind', 'loan') as $item) {
                        $loan = EmployeeLoan::query()->lockForUpdate()->findOrFail($item->source_id);
                        $amount = Decimal::sub('0', $item->amount);
                        if (Decimal::compare($amount, $loan->balance()) > 0) {
                            throw new DocumentException("{$loan->number}: the installment is more than the remaining balance.");
                        }
                        $loan->forceFill(['recovered_amount' => Decimal::add($loan->recovered_amount, $amount)])->save();
                        LoanInstallment::query()->create(['employee_loan_id' => $loan->id, 'payroll_line_id' => $line->id, 'month' => $month->format('Y-m-d'), 'amount' => $amount]);
                        $entry->debit('wages_payable', $amount, $employee, "{$loan->number} installment")->credit('employee_loans', $amount, $employee);
                    }
                    foreach ($line->items->where('kind', 'advance') as $item) {
                        $advance = SalaryAdvance::query()->lockForUpdate()->findOrFail($item->source_id);
                        $amount = Decimal::sub('0', $item->amount);
                        if (Decimal::compare($amount, $advance->balance()) > 0) {
                            throw new DocumentException("{$advance->number} was already recovered.");
                        }
                        $advance->forceFill(['recovered_amount' => Decimal::add($advance->recovered_amount, $amount)])->save();
                        $entry->debit('wages_payable', $amount, $employee, "{$advance->number} advance")->credit('employee_advances', $amount, $employee);
                    }
                    if ($entry->lines !== []) {
                        $this->journals->post($entry);
                    }
                    $line->forceFill(['posted_key' => $key])->save();
                }
            }, $overrideReason);
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'posted_key')) {
                throw new DocumentException('An employee on this payroll already has a posted payroll for the month.');
            }
            throw $e;
        }
    }

    /** Status from what has been paid against the lines: Posted → Partly Paid → Paid. */
    public function refreshPaid(PayrollRun $run): void
    {
        $run = PayrollRun::query()->lockForUpdate()->findOrFail($run->id);
        if (! in_array($run->status, ['posted', 'partly_paid', 'paid'], true)) {
            return;
        }
        $lines = $run->lines()->get();
        $net = Decimal::sum($lines->pluck('net_payable'));
        $paid = Decimal::sum($lines->pluck('paid_amount'));
        $status = Decimal::isZero($paid) ? 'posted' : (Decimal::compare($paid, $net) >= 0 ? 'paid' : 'partly_paid');
        $run->forceFill(['total_paid' => $paid, 'status' => $status])->save();
    }

    private function refreshTotals(PayrollRun $run): void
    {
        $run->forceFill(['total_net' => Decimal::sum($run->lines()->pluck('net_payable'))])->save();
    }

    /** This month's gratuity accrual for a salaried line, or 0 when gratuity or its accrual is off. */
    private function gratuityAccrual(PayrollLine $line): string
    {
        $settings = app(Settings::class);
        if (! (bool) $settings->get('payroll.gratuity_enabled', false) || ! (bool) $settings->get('payroll.gratuity_accrual', false)
            || $line->employee_type === Employee::TYPE_WAGE || Decimal::compare((string) $line->earnings, '0') <= 0) {
            return '0';
        }
        $days = (string) $settings->get('payroll.gratuity_days_per_year', 30);

        return (string) Decimal::of((string) $line->earnings)->multipliedBy($days)->dividedBy('360', 2, RoundingMode::HalfUp);
    }
}
