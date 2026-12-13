<?php

namespace App\Modules\Core\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A print layout for a document type (Y2). Settings are data only (see
 * PrintTemplates::normalise); nothing a user types is rendered as HTML or code.
 *
 * @property int $id
 * @property string $type
 * @property string $name
 * @property bool $is_default
 * @property array<string, mixed> $settings
 * @property int|null $created_by
 */
class PrintTemplate extends Model
{
    use LogsActivity;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['settings' => 'array', 'is_default' => 'boolean'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->logOnlyDirty()->dontSubmitEmptyLogs()->useLogName('settings');
    }
}
