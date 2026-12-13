<?php

namespace App\Modules\Delivery\Printing;

use App\Modules\Core\Services\CustomFields;
use App\Modules\Delivery\Models\Delivery;
use App\Modules\Delivery\Models\DeliveryLine;
use App\Support\Format;
use App\Support\Printing\Templates\TemplateType;
use Illuminate\Database\Eloquent\Model;

/** Delivery note for print templates (Y2). */
class DeliveryNoteTemplate extends TemplateType
{
    public function key(): string
    {
        return 'delivery';
    }

    public function label(): string
    {
        return 'Delivery note';
    }

    public function permission(): string
    {
        return 'deliveries.print';
    }

    public function fields(): array
    {
        return ['date' => 'Date', 'ship_to' => 'Ship to', 'method' => 'Shipment method', 'vehicle' => 'Vehicle', 'tracking' => 'Tracking no.', 'notes' => 'Notes'];
    }

    public function columns(): array
    {
        return ['sku' => 'Item', 'description' => 'Description', 'order' => 'Order', 'quantity' => 'Quantity', 'unit' => 'Unit'];
    }

    public function defaultSignatures(): array
    {
        return ['Dispatched by', 'Driver', 'Received by'];
    }

    public function data(Model $record): array
    {
        /** @var Delivery $d */
        $d = $record->loadMissing(['customer', 'lines.variant.item.stockUnit', 'lines.orderLine.order']);

        return [
            'heading' => (string) __('Delivery note'), 'number' => $d->number, 'party' => array_values(array_filter([$d->customer->name, (string) $d->customer->shipping_address])),
            'fields' => ['date' => Format::date($d->delivery_date), 'ship_to' => (string) $d->shipping_address, 'method' => (string) $d->shipment_method, 'vehicle' => (string) $d->vehicle,
                'tracking' => (string) $d->tracking_number, 'notes' => (string) $d->notes],
            'lines' => $d->lines->map(fn (DeliveryLine $l) => [
                'sku' => $l->variant->sku, 'description' => $l->variant->item->name, 'order' => $l->orderLine->order->number,
                'quantity' => Format::qty($l->quantity), 'unit' => (string) $l->variant->item->stockUnit?->symbol,
            ])->values()->all(),
            'totals' => [], 'custom' => app(CustomFields::class)->displayAll($d),
        ];
    }

    public function sample(): array
    {
        return ['heading' => (string) __('Delivery note'), 'number' => 'DN-26-0004', 'party' => ['Hamburg Sports GmbH', 'Hafenstrasse 1, Hamburg'],
            'fields' => ['date' => '10-04-2026', 'ship_to' => '', 'method' => 'Sea', 'vehicle' => 'LES-4411', 'tracking' => '', 'notes' => ''],
            'lines' => [['sku' => 'GLV-BLK-M', 'description' => 'Goalkeeper gloves, black, M', 'order' => 'SO-26-0007', 'quantity' => '500', 'unit' => 'pr']],
            'totals' => [], 'custom' => []];
    }
}
