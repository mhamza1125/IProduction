<?php

namespace App\Modules\Payroll\Livewire\Leave;

use App\Modules\Core\Services\Settings;
use App\Modules\Payroll\Models\LeaveType;
use App\Modules\Payroll\Services\Leave;
use App\Modules\People\Models\Employee;
use App\Support\Documents\DocumentException;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Leave types, the leave year, balances per employee, and adjustments (P26). */
#[Title('Leave types and balances')]
class Setup extends Component
{
    #[Url(except: null)]
    public ?int $year = null;

    public int $year_start_month = 1;

    public bool $showType = false;

    #[Locked]
    public ?int $typeId = null;

    /** @var array<string, mixed> */
    public array $type = ['code' => '', 'name' => '', 'is_paid' => true, 'yearly_days' => '0', 'carry_forward_max' => '', 'encashable' => false, 'is_active' => true];

    public ?int $adjust_employee_id = null;

    public ?int $adjust_type_id = null;

    public string $adjust_days = '';

    public string $adjust_reason = '';

    public function mount(Leave $leave): void
    {
        $this->year_start_month = $leave->yearStartMonth();
        $this->year ??= $leave->yearOf(now());
    }

    public function saveYearStart(Settings $settings): void
    {
        $this->authorize('leave_types.edit');
        $this->validate(['year_start_month' => ['required', 'integer', 'between:1,12']]);
        $settings->set('payroll.leave_year_start_month', $this->year_start_month);
        activity('settings')->event('updated')->withProperties(['leave_year_start_month' => $this->year_start_month])->log('Changed leave year');
        $this->dispatch('toast', message: __('Leave year saved.'));
    }

    public function newType(): void
    {
        $this->resetValidation();
        $this->typeId = null;
        $this->type = ['code' => '', 'name' => '', 'is_paid' => true, 'yearly_days' => '0', 'carry_forward_max' => '', 'encashable' => false, 'is_active' => true];
        $this->showType = true;
    }

    public function editType(int $id): void
    {
        $t = LeaveType::query()->findOrFail($id);
        $this->resetValidation();
        $this->typeId = $t->id;
        $this->type = ['code' => $t->code, 'name' => $t->name, 'is_paid' => $t->is_paid, 'yearly_days' => (string) $t->yearly_days,
            'carry_forward_max' => (string) $t->carry_forward_max, 'encashable' => $t->encashable, 'is_active' => $t->is_active];
        $this->showType = true;
    }

    public function saveType(): void
    {
        $this->authorize($this->typeId ? 'leave_types.edit' : 'leave_types.create');
        $data = $this->validate([
            'type.code' => ['required', 'string', 'max:20', 'alpha_dash', Rule::unique('leave_types', 'code')->ignore($this->typeId)],
            'type.name' => ['required', 'string', 'max:100'],
            'type.is_paid' => ['boolean'],
            'type.yearly_days' => ['required', 'numeric', 'min:0', 'max:366'],
            'type.carry_forward_max' => ['nullable', 'numeric', 'min:0', 'max:366'],
            'type.encashable' => ['boolean'],
            'type.is_active' => ['boolean'],
        ])['type'];
        $data['carry_forward_max'] = $data['carry_forward_max'] === '' ? null : $data['carry_forward_max'];
        ($this->typeId ? LeaveType::query()->findOrFail($this->typeId) : new LeaveType)->fill($data)->save();
        $this->showType = false;
        $this->dispatch('toast', message: __('Leave type saved.'));
    }

    public function adjust(Leave $leave): void
    {
        $this->authorize('leave_types.edit');
        $this->validate([
            'adjust_employee_id' => ['required', Rule::exists('employees', 'id')],
            'adjust_type_id' => ['required', Rule::exists('leave_types', 'id')],
            'adjust_days' => ['required', 'numeric', 'between:-366,366'],
            'adjust_reason' => ['required', 'string', 'max:255'],
            'year' => ['required', 'integer', 'between:2000,2100'],
        ]);
        try {
            $leave->adjust(Employee::query()->findOrFail($this->adjust_employee_id), LeaveType::query()->findOrFail($this->adjust_type_id), (int) $this->year, (string) $this->adjust_days, $this->adjust_reason);
        } catch (DocumentException $e) {
            $this->addError('adjust_days', $e->getMessage());

            return;
        }
        $this->reset('adjust_days', 'adjust_reason');
        $this->dispatch('toast', message: __('Balance adjusted.'));
    }

    public function render(Leave $leave): View
    {
        $year = max(2000, min(2100, (int) $this->year));
        $types = LeaveType::query()->orderBy('code')->get();
        $tracked = $types->where('is_active', true)->filter(fn ($t) => (float) $t->yearly_days > 0);
        $employees = Employee::query()->where('is_active', true)->orderBy('name')->get();
        $balances = [];
        foreach ($employees as $e) {
            foreach ($tracked as $t) {
                $balances[$e->id][$t->id] = $leave->balance($e, $t, $year);
            }
        }

        return view('payroll::livewire.leave.setup', [
            'types' => $types, 'tracked' => $tracked, 'employees' => $employees, 'balances' => $balances, 'yearLabel' => $leave->yearStart($year)->format('M Y'),
            'months' => collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => now()->startOfYear()->month($m)->format('F')])->all(),
        ]);
    }
}
