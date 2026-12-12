<?php

namespace App\Modules\Sales\Models;

use App\Modules\Catalog\Models\ItemVariant;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $quotation_id
 * @property int $item_variant_id
 * @property string|null $description
 * @property string $quantity
 * @property string $unit_price
 * @property string|null $tax_rate
 * @property string $line_total
 * @property string $ordered_qty
 * @property-read ItemVariant $variant
 */
class QuotationLine extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'unit_price' => 'decimal:4', 'tax_rate' => 'decimal:2', 'line_total' => 'decimal:2', 'ordered_qty' => 'decimal:4'];
    }

    public function openQty(): string
    {
        return Decimal::sub($this->quantity, $this->ordered_qty, 4);
    }

    /** @return BelongsTo<ItemVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ItemVariant::class, 'item_variant_id')->withTrashed();
    }
}
