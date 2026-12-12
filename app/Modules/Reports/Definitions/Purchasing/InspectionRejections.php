<?php

namespace App\Modules\Reports\Definitions\Purchasing;

use App\Modules\Reports\Support\Column;
use App\Modules\Reports\Support\Filter;
use App\Modules\Reports\Support\Report;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;

/** Rejection rate from quality inspections, by vendor or by item (X5). */
class InspectionRejections extends Report
{
    public function key(): string
    {
        return 'inspection-rejections';
    }

    public function title(): string
    {
        return 'Inspection rejection rate';
    }

    public function group(): string
    {
        return 'Purchasing';
    }

    public function description(): string
    {
        return 'Quantity inspected, accepted and rejected, and the rejection rate, by vendor or by item, for inspections in the period.';
    }

    public function permissions(): array
    {
        return ['quality_inspections.view'];
    }

    public function filters(): array
    {
        return [
            new Filter('by', 'Group by', options: ['vendor' => 'Vendor', 'item' => 'Item']),
            ...$this->dateRange(now()->startOfYear()->toDateString()),
        ];
    }

    public function columns(): array
    {
        return [
            new Column('name', 'Vendor / item'), new Column('inspections', 'Inspections', 'qty'), new Column('inspected', 'Inspected', 'qty', total: true),
            new Column('accepted', 'Accepted', 'qty', total: true), new Column('rejected', 'Rejected', 'qty', total: true), new Column('rate', 'Rejected %'),
        ];
    }

    protected function build(array $filters): iterable
    {
        $byItem = ($filters['by'] ?? 'vendor') === 'item';
        $query = DB::table('quality_inspections as q')->where('q.status', 'done')
            ->when($this->from($filters), fn ($q, $d) => $q->where('q.inspected_on', '>=', $d->toDateString()))
            ->when($this->to($filters), fn ($q, $d) => $q->where('q.inspected_on', '<=', $d->toDateString()));
        $query = $byItem
            ? $query->join('item_variants as iv', 'iv.id', '=', 'q.item_variant_id')->groupBy('iv.id', 'iv.sku')->select(['iv.sku as name'])
            : $query->join('vendors as v', 'v.id', '=', 'q.vendor_id')->groupBy('v.id', 'v.name')->select(['v.name as name']);

        return $query->addSelect([DB::raw('count(*) as inspections'), DB::raw('sum(q.quantity) as inspected'), DB::raw('sum(q.accepted_qty) as accepted'), DB::raw('sum(q.rejected_qty) as rejected')])
            ->orderBy('name')->get()
            ->map(fn ($r) => ['name' => $r->name, 'inspections' => (string) $r->inspections, 'inspected' => (string) $r->inspected, 'accepted' => (string) $r->accepted,
                'rejected' => (string) $r->rejected, 'rate' => Decimal::isZero((string) $r->inspected) ? '' : Decimal::round(Decimal::div(Decimal::mul((string) $r->rejected, '100', 6), (string) $r->inspected, 6), 2).'%'])->values();
    }
}
