<?php

namespace App\Modules\Reports\Definitions\Purchasing;

use App\Modules\Reports\Support\Column;
use App\Modules\Reports\Support\Filter;
use App\Modules\Reports\Support\Report;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;

/**
 * Goods received not invoiced: receipt lines whose value is still in the GRNI account because
 * no vendor bill (or return) has cleared them. The total agrees with the GRNI account balance.
 */
class GoodsNotBilled extends Report
{
    public function key(): string
    {
        return 'goods-not-billed';
    }

    public function title(): string
    {
        return 'Goods received not billed';
    }

    public function group(): string
    {
        return 'Purchasing';
    }

    public function description(): string
    {
        return 'Received goods waiting for the vendor\'s bill (the Goods Received Not Invoiced account), by receipt.';
    }

    public function permissions(): array
    {
        return ['goods_receipts.view', 'vendor_bills.view', 'cost.view'];
    }

    public function filters(): array
    {
        return [new Filter('vendor', 'Vendor', options: ['' => 'All vendors'] + DB::table('vendors')->orderBy('name')->pluck('name', 'id')->map(fn ($n) => (string) $n)->all(), default: '')];
    }

    public function columns(): array
    {
        return [
            new Column('receipt', 'Receipt', linkKey: 'url'), new Column('date', 'Date', 'date'), new Column('vendor', 'Vendor'), new Column('item', 'Item'),
            new Column('value', 'Received value', 'money'), new Column('open', 'Not billed', 'money', total: true),
        ];
    }

    protected function build(array $filters): iterable
    {
        return DB::table('goods_receipt_lines as l')->join('goods_receipts as g', 'g.id', '=', 'l.goods_receipt_id')
            ->join('vendors as v', 'v.id', '=', 'g.vendor_id')->join('item_variants as iv', 'iv.id', '=', 'l.item_variant_id')
            ->whereNotNull('g.posted_at')->where('l.grni_open', '>', 0)
            ->when(($filters['vendor'] ?? '') !== '', fn ($q) => $q->where('g.vendor_id', (int) $filters['vendor']))
            ->orderBy('g.receipt_date')->orderBy('g.id')
            ->get(['g.id', 'g.number', 'g.receipt_date', 'v.name as vendor', 'iv.sku', 'l.value', 'l.grni_open'])
            ->map(fn ($r) => ['receipt' => $r->number, 'url' => route('purchasing.receipts.show', $r->id), 'date' => $r->receipt_date, 'vendor' => $r->vendor,
                'item' => $r->sku, 'value' => Decimal::round((string) $r->value), 'open' => Decimal::round((string) $r->grni_open)]);
    }

    public function note(): ?string
    {
        return 'Receipts posted before the GRNI account was introduced credited the vendor directly and are not listed.';
    }
}
