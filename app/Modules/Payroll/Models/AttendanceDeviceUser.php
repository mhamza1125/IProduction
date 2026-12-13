<?php

namespace App\Modules\Payroll\Models;

use App\Modules\People\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A user number on a device, mapped to an employee (NULL = not mapped yet).
 *
 * @property int $id
 * @property int $attendance_device_id
 * @property string $device_user_id
 * @property int|null $employee_id
 * @property-read Employee|null $employee
 */
class AttendanceDeviceUser extends Model
{
    use LogsActivity;

    protected $guarded = ['id'];

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['employee_id'])->logOnlyDirty()->dontSubmitEmptyLogs()->useLogName('payroll');
    }
}
