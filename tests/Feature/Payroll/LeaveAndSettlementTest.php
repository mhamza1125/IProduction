<?php

use App\Modules\Core\Services\Settings;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Services\MoneyMovements;
use App\Modules\Payroll\Livewire\AttendanceGrid;
use App\Modules\Payroll\Livewire\Leave\Form as LeaveForm;
use App\Modules\Payroll\Livewire\Leave\Setup as LeaveSetup;
use App\Modules\Payroll\Livewire\Settlements\Form as SettlementForm;
use App\Modules\Payroll\Models\AttendanceSummary;
use App\Modules\Payroll\Models\EmployeeLoan;
use App\Modules\Payroll\Models\FinalSettlement;
use App\Modules\Payroll\Models\LeaveRequest;
use App\Modules\Payroll\Models\LeaveType;
use App\Modules\Payroll\Services\Attendance;
use App\Modules\Payroll\Services\Leave;
use App\Modules\Payroll\Services\LoansAndAdvances;
use App\Modules\Payroll\Services\Payrolls;
use App\Modules\Payroll\Services\Settlements;
use App\Modules\People\Models\Employee;
use App\Modules\People\Models\SalaryRevision;
use App\Modules\People\Services\SalaryHistory;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $this->leave = app(Leave::class);
    $this->annual = LeaveType::query()->create(['code' => 'AL', 'name' => 'Annual leave', 'is_paid' => true, 'yearly_days' => '14', 'carry_forward_max' => '7', 'encashable' => true]);
    $this->unpaid = LeaveType::query()->create(['code' => 'UL', 'name' => 'Unpaid leave', 'is_paid' => false, 'yearly_days' => '0']);
    $this->omar = Employee::factory()->create(['name' => 'Omar', 'employee_type' => Employee::TYPE_SALARY, 'monthly_salary' => '60000', 'join_date' => '2024-01-01']);
    app(SalaryHistory::class)->add($this->omar, SalaryRevision::MONTHLY, '60000', Carbon::parse('2024-01-01'));
});

function leaveFor(Employee $e, LeaveType $t, string $from, string $to, string $days, bool $approve = true): LeaveRequest
{
    $r = app(Leave::class)->save(null, ['employee_id' => $e->id, 'leave_type_id' => $t->id, 'from_date' => $from, 'to_date' => $to, 'days' => $days]);

    return $approve ? approver(DocumentWorkflow::class)->approve($r) : $r;
}

it('works out balances with entitlement, carry forward, adjustments and approved leave', function () {
    leaveFor($this->omar, $this->annual, '2025-03-03', '2025-03-06', '4');
    // Joined 2024: 7 of 2024's 14 days carry into 2025, so 2025 is 7 + 14 − 4 = 17; again 7 (the cap) carry into 2026.
    expect($this->leave->balance($this->omar, $this->annual, 2024))->toBe('14.00')
        ->and($this->leave->balance($this->omar, $this->annual, 2025))->toBe('17.00')
        ->and($this->leave->carried($this->omar, $this->annual, 2026))->toBe('7.00')
        ->and($this->leave->balance($this->omar, $this->annual, 2026))->toBe('21.00');

    $this->leave->adjust($this->omar, $this->annual, 2026, '-1', 'Correction');
    leaveFor($this->omar, $this->annual, '2026-05-04', '2026-05-05', '1.5');
    expect($this->leave->balance($this->omar, $this->annual, 2026))->toBe('18.50');

    // Joined in July: half the entitlement in the first year.
    $new = Employee::factory()->create(['join_date' => '2026-07-01']);
    expect($this->leave->entitlement($new, $this->annual, 2026))->toBe('7.00');
});

