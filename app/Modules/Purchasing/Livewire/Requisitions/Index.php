<?php

namespace App\Modules\Purchasing\Livewire\Requisitions;

use App\Modules\Purchasing\Models\PurchaseRequisition;
use App\Support\Format;
use App\Support\Livewire\DocumentList;
use Illuminate\Database\Eloquent\Builder;

/** Purchase requisitions (X4). */
class Index extends DocumentList
{
    protected function baseQuery(): Builder
    {
        return PurchaseRequisition::query()->with(['department', 'creator'])->withCount('lines');
    }

    protected function searchUsing(Builder $query, string $like): void
    {
        $query->orWhere('reason', 'like', $like)->orWhereHas('creator', fn ($u) => $u->where('name', 'like', $like));
    }

    protected function searchPlaceholder(): string
    {
        return 'Search number, reason, raised by…';
    }

    protected function dateColumn(): string
    {
        return 'requisition_date';
    }

    protected function permission(): string
    {
        return 'purchase_requisitions';
    }

    protected function title(): string
    {
        return 'Purchase requisitions';
    }

    protected function description(): string
    {
        return 'Requests from store and production. Approved lines are ordered from vendors (Order approved items).';
    }

    protected function showRoute(): string
    {
        return 'purchasing.requisitions.show';
    }

    protected function createRoute(): ?string
    {
        return 'purchasing.requisitions.create';
    }

    protected function statuses(): array
    {
        return ['draft', 'approved', PurchaseRequisition::PARTLY_ORDERED, PurchaseRequisition::ORDERED, PurchaseRequisition::CLOSED, PurchaseRequisition::REJECTED, 'cancelled'];
    }

    /** @return array<string, callable(PurchaseRequisition): string> */
    protected function columns(): array
    {
        return [
            'Raised by' => fn (PurchaseRequisition $r) => (string) $r->creator?->name,
            'Department' => fn (PurchaseRequisition $r) => (string) $r->department?->name,
            'Required by' => fn (PurchaseRequisition $r) => $r->required_date ? Format::date($r->required_date) : '',
            'Reason' => fn (PurchaseRequisition $r) => str($r->reason)->limit(60)->toString(),
            'Items' => fn (PurchaseRequisition $r) => (string) $r->getAttribute('lines_count'),
        ];
    }

    protected function rightAligned(): array
    {
        return ['Items'];
    }
}
