<?php

namespace App\Modules\Reports\Definitions\Inventory;

use App\Modules\Reports\Support\Column;
use App\Modules\Reports\Support\Filter;
use App\Modules\Reports\Support\Report;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;

/**
 * Buy and sell prices of one item over time: every posted goods receipt line (purchase rate,
 * shown to users with cost.view) and every posted invoice line (selling price, in the invoice's
 * currency with its base-currency value), newest first, then the latest and weighted average
 * price for each side.
 */
class ItemPriceHistory extends Report
{
    public function key(): string
    {
        return 'item-price-history';
    }

    public function title(): string
    {
        return 'Item price history';
    }

    public function group(): string
    {
        return 'Inventory';
    }

    public function description(): string
    {
        return 'Purchase rates from posted goods receipts and selling prices from posted invoices for one item, with the latest and average price. Purchase rates need the cost permission.';
    }

    public function permissions(): array
    {
        return ['items.view'];
    }

    public function filters(): array
    {
        return [
            new Filter('item', 'Item', options: DB::table('items')->whereNull('deleted_at')->orderBy('code')
                ->get(['id', 'code', 'name'])->mapWithKeys(fn ($i) => [$i->id => $i->code.' · '.$i->name])->all()),
            new Filter('side', 'Show', options: ['buy' => 'Purchases only', 'sell' => 'Sales only']),
            ...$this->dateRange('2000-01-01'),
        ];
    }

    public function columns(): array
    {
        return [
            new Column('date', 'Date', 'date'), new Column('side', 'Buy / sell'), new Column('document', 'Document'), new Column('party', 'Vendor / customer'),
            new Column('variant', 'Variant'), new Column('quantity', 'Quantity', 'qty'), new Column('price', 'Price'), new Column('currency', 'Currency'),
            new Column('base_price', 'Price ('.base_currency().')', 'money'),
        ];
    }

    protected function build(array $filters): iterable
    {
        $itemId = (int) ($filters['item'] ?? 0);
        if ($itemId === 0) {
            return [];
        }
        $from = $this->from($filters)?->toDateString();
        $to = $this->to($filters)?->toDateString();
        $side = (string) ($filters['side'] ?? '');
        $rows = [];

        if ($side !== 'sell' && auth()->user()?->can('cost.view')) {
            $buys = DB::table('goods_receipt_lines as l')->join('goods_receipts as g', 'g.id', '=', 'l.goods_receipt_id')
                ->join('vendors as v', 'v.id', '=', 'g.vendor_id')->join('item_variants as iv', 'iv.id', '=', 'l.item_variant_id')
                ->where('iv.item_id', $itemId)->whereNotNull('g.posted_at')->whereBetween('g.receipt_date', [$from, $to])
                ->get(['g.receipt_date as date', 'g.number as document', 'v.name as party', 'iv.label', 'iv.sku', 'l.accepted_qty as quantity', 'l.rate as price']);
            foreach ($buys as $b) {
                $rows[] = ['date' => $b->date, 'side' => __('Buy'), 'document' => $b->document, 'party' => $b->party, 'variant' => $b->label !== '' ? $b->label : $b->sku,
                    'quantity' => (string) $b->quantity, 'price' => Decimal::round((string) $b->price, 4), 'currency' => base_currency(), 'base_price' => (string) $b->price];
            }
        }

        if ($side !== 'buy') {
            $sells = DB::table('invoice_lines as l')->join('invoices as i', 'i.id', '=', 'l.invoice_id')
                ->join('customers as c', 'c.id', '=', 'i.customer_id')->join('item_variants as iv', 'iv.id', '=', 'l.item_variant_id')
                ->where('iv.item_id', $itemId)->whereNotNull('i.posted_at')->whereBetween('i.invoice_date', [$from, $to])
                ->get(['i.invoice_date as date', 'i.number as document', 'c.name as party', 'iv.label', 'iv.sku', 'l.quantity', 'l.unit_price as price', 'i.currency_code', 'i.exchange_rate']);
            foreach ($sells as $s) {
                $base = $s->currency_code === base_currency() || $s->exchange_rate === null ? (string) $s->price : Decimal::mul((string) $s->price, (string) $s->exchange_rate, 4);
                $rows[] = ['date' => $s->date, 'side' => __('Sell'), 'document' => $s->document, 'party' => $s->party, 'variant' => $s->label !== '' ? $s->label : $s->sku,
                    'quantity' => (string) $s->quantity, 'price' => Decimal::round((string) $s->price, 4), 'currency' => $s->currency_code, 'base_price' => $base];
            }
        }

        usort($rows, fn ($a, $b) => [$b['date'], $b['document']] <=> [$a['date'], $a['document']]);

        // Latest and weighted average (by quantity, in the base currency) for each side.
        foreach ([__('Buy'), __('Sell')] as $label) {
            $mine = array_values(array_filter($rows, fn ($r) => $r['side'] === $label && $r['document'] !== ''));
            if ($mine === []) {
                continue;
            }
            $qty = Decimal::sum(array_column($mine, 'quantity'), Decimal::QUANTITY);
            $value = Decimal::sum(array_map(fn ($r) => Decimal::mul($r['quantity'], $r['base_price'], 4), $mine), 4);
            $rows[] = ['date' => $mine[0]['date'], 'side' => $label, 'document' => '', 'party' => __('Latest price'), 'variant' => $mine[0]['variant'],
                'quantity' => null, 'price' => $mine[0]['price'], 'currency' => $mine[0]['currency'], 'base_price' => $mine[0]['base_price']];
            $rows[] = ['date' => null, 'side' => $label, 'document' => '', 'party' => __('Average price (weighted by quantity)'), 'variant' => '',
                'quantity' => $qty, 'price' => null, 'currency' => base_currency(), 'base_price' => Decimal::isZero($qty) ? null : Decimal::div($value, $qty, 4)];
        }

        return $rows;
    }
}
