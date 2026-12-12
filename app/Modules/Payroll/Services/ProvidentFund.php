<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Core\Services\Settings;
use App\Modules\Payroll\Models\EmployeeLoan;
use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\People\Models\Employee;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Provident fund (X1), off unless switched on. Members contribute a % of their
 * basic pay (the monthly salary, or the daily wage earned) or of gross pay;
 * the employer adds its own %. Payroll deducts the employee share and posts
 * both to Provident Fund Payable, tagged with the employee, so the fund owed
 * to each member is a ledger. On leaving, the final settlement pays out the
 * employee's own share and the vested part of the employer share (vesting by
 * years of service); the rest is credited back to the employer's PF expense.
 * A PF loan is an employee loan marked as such, limited to a % of the member's
 * vested balance.
 */
class ProvidentFund
{
    public const DEFAULTS = [
        'payroll.pf_enabled' => false,
        'payroll.pf_employee_rate' => '8.33',
        'payroll.pf_employer_rate' => '8.33',
        'payroll.pf_basis' => 'basic', // basic | gross
        'payroll.pf_vesting' => '0:100', // years:percent pairs, e.g. "0:0, 3:50, 5:100"
        'payroll.pf_loan_max_percent' => '80',
    ];

    public const BASES = ['basic' => 'Basic pay (salary or daily wage earned)', 'gross' => 'Gross pay (with overtime and allowances)'];

    public function __construct(private readonly Settings $settings) {}

    public function setting(string $key): mixed
    {
        return $this->settings->get($key, self::DEFAULTS[$key]);
    }

    public function enabled(): bool
    {
        return (bool) $this->setting('payroll.pf_enabled');
    }

    public function isMember(Employee $employee, CarbonInterface $month): bool
    {
        return DB::table('pf_members')->where('employee_id', $employee->id)->whereDate('joined_on', '<=', $month->copy()->endOfMonth())
            ->where(fn ($q) => $q->whereNull('left_on')->orWhereDate('left_on', '>=', $month->copy()->startOfMonth()))->exists();
    }

    /**
     * This month's shares.
     *
     * @return array{employee: string, employer: string, base: string}|null null when not a member or switched off
     */
    public function contribution(Employee $employee, CarbonInterface $month, string $basic, string $gross): ?array
    {
        if (! $this->enabled() || ! $this->isMember($employee, $month)) {
            return null;
        }
        $base = $this->setting('payroll.pf_basis') === 'gross' ? $gross : $basic;
        if (Decimal::compare($base, '0') <= 0) {
            return null;
        }
        $part = fn (string $rate) => (string) BigDecimal::of($base)->multipliedBy($rate)->dividedBy(100, 0, RoundingMode::HalfUp)->toScale(2);

        return ['employee' => $part((string) $this->setting('payroll.pf_employee_rate')), 'employer' => $part((string) $this->setting('payroll.pf_employer_rate')), 'base' => Decimal::round($base)];
    }

    /**
     * Vesting schedule, sorted by years: list of [years, percent].
     *
     * @return list<array{0: string, 1: string}>
     */
    public function vesting(?string $text = null): array
    {
        $pairs = [];
        foreach (array_filter(array_map('trim', explode(',', $text ?? (string) $this->setting('payroll.pf_vesting')))) as $pair) {
            if (! preg_match('/^(\d+(?:\.\d+)?)\s*:\s*(\d+(?:\.\d+)?)$/', $pair, $m) || Decimal::compare($m[2], '100') > 0) {
                throw new DocumentException("Vesting \"{$pair}\" must be years:percent, e.g. 3:50 (percent up to 100).");
            }
            $pairs[] = [$m[1], $m[2]];
        }
        usort($pairs, fn ($a, $b) => Decimal::compare($a[0], $b[0]));

        return $pairs === [] ? [['0', '100']] : $pairs;
    }

