<?php

namespace App\Modules\Purchasing\Models;

use App\Models\User;
use App\Modules\Catalog\Models\ItemVariant;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Models\Lot;
use App\Modules\People\Models\Vendor;
use App\Support\Models\Attachable;
use App\Support\Models\HasAttachmentsAndNotes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A quality inspection of one goods receipt line (X5). Photos and reports are attachments.
 *
 * @property int $id
 * @property int $goods_receipt_line_id
 * @property int $goods_receipt_id
 * @property int $vendor_id
 * @property int $item_variant_id
 * @property int $lot_id
 * @property int $location_id
 * @property int $target_location_id
 * @property int|null $stage_id
 * @property string $quantity
 * @property string $status pending | done
 * @property int|null $inspector_id
 * @property Carbon|null $inspected_on
 * @property string|null $sample_size
 * @property string $accepted_qty
 * @property string $rejected_qty
 * @property list<int>|null $rejection_reasons
 * @property string|null $remarks
 * @property int|null $purchase_return_id
 * @property Carbon $created_at
 * @property-read GoodsReceipt $receipt
 * @property-read Vendor $vendor
 * @property-read ItemVariant $variant
 * @property-read Lot $lot
 * @property-read Location $location
 * @property-read Location $targetLocation
 * @property-read User|null $inspector
 * @property-read PurchaseReturn|null $purchaseReturn
 */
class QualityInspection extends Model implements Attachable
{
    use HasAttachmentsAndNotes, LogsActivity;

    public const PENDING = 'pending';

    public const DONE = 'done';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'sample_size' => 'decimal:4', 'accepted_qty' => 'decimal:4', 'rejected_qty' => 'decimal:4',
            'rejection_reasons' => 'array', 'inspected_on' => 'date'];
    }

    public function permissionKey(): string
    {
        return 'quality_inspections';
    }

    /** @return BelongsTo<GoodsReceipt, $this> */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class, 'goods_receipt_id');
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class)->withTrashed();
    }

    /** @return BelongsTo<ItemVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ItemVariant::class, 'item_variant_id')->withTrashed();
    }

    /** @return BelongsTo<Lot, $this> */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** @return BelongsTo<Location, $this> */
    public function targetLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'target_location_id');
    }

    /** @return BelongsTo<User, $this> */
    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspector_id');
    }

    /** @return BelongsTo<PurchaseReturn, $this> */
    public function purchaseReturn(): BelongsTo
    {
        return $this->belongsTo(PurchaseReturn::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'inspected_on', 'sample_size', 'accepted_qty', 'rejected_qty', 'rejection_reasons', 'remarks', 'purchase_return_id'])
            ->logOnlyDirty()->dontSubmitEmptyLogs()->useLogName('purchasing');
    }
}
