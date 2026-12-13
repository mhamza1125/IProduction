<?php

namespace App\Modules\Sales\Printing;

use App\Modules\Core\Services\CustomFields;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderLine;
use App\Support\Format;
use App\Support\Printing\Templates\TemplateType;
use Illuminate\Database\Eloquent\Model;

/** Proforma invoice from a sales order (Y2). */
class ProformaTemplate extends TemplateType
{
    public function key(): string
    {
        return 'proforma';
    }

    public function label(): string
    {
        return 'Proforma invoice';
    }

    public function permission(): string
    {
        return 'sales_orders.print';
    }

    public function fields(): array
    {
        return ['date' => 'Date', 'due_date' => 'Delivery by', 'currency' => 'Currency', 'customer_po' => 'Customer PO', 'payment_terms' => 'Payment terms', 'shipping_address' => 'Ship to', 'notes' => 'Notes'];
    }

    public function defaultFields(): array
    {
        return ['date', 'due_date', 'currency', 'customer_po', 'payment_terms'];
    }

    public function columns(): array
    {
        return ['sku' => 'Item', 'description' => 'Description', 'hs_code' => 'HS code', 'quantity' => 'Quantity', 'unit' => 'Unit', 'price' => 'Price', 'amount' => 'Amount', 'due' => 'Due'];
    }

    public function defaultColumns(): array
    {
        return ['sku', 'description', 'quantity', 'unit', 'price', 'amount'];
    }

    public function data(Model $record): array
    {
        /** @var SalesOrder $o */
        $o = $record->loadMissing(['customer', 'lines.variant.item', 'lines.unit']);

        return [
            'heading' => (string) __('Proforma invoice'), 'number' => $o->number,
            'party' => array_values(array_filter([$o->customer->name, (string) $o->customer->billing_address, (string) $o->customer->country])),
            'fields' => ['date' => Format::date($o->order_date), 'due_date' => $o->due_date ? Format::date($o->due_date) : '', 'currency' => $o->currency_code,
                'customer_po' => (string) $o->customer_po_number, 'payment_terms' => (string) $o->payment_terms, 'shipping_address' => (string) $o->shipping_address, 'notes' => (string) $o->notes],
            'lines' => $o->lines->map(fn (SalesOrderLine $l) => [
                'sku' => $l->variant->sku, 'description' => (string) ($l->description ?: $l->variant->item->name), 'hs_code' => (string) $l->variant->item->hs_code,
                'quantity' => Format::qty($l->quantity), 'unit' => (string) $l->unit?->symbol, 'price' => Format::money($l->unit_price), 'amount' => Format::money($l->line_total),
                'due' => $l->due_date ? Format::date($l->due_date) : '',
            ])->values()->all(),
            'totals' => ['Total' => Format::money($o->total, $o->currency_code)],
            'custom' => app(CustomFields::class)->displayAll($o),
        ];
    }

    public function sample(): array
    {
        return ['heading' => (string) __('Proforma invoice'), 'number' => 'SO-26-0007', 'party' => ['Hamburg Sports GmbH', 'Hafenstrasse 1, Hamburg', 'Germany'],
            'fields' => ['date' => '01-03-2026', 'due_date' => '30-04-2026', 'currency' => 'EUR', 'customer_po' => 'HS-4471', 'payment_terms' => '30% advance', 'shipping_address' => '', 'notes' => ''],
            'lines' => [['sku' => 'GLV-BLK-M', 'description' => 'Goalkeeper gloves, black, M', 'hs_code' => '4203.21', 'quantity' => '500', 'unit' => 'pr', 'price' => '6.50', 'amount' => '3,250.00', 'due' => '30-04-2026']],
            'totals' => ['Total' => 'EUR 3,250.00'], 'custom' => []];
    }
}
