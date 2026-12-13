<?php

namespace App\Modules\Payroll\Livewire\AttendanceDays;

use App\Modules\Payroll\Models\AttendanceDay;
use App\Modules\Payroll\Models\AttendancePunch;
use App\Modules\Payroll\Services\AttendanceDevices;
use App\Modules\People\Models\Employee;
use App\Support\Documents\DocumentException;
use App\Support\Format;
use App\Support\Livewire\WithDataTable;
use App\Support\Livewire\WithExport;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Daily attendance from punches (Y4), corrections with a reason, and roll-up into the month. */
#[Title('Daily attendance')]
class Index extends Component
{
    use WithDataTable, WithExport;

    #[Url]
    public string $month = '';

    #[Url(except: '')]
    public string $flag = '';

    #[Url(except: '')]
    public string $employee = '';

    #[Locked]
    public ?int $dayId = null;

    public string $punchTime = '';

    public string $reason = '';

    public function mount(): void
    {
        $this->month = preg_match('/^\d{4}-\d{2}$/', $this->month) ? $this->month : now()->format('Y-m');
    }

    /** The chosen month, or this month when the value is not a valid year-month. */
    private function monthStart(): Carbon
    {
        if (preg_match('/^(\d{4})-(\d{2})$/', $this->month, $m) !== 1 || (int) $m[2] < 1 || (int) $m[2] > 12) {
            $this->month = now()->format('Y-m');
        }

        return Carbon::parse($this->month.'-01');
    }

    protected function sortable(): array
    {
        return ['work_date', 'late_minutes', 'overtime_minutes'];
    }

    /** @return Builder<AttendanceDay> */
    private function query(): Builder
    {
        $start = $this->monthStart();

        return AttendanceDay::query()->with('employee')->whereBetween('work_date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()])
            ->when($this->employee !== '', fn ($q) => $q->where('employee_id', (int) $this->employee))
            ->when($this->flag === 'missing', fn ($q) => $q->where('status', AttendanceDay::MISSING_PUNCH))
            ->when($this->flag === 'late', fn ($q) => $q->where('late_minutes', '>', 0))
            ->when($this->flag === 'early', fn ($q) => $q->where('early_minutes', '>', 0))
            ->when($this->flag === 'overtime', fn ($q) => $q->where('overtime_minutes', '>', 0));
    }

    public function open(int $id): void
    {
        $this->dayId = AttendanceDay::query()->findOrFail($id)->id;
        $this->punchTime = '';
        $this->reason = '';
        $this->resetValidation();
    }

    public function addPunch(AttendanceDevices $devices): void
    {
        $this->authorize('attendance_devices.edit');
        $this->validate(['punchTime' => ['required', 'date_format:H:i'], 'reason' => ['required', 'string', 'max:255']]);
        $day = AttendanceDay::query()->findOrFail($this->dayId);
        try {
            $devices->addPunch($day->employee_id, Carbon::parse($day->work_date->toDateString().' '.$this->punchTime), $this->reason);
        } catch (DocumentException $e) {
            $this->addError('reason', $e->getMessage());

            return;
        }
        $this->reason = '';
        $this->punchTime = '';
        $this->dispatch('toast', message: __('Punch added.'));
    }

    public function voidPunch(int $punchId, AttendanceDevices $devices): void
    {
        $this->authorize('attendance_devices.edit');
        $this->validate(['reason' => ['required', 'string', 'max:255']]);
        $day = AttendanceDay::query()->findOrFail($this->dayId);
        $punch = AttendancePunch::query()->where('employee_id', $day->employee_id)->findOrFail($punchId);
        try {
            $devices->voidPunch($punch, $this->reason);
        } catch (DocumentException $e) {
            $this->addError('reason', $e->getMessage());

            return;
        }
        $this->reason = '';
        $this->dispatch('toast', message: __('Punch voided; it stays on record.'));
    }

    public function applyToMonth(AttendanceDevices $devices): void
    {
        $this->authorize('attendance.edit');
        try {
            $n = $devices->applyToMonth($this->monthStart());
        } catch (DocumentException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }
        $this->dispatch('toast', message: __('Monthly attendance updated for :n employees.', ['n' => $n]));
    }

    protected function exportPermission(): string
    {
        return 'attendance_devices.export';
    }

    protected function exportQuery(): Builder
    {
        return $this->query()->orderBy('work_date')->orderBy('employee_id');
    }

    protected function exportColumns(): array
    {
        return ['Date' => fn (AttendanceDay $d) => Format::date($d->work_date), 'Employee' => fn (AttendanceDay $d) => $d->employee->name, 'In' => 'first_in', 'Out' => 'last_out',
            'Worked (min)' => 'worked_minutes', 'Late (min)' => 'late_minutes', 'Early (min)' => 'early_minutes', 'Overtime (min)' => 'overtime_minutes', 'Status' => 'status'];
    }

    public function render(): View
    {
        $day = $this->dayId ? AttendanceDay::query()->with('employee')->find($this->dayId) : null;

        return view('payroll::livewire.attendance-days.index', [
            'days' => $this->applySorting($this->query(), 'work_date', 'desc')->orderBy('employee_id')->paginate($this->perPage),
            'employees' => Employee::query()->orderBy('name')->pluck('name', 'id'),
            'day' => $day,
            'punches' => $day ? AttendancePunch::query()->with('creator')->where('employee_id', $day->employee_id)
                ->whereBetween('punched_at', [$day->work_date->toDateString().' 00:00:00', $day->work_date->toDateString().' 23:59:59'])->orderBy('punched_at')->get() : collect(),
        ]);
    }
}
