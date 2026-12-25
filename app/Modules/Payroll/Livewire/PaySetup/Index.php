<?php

namespace App\Modules\Payroll\Livewire\PaySetup;

use App\Modules\Core\Models\Lookup;
use App\Modules\Core\Services\Settings;
use App\Modules\Payroll\Models\EmployeePayComponent;
use App\Modules\Payroll\Models\Holiday;
use App\Modules\Payroll\Models\PayComponent;
use App\Modules\Payroll\Models\Shift;
use App\Modules\Payroll\Services\PayComponents;
use App\Modules\Payroll\Services\Shifts;
use App\Modules\People\Models\Employee;
use App\Support\Dates;
use App\Support\Documents\DocumentException;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Pay setup: allowance and deduction types and who gets them (with effective dates), shifts
 * and which employees and departments work them, public holidays and weekly off days.
 */
#[Title('Pay setup')]
class Index extends Component
{
    /** @var array{name: string, kind: string, calc: string, value: string, taxable: bool} */
    public array $component = ['name' => '', 'kind' => 'earning', 'calc' => 'fixed', 'value' => '', 'taxable' => true];

    /** @var array{employee_id: string, pay_component_id: string, value: string, effective_from: string, effective_to: string} */
    public array $assignment = ['employee_id' => '', 'pay_component_id' => '', 'value' => '', 'effective_from' => '', 'effective_to' => ''];

    /** @var array{name: string, start_time: string, end_time: string, late_grace_minutes: string, early_grace_minutes: string, overtime_after_minutes: string} */
    public array $shift = ['name' => '', 'start_time' => '09:00', 'end_time' => '17:00', 'late_grace_minutes' => '0', 'early_grace_minutes' => '0', 'overtime_after_minutes' => '30'];

    /** @var array{who: string, shift_id: string} who: "employee:ID" or "department:ID" */
    public array $shiftAssignment = ['who' => '', 'shift_id' => ''];

    /** @var array{holiday_date: string, name: string} */
    public array $holiday = ['holiday_date' => '', 'name' => ''];

    /** @var list<string> ISO weekdays 1–7 */
    public array $weeklyOffs = [];

    public function mount(Shifts $shifts): void
    {
        $this->weeklyOffs = array_map('strval', $shifts->weeklyOffs());
        $this->assignment['effective_from'] = now()->startOfMonth()->toDateString();
    }

    public function saveComponent(PayComponents $components): void
    {
        $this->authorize('pay_setup.create');
        $this->validate(['component.name' => ['required', 'string', 'max:100', Rule::unique('pay_components', 'name')], 'component.kind' => ['required', Rule::in(array_keys(PayComponent::KINDS))],
            'component.calc' => ['required', Rule::in(array_keys(PayComponent::CALCS))], 'component.value' => ['required', 'numeric', 'min:0', 'max:999999999'], 'component.taxable' => ['boolean']]);
        $this->run(fn () => $components->saveComponent(null, $this->component), __('Pay component added.'), fn () => $this->reset('component'));
    }

    public function toggleComponent(int $id): void
    {
        $this->authorize('pay_setup.edit');
        $c = PayComponent::query()->findOrFail($id);
        $c->update(['is_active' => ! $c->is_active]);
    }

