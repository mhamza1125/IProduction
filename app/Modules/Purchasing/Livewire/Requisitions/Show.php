<?php

namespace App\Modules\Purchasing\Livewire\Requisitions;

use App\Modules\Finance\Livewire\DocumentShow;
use App\Modules\Purchasing\Models\PurchaseOrderLine;
use App\Modules\Purchasing\Models\PurchaseRequisition;
use App\Modules\Purchasing\Services\PurchaseRequisitions;
use App\Support\Documents\Document;
use App\Support\Documents\DocumentException;
use App\Support\Format;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;

class Show extends DocumentShow
{
    #[Locked]
    public PurchaseRequisition $requisition;

    public string $decisionReason = '';

    public function mount(PurchaseRequisition $requisition): void
    {
        $this->requisition = $requisition;
    }

    protected function model(): Model&Document
    {
        return $this->requisition;
    }

    /** Requisitions are not posted: approved lines are ordered on purchase orders. */
    protected function postDocument(?string $overrideReason): void
    {
        throw new DocumentException(__('Requisitions are not posted. Order the approved lines instead.'));
    }

    public function reject(PurchaseRequisitions $requisitions): void
    {
        $this->authorize('purchase_requisitions.approve');
        $this->act(fn () => $requisitions->reject($this->requisition, $this->decisionReason), __('Rejected.'));
    }

    public function closeRest(PurchaseRequisitions $requisitions): void
    {
        $this->authorize('purchase_requisitions.cancel');
        $this->act(fn () => $requisitions->close($this->requisition, $this->decisionReason), __('Closed.'));
    }

    private function act(callable $action, string $message): void
    {
        try {
            $action();
        } catch (DocumentException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }
        $this->decisionReason = '';
        $this->requisition->refresh();
        $this->dispatch('toast', message: $message);
    }

    protected function heading(): string
    {
        return __('Requisition :number', ['number' => $this->requisition->number]);
    }

    protected function details(): array
    {
        $r = $this->requisition->loadMissing(['department', 'salesOrder', 'ptc', 'creator']);

        return array_filter([
            'Date' => Format::date($r->requisition_date), 'Required by' => $r->required_date ? Format::date($r->required_date) : null,
            'Raised by' => $r->creator?->name, 'Department' => $r->department?->name, 'Reason' => $r->reason,
            'Sales order' => $r->salesOrder?->number, 'PTC' => $r->ptc?->number,
            'Estimated total' => auth()->user()?->can('cost.view') && $r->estimated_total > 0 ? Format::money($r->estimated_total) : null,
            'Closed because' => $r->close_reason, 'Rejected because' => $r->status === PurchaseRequisition::REJECTED ? $r->cancel_reason : null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    protected function editRoute(): string
    {
        return 'purchasing.requisitions.edit';
    }

    protected function indexRoute(): string
    {
        return 'purchasing.requisitions.index';
    }

    protected function body(): ?string
    {
        return 'purchasing::livewire.requisitions.body';
    }

    protected function bodyData(): array
    {
        $lines = $this->requisition->lines()->with(['variant.item', 'unit', 'preferredVendor'])->get();

        return [
            'lines' => $lines,
            'orderLines' => PurchaseOrderLine::query()->with('order')->whereIn('requisition_line_id', $lines->pluck('id'))->get()->groupBy('requisition_line_id'),
        ];
    }
}
