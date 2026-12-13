<?php

namespace App\Modules\Delivery\Printing;

use App\Modules\Delivery\Models\Delivery;
use App\Modules\Delivery\Services\Packing;
use App\Support\Format;
use App\Support\Printing\Templates\TemplateType;
use Illuminate\Database\Eloquent\Model;

/** Packing list of a delivery, one row per carton line (Y2). */
class PackingListTemplate extends TemplateType
{
    public function key(): string
    {
        return 'packing_list';
    }

    public function label(): string
    {
        return 'Packing list';
    }

    public function permission(): string
    {
        return 'deliveries.print';
    }

    public function fields(): array
    {
        return ['date' => 'Date', 'cartons' => 'Cartons', 'pieces' => 'Pieces', 'gross' => 'Gross weight', 'net' => 'Net weight'];
    }

    public function columns(): array
    {
        return ['carton' => 'Carton', 'type' => 'Carton type', 'dimensions' => 'L × W × H', 'sku' => 'Item', 'description' => 'Description', 'quantity' => 'Quantity',
            'gross' => 'Gross kg', 'net' => 'Net kg', 'marks' => 'Marks'];
    }

    public function defaultColumns(): array
    {
        return ['carton', 'sku', 'description', 'quantity', 'gross', 'net'];
    }

    public function data(Model $record): array
    {
        /** @var Delivery $d */
        $d = $record->loadMissing(['customer', 'packingList.cartons.lines.deliveryLine.variant.item']);
        $totals = $d->packingList ? app(Packing::class)->totals($d->packingList) : ['cartons' => 0, 'pieces' => '0', 'gross' => '0', 'net' => '0'];
        $lines = [];
        $cartons = $d->packingList === null ? collect() : $d->packingList->cartons;
        foreach ($cartons as $carton) {
            foreach ($carton->lines as $i => $line) {
                $lines[] = ['carton' => (string) $carton->carton_number, 'type' => (string) $carton->carton_type,
                    'dimensions' => $carton->length ? "{$carton->length} × {$carton->width} × {$carton->height}" : '',
                    'sku' => $line->deliveryLine->variant->sku, 'description' => $line->deliveryLine->variant->item->name, 'quantity' => Format::qty($line->quantity),
                    'gross' => $i === 0 ? (string) $carton->gross_weight : '', 'net' => $i === 0 ? (string) $carton->net_weight : '', 'marks' => $i === 0 ? (string) $carton->marks : ''];
            }
        }

        return [
            'heading' => (string) __('Packing list'), 'number' => $d->number, 'party' => array_values(array_filter([$d->customer->name, (string) $d->customer->shipping_address])),
            'fields' => ['date' => Format::date($d->delivery_date), 'cartons' => (string) $totals['cartons'], 'pieces' => Format::qty($totals['pieces']),
                'gross' => $totals['gross'].' kg', 'net' => $totals['net'].' kg'],
            'lines' => $lines, 'totals' => [], 'custom' => [],
        ];
    }

    public function sample(): array
    {
        return ['heading' => (string) __('Packing list'), 'number' => 'DN-26-0004', 'party' => ['Hamburg Sports GmbH'],
            'fields' => ['date' => '10-04-2026', 'cartons' => '2', 'pieces' => '800', 'gross' => '64.000 kg', 'net' => '58.000 kg'],
            'lines' => [
                ['carton' => '1', 'type' => 'Master', 'dimensions' => '60 × 40 × 40', 'sku' => 'GLV-BLK-M', 'description' => 'Goalkeeper gloves, black, M', 'quantity' => '500', 'gross' => '40', 'net' => '36', 'marks' => 'HS/1'],
                ['carton' => '2', 'type' => 'Master', 'dimensions' => '60 × 40 × 30', 'sku' => 'GLV-BLK-L', 'description' => 'Goalkeeper gloves, black, L', 'quantity' => '300', 'gross' => '24', 'net' => '22', 'marks' => 'HS/2'],
            ],
            'totals' => [], 'custom' => []];
    }
}