it('refuses overlapping leave, bad day counts, and paid leave over the balance without override', function () {
    leaveFor($this->omar, $this->annual, '2026-02-02', '2026-02-03', '2');
    expect(fn () => leaveFor($this->omar, $this->annual, '2026-02-03', '2026-02-04', '1'))->toThrow(DocumentException::class, 'already has leave')
        ->and(fn () => leaveFor($this->omar, $this->annual, '2026-03-02', '2026-03-03', '3'))->toThrow(DocumentException::class, 'at most 2')
        ->and(fn () => leaveFor($this->omar, $this->annual, '2026-03-02', '2026-03-03', '1.3'))->toThrow(DocumentException::class, 'half days');

    $tooMuch = leaveFor($this->omar, $this->annual, '2026-06-01', '2026-06-30', '25', approve: false);
    $approver = userWith(['leave.approve']);
    expect(fn () => app(DocumentWorkflow::class)->approve(tap($tooMuch, fn () => test()->actingAs($approver))))->toThrow(DocumentException::class, 'left');
    $this->actingAs(userWith(['leave.approve', 'leave.override']));
    expect(app(DocumentWorkflow::class)->approve($tooMuch->fresh())->approved_at)->not->toBeNull();
});

it('fills paid and unpaid leave into the month attendance, splitting leave across months', function () {
    leaveFor($this->omar, $this->annual, '2026-04-29', '2026-05-02', '4'); // 2 days in April, 2 in May
    leaveFor($this->omar, $this->unpaid, '2026-05-11', '2026-05-12', '2');
    leaveFor($this->omar, $this->unpaid, '2026-05-20', '2026-05-20', '1', approve: false); // a draft does not count
    app(Attendance::class)->saveMonth(Carbon::parse('2026-05-01'), [$this->omar->id => ['working_days' => '26', 'late_hours' => '2']]);

    Livewire::test(AttendanceGrid::class)->set('month', '2026-05')->call('fillLeave')->assertDispatched('toast');
    $may = AttendanceSummary::query()->where('employee_id', $this->omar->id)->whereDate('month', '2026-05-01')->sole();
    expect($may->paid_leaves)->toBe('2.00')->and($may->unpaid_leaves)->toBe('2.00')->and($may->late_hours)->toBe('2.00')->and($may->working_days)->toBe('26.00');
    expect($this->leave->monthTotals(Carbon::parse('2026-04-01'))[$this->omar->id]['paid'])->toBe('2.00');
});

it('settles an employee: last days, leave encashment, gratuity, loan recovery and notice', function () {
    app(Settings::class)->setMany(['payroll.gratuity_enabled' => true, 'payroll.gratuity_days_per_year' => 30, 'payroll.gratuity_min_years' => 1]);
    leaveFor($this->omar, $this->annual, '2026-02-02', '2026-02-05', '4'); // 7 carried + 14 − 4 = 17 left
    $moves = app(MoneyMovements::class);
    $moves->postVoucher(approver(DocumentWorkflow::class)->approve($moves->saveVoucher(null, ['voucher_date' => '2026-01-01', 'description' => 'Float'], [
        ['account' => 'money:'.MoneyAccount::cashBook()->id, 'debit' => '100000'], ['account' => 'gl:'.GlAccount::system('owner_capital')->id, 'credit' => '100000']])));
    $loans = app(LoansAndAdvances::class);
    $loans->postLoan(approver(DocumentWorkflow::class)->approve($loans->saveLoan(null, ['employee_id' => $this->omar->id, 'loan_date' => '2026-01-10',
        'amount' => '20000', 'money_account_id' => MoneyAccount::cashBook()->id, 'installment' => '5000', 'start_month' => '2026-02-01'])));

    $settlement = app(Settlements::class)->save(null, ['employee_id' => $this->omar->id, 'exit_date' => '2026-06-15', 'exit_reason' => 'resignation', 'notice_short_days' => '5'],
        [['kind' => 'addition', 'description' => 'Performance bonus', 'amount' => '10000']]);
    $kinds = collect($settlement->lines)->keyBy('kind');

    expect($kinds['final_pay']['amount'])->toBe('30000.00') // 60,000 × 15/30
        ->and($kinds['leave_encashment']['amount'])->toBe('34000.00') // 17 days × 2,000 (60,000 ÷ 30)
        ->and($kinds['gratuity']['amount'])->toBe('120000.00') // 2 completed years × 30 days × 2,000
        ->and($kinds['loan']['amount'])->toBe('-20000.00')
        ->and($kinds['notice']['amount'])->toBe('-10000.00')
        ->and($kinds['addition']['amount'])->toBe('10000.00')
        ->and($settlement->net_payable)->toBe('164000.00');

    app(Settlements::class)->post(approver(DocumentWorkflow::class)->approve($settlement));
    $omar = $this->omar->fresh();
    expect($omar->is_active)->toBeFalse()->and($omar->exit_date->toDateString())->toBe('2026-06-15')
        ->and(EmployeeLoan::query()->sole()->balance())->toBe('0.00')
        ->and($settlement->fresh()->payableBalance())->toBe('164000.00');

    $sum = fn (string $key, string $col) => (string) DB::table('journal_lines as l')->join('gl_accounts as a', 'a.id', '=', 'l.gl_account_id')
        ->where('a.system_key', $key)->where('l.ledgerable_id', $omar->id)->sum("l.{$col}");
    expect((string) DB::table('journal_lines as l')->join('gl_accounts as a', 'a.id', '=', 'l.gl_account_id')->where('a.system_key', 'gratuity')->sum('l.debit'))->toBe('120000.00');
    $owed = DB::table('journal_lines as l')->join('gl_accounts as a', 'a.id', '=', 'l.gl_account_id')->where('a.system_key', 'wages_payable')
        ->where('l.ledgerable_id', $omar->id)->selectRaw('sum(l.credit) - sum(l.debit) as b')->value('b');
    expect((string) $owed)->toBe('164000.00');

    expect(fn () => app(Settlements::class)->save(null, ['employee_id' => $this->omar->id, 'exit_date' => '2026-06-15', 'exit_reason' => 'resignation']))
        ->toThrow(DocumentException::class, 'already has final settlement');
});

