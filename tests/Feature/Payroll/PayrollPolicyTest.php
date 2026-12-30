<?php

use App\Modules\Core\Livewire\Settings\Payroll as PayrollSettings;
use App\Modules\Core\Services\Settings;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Services\Ledgers;
use App\Modules\Finance\Services\MoneyMovements;
use App\Modules\Payroll\Livewire\Policies\Index as Policies;
use App\Modules\Payroll\Models\PayrollPolicy;
use App\Modules\Payroll\Services\Attendance;
use App\Modules\Payroll\Services\LoansAndAdvances;
use App\Modules\Payroll\Services\PayrollPolicies;
use App\Modules\Payroll\Services\Payrolls;
use App\Modules\People\Models\Employee;
use App\Modules\Production\Services\WageWorks;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use Carbon\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $this->payrolls = app(Payrolls::class);
    $this->nov = Carbon::parse('2026-11-01');   // 30 days
    $this->staff = Employee::factory()->create(['name' => 'Staff', 'employee_type' => Employee::TYPE_SALARY, 'monthly_salary' => '60000']);
    $this->worker = Employee::factory()->create(['name' => 'Worker', 'employee_type' => Employee::TYPE_SALARY, 'monthly_salary' => '60000']);
    // The same attendance for both.
    $same = ['unpaid_leaves' => '1', 'half_days' => '2', 'late_hours' => '3', 'late_count' => '6', 'overtime_hours' => '4', 'rest_day_overtime_hours' => '2', 'holiday_overtime_hours' => '1'];
    app(Attendance::class)->saveMonth($this->nov, [$this->staff->id => $same, $this->worker->id => $same]);
});

function payPolicy(array $values, array $employees = []): PayrollPolicy
{
    return app(PayrollPolicies::class)->save(null, $values + ['name' => 'Policy '.uniqid()], array_map(fn ($e) => $e->id, $employees));
}

function lineOf($run, Employee $e)
{
    return $run->lines()->where('employee_id', $e->id)->with('items')->sole();
}

it('runs the same attendance through two policies', function () {
    // Staff: company default (30 fixed days, 8 h, half day 0.5, hourly lates without grace, all overtime × 1).
    // Workers: calendar days (30 in Nov), 10 h days, 3 lates = 1 day, rest day × 1.5, holiday × 2, rounded to 100.
    payPolicy(['day_basis' => 'calendar', 'daily_hours' => '10', 'late_method' => 'days_per_lates', 'lates_per_day' => 3, 'half_day_fraction' => '0.5',
        'rest_day_multiplier' => '1.5', 'holiday_multiplier' => '2', 'net_rounding' => '100'], [$this->worker]);

    $run = $this->payrolls->create($this->nov);
    $staff = lineOf($run, $this->staff);
    $worker = lineOf($run, $this->worker);

    // Staff: daily 2,000, hourly 250. Unpaid 1 day 2,000 + half days 2 × 0.5 × 2,000 = 2,000 + late 3 h × 250 = 750.
    // Overtime (4 + 2 + 1) h × 250 × 1 = 1,750.
    expect($staff->calculated_attendance_deduction)->toBe('4750.00')
        ->and($staff->overtime)->toBe('1750.00')
        ->and($staff->net_payable)->toBe('57000.00')
        ->and($staff->policy['name'])->toBe('Company default')
        ->and($staff->payroll_policy_id)->toBeNull();

    // Worker: daily 2,000, hourly 200. Unpaid 2,000 + half days 2,000 + 6 lates ÷ 3 = 2 days 4,000 = 8,000.
    // Overtime 4 × 200 × 1 = 800, rest day 2 × 200 × 1.5 = 600, holiday 1 × 200 × 2 = 400 → 1,800.
    // Net 60,000 − 8,000 + 1,800 = 53,800 (already a multiple of 100).
    expect($worker->calculated_attendance_deduction)->toBe('8000.00')
        ->and($worker->overtime)->toBe('1800.00')
        ->and($worker->net_payable)->toBe('53800.00')
        ->and($worker->policy['lateMethod'])->toBe('days_per_lates')
        ->and($worker->items->pluck('description')->implode(' | '))->toContain('Late arrivals 6 ÷ 3 = 2 day(s)', 'Holiday overtime 1.00 h', 'calendar days');
});

