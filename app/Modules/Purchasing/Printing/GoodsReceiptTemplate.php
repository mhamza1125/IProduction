<?php

namespace App\Modules\Purchasing\Printing;

use App\Modules\Purchasing\Models\GoodsReceipt;
use App\Modules\Purchasing\Models\GoodsReceiptLine;
use App\Support\Format;
use App\Support\Printing\Templates\TemplateType;
use Illuminate\Database\Eloquent\Model;

/** Goods receipt note for print templates (Y2). */
class GoodsReceiptTemplate extends TemplateType
{
    public function key(): string
    {
        return 'goods_receipt';
    }

    public function label(): string
    {
        return 'Goods receipt';
    }

    public function permission(): string
    {
        return 'goods_receipts.print';
    }

    public function fields(): array
    {
        return ['date' => 'Date', 'order' => 'Purchase order', 'vendor_note' => 'Vendor delivery note', 'notes' => 'Notes'];
    }

    public function columns(): array
    {
        return ['sku' => 'Item', 'description' => 'Description', 'ordered' => 'Ordered', 'received' => 'Received', 'accepted' => 'Accepted', 'rejected' => 'Rejected', 'value' => 'Value'];
    }

    public function defaultColumns(): array
    {
        return ['sku', 'description', 'ordered', 'received', 'accepted', 'rejected'];
    }

    public function defaultSignatures(): array
    {
        return ['Received by', 'Checked by', 'Store'];
    }

    public function data(Model $record): array
    {
        /** @var GoodsReceipt $g */
        $g = $record->loadMissing(['vendor', 'order', 'lines.variant.item']);
        $canCost = auth()->user()?->can('cost.view') ?? false;

        return [
            'heading' => (string) __('Goods receipt'), 'number' => $g->number, 'party' => [$g->vendor->name],
            'fields' => ['date' => Format::date($g->receipt_date), 'order' => (string) $g->order?->number, 'vendor_note' => (string) $g->vendor_delivery_note, 'notes' => (string) $g->notes],
            'lines' => $g->lines->map(fn (GoodsReceiptLine $l) => [
                'sku' => $l->variant->sku, 'description' => $l->variant->item->name, 'ordered' => Format::qty($l->ordered_qty), 'received' => Format::qty($l->received_qty),
                'accepted' => Format::qty($l->accepted_qty), 'rejected' => Format::qty($l->rejected_qty), 'value' => $canCost ? Format::money($l->value) : '',
            ])->values()->all(),
            'totals' => $canCost ? ['Value' => Format::money($g->total_value, base_currency())] : [],
            'custom' => [],
        ];
    }

    public function sample(): array
    {
        return ['heading' => (string) __('Goods receipt'), 'number' => 'GRN-26-0020', 'party' => ['Sialkot Leather Co'],
            'fields' => ['date' => '19-03-2026', 'order' => 'PO-26-0012', 'vendor_note' => 'DN-551', 'notes' => ''],
            'lines' => [['sku' => 'LEATHER-GOAT', 'description' => 'Goat leather, grade A', 'ordered' => '1,200', 'received' => '1,200', 'accepted' => '1,150', 'rejected' => '50', 'value' => '207,000.00']],
            'totals' => [], 'custom' => []];
    }
}
