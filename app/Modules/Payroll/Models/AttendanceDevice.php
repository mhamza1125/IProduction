<?php

namespace App\Modules\Payroll\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * An attendance device or file source (Y4).
 *
 * @property int $id
 * @property string $name
 * @property string $driver
 * @property array<string, mixed>|null $settings
 * @property string|null $import_path
 * @property bool $is_active
 * @property Carbon|null $last_imported_at
 */
class AttendanceDevice extends Model
{
    use LogsActivity;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['settings' => 'array', 'is_active' => 'boolean', 'last_imported_at' => 'datetime'];
    }

    /** @return HasMany<AttendanceDeviceUser, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(AttendanceDeviceUser::class);
    }

    /** @return HasMany<AttendanceImport, $this> */
    public function imports(): HasMany
    {
        return $this->hasMany(AttendanceImport::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['name', 'driver', 'settings', 'import_path', 'is_active'])->logOnlyDirty()->dontSubmitEmptyLogs()->useLogName('payroll');
    }
}
