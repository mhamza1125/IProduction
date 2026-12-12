<?php

use App\Modules\Core\Services\Settings;
use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\Payroll\Services\Attendance;
use App\Modules\Payroll\Services\Payrolls;
use App\Modules\People\Imports\EmployeesImport;
use App\Modules\People\Livewire\Employees\Form as EmployeeForm;
use App\Modules\People\Livewire\Employees\SalaryHistoryPanel;
use App\Modules\People\Models\Employee;
use App\Modules\People\Models\SalaryRevision;
use App\Modules\People\Services\SalaryHistory;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use Carbon\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $this->history = app(SalaryHistory::class);
    $this->sara = Employee::factory()->create(['name' => 'Sara', 'employee_type' => Employee::TYPE_SALARY, 'monthly_salary' => '50000', 'join_date' => '2025-01-01']);
    $this->history->add($this->sara, SalaryRevision::MONTHLY, '50000', Carbon::parse('2025-01-01'), 'Starting salary');
});

function salaryRun(string $month, ?string $type = null)
{
    return app(Payrolls::class)->create(Carbon::parse($month), null, $type);
}

function salaryPost($run)
{
    return app(Payrolls::class)->post(approver(DocumentWorkflow::class)->approve($run));
}

function payLine($run, Employee $e): PayrollLine
{
    return $run->lines()->where('employee_id', $e->id)->sole();
}

it('keeps every pay rate with its effective date and shows the one in force today', function () {
    $this->history->add($this->sara, SalaryRevision::MONTHLY, '55000', Carbon::parse('2026-07-01'), 'Annual increment');
    $this->history->add($this->sara, SalaryRevision::MONTHLY, '60000', now()->addMonth()->startOfMonth(), 'Promotion');

    expect($this->history->history($this->sara)->pluck('amount')->all())->toBe(['60000.00', '55000.00', '50000.00'])
        ->and($this->sara->fresh()->monthly_salary)->toBe('55000.00'); // the future one is not current yet

    $this->travelTo(now()->addMonth()->startOfMonth()->addHour());
    $this->artisan('salaries:sync')->assertSuccessful();
    expect($this->sara->fresh()->monthly_salary)->toBe('60000.00');
});

it('refuses a rate before joining, a duplicate date and a zero amount', function () {
    expect(fn () => $this->history->add($this->sara, SalaryRevision::MONTHLY, '60000', Carbon::parse('2024-12-31')))->toThrow(DocumentException::class, 'joining date')
        ->and(fn () => $this->history->add($this->sara, SalaryRevision::MONTHLY, '60000', Carbon::parse('2025-01-01')))->toThrow(DocumentException::class, 'already')
        ->and(fn () => $this->history->add($this->sara, SalaryRevision::MONTHLY, '0', Carbon::parse('2026-01-01')))->toThrow(DocumentException::class, 'more than zero');
});

it('applies a change dated after the 1st from the next month by default', function () {
    $this->history->add($this->sara, SalaryRevision::MONTHLY, '62000', Carbon::parse('2026-03-15'));
    $this->history->add($this->sara, SalaryRevision::MONTHLY, '70000', Carbon::parse('2026-06-01'));

    expect(payLine(salaryRun('2026-03-01'), $this->sara)->earnings)->toBe('50000.00')
        ->and(payLine(salaryRun('2026-04-01'), $this->sara)->earnings)->toBe('62000.00')
        ->and(payLine(salaryRun('2026-06-01'), $this->sara)->earnings)->toBe('70000.00'); // dated the 1st: that month
});

it('splits the month by days when the policy says prorate', function () {
    app(Settings::class)->set('payroll.increase_timing', 'prorate');
    $this->history->add($this->sara, SalaryRevision::MONTHLY, '62000', Carbon::parse('2026-03-15'));

    $line = payLine(salaryRun('2026-03-01'), $this->sara);
    // 14 days at 50,000 and 17 days at 62,000 out of 31.
    expect($line->earnings)->toBe('56580.65')
        ->and($line->items()->where('kind', 'salary')->pluck('amount')->all())->toBe(['22580.65', '34000.00'])
        ->and($line->policy['increaseTiming'])->toBe('prorate');
});

