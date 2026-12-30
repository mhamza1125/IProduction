<?php

use App\Modules\Core\Models\Lookup;
use App\Modules\Core\Services\Settings;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Services\Ledgers;
use App\Modules\Payroll\Livewire\PaySetup\Index as PaySetup;
use App\Modules\Payroll\Models\AttendanceDay;
use App\Modules\Payroll\Models\AttendancePunch;
use App\Modules\Payroll\Models\AttendanceSummary;
use App\Modules\Payroll\Models\Holiday;
use App\Modules\Payroll\Models\PayComponent;
use App\Modules\Payroll\Models\Shift;
use App\Modules\Payroll\Services\AttendanceDevices;
use App\Modules\Payroll\Services\PayComponents;
use App\Modules\Payroll\Services\PayrollPolicies;
use App\Modules\Payroll\Services\Payrolls;
use App\Modules\Payroll\Services\Shifts;
use App\Modules\People\Models\Employee;
use App\Modules\Reports\Services\Reports;
use App\Support\Documents\DocumentWorkflow;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
 * Stage 6 of docs/STANDARDIZATION.md: shifts, absence, early leave, pay components, salary sheet.
 */

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $this->nov = Carbon::parse('2026-11-01'); // 30 days, 5 Sundays
    $this->day = Shift::query()->where('is_default', true)->sole();
    $this->night = Shift::query()->create(['name' => 'Night', 'start_time' => '22:00', 'end_time' => '06:00', 'late_grace_minutes' => 10, 'early_grace_minutes' => 5, 'overtime_after_minutes' => 30, 'is_active' => true]);
    $this->stitching = Lookup::query()->create(['type' => 'department', 'name' => 'Stitching', 'is_active' => true]);
});

function punch(Employee $e, string $at): void
{
    AttendancePunch::query()->create(['employee_id' => $e->id, 'punched_at' => $at, 'source' => 'manual']);
}

it('resolves the shift from the employee, then the department, then the company default', function () {
    $shifts = app(Shifts::class);
    $ali = Employee::factory()->create(['department_id' => $this->stitching->id]);

    expect($shifts->resolve($ali))->toMatchArray(['level' => 'company'])->and($shifts->resolve($ali)['shift']->id)->toBe($this->day->id);

    DB::table('department_shifts')->insert(['department_id' => $this->stitching->id, 'shift_id' => $this->night->id, 'created_at' => now(), 'updated_at' => now()]);
    expect($shifts->resolve($ali->fresh())['level'])->toBe('department');

    $ali->forceFill(['shift_id' => $this->day->id])->save();
    expect($shifts->resolve($ali->fresh())['level'])->toBe('employee')->and($shifts->resolve($ali->fresh())['shift']->id)->toBe($this->day->id);
});

it('works out a night shift across midnight, with its own grace', function () {
    $guard = Employee::factory()->create(['shift_id' => $this->night->id]);
    punch($guard, '2026-11-02 22:08:00');
    punch($guard, '2026-11-03 05:50:00');
    app(AttendanceDevices::class)->recompute($guard->id, ['2026-11-03']);

    $day = AttendanceDay::query()->where('employee_id', $guard->id)->sole();
    expect($day->work_date->toDateString())->toBe('2026-11-02')
        ->and($day->late_minutes)->toBe(0)       // 8 minutes, inside the 10-minute grace
        ->and($day->early_minutes)->toBe(10)     // left 10 minutes early, after a 5-minute grace
        ->and($day->status)->toBe('present');
});

it('counts absence from working days, weekly offs and holidays, and payroll deducts it and early leaving', function () {
    app(Settings::class)->set('attendance.weekly_off_days', '7');
    Holiday::query()->create(['holiday_date' => '2026-11-09', 'name' => 'Iqbal Day']);
    $ali = Employee::factory()->create(['employee_type' => Employee::TYPE_SALARY, 'monthly_salary' => '30000']);
    app(PayrollPolicies::class)->save(null, ['name' => 'Factory', 'deduct_early_leave' => true], [$ali->id]);

    // Present 20 days (Mondays to Saturdays from the 2nd), leaving an hour early on one of them.
    $days = collect(range(2, 28))->map(fn ($d) => sprintf('2026-11-%02d', $d))
        ->reject(fn ($d) => Carbon::parse($d)->isSunday() || $d === '2026-11-09')->take(20);
    foreach ($days as $i => $d) {
        punch($ali, $d.' 08:55:00');
        punch($ali, $d.($i === 0 ? ' 16:00:00' : ' 17:05:00'));
    }
    app(AttendanceDevices::class)->recompute($ali->id, $days->values()->all());
    app(AttendanceDevices::class)->applyToMonth($this->nov);

    $att = AttendanceSummary::query()->where('employee_id', $ali->id)->sole();
    // November: 30 days − 5 Sundays − 1 holiday = 24 working days; 20 present, no leave: 4 absent.
    expect($att->working_days)->toBe('24.00')->and($att->days_off)->toBe('6.00')->and($att->absent_days)->toBe('4.00')
        ->and($att->early_hours)->toBe('1.00')->and($att->early_count)->toBe('1.00');

    $line = app(Payrolls::class)->create($this->nov)->lines()->where('employee_id', $ali->id)->with('items')->sole();
    // Daily 1,000; hourly 125: absent 4 × 1,000 + early 1 h × 125.
    expect($line->items->pluck('description')->implode(' | '))->toContain('Absent days 4.00')->toContain('Early leaving 1.00 h')
        ->and($line->calculated_attendance_deduction)->toBe('4125.00');
});

