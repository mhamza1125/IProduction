<?php

namespace App\Modules\Core\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * One approval level given on a document (X3). Rows are never deleted: a
 * return to draft, a cancellation or a higher amount voids them.
 *
 * @property int $id
 * @property string $approvable_type
 * @property int $approvable_id
 * @property int $level
 * @property string|null $amount
 * @property int|null $user_id
 * @property Carbon $approved_at
 * @property Carbon|null $voided_at
 * @property string|null $void_reason
 * @property-read User|null $user
 */
class DocumentApproval extends Model
{
    protected $fillable = ['approvable_type', 'approvable_id', 'level', 'amount', 'user_id', 'approved_at', 'voided_at', 'void_reason'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'approved_at' => 'datetime', 'voided_at' => 'datetime', 'level' => 'integer'];
    }

    /** @return MorphTo<Model, $this> */
    public function approvable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
