<?php

namespace App\Modules\People\Livewire\Employees;

use App\Modules\People\Models\Employee;
use App\Modules\People\Models\SalaryRevision;
use App\Modules\People\Services\SalaryHistory;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use Brick\Math\RoundingMode;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Pay history on the employee page (P23): every salary or daily rate with the
 * date it took effect, and "Record a change" for increases (back-dated or
 * future). Needs salary.view to see and salary.edit to change.
 */
class SalaryHistoryPanel extends Component
{
    #[Locked]
    public int $employeeId;

    public string $amount = '';

    public ?string $effective_from = null;

    public string $reason = '';

    public function mount(Employee $employee): void
    {
        abort_unless(auth()->user()?->can('salary.view'), 403);
        $this->employeeId = $employee->id;
        $this->effective_from = now()->startOfMonth()->addMonth()->format('Y-m-d');
    }

    private function employee(): Employee
    {
        return Employee::query()->findOrFail($this->employeeId);
    }

    public function record(SalaryHistory $history): void
    {
        $this->authorize('salary.edit');
        $employee = $this->employee();
        $basis = SalaryHistory::basisFor($employee->employee_type);
        if ($basis === null) {
            $this->addError('amount', __('Piece-rate (wage) employees are paid from their work rates, not a salary.'));

            return;
        }
        $this->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999', 'decimal:0,2'],
            'effective_from' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$employee->join_date->format('Y-m-d'), 'before:'.now()->addYears(2)->format('Y-m-d')],
            'reason' => ['nullable', 'string', 'max:255'],
        ], ['effective_from.after_or_equal' => __('A pay rate cannot start before the joining date.')]);

        try {
            $history->add($employee, $basis, $this->amount, Carbon::parse($this->effective_from), $this->reason);
        } catch (DocumentException $e) {
            $this->addError('effective_from', $e->getMessage());

            return;
        }
        $this->reset('amount', 'reason');
        $this->dispatch('toast', message: __('Pay rate recorded.'));
    }

    public function remove(int $id, SalaryHistory $history): void
    {
        $this->authorize('salary.edit');
        $revision = SalaryRevision::query()->where('employee_id', $this->employeeId)->findOrFail($id);
        try {
            $history->remove($revision);
        } catch (DocumentException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }
        $this->dispatch('toast', message: __('Pay rate deleted.'));
    }

    public function render(SalaryHistory $history): View
    {
        $employee = $this->employee();
        $basis = SalaryHistory::basisFor($employee->employee_type);
        $rows = $history->history($employee);
        // Change against the previous rate of the same basis (oldest first to compare).
        $changes = [];
        foreach ($rows->groupBy('basis') as $list) {
            $previous = null;
            foreach ($list->sortBy(fn ($r) => $r->effective_from->format('Y-m-d').sprintf('%010d', $r->id)) as $r) {
                $changes[$r->id] = $previous === null || Decimal::isZero((string) $previous) ? null
                    : Decimal::round((string) Decimal::of(Decimal::sub((string) $r->amount, (string) $previous))->multipliedBy(100)->dividedBy($previous, 1, RoundingMode::HalfUp), 1);
                $previous = $r->amount;
            }
        }

        return view('people::livewire.employees.salary-history', [
            'employee' => $employee, 'basis' => $basis, 'rows' => $rows, 'changes' => $changes,
            'current' => $basis ? $history->inForce($employee, $basis, now()) : null,
        ]);
    }
}