it('skips the last days when that month is already in a posted payroll, and gratuity under the minimum service', function () {
    app(Settings::class)->set('payroll.gratuity_enabled', true);
    $newbie = Employee::factory()->create(['employee_type' => Employee::TYPE_SALARY, 'monthly_salary' => '40000', 'join_date' => '2026-01-01']);
    app(SalaryHistory::class)->add($newbie, SalaryRevision::MONTHLY, '40000', Carbon::parse('2026-01-01'));
    app(Payrolls::class)->post(approver(DocumentWorkflow::class)->approve(app(Payrolls::class)->create(Carbon::parse('2026-06-01'))));

    $result = app(Settlements::class)->calculate($newbie, Carbon::parse('2026-06-30'));
    expect(collect($result['lines'])->pluck('kind')->all())->not->toContain('final_pay')->not->toContain('gratuity');
});

it('runs the leave and settlement screens with permissions', function () {
    Livewire::test(LeaveForm::class)->set('employee_id', $this->omar->id)->set('leave_type_id', $this->annual->id)
        ->set('from_date', '2026-08-03')->set('to_date', '2026-08-04')->set('days', '2')->assertSee('Balance')->call('save')->assertHasNoErrors();
    $request = LeaveRequest::query()->sole();
    $this->get(route('payroll.leave.index'))->assertOk()->assertSee($request->number);
    $this->get(route('payroll.leave.show', $request))->assertOk();
    $this->get(route('payroll.leave.setup'))->assertOk()->assertSee('Annual leave');
    Livewire::test(LeaveSetup::class)->call('newType')->set('type.code', 'SL')->set('type.name', 'Sick leave')->set('type.yearly_days', '8')->call('saveType')->assertHasNoErrors();
    Livewire::test(LeaveSetup::class)->set('adjust_employee_id', $this->omar->id)->set('adjust_type_id', $this->annual->id)->set('adjust_days', '3')
        ->set('adjust_reason', 'Opening balance')->call('adjust')->assertHasNoErrors();

    Livewire::test(SettlementForm::class)->set('employee_id', $this->omar->id)->set('exit_date', '2026-09-30')->assertSee(__('Preview'))
        ->call('addLine', 'deduction')->set('manual.0.description', 'Company phone')->set('manual.0.amount', '5000')->call('save')->assertHasNoErrors();
    $settlement = FinalSettlement::query()->sole();
    $this->get(route('payroll.settlements.show', $settlement))->assertOk()->assertSee('Company phone');
    approver(DocumentWorkflow::class)->approve($settlement);
    $this->get(route('payroll.settlements.print', $settlement))->assertOk();

    $hr = userWith(['final_settlements.view']); // no salary.view: amounts are pay
    $this->actingAs($hr)->get(route('payroll.settlements.show', $settlement))->assertForbidden();
    $this->actingAs(userWith(['leave.view']))->get(route('payroll.leave.setup'))->assertForbidden();
});