it('applies late grace minutes per arrival and rounds net pay into the pay cost', function () {
    payPolicy(['late_grace_minutes' => 15, 'net_rounding' => '100'], [$this->staff]);
    $run = $this->payrolls->create($this->nov);
    $line = lineOf($run, $this->staff);

    // 3 h late less 6 × 15 min grace = 1.5 h × 250 = 375; attendance 2,000 + 2,000 + 375.
    expect($line->calculated_attendance_deduction)->toBe('4375.00')
        // 60,000 − 4,375 + 1,750 = 57,375 → 57,400.
        ->and($line->rounding)->toBe('25.00')
        ->and($line->net_payable)->toBe('57400.00');

    app(Payrolls::class)->post(approver(DocumentWorkflow::class)->approve($run));
    // Salaries (both employees) include the rounding; wages payable equals the net pay.
    $ledgers = app(Ledgers::class);
    expect($ledgers->accountBalance(GlAccount::system('wages_payable')))->toBe('-'.Decimal::add('57400.00', lineOf($run, $this->worker)->net_payable));
});

it('rounds a piece-rate worker\'s net down without leaving a balance in wages payable', function () {
    $karim = Employee::factory()->create(['name' => 'Karim', 'employee_type' => Employee::TYPE_WAGE, 'monthly_salary' => null]);
    payPolicy(['net_rounding' => '100'], [$karim]);
    $wages = app(WageWorks::class);
    approver(WageWorks::class)->approve($wages->recordManual($karim, Carbon::parse('2026-11-05'), 'Packing cartons', '101', '30'));

    $run = $this->payrolls->create($this->nov, null, Employee::TYPE_WAGE);
    $line = lineOf($run, $karim);
    // 101 × 30 = 3,030 → 3,000.
    expect($line->rounding)->toBe('-30.00')->and($line->net_payable)->toBe('3000.00');

    app(Payrolls::class)->post(approver(DocumentWorkflow::class)->approve($run));
    $ledgers = app(Ledgers::class);
    expect($ledgers->partyBalance($karim))->toBe('-3000.00')
        ->and($ledgers->accountBalance(GlAccount::system('wages_payable')))->toBe('-3000.00');
});

it('carries forward, writes off or blocks a negative net', function () {
    $loan = function (Employee $e) {
        $svc = app(LoansAndAdvances::class);
        $svc->postLoan(approver(DocumentWorkflow::class)->approve($svc->saveLoan(null, ['employee_id' => $e->id, 'loan_date' => '2026-10-15', 'amount' => '200000',
            'money_account_id' => MoneyAccount::cashBook()->id, 'installment' => '70000', 'start_month' => '2026-11-01'])));
    };
    $mm = app(MoneyMovements::class);
    $mm->postVoucher(approver(DocumentWorkflow::class)->approve($mm->saveVoucher(null, ['voucher_date' => '2026-10-01', 'description' => 'Float'], [
        ['account' => 'money:'.MoneyAccount::cashBook()->id, 'debit' => '1000000'], ['account' => 'gl:'.GlAccount::system('owner_capital')->id, 'credit' => '1000000']])));
    $loan($this->staff);
    $loan($this->worker);
    payPolicy(['negative_net' => 'zero'], [$this->worker]);

    // Both: 57,000 before the 70,000 installment. Staff (company default, carry forward): −13,000 carried. Worker (write-off policy): −13,000 written off.
    $run = $this->payrolls->create($this->nov);
    $staff = lineOf($run, $this->staff);
    $worker = lineOf($run, $this->worker);
    expect($staff->carried_forward)->toBe('13000.00')->and($staff->written_off)->toBe('0.00')
        ->and($worker->net_payable)->toBe('0.00')->and($worker->carried_forward)->toBe('0.00')->and($worker->written_off)->toBe('13000.00');

    app(Payrolls::class)->post(approver(DocumentWorkflow::class)->approve($run));
    // The worker's payable is cleared by the write-off; the staff member owes 13,000 (debit balance).
    $ledgers = app(Ledgers::class);
    expect($ledgers->accountBalance(GlAccount::system('wages_payable')))->toBe('13000.00');

    // Blocking policy: posting is refused.
    $december = Carbon::parse('2026-12-01');
    payPolicy(['negative_net' => 'block'], [$this->staff]);
    $run2 = $this->payrolls->create($december);
    expect(fn () => app(Payrolls::class)->post(approver(DocumentWorkflow::class)->approve($run2)))->toThrow(DocumentException::class, 'negative net');
});

