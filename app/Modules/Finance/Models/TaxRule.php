<?php

namespace App\Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Default tax group for a direction (sales/purchases), party tax status and
 * item tax category. NULL status or category = any; the most specific rule wins.
 *
 * @property int $id
 * @property string $direction
 * @property string|null $party_status
 * @property string|null $item_category
 * @property int|null $tax_group_id
 */
class TaxRule extends Model
{
    use LogsActivity;

    public const PARTY_STATUSES = ['registered' => 'Registered', 'unregistered' => 'Unregistered', 'exempt' => 'Exempt'];

    public const ITEM_CATEGORIES = ['standard' => 'Standard', 'reduced' => 'Reduced', 'zero' => 'Zero-rated', 'exempt' => 'Exempt'];

    protected $guarded = ['id'];

    /** @return BelongsTo<TaxGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(TaxGroup::class, 'tax_group_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logUnguarded()->logOnlyDirty()->useLogName('settings');
    }
}
