<?php

namespace App\Modules\Payroll\Livewire\Leave;

use App\Modules\Finance\Livewire\DocumentShow;
use App\Modules\Payroll\Models\LeaveRequest;
use App\Modules\Payroll\Services\Leave;
use App\Support\Documents\Document;
use App\Support\Documents\DocumentException;
use App\Support\Format;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;

class Show extends DocumentShow
{
    #[Locked]
    public LeaveRequest $request;

    public function mount(LeaveRequest $request): void
    {
        $this->request = $request->load(['employee', 'leaveType']);
    }

    protected function model(): Model&Document
    {
        return $this->request;
    }

    /** Approved leave needs no posting: it counts from approval. */
    protected function postDocument(?string $overrideReason): void
    {
        throw new DocumentException(__('Approved leave needs no posting.'));
    }

    protected function heading(): string
    {
        return 'Leave '.$this->request->number;
    }

    protected function details(): array
    {
        $r = $this->request;
        $leave = app(Leave::class);

        return ['Employee' => $r->employee->name, 'Type' => $r->leaveType->name.($r->leaveType->is_paid ? '' : ' (unpaid)'),
            'From' => Format::date($r->from_date), 'To' => Format::date($r->to_date), 'Days' => Format::qty($r->days),
            'Balance now' => Format::qty($leave->balance($r->employee, $r->leaveType, $leave->yearOf($r->from_date))), 'Reason' => $r->reason];
    }

    protected function editRoute(): string
    {
        return 'payroll.leave.edit';
    }

    protected function indexRoute(): string
    {
        return 'payroll.leave.index';
    }
}
