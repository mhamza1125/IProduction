<?php

namespace App\Modules\Payroll\Livewire\Settlements;

use App\Modules\Finance\Livewire\DocumentShow;
use App\Modules\Payroll\Models\FinalSettlement;
use App\Modules\Payroll\Services\Settlements;
use App\Support\Documents\Document;
use App\Support\Format;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;

class Show extends DocumentShow
{
    #[Locked]
    public FinalSettlement $settlement;

    public function mount(FinalSettlement $settlement): void
    {
        abort_unless(auth()->user()?->can('salary.view'), 403);
        $this->settlement = $settlement->load('employee');
    }

    protected function model(): Model&Document
    {
        return $this->settlement;
    }

    protected function postDocument(?string $overrideReason): void
    {
        app(Settlements::class)->post($this->settlement, $overrideReason);
    }

    protected function heading(): string
    {
        return 'Final settlement '.$this->settlement->number;
    }

    protected function details(): array
    {
        $s = $this->settlement;

        return ['Employee' => $s->employee->name.' ('.$s->employee->code.')', 'Joined' => Format::date($s->employee->join_date), 'Exit' => Format::date($s->exit_date),
            'Reason' => FinalSettlement::REASONS[$s->exit_reason] ?? $s->exit_reason, 'Years of service' => Format::qty($s->service_years),
            'Last rate' => Format::money($s->last_salary), 'Net payable' => Format::money($s->net_payable),
            'Paid' => $s->isPosted() ? Format::money($s->paid_amount) : null, 'Notes' => $s->notes];
    }

    protected function editRoute(): string
    {
        return 'payroll.settlements.edit';
    }

    protected function indexRoute(): string
    {
        return 'payroll.settlements.index';
    }

    protected function printRoute(): ?string
    {
        return 'payroll.settlements.print';
    }

    protected function body(): ?string
    {
        return 'payroll::livewire.settlements.body';
    }

    protected function bodyData(): array
    {
        return ['lines' => $this->settlement->lines];
    }
}
