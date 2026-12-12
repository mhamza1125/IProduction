<?php

namespace App\Modules\Payroll\Livewire\Leave;

use App\Modules\Payroll\Models\LeaveRequest;
use App\Modules\Payroll\Models\LeaveType;
use App\Modules\Payroll\Services\Leave;
use App\Modules\People\Models\Employee;
use App\Support\Documents\DocumentException;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Form extends Component
{
    #[Locked]
    public ?LeaveRequest $request = null;

    public ?int $employee_id = null;

    public ?int $leave_type_id = null;

    public ?string $from_date = null;

    public ?string $to_date = null;

    public string $days = '';

    public string $reason = '';

    public function mount(?LeaveRequest $request = null): void
    {
        if ($request?->exists) {
            abort_unless($request->isDraft(), 403, 'Only drafts can be edited.');
            $this->request = $request;
            $this->fill($request->only(['employee_id', 'leave_type_id']));
            $this->from_date = $request->from_date->format('Y-m-d');
            $this->to_date = $request->to_date->format('Y-m-d');
            $this->days = (string) $request->days;
            $this->reason = (string) $request->reason;

            return;
        }
        $this->from_date = $this->to_date = now()->format('Y-m-d');
    }

    public function save(Leave $leave): void
    {
        $this->authorize($this->request ? 'leave.edit' : 'leave.create');
        $data = $this->validate([
            'employee_id' => ['required', Rule::exists('employees', 'id')],
            'leave_type_id' => ['required', Rule::exists('leave_types', 'id')],
            'from_date' => ['required', 'date_format:Y-m-d'],
            'to_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:from_date'],
            'days' => ['required', 'numeric', 'gt:0', 'max:366'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        try {
            $request = $leave->save($this->request, $data);
        } catch (DocumentException $e) {
            $this->addError('days', $e->getMessage());

            return;
        }
        session()->flash('toast', "{$request->number} saved.");
        $this->redirectRoute('payroll.leave.show', $request, navigate: true);
    }

    public function render(Leave $leave): View
    {
        $employee = $this->employee_id ? Employee::query()->find($this->employee_id) : null;
        $type = $this->leave_type_id ? LeaveType::query()->find($this->leave_type_id) : null;
        $balance = null;
        if ($employee && $type && $this->from_date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->from_date)) {
            $balance = $leave->balance($employee, $type, $leave->yearOf(Carbon::parse($this->from_date)));
        }

        return view('payroll::livewire.leave.form', [
            'employees' => Employee::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'types' => LeaveType::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'balance' => $balance,
        ])->title($this->request ? 'Edit '.$this->request->number : 'New leave request');
    }
}
