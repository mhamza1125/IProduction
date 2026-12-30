<?php

namespace App\Modules\Payroll\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A working shift. One that ends before it starts runs overnight (night shift).
 *
 * @property int $id
 * @property string $name
 * @property string $start_time H:i:s
 * @property string $end_time H:i:s
 * @property int $late_grace_minutes
 * @property int $early_grace_minutes
 * @property int $overtime_after_minutes
 * @property bool $is_default
 * @property bool $is_active
 */
class Shift extends Model
{
    use LogsActivity;

    protected $fillable = ['name', 'start_time', 'end_time', 'late_grace_minutes', 'early_grace_minutes', 'overtime_after_minutes', 'is_default', 'is_active'];

    protected function casts(): array
    {
        return ['late_grace_minutes' => 'integer', 'early_grace_minutes' => 'integer', 'overtime_after_minutes' => 'integer', 'is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    public function isOvernight(): bool
    {
        return substr($this->end_time, 0, 5) <= substr($this->start_time, 0, 5);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('shifts')->logFillable()->logOnlyDirty();
    }
}