it('takes advances before a capped loan installment when the policy says so', function () {
    $svc = app(LoansAndAdvances::class);
    $cash = MoneyAccount::cashBook();
    $mm = app(MoneyMovements::class);
    $mm->postVoucher(approver(DocumentWorkflow::class)->approve($mm->saveVoucher(null, ['voucher_date' => '2026-10-01', 'description' => 'Float'], [
        ['account' => 'money:'.$cash->id, 'debit' => '1000000'], ['account' => 'gl:'.GlAccount::system('owner_capital')->id, 'credit' => '1000000']])));
    $svc->postLoan(approver(DocumentWorkflow::class)->approve($svc->saveLoan(null, ['employee_id' => $this->staff->id, 'loan_date' => '2026-10-15', 'amount' => '100000',
        'money_account_id' => $cash->id, 'installment' => '20000', 'start_month' => '2026-11-01'])));
    $svc->postAdvance(approver(DocumentWorkflow::class)->approve($svc->saveAdvance(null, ['employee_id' => $this->staff->id, 'advance_date' => '2026-11-10',
        'amount' => '45000', 'salary_month' => '2026-11-01', 'money_account_id' => $cash->id])));
    payPolicy(['loan_priority' => 'advance_first'], [$this->staff]);

    // Available before recoveries 57,000: advance 45,000 first, then the loan only 12,000 of the 20,000 due.
    $line = lineOf($this->payrolls->create($this->nov), $this->staff);
    expect($line->advance_deduction)->toBe('45000.00')->and($line->loan_installment)->toBe('12000.00')->and($line->net_payable)->toBe('0.00')
        ->and($line->items->firstWhere('kind', 'loan')->description)->toContain('12000.00 of 20000.00 due');
});

it('never changes a posted payroll when a policy is edited', function () {
    $p = payPolicy(['overtime_multiplier' => '2'], [$this->staff]);
    $run = $this->payrolls->create($this->nov);
    app(Payrolls::class)->post(approver(DocumentWorkflow::class)->approve($run));
    $before = lineOf($run, $this->staff)->only(['overtime', 'net_payable', 'policy']);

    app(PayrollPolicies::class)->save($p, ['overtime_multiplier' => '5', 'name' => 'Changed']);
    app(Settings::class)->set('payroll.overtime_multiplier', '3');

    expect(lineOf($run->fresh(), $this->staff)->only(['overtime', 'net_payable', 'policy']))->toBe($before)
        ->and(fn () => $this->payrolls->generate($run->fresh()))->toThrow(DocumentException::class);
});

it('manages policies with permissions and validation', function () {
    Livewire::test(Policies::class)->call('create')
        ->set('name', 'Factory')->set('day_basis', 'calendar')->set('employee_ids', [$this->worker->id])->call('save')->assertHasNoErrors();
    $policy = PayrollPolicy::query()->where('name', 'Factory')->sole();
    expect($policy->day_basis)->toBe('calendar')->and($policy->employees()->pluck('employees.id')->all())->toBe([$this->worker->id])
        ->and(app(Payrolls::class)->policyIdFor($this->worker))->toBe($policy->id);

    Livewire::test(Policies::class)->call('create')->set('name', 'Factory')->set('late_method', 'nope')->set('daily_hours', '0')->set('net_rounding', '7')
        ->call('save')->assertHasErrors(['name' => 'unique', 'late_method', 'daily_hours', 'net_rounding']);

    // Used policies cannot be deleted.
    Livewire::test(Policies::class)->call('delete', $policy->id)->assertDispatched('toast');
    expect(PayrollPolicy::query()->whereKey($policy->id)->exists())->toBeTrue();

    $this->actingAs(userWith(['payroll_policies.view']));
    $this->get(route('payroll.policies'))->assertOk()->assertSee('Factory');
    Livewire::test(Policies::class)->call('create')->set('name', 'X')->call('save')->assertForbidden();
    Livewire::test(Policies::class)->call('delete', $policy->id)->assertForbidden();
    $this->actingAs(userWith([]));
    $this->get(route('payroll.policies'))->assertForbidden();
});

it('saves the new company default rules in Settings > Payroll', function () {
    Livewire::test(PayrollSettings::class)
        ->assertSet('negative_net', 'carry_forward')->assertSet('day_basis', 'fixed')
        ->set('negative_net', 'block')->set('late_grace_minutes', 10)->set('net_rounding', '10')->call('save')->assertHasNoErrors();
    $settings = app(Settings::class);
    $settings->flush();
    expect($settings->get('payroll.negative_net'))->toBe('block')->and($settings->get('payroll.late_grace_minutes'))->toBe(10)
        ->and(App\Modules\Payroll\Support\PayrollPolicy::companyDefault()->netRounding)->toBe('10');
});
