<?php

namespace App\Modules\Reports\Definitions\Inventory;

use App\Modules\Catalog\Models\Item;
use App\Modules\Catalog\Models\ItemVariant;
use App\Modules\Reports\Support\Column;
use App\Modules\Reports\Support\Filter;
use App\Modules\Reports\Support\Report;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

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
        return 'For one item: changes to its set selling price and purchase cost (who and when), purchase rates from posted goods receipts and selling prices from posted invoices, with the latest and average price. Costs need the cost permission.';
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
            new Column('date', 'Date', 'date'), new Column('side', 'Type'), new Column('document', 'Document'), new Column('party', 'Vendor / customer'),
            new Column('variant', 'Variant'), new Column('quantity', 'Quantity', 'qty'), new Column('price', 'Price'), new Column('currency', 'Currency'),
            new Column('base_price', 'Price ('.base_currency().')', 'money'),
        ];
    }

    /**
     * Set-price changes: default selling price and purchase cost of the item, and the price or cost
     * override of its variants, each with who changed it and the value before. Costs need cost.view.
     *
     * @return list<array<string, mixed>>
     */
    private function setPriceChanges(int $itemId, ?string $from, ?string $to, string $side): array
    {
        $fields = [];
        if ($side !== 'buy') {
            $fields += ['default_selling_price' => 'Selling price set', 'price_override' => 'Selling price set'];
        }
        if ($side !== 'sell' && auth()->user()?->can('cost.view')) {
            $fields += ['default_purchase_cost' => 'Purchase cost set', 'cost_override' => 'Purchase cost set'];
        }
        if ($fields === []) {
            return [];
        }
        $variants = DB::table('item_variants')->where('item_id', $itemId)->get(['id', 'label', 'sku'])->keyBy('id');
        $logs = Activity::query()->with('causer')
            ->where(fn ($q) => $q->where(fn ($i) => $i->where('subject_type', (new Item)->getMorphClass())->where('subject_id', $itemId))
                ->orWhere(fn ($v) => $v->where('subject_type', (new ItemVariant)->getMorphClass())->whereIn('subject_id', $variants->keys())))
            ->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])->orderBy('id')->get();

        $rows = [];
        foreach ($logs as $log) {
            $new = (array) ($log->properties['attributes'] ?? []);
            $old = (array) ($log->properties['old'] ?? []);
            foreach ($fields as $field => $label) {
                if (! array_key_exists($field, $new) || ($log->event === 'created' && ($new[$field] === null || $new[$field] === ''))) {
                    continue;
                }
                $variant = $log->subject_type === (new ItemVariant)->getMorphClass() ? $variants->get($log->subject_id) : null;
                $before = $old[$field] ?? null;
                $rows[] = ['date' => $log->created_at?->toDateString(), 'side' => __($label), 'document' => '',
                    'party' => ($log->causer->name ?? __('System')).($before !== null && $before !== '' ? ' · '.__('was :value', ['value' => Decimal::round((string) $before, 4)]) : ''),
                    'variant' => $variant ? ($variant->label !== '' ? $variant->label : $variant->sku) : __('All variants'),
                    'quantity' => null, 'price' => $new[$field] === null || $new[$field] === '' ? __('(cleared)') : Decimal::round((string) $new[$field], 4),
                    'currency' => base_currency(), 'base_price' => $new[$field] === null || $new[$field] === '' ? null : (string) $new[$field]];
            }
        }

        return $rows;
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

        // Changes to the set prices (item defaults and variant overrides), from the change history.
        array_push($rows, ...$this->setPriceChanges($itemId, $from, $to, $side));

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
