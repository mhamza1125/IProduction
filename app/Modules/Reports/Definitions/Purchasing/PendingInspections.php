<?php

namespace App\Modules\Reports\Definitions\Purchasing;

use App\Modules\Reports\Support\Column;
use App\Modules\Reports\Support\Filter;
use App\Modules\Reports\Support\Report;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** Received goods still waiting for quality inspection (X5). */
class PendingInspections extends Report
{
    public function key(): string
    {
        return 'pending-inspections';
    }

    public function title(): string
    {
        return 'Pending quality inspections';
    }

    public function group(): string
    {
        return 'Purchasing';
    }

    public function description(): string
    {
        return 'Goods received and waiting for inspection, oldest first, with the days waiting.';
    }

    public function permissions(): array
    {
        return ['quality_inspections.view'];
    }

    public function filters(): array
    {
        return [new Filter('vendor', 'Vendor', options: DB::table('vendors')->whereNull('deleted_at')->orderBy('name')->pluck('name', 'id')->all())];
    }

    public function columns(): array
    {
        return [
            new Column('receipt', 'Receipt', linkKey: 'url'), new Column('received', 'Received', 'date'), new Column('days', 'Days waiting', 'qty'),
            new Column('vendor', 'Vendor'), new Column('sku', 'Item'), new Column('location', 'Waiting at'), new Column('quantity', 'Quantity', 'qty', total: true),
        ];
    }

    protected function build(array $filters): iterable
    {
        return DB::table('quality_inspections as q')->join('goods_receipts as g', 'g.id', '=', 'q.goods_receipt_id')->join('vendors as v', 'v.id', '=', 'q.vendor_id')
            ->join('item_variants as iv', 'iv.id', '=', 'q.item_variant_id')->join('locations as loc', 'loc.id', '=', 'q.location_id')
            ->where('q.status', 'pending')->when($filters['vendor'] ?? null, fn ($q, $v) => $q->where('q.vendor_id', $v))
            ->orderBy('g.receipt_date')->orderBy('q.id')
            ->get(['q.id', 'g.number', 'g.receipt_date', 'v.name as vendor', 'iv.sku', 'loc.name as location', 'q.quantity'])
            ->map(fn ($r) => ['receipt' => $r->number, 'url' => route('purchasing.inspections.show', $r->id), 'received' => $r->receipt_date,
                'days' => (string) (int) Carbon::parse($r->receipt_date)->diffInDays(today()), 'vendor' => $r->vendor, 'sku' => $r->sku,
                'location' => $r->location, 'quantity' => $r->quantity])->values();
    }
}
