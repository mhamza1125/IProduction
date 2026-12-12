<?php

namespace App\Modules\Purchasing\Models;

use App\Modules\Catalog\Models\ItemVariant;
use App\Modules\Core\Models\Unit;
use App\Modules\People\Models\Vendor;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A requested item. ordered_qty is kept from the purchase order lines linked
 * to it (in this line's unit); closed_qty is the part no longer needed.
 *
 * @property int $id
 * @property int $purchase_requisition_id
 * @property int $item_variant_id
 * @property string|null $description
 * @property string $quantity
 * @property int $unit_id
 * @property string $unit_factor
 * @property string|null $estimated_rate
 * @property Carbon|null $required_date
 * @property int|null $preferred_vendor_id
 * @property string $ordered_qty
 * @property string $closed_qty
 * @property int $sort_order
 * @property-read PurchaseRequisition $requisition
 * @property-read ItemVariant $variant
 * @property-read Unit $unit
 * @property-read Vendor|null $preferredVendor
 */
class PurchaseRequisitionLine extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'unit_factor' => 'decimal:6', 'estimated_rate' => 'decimal:4', 'ordered_qty' => 'decimal:4',
            'closed_qty' => 'decimal:4', 'required_date' => 'date'];
    }

    public function remaining(): string
    {
        $left = Decimal::sub($this->quantity, Decimal::add($this->ordered_qty, $this->closed_qty, 4), 4);

        return Decimal::compare($left, '0') > 0 ? $left : '0.0000';
    }

    /** @return BelongsTo<PurchaseRequisition, $this> */
    public function requisition(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequisition::class, 'purchase_requisition_id');
    }

    /** @return BelongsTo<ItemVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ItemVariant::class, 'item_variant_id')->withTrashed();
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<Vendor, $this> */
    public function preferredVendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'preferred_vendor_id')->withTrashed();
    }

    /** @return HasMany<PurchaseOrderLine, $this> */
    public function orderLines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class, 'requisition_line_id');
    }
}