it('pays a daily-wage worker days present × daily rate: 20 × 1,500 = 30,000', function () {
    $worker = Employee::factory()->create(['name' => 'Bilal', 'employee_type' => Employee::TYPE_DAILY, 'monthly_salary' => null, 'join_date' => '2025-01-01']);
    $this->history->add($worker, SalaryRevision::DAILY, '1500', Carbon::parse('2025-01-01'));
    app(Attendance::class)->saveMonth(Carbon::parse('2026-05-01'), [$worker->id => ['days_present' => '20']]);

    $line = payLine(salaryRun('2026-05-01', Employee::TYPE_DAILY), $worker);
    expect($line->earnings)->toBe('30000.00')->and($line->daily_rate)->toBe('1500.00')->and($line->days_paid)->toBe('20.00')
        ->and($line->monthly_salary)->toBeNull()->and($line->net_payable)->toBe('30000.00');

    // Paid leave is paid, a half day pays half (half-day fraction 0.5), overtime at the hourly rate.
    app(Attendance::class)->saveMonth(Carbon::parse('2026-06-01'), [$worker->id => ['days_present' => '20', 'paid_leaves' => '1', 'half_days' => '2', 'overtime_hours' => '8']]);
    $june = payLine(salaryRun('2026-06-01', Employee::TYPE_DAILY), $worker);
    expect($june->days_paid)->toBe('22.00')->and($june->earnings)->toBe('33000.00')->and($june->overtime)->toBe('1500.00');

    $posted = salaryPost(salaryRun('2026-07-01', Employee::TYPE_DAILY));
    expect(payLine($posted, $worker)->earnings)->toBe('0.00') // no attendance entered: nothing paid, and the slip says why
        ->and(payLine($posted, $worker)->items()->where('kind', 'daily_wage')->value('description'))->toContain('No days present');
});

it('posts daily wages to salaries expense and wages payable', function () {
    $worker = Employee::factory()->create(['employee_type' => Employee::TYPE_DAILY, 'monthly_salary' => null, 'join_date' => '2025-01-01']);
    $this->history->add($worker, SalaryRevision::DAILY, '1500', Carbon::parse('2025-01-01'));
    app(Attendance::class)->saveMonth(Carbon::parse('2026-05-01'), [$worker->id => ['days_present' => '20']]);
    salaryPost(salaryRun('2026-05-01', Employee::TYPE_DAILY));

    $line = DB::table('journal_lines as l')->join('gl_accounts as a', 'a.id', '=', 'l.gl_account_id')->where('a.system_key', 'wages_payable')
        ->where('l.ledgerable_id', $worker->id)->sum('l.credit');
    expect((string) $line)->toBe('30000.00');
});

it('pays a back-dated increase as arrears in the next payroll, only once', function () {
    salaryPost(salaryRun('2026-01-01'));
    salaryPost(salaryRun('2026-02-01'));
    $this->travel(1)->minutes(); // the increase is recorded after those payrolls were posted

    $this->history->add($this->sara, SalaryRevision::MONTHLY, '60000', Carbon::parse('2026-01-01'), 'Increment approved late');
    $march = salaryRun('2026-03-01');
    $line = payLine($march, $this->sara);
    expect($line->earnings)->toBe('60000.00')->and($line->arrears)->toBe('20000.00')->and($line->net_payable)->toBe('80000.00')
        ->and($line->items()->where('kind', 'arrears')->count())->toBe(2);

    salaryPost($march);
    expect(payLine(salaryRun('2026-04-01'), $this->sara)->arrears)->toBe('0.00');

    // The arrears are part of the salary expense posted.
    $expense = DB::table('journal_lines as l')->join('gl_accounts as a', 'a.id', '=', 'l.gl_account_id')->where('a.system_key', 'salaries')
        ->whereDate('l.line_date', '2026-03-31')->sum('l.debit');
    expect((string) $expense)->toBe('80000.00');
});

