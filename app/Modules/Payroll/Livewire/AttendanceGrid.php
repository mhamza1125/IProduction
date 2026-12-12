<?php

namespace App\Modules\Payroll\Livewire;

use App\Modules\Core\Models\Lookup;
use App\Modules\Payroll\Models\AttendanceSummary;
use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\Payroll\Services\Attendance;
use App\Modules\Payroll\Services\Leave;
use App\Modules\People\Models\Employee;
use App\Support\Documents\DocumentException;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * One row per employee for fast monthly entry.
 */
#[Title('Attendance')]
class AttendanceGrid extends Component
{
    #[Url]
    public string $month = '';

    #[Url(except: '')]
    public string $department = '';

    /** @var array<int, array<string, string|null>> employee id => fields */
    public array $rows = [];

    public function mount(): void
    {
        $this->month = $this->month ?: now()->format('Y-m');
        $this->load();
    }

    public function updatedMonth(): void
    {
        $this->load();
    }

    public function updatedDepartment(): void
    {
        $this->load();
    }

    /** The chosen month; a missing or mistyped month (from the URL) falls back to this month. */
    private function monthDate(): Carbon
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->month)) {
            $this->month = now()->format('Y-m');
        }

        return Carbon::createFromFormat('!Y-m', $this->month)->startOfMonth();
    }

    private function load(): void
    {
        $saved = AttendanceSummary::query()->whereDate('month', $this->monthDate())->get()->keyBy('employee_id');
        $this->rows = [];
        foreach ($this->employees() as $e) {
            $a = $saved->get($e->id);
            $this->rows[$e->id] = array_merge(array_fill_keys([...AttendanceSummary::FIELDS, 'notes'], ''), $a ? array_map(fn ($v) => $v === null ? '' : (string) $v, $a->only([...AttendanceSummary::FIELDS, 'notes'])) : []);
        }
    }

    /** @return Collection<int, Employee> */
    private function employees()
    {
        return Employee::query()->where('is_active', true)->when($this->department !== '', fn ($q) => $q->where('department_id', $this->department))->orderBy('name')->get();
    }

    public function save(Attendance $attendance): void
    {
        $this->authorize('attendance.edit');
        $days = $this->monthDate()->daysInMonth;
        $this->validate([
            'month' => ['required', 'date_format:Y-m'],
            'rows' => ['array'],
            'rows.*.working_days' => ['nullable', 'numeric', 'min:0', 'max:'.$days],
            'rows.*.days_present' => ['nullable', 'numeric', 'min:0', 'max:'.$days],
            'rows.*.days_off' => ['nullable', 'numeric', 'min:0', 'max:'.$days],
            'rows.*.paid_leaves' => ['nullable', 'numeric', 'min:0', 'max:'.$days],
            'rows.*.unpaid_leaves' => ['nullable', 'numeric', 'min:0', 'max:'.$days],
            'rows.*.half_days' => ['nullable', 'numeric', 'min:0', 'max:'.$days],
            'rows.*.late_count' => ['nullable', 'integer', 'min:0', 'max:'.($days * 4)],
            'rows.*.rest_day_overtime_hours' => ['nullable', 'numeric', 'min:0', 'max:'.($days * 24)],
            'rows.*.holiday_overtime_hours' => ['nullable', 'numeric', 'min:0', 'max:'.($days * 24)],
            'rows.*.late_hours' => ['nullable', 'numeric', 'min:0', 'max:'.($days * 24)],
            'rows.*.overtime_hours' => ['nullable', 'numeric', 'min:0', 'max:'.($days * 24)],
            'rows.*.notes' => ['nullable', 'string', 'max:500'],
        ], [
            'rows.*.*.max' => 'A value is more than the month allows ('.$days.' days, '.($days * 24).' hours).',
            'rows.*.*.numeric' => 'Attendance values must be numbers.',
            'rows.*.*.integer' => 'Late arrivals must be a whole number.',
            'rows.*.*.min' => 'Attendance values must be zero or more.',
            'rows.*.notes.max' => 'Notes can be at most 500 characters.',
        ]);
        // Only the employees on this grid: a row for anyone else is ignored.
        $rows = array_intersect_key($this->rows, $this->employees()->keyBy('id')->all());
        try {
            $count = $attendance->saveMonth($this->monthDate(), $rows);
        } catch (DocumentException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }
        $this->dispatch('toast', message: "Saved {$count} employees.");
    }

    /** Paid and unpaid leave from approved leave requests (P26); the other fields stay as entered. */
    public function fillLeave(Leave $leave): void
    {
        $this->authorize('attendance.edit');
        try {
            $count = $leave->applyToAttendance($this->monthDate());
        } catch (DocumentException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }
        $this->load();
        $this->dispatch('toast', message: __('Leave filled for :n employees from approved requests.', ['n' => $count]));
    }

    public function render(): View
    {
        return view('payroll::livewire.attendance', [
            'employees' => $this->employees(),
            'locked' => PayrollLine::query()->whereDate('month', $this->monthDate())->whereNotNull('posted_key')->pluck('employee_id')->flip(),
            'departments' => Lookup::query()->where('type', 'department')->orderBy('name')->pluck('name', 'id'),
            'fields' => ['working_days' => 'Working days', 'days_present' => 'Days present', 'days_off' => 'Days off', 'paid_leaves' => 'Paid leave', 'unpaid_leaves' => 'Unpaid leave', 'half_days' => 'Half days',
                'late_hours' => 'Late hours', 'late_count' => 'Late arrivals', 'overtime_hours' => 'Overtime hours', 'rest_day_overtime_hours' => 'Rest-day OT', 'holiday_overtime_hours' => 'Holiday OT'],
        ]);
    }
}
