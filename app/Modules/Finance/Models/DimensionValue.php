<?php

namespace App\Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * One value of a dimension (a department, a product line…). Used values are
 * deactivated, never deleted.
 *
 * @property int $id
 * @property int $dimension_id
 * @property string $code
 * @property string $name
 * @property bool $is_active
 * @property-read Dimension $dimension
 */
class DimensionValue extends Model
{
    use LogsActivity;

    protected $guarded = ['id'];

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsTo<Dimension, $this> */
    public function dimension(): BelongsTo
    {
        return $this->belongsTo(Dimension::class);
    }

    public function label(): string
    {
        return $this->code.' '.$this->name;
    }

    public function isUsed(): bool
    {
        return JournalLine::query()->where('dimension1_id', $this->id)->orWhere('dimension2_id', $this->id)->exists();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logUnguarded()->logOnlyDirty()->useLogName('settings');
    }
}
