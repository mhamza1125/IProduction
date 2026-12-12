<?php

namespace App\Modules\People\Models;

use App\Models\User;
use App\Support\Models\GuardsUsage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * One pay rate of an employee from a date (P23): a monthly salary or a daily
 * rate. Kept permanently (housekeeping never touches it); a revision already
 * used by a posted payroll cannot be deleted (Payroll registers that check).
 *
 * @property int $id
 * @property int $employee_id
 * @property string $basis monthly | daily
 * @property string $amount
 * @property Carbon $effective_from
 * @property string|null $reason
 * @property int|null $created_by
 * @property Carbon $created_at
 * @property-read Employee $employee
 * @property-read User|null $creator
 */
class SalaryRevision extends Model
{
    use GuardsUsage, LogsActivity;

    public const MONTHLY = 'monthly';

    public const DAILY = 'daily';

    public const BASES = [self::MONTHLY => 'Monthly salary', self::DAILY => 'Daily rate'];

    protected $fillable = ['employee_id', 'basis', 'amount', 'effective_from', 'reason', 'created_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'effective_from' => 'date'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs()->useLogName('salary');
    }

    /** @return array<string, string> */
    public function sensitiveAttributes(): array
    {
        return ['amount' => 'salary.view'];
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
}