    /** Percent of the employer share vested after the given years of service. */
    public function vestedPercent(string $serviceYears): string
    {
        $percent = '0';
        foreach ($this->vesting() as [$years, $p]) {
            if (Decimal::compare($serviceYears, $years) >= 0) {
                $percent = $p;
            }
        }

        return $percent;
    }

    /**
     * A member's shares from posted payrolls.
     *
     * @return array{employee: string, employer: string}
     */
    public function balance(Employee $employee): array
    {
        $lines = PayrollLine::query()->where('employee_id', $employee->id)->whereNotNull('posted_key');

        return ['employee' => Decimal::sum((clone $lines)->pluck('pf_employee')), 'employer' => Decimal::sum((clone $lines)->pluck('pf_employer'))];
    }

    /**
     * Monthly statement with running totals.
     *
     * @return Collection<int, array{month: string, employee: string, employer: string, total: string}>
     */
    public function statement(Employee $employee): Collection
    {
        $running = '0.00';

        return PayrollLine::query()->where('employee_id', $employee->id)->whereNotNull('posted_key')
            ->where(fn ($q) => $q->where('pf_employee', '>', 0)->orWhere('pf_employer', '>', 0))->orderBy('month')->get()
            ->map(function (PayrollLine $l) use (&$running) {
                $running = Decimal::add($running, Decimal::add($l->pf_employee, $l->pf_employer));

                return ['month' => $l->month->format('Y-m'), 'employee' => $l->pf_employee, 'employer' => $l->pf_employer, 'total' => $running];
            });
    }

    /** The most a member can borrow against the fund now. */
    public function loanLimit(Employee $employee, string $serviceYears): string
    {
        $b = $this->balance($employee);
        $vested = Decimal::add($b['employee'], Decimal::round((string) BigDecimal::of($b['employer'])->multipliedBy($this->vestedPercent($serviceYears))->dividedBy(100, 2, RoundingMode::Down)));
        $limit = Decimal::round((string) BigDecimal::of($vested)->multipliedBy((string) $this->setting('payroll.pf_loan_max_percent'))->dividedBy(100, 2, RoundingMode::Down));
        $outstanding = Decimal::sum(EmployeeLoan::query()->where('employee_id', $employee->id)->where('is_pf_loan', true)->whereNull('cancelled_at')
            ->get()->map(fn (EmployeeLoan $l) => $l->balance()));

        $left = Decimal::sub($limit, $outstanding);

        return Decimal::isNegative($left) ? '0.00' : $left;
    }

    /**
     * Adds or updates members: employee id => member number ('' allowed).
     *
     * @param  array<int, string|null>  $members
     */
    public function setMembers(array $members, CarbonInterface $joinedOn): void
    {
        DB::transaction(function () use ($members, $joinedOn) {
            $keep = array_map('intval', array_keys($members));
            DB::table('pf_members')->whereNotIn('employee_id', $keep)->whereNull('left_on')->update(['left_on' => $joinedOn->copy()->subDay()->toDateString(), 'updated_at' => now()]);
            foreach ($members as $employeeId => $no) {
                $row = DB::table('pf_members')->where('employee_id', $employeeId)->first();
                $values = ['member_no' => trim((string) $no) ?: null, 'left_on' => null, 'updated_at' => now()];
                $row ? DB::table('pf_members')->where('id', $row->id)->update($values + ($row->left_on ? ['joined_on' => $joinedOn->toDateString()] : []))
                    : DB::table('pf_members')->insert($values + ['employee_id' => $employeeId, 'joined_on' => $joinedOn->toDateString(), 'created_at' => now()]);
            }
            activity('payroll')->event('updated')->withProperties(['members' => count($members)])->log('Changed provident fund members');
        });
    }

    public function markLeft(Employee $employee, CarbonInterface $date): void
    {
        DB::table('pf_members')->where('employee_id', $employee->id)->whereNull('left_on')->update(['left_on' => $date->toDateString(), 'updated_at' => now()]);
    }
}