it('deletes a rate no posted payroll used, and keeps one that was used', function () {
    $wrong = $this->history->add($this->sara, SalaryRevision::MONTHLY, '99000', Carbon::parse('2026-02-01'), 'Typo');
    $this->history->remove($wrong);
    expect(SalaryRevision::query()->find($wrong->id))->toBeNull()->and($this->sara->fresh()->monthly_salary)->toBe('50000.00');

    $real = $this->history->add($this->sara, SalaryRevision::MONTHLY, '55000', Carbon::parse('2026-02-01'));
    salaryPost(salaryRun('2026-02-01'));
    expect(fn () => $this->history->remove($real))->toThrow(DocumentException::class, 'posted payroll');
});

it('creates the starting rate from the employee form and locks it afterwards', function () {
    Livewire::test(EmployeeForm::class)->set('name', 'Daily Dan')->set('employee_type', 'daily')->set('join_date', '2026-03-01')
        ->call('save')->assertHasErrors('daily_rate');
    Livewire::test(EmployeeForm::class)->set('name', 'Daily Dan')->set('employee_type', 'daily')->set('join_date', '2026-03-01')->set('daily_rate', '1800')
        ->call('save')->assertHasNoErrors();
    $dan = Employee::query()->where('name', 'Daily Dan')->sole();
    expect($dan->daily_rate)->toBe('1800.00')->and($this->history->inForce($dan, SalaryRevision::DAILY, now())->effective_from->toDateString())->toBe('2026-03-01');

    // Editing the employee cannot change a rate that has a history.
    Livewire::test(EmployeeForm::class, ['employee' => $dan])->assertSet('daily_rate', '1800.00')->set('daily_rate', '5000')->set('phone', '0300')->call('save')->assertHasNoErrors();
    expect($dan->fresh()->daily_rate)->toBe('1800.00')->and($dan->fresh()->phone)->toBe('0300');
});

it('records changes on the employee page with permission, and hides pay without salary.view', function () {
    Livewire::test(SalaryHistoryPanel::class, ['employee' => $this->sara])->assertSee('50,000.00')
        ->set('amount', '65000')->set('effective_from', '2026-09-01')->set('reason', 'Promotion')->call('record')->assertHasNoErrors()
        ->set('amount', '65000')->set('effective_from', '2024-01-01')->call('record')->assertHasErrors('effective_from');
    expect($this->history->history($this->sara)->first()->amount)->toBe('65000.00');

    $hr = userWith(['employees.view', 'salary.view']);
    Livewire::actingAs($hr)->test(SalaryHistoryPanel::class, ['employee' => $this->sara])->set('amount', '1')->set('effective_from', '2026-10-01')->call('record')->assertForbidden();
    $this->actingAs(userWith(['employees.view']))->get(route('people.employees.show', $this->sara))->assertOk()->assertDontSee(__('Pay history'));
    $this->actingAs($hr)->get(route('people.employees.show', $this->sara))->assertOk()->assertSee(__('Pay history'));
});

it('lists pay changes in the pay history report', function () {
    $this->history->add($this->sara, SalaryRevision::MONTHLY, '55000', Carbon::parse('2026-07-01'), 'Annual increment');
    $this->get(route('reports.show', ['key' => 'pay-history', 'f' => ['from' => '2026-01-01', 'to' => '2026-12-31']]))->assertOk()
        ->assertSee('Annual increment')->assertSee('10.0%');
});

it('imports daily-wage employees with their starting rate in the pay history', function () {
    $import = new EmployeesImport;
    $row = ['code' => 'EMP-0900', 'name' => 'Imran', 'type' => 'daily', 'monthly_salary' => '', 'daily_rate' => '', 'join_date' => '2026-02-01'];
    expect($import->validate($row, []))->toHaveKey('daily_rate');

    $import->save(['daily_rate' => '1600'] + $row);
    $imran = Employee::query()->where('code', 'EMP-0900')->sole();
    expect($imran->employee_type)->toBe('daily')->and($imran->daily_rate)->toBe('1600.00')
        ->and($this->history->history($imran)->sole()->effective_from->toDateString())->toBe('2026-02-01');

    // Importing again does not overwrite a rate that has a history.
    $import->save(['daily_rate' => '9999'] + $row);
    expect($imran->fresh()->daily_rate)->toBe('1600.00')->and($this->history->history($imran))->toHaveCount(1);
});
