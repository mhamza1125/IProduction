<?php

namespace App\Modules\Payroll\Livewire\Leave;

use App\Modules\Payroll\Models\LeaveRequest;
use App\Support\Format;
use App\Support\Livewire\DocumentList;
use Illuminate\Database\Eloquent\Builder;

/** Leave requests (P26). */
class Index extends DocumentList
{
    protected function baseQuery(): Builder
    {
        return LeaveRequest::query()->with(['employee', 'leaveType']);
    }

    protected function searchUsing(Builder $query, string $like): void
    {
        $query->orWhereHas('employee', fn ($e) => $e->where('name', 'like', $like)->orWhere('code', 'like', $like));
    }

    protected function searchPlaceholder(): string
    {
        return 'Search number, employee…';
    }

    protected function dateColumn(): string
    {
        return 'from_date';
    }

    protected function permission(): string
    {
        return 'leave';
    }

    protected function title(): string
    {
        return 'Leave';
    }

    protected function description(): string
    {
        return 'Leave requests. Approved leave counts against the balance and fills paid or unpaid leave in the month\'s attendance (Attendance › Fill leave).';
    }

    protected function showRoute(): string
    {
        return 'payroll.leave.show';
    }

    protected function createRoute(): ?string
    {
        return 'payroll.leave.create';
    }

    protected function statuses(): array
    {
        return ['draft', 'approved', 'cancelled'];
    }

    /** @return array<string, callable(LeaveRequest): string> */
    protected function columns(): array
    {
        return [
            'Employee' => fn (LeaveRequest $r) => $r->employee->name,
            'Type' => fn (LeaveRequest $r) => $r->leaveType->name,
            'From' => fn (LeaveRequest $r) => Format::date($r->from_date),
            'To' => fn (LeaveRequest $r) => Format::date($r->to_date),
            'Days' => fn (LeaveRequest $r) => Format::qty($r->days),
        ];
    }

    protected function rightAligned(): array
    {
        return ['Days'];
    }
}
