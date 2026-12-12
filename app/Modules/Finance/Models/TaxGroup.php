<?php

namespace App\Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * The taxes a line carries, in order (a compound tax is charged on the
 * amount plus the taxes listed before it).
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property bool $is_active
 */
class TaxGroup extends Model
{
    use LogsActivity;

    protected $guarded = ['id'];

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsToMany<TaxCode, $this> */
    public function codes(): BelongsToMany
    {
        return $this->belongsToMany(TaxCode::class, 'tax_group_codes')->withPivot('sort_order')->orderByPivot('sort_order');
    }

    /** Sum of the simple rates, for display ("17% + 3%" = 20). */
    public function label(): string
    {
        return $this->name;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logUnguarded()->logOnlyDirty()->useLogName('settings');
    }
}