    public function assign(PayComponents $components): void
    {
        $this->authorize('pay_setup.edit');
        $this->validate(['assignment.employee_id' => ['required', 'integer', Rule::exists('employees', 'id')->where('is_active', true)],
            'assignment.pay_component_id' => ['required', 'integer', Rule::exists('pay_components', 'id')->where('is_active', true)],
            'assignment.value' => ['nullable', 'numeric', 'min:0', 'max:999999999'], 'assignment.effective_from' => ['required', 'date_format:Y-m-d'],
            'assignment.effective_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:assignment.effective_from']]);
        $a = $this->assignment;
        $this->run(fn () => $components->assign(Employee::query()->findOrFail((int) $a['employee_id']), PayComponent::query()->findOrFail((int) $a['pay_component_id']),
            Carbon::parse($a['effective_from']), Dates::isYmd($a['effective_to']) ? Carbon::parse($a['effective_to']) : null, $a['value']), __('Assigned.'),
            fn () => $this->assignment = [...$this->assignment, 'employee_id' => '', 'value' => '', 'effective_to' => '']);
    }

    public function endAssignment(int $id): void
    {
        $this->authorize('pay_setup.edit');
        $a = EmployeePayComponent::query()->findOrFail($id);
        $a->update(['effective_to' => now()->subMonthNoOverflow()->endOfMonth()->max($a->effective_from)->toDateString()]);
    }

    public function saveShift(): void
    {
        $this->authorize('pay_setup.create');
        $data = $this->validate(['shift.name' => ['required', 'string', 'max:100', Rule::unique('shifts', 'name')], 'shift.start_time' => ['required', 'date_format:H:i'],
            'shift.end_time' => ['required', 'date_format:H:i', 'different:shift.start_time'], 'shift.late_grace_minutes' => ['required', 'integer', 'between:0,240'],
            'shift.early_grace_minutes' => ['required', 'integer', 'between:0,240'], 'shift.overtime_after_minutes' => ['required', 'integer', 'between:0,600']])['shift'];
        Shift::query()->create($data + ['is_default' => ! Shift::query()->where('is_default', true)->exists(), 'is_active' => true]);
        $this->reset('shift');
        $this->dispatch('toast', message: __('Shift added.'));
    }

    public function makeDefault(int $id): void
    {
        $this->authorize('pay_setup.edit');
        DB::transaction(function () use ($id) {
            Shift::query()->where('is_default', true)->update(['is_default' => false]);
            Shift::query()->whereKey($id)->update(['is_default' => true, 'is_active' => true]);
        });
    }

    public function assignShift(): void
    {
        $this->authorize('pay_setup.edit');
        $this->validate(['shiftAssignment.who' => ['required', 'regex:/^(employee|department):\d+$/'], 'shiftAssignment.shift_id' => ['nullable', 'integer', Rule::exists('shifts', 'id')->where('is_active', true)]]);
        [$type, $id] = explode(':', $this->shiftAssignment['who']);
        $shiftId = $this->shiftAssignment['shift_id'] === '' ? null : (int) $this->shiftAssignment['shift_id'];
        if ($type === 'employee') {
            Employee::query()->findOrFail((int) $id)->forceFill(['shift_id' => $shiftId])->save();
        } elseif ($shiftId === null) {
            DB::table('department_shifts')->where('department_id', (int) $id)->delete();
        } else {
            Lookup::query()->where('type', 'department')->findOrFail((int) $id);
            DB::table('department_shifts')->updateOrInsert(['department_id' => (int) $id], ['shift_id' => $shiftId, 'updated_at' => now(), 'created_at' => now()]);
        }
        activity('shifts')->event('assigned')->withProperties($this->shiftAssignment)->log('Shift assigned');
        $this->reset('shiftAssignment');
        $this->dispatch('toast', message: __('Shift assigned.'));
    }

    public function addHoliday(): void
    {
        $this->authorize('pay_setup.create');
        $data = $this->validate(['holiday.holiday_date' => ['required', 'date_format:Y-m-d', Rule::unique('holidays', 'holiday_date')], 'holiday.name' => ['required', 'string', 'max:100']])['holiday'];
        Holiday::query()->create($data);
        $this->reset('holiday');
    }

    public function deleteHoliday(int $id): void
    {
        $this->authorize('pay_setup.delete');
        Holiday::query()->findOrFail($id)->delete();
    }

    public function saveWeeklyOffs(Settings $settings): void
    {
        $this->authorize('pay_setup.edit');
        $this->validate(['weeklyOffs' => ['array', 'max:6'], 'weeklyOffs.*' => ['in:1,2,3,4,5,6,7']]);
        $value = implode(',', array_unique(array_map('intval', $this->weeklyOffs)));
        $settings->set('attendance.weekly_off_days', $value);
        activity('settings')->event('updated')->withProperties(['attributes' => ['attendance.weekly_off_days' => $value]])->log('Changed weekly off days');
        $this->dispatch('toast', message: __('Weekly off days saved.'));
    }

    private function run(callable $action, string $message, ?callable $after = null): void
    {
        try {
            $action();
        } catch (DocumentException $e) {
            $this->addError('form', $e->getMessage());

            return;
        }
        if ($after) {
            $after();
        }
        $this->dispatch('toast', message: $message);
    }

    public function render(Shifts $shifts): View
    {
        $employees = Employee::query()->where('is_active', true)->orderBy('name')->get();

        return view('payroll::livewire.pay-setup.index', [
            'components' => PayComponent::query()->orderBy('kind')->orderBy('name')->get(),
            'assignments' => EmployeePayComponent::query()->with(['component', 'employee'])->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', now()->startOfMonth()))
                ->orderByDesc('effective_from')->limit(200)->get(),
            'employees' => $employees->pluck('name', 'id'),
            'activeComponents' => PayComponent::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'shifts' => Shift::query()->orderBy('name')->get(),
            'activeShifts' => Shift::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'targets' => $employees->toBase()->mapWithKeys(fn ($e) => ['employee:'.$e->id => __('Employee').' · '.$e->name])
                ->merge(Lookup::query()->where('type', 'department')->orderBy('name')->get()->toBase()->mapWithKeys(fn ($d) => ['department:'.$d->id => __('Department').' · '.$d->name])),
            'resolved' => $employees->take(50)->map(fn ($e) => ['employee' => $e, ...$shifts->resolve($e)]),
            'holidays' => Holiday::query()->whereYear('holiday_date', '>=', now()->year - 1)->orderBy('holiday_date')->get(),
            'days' => [1 => __('Monday'), 2 => __('Tuesday'), 3 => __('Wednesday'), 4 => __('Thursday'), 5 => __('Friday'), 6 => __('Saturday'), 7 => __('Sunday')],
        ]);
    }
}
