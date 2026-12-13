<?php

namespace App\Modules\Payroll\Models;

use App\Models\User;
use App\Modules\People\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A clock-in or clock-out (Y4). Never edited or deleted: a wrong punch is
 * voided with a reason and a missing one is added as a manual punch.
 *
 * @property int $id
 * @property int|null $attendance_device_id
 * @property string|null $device_user_id
 * @property int|null $employee_id
 * @property Carbon $punched_at
 * @property string $source
 * @property int|null $attendance_import_id
 * @property string|null $reason
 * @property int|null $created_by
 * @property Carbon|null $voided_at
 * @property int|null $voided_by
 * @property string|null $void_reason
 * @property-read Employee|null $employee
 * @property-read User|null $creator
 */
class AttendancePunch extends Model
{
    use LogsActivity;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['punched_at' => 'datetime', 'voided_at' => 'datetime'];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['employee_id', 'voided_at', 'void_reason'])->logOnlyDirty()->dontSubmitEmptyLogs()->useLogName('payroll');
    }
}
