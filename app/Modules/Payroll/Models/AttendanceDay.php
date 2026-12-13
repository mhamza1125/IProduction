<?php

namespace App\Modules\Payroll\Models;

use App\Modules\People\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Daily attendance worked out from the punches (Y4); recomputed, never typed.
 *
 * @property int $id
 * @property int $employee_id
 * @property Carbon $work_date
 * @property string|null $first_in
 * @property string|null $last_out
 * @property int $punches
 * @property int $worked_minutes
 * @property int $late_minutes
 * @property int $early_minutes
 * @property int $overtime_minutes
 * @property string $status present | missing_punch
 * @property-read Employee $employee
 */
class AttendanceDay extends Model
{
    public const PRESENT = 'present';

    public const MISSING_PUNCH = 'missing_punch';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['work_date' => 'date'];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }
}