it('pays allowance and deduction types from their effective dates, itemized, with non-taxable ones out of taxable income', function () {
    $ali = Employee::factory()->create(['employee_type' => Employee::TYPE_SALARY, 'monthly_salary' => '50000']);
    $svc = app(PayComponents::class);
    $house = $svc->saveComponent(null, ['name' => 'House rent', 'kind' => 'earning', 'calc' => 'percent', 'value' => '10', 'taxable' => true]);
    $travel = $svc->saveComponent(null, ['name' => 'Travel', 'kind' => 'earning', 'calc' => 'fixed', 'value' => '3000', 'taxable' => false]);
    $canteen = $svc->saveComponent(null, ['name' => 'Canteen', 'kind' => 'deduction', 'calc' => 'fixed', 'value' => '1500', 'taxable' => true]);
    $svc->assign($ali, $house, Carbon::parse('2026-10-01'));
    $svc->assign($ali, $travel, Carbon::parse('2026-11-01'), null, '2500');
    $svc->assign($ali, $canteen, Carbon::parse('2026-12-01'));

    $run = app(Payrolls::class)->create($this->nov);
    $line = $run->lines()->where('employee_id', $ali->id)->with('items')->sole();

    expect($line->component_earnings)->toBe('7500.00')            // 5,000 house rent + 2,500 travel (own value)
        ->and($line->component_deductions)->toBe('0.00')           // canteen starts in December
        ->and($line->non_taxable_earnings)->toBe('2500.00')
        ->and($line->taxable_income)->toBe('55000.00')
        ->and($line->net_payable)->toBe('57500.00')
        ->and($line->items->pluck('description')->all())->toContain('House rent (10.00% of salary)', 'Travel (not taxable)');

    app(Payrolls::class)->post(approver(DocumentWorkflow::class)->approve($run));
    expect(app(Ledgers::class)->accountBalance(GlAccount::system('salaries')))->toBe('57500.00');

    $rows = app(Reports::class)->find('salary-sheet')->rows(['month' => '2026-11-01', 'posted' => 'posted']);
    expect($rows->firstWhere('employee', $ali->name)['allowances'])->toBe('7500.00')
        ->and($rows->last()['net'])->toBe('57500.00');
});

it('sets up components, shifts and holidays on the pay setup screen', function () {
    Livewire::test(PaySetup::class)
        ->set('component', ['name' => 'Medical', 'kind' => 'earning', 'calc' => 'fixed', 'value' => '2000', 'taxable' => false])->call('saveComponent')->assertHasNoErrors()
        ->set('shift', ['name' => 'Morning', 'start_time' => '06:00', 'end_time' => '14:00', 'late_grace_minutes' => '5', 'early_grace_minutes' => '5', 'overtime_after_minutes' => '30'])->call('saveShift')->assertHasNoErrors()
        ->set('holiday', ['holiday_date' => '2026-12-25', 'name' => 'Quaid Day'])->call('addHoliday')->assertHasNoErrors()
        ->set('shiftAssignment', ['who' => 'department:'.$this->stitching->id, 'shift_id' => (string) $this->night->id])->call('assignShift')->assertHasNoErrors()
        ->set('component', ['name' => 'Medical', 'kind' => 'nope', 'calc' => 'fixed', 'value' => '-1', 'taxable' => true])->call('saveComponent')
        ->assertHasErrors(['component.name', 'component.kind', 'component.value']);

    expect(PayComponent::query()->where('name', 'Medical')->sole()->taxable)->toBeFalse()
        ->and(Shift::query()->where('name', 'Morning')->exists())->toBeTrue()
        ->and(DB::table('department_shifts')->where('department_id', $this->stitching->id)->value('shift_id'))->toBe($this->night->id);

    $this->actingAs(userWith(['pay_setup.view']));
    Livewire::test(PaySetup::class)->call('saveShift')->assertForbidden();
});
