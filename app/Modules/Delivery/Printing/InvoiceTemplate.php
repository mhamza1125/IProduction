<?php

namespace App\Modules\Delivery\Printing;

use App\Modules\Core\Services\CustomFields;
use App\Modules\Delivery\Models\Invoice;
use App\Modules\Delivery\Models\InvoiceLine;
use App\Support\Format;
use App\Support\Printing\Templates\TemplateType;
use Illuminate\Database\Eloquent\Model;

/** Sales invoice for print templates (Y2), with the export shipping fields (P1). */
class InvoiceTemplate extends TemplateType
{
    public function key(): string
    {
        return 'invoice';
    }

    public function label(): string
    {
        return 'Sales invoice';
    }

    public function permission(): string
    {
        return 'invoices.print';
    }

    public function fields(): array
    {
        return ['date' => 'Date', 'due_date' => 'Due date', 'currency' => 'Currency', 'payment_terms' => 'Payment terms', 'customer_tax' => 'Customer tax no.',
            'incoterm' => 'Incoterm', 'port_of_loading' => 'Port of loading', 'port_of_discharge' => 'Port of discharge', 'final_destination' => 'Final destination',
            'vessel_flight' => 'Vessel / flight', 'container_no' => 'Container no.', 'bl_awb_no' => 'BL / AWB no.', 'consignee' => 'Consignee', 'notes' => 'Notes'];
    }

    public function defaultFields(): array
    {
        return ['date', 'due_date', 'currency', 'payment_terms'];
    }

    public function columns(): array
    {
        return ['sku' => 'Item', 'description' => 'Description', 'hs_code' => 'HS code', 'order' => 'Order', 'quantity' => 'Quantity', 'unit' => 'Unit',
            'price' => 'Price', 'tax' => 'Tax', 'amount' => 'Amount'];
    }

    public function defaultColumns(): array
    {
        return ['sku', 'description', 'quantity', 'unit', 'price', 'amount'];
    }

    public function data(Model $record): array
    {
        /** @var Invoice $i */
        $i = $record->loadMissing(['customer', 'lines.variant.item.stockUnit', 'lines.orderLine.order']);
        $c = $i->currency_code;

        return [
            'heading' => (string) __('Invoice'), 'number' => $i->number,
            'party' => array_values(array_filter([$i->customer->name, (string) $i->customer->billing_address, (string) $i->customer->country])),
            'fields' => ['date' => Format::date($i->invoice_date), 'due_date' => $i->due_date ? Format::date($i->due_date) : '', 'currency' => $c,
                'payment_terms' => (string) $i->payment_terms, 'customer_tax' => implode(' · ', array_filter((array) $i->customer->tax_ids)),
                'notes' => (string) $i->notes] + array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $i->only(['incoterm', 'port_of_loading', 'port_of_discharge', 'final_destination', 'vessel_flight', 'container_no', 'bl_awb_no', 'consignee'])),
            'lines' => $i->lines->map(fn (InvoiceLine $l) => [
                'sku' => $l->variant->sku, 'description' => (string) ($l->description ?: $l->variant->item->name), 'hs_code' => (string) $l->variant->item->hs_code,
                'order' => $l->orderLine->order->number, 'quantity' => Format::qty($l->quantity), 'unit' => (string) $l->variant->item->stockUnit?->symbol,
                'price' => Format::money($l->unit_price), 'tax' => Format::money($l->tax_amount), 'amount' => Format::money($l->amount),
            ])->values()->all(),
            'totals' => array_filter(['Subtotal' => Format::money($i->subtotal, $c), 'Discount' => (float) $i->discount_total ? Format::money($i->discount_total, $c) : null,
                'Tax' => (float) $i->tax_total ? Format::money($i->tax_total, $c) : null, 'Total' => Format::money($i->total, $c)]),
            'custom' => app(CustomFields::class)->displayAll($i),
        ];
    }

    public function sample(): array
    {
        return [
            'heading' => (string) __('Invoice'), 'number' => 'INV-26-0001', 'party' => ['Hamburg Sports GmbH', 'Hafenstrasse 1, Hamburg', 'Germany'],
            'fields' => ['date' => '15-03-2026', 'due_date' => '14-04-2026', 'currency' => 'EUR', 'payment_terms' => '30 days', 'customer_tax' => 'DE123456789',
                'incoterm' => 'FOB', 'port_of_loading' => 'Karachi', 'port_of_discharge' => 'Hamburg', 'final_destination' => 'Hamburg', 'vessel_flight' => 'MSC Anna',
                'container_no' => 'MSCU1234567', 'bl_awb_no' => 'BL-778', 'consignee' => 'Hamburg Sports GmbH', 'notes' => ''],
            'lines' => [
                ['sku' => 'GLV-BLK-M', 'description' => 'Goalkeeper gloves, black, M', 'hs_code' => '4203.21', 'order' => 'SO-26-0007', 'quantity' => '500', 'unit' => 'pr', 'price' => '6.50', 'tax' => '0.00', 'amount' => '3,250.00'],
                ['sku' => 'GLV-BLK-L', 'description' => 'Goalkeeper gloves, black, L', 'hs_code' => '4203.21', 'order' => 'SO-26-0007', 'quantity' => '300', 'unit' => 'pr', 'price' => '6.50', 'tax' => '0.00', 'amount' => '1,950.00'],
            ],
            'totals' => ['Subtotal' => 'EUR 5,200.00', 'Total' => 'EUR 5,200.00'], 'custom' => [],
        ];
    }
}
