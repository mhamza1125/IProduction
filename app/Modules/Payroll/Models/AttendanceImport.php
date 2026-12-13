<?php

namespace App\Modules\Payroll\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One import run: counts and errors (Y4).
 *
 * @property int $id
 * @property int $attendance_device_id
 * @property string $file_name
 * @property string $file_hash
 * @property string $trigger
 * @property int $rows_read
 * @property int $added
 * @property int $duplicates
 * @property int $unmapped
 * @property list<string>|null $errors
 * @property int|null $created_by
 * @property Carbon $created_at
 * @property-read AttendanceDevice $device
 * @property-read User|null $creator
 */
class AttendanceImport extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['errors' => 'array'];
    }

    /** @return BelongsTo<AttendanceDevice, $this> */
    public function device(): BelongsTo
    {
        return $this->belongsTo(AttendanceDevice::class, 'attendance_device_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
