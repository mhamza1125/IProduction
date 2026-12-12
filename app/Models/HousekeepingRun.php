<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One housekeeping rule run (P17): what was removed, when, and by whom (null = schedule).
 *
 * @property int $id
 * @property string $rule
 * @property int $removed
 * @property string|null $error
 * @property string $trigger
 * @property int $duration_ms
 * @property int|null $user_id
 * @property Carbon $created_at
 */
class HousekeepingRun extends Model
{
    use MassPrunable;

    protected $guarded = [];

    protected $casts = ['removed' => 'integer', 'duration_ms' => 'integer'];

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subYears(2));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
