<?php

namespace App\Modules\Reports\Definitions\Purchasing;

use App\Modules\Reports\Support\Column;
use App\Modules\Reports\Support\Filter;
use App\Modules\Reports\Support\Report;
use Illuminate\Support\Facades\DB;

/** Requisition lines not yet fully ordered, and who raised them (X4). */
class OpenRequisitions extends Report
{
    public function key(): string
    {
        return 'open-requisitions';
    }

    public function title(): string
    {
        return 'Open purchase requisitions';
    }

    public function group(): string
    {
        return 'Purchasing';
    }

    public function description(): string
    {
        return 'Requisition lines waiting for approval or still to be ordered, with who raised them.';
    }

    public function permissions(): array
    {
        return ['purchase_requisitions.view'];
    }

    public function filters(): array
    {
        return [
            new Filter('stage', 'Status', options: ['waiting' => 'Waiting for approval', 'to_order' => 'Approved, to order']),
            new Filter('user', 'Raised by', options: DB::table('users')->whereIn('id', DB::table('purchase_requisitions')->select('created_by'))->orderBy('name')->pluck('name', 'id')->all()),
            new Filter('department', 'Department', options: DB::table('lookups')->where('type', 'department')->whereNull('deleted_at')->orderBy('name')->pluck('name', 'id')->all()),
        ];
    }

    public function columns(): array
    {
        return [
            new Column('number', 'Requisition', linkKey: 'url'), new Column('date', 'Date', 'date'), new Column('raised_by', 'Raised by'), new Column('department', 'Department'),
            new Column('status', 'Status'), new Column('sku', 'Item'), new Column('required', 'Required by', 'date'),
            new Column('requested', 'Requested', 'qty'), new Column('ordered', 'Ordered', 'qty'), new Column('remaining', 'Remaining', 'qty', total: true),
        ];
    }

    protected function build(array $filters): iterable
    {
        $statuses = match ($filters['stage'] ?? null) {
            'waiting' => ['draft'],
            'to_order' => ['approved', 'partly_ordered'],
            default => ['draft', 'approved', 'partly_ordered'],
        };

        $labels = ['draft' => __('Waiting for approval'), 'approved' => __('Approved'), 'partly_ordered' => __('Partly ordered')];

        return DB::table('purchase_requisition_lines as l')->join('purchase_requisitions as r', 'r.id', '=', 'l.purchase_requisition_id')
            ->join('item_variants as iv', 'iv.id', '=', 'l.item_variant_id')->leftJoin('users as u', 'u.id', '=', 'r.created_by')
            ->leftJoin('lookups as d', 'd.id', '=', 'r.department_id')
            ->whereIn('r.status', $statuses)->whereRaw('l.quantity > l.ordered_qty + l.closed_qty')
            ->when($filters['user'] ?? null, fn ($q, $v) => $q->where('r.created_by', $v))
            ->when($filters['department'] ?? null, fn ($q, $v) => $q->where('r.department_id', $v))
            ->orderBy('r.requisition_date')->orderBy('r.id')->orderBy('l.sort_order')
            ->get(['r.id', 'r.number', 'r.requisition_date', 'r.status', 'r.required_date', 'u.name as raised_by', 'd.name as department', 'iv.sku',
                'l.required_date as line_required', 'l.quantity', 'l.ordered_qty', DB::raw('l.quantity - l.ordered_qty - l.closed_qty as remaining')])
            ->map(fn ($r) => ['number' => $r->number, 'url' => route('purchasing.requisitions.show', $r->id), 'date' => $r->requisition_date, 'raised_by' => $r->raised_by,
                'department' => $r->department, 'status' => $labels[$r->status] ?? $r->status, 'sku' => $r->sku, 'required' => $r->line_required ?? $r->required_date,
                'requested' => $r->quantity, 'ordered' => $r->ordered_qty, 'remaining' => $r->remaining])->values();
    }
}
