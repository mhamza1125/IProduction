<?php

namespace App\Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * An analytic dimension (slot 1 or 2), e.g. Department or Product line.
 *
 * @property int $id
 * @property int $slot
 * @property string $name
 * @property bool $is_active
 */
class Dimension extends Model
{
    use LogsActivity;

    protected $guarded = ['id'];

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'slot' => 'integer'];
    }

    /** @return HasMany<DimensionValue, $this> */
    public function values(): HasMany
    {
        return $this->hasMany(DimensionValue::class)->orderBy('code');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logUnguarded()->logOnlyDirty()->useLogName('settings');
    }
}
