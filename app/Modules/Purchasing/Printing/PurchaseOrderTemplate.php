<?php

namespace App\Modules\Purchasing\Printing;

use App\Modules\Core\Services\CustomFields;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseOrderLine;
use App\Support\Format;
use App\Support\Printing\Templates\TemplateType;
use Illuminate\Database\Eloquent\Model;

/** Purchase order for print templates (Y2). */
class PurchaseOrderTemplate extends TemplateType
{
    public function key(): string
    {
        return 'purchase_order';
    }

    public function label(): string
    {
        return 'Purchase order';
    }

    public function permission(): string
    {
        return 'purchase_orders.print';
    }

    public function fields(): array
    {
        return ['date' => 'Date', 'expected' => 'Expected', 'payment_terms' => 'Payment terms', 'notes' => 'Notes'];
    }

    public function columns(): array
    {
        return ['sku' => 'Item', 'description' => 'Description', 'quantity' => 'Quantity', 'unit' => 'Unit', 'rate' => 'Rate', 'amount' => 'Amount', 'expected' => 'Expected'];
    }

    public function data(Model $record): array
    {
        /** @var PurchaseOrder $o */
        $o = $record->loadMissing(['vendor', 'lines.variant.item', 'lines.unit']);

        return [
            'heading' => (string) __('Purchase order'), 'number' => $o->number, 'party' => array_values(array_filter([$o->vendor->name, (string) $o->vendor->getAttribute('address')])),
            'fields' => ['date' => Format::date($o->order_date), 'expected' => $o->expected_date ? Format::date($o->expected_date) : '', 'payment_terms' => (string) $o->payment_terms, 'notes' => (string) $o->notes],
            'lines' => $o->lines->map(fn (PurchaseOrderLine $l) => [
                'sku' => $l->variant->sku, 'description' => (string) ($l->description ?: $l->variant->item->name), 'quantity' => Format::qty($l->quantity),
                'unit' => (string) $l->unit?->symbol, 'rate' => Format::money($l->rate), 'amount' => Format::money($l->amount), 'expected' => $l->expected_date ? Format::date($l->expected_date) : '',
            ])->values()->all(),
            'totals' => ['Total' => Format::money($o->total, base_currency())],
            'custom' => app(CustomFields::class)->displayAll($o),
        ];
    }

    public function sample(): array
    {
        return ['heading' => (string) __('Purchase order'), 'number' => 'PO-26-0012', 'party' => ['Sialkot Leather Co', 'Small Industrial Estate, Sialkot'],
            'fields' => ['date' => '05-03-2026', 'expected' => '20-03-2026', 'payment_terms' => '30 days', 'notes' => ''],
            'lines' => [['sku' => 'LEATHER-GOAT', 'description' => 'Goat leather, grade A', 'quantity' => '1,200', 'unit' => 'sqft', 'rate' => '180.00', 'amount' => '216,000.00', 'expected' => '20-03-2026']],
            'totals' => ['Total' => base_currency().' 216,000.00'], 'custom' => []];
    }
}
