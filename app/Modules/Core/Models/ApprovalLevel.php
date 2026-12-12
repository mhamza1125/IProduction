<?php

namespace App\Modules\Core\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * An extra approval level for a document type (X3): documents above
 * min_amount (base currency) also need a user with `permission`.
 *
 * @property int $id
 * @property string $document_type
 * @property string $min_amount
 * @property string $permission
 * @property string $label
 */
class ApprovalLevel extends Model
{
    use LogsActivity;

    protected $fillable = ['document_type', 'min_amount', 'permission', 'label'];

    protected function casts(): array
    {
        return ['min_amount' => 'decimal:2'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->logOnlyDirty()->dontSubmitEmptyLogs()->useLogName('settings');
    }
}
