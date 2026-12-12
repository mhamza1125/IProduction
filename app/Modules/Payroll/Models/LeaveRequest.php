<?php

namespace App\Modules\Payroll\Models;

use App\Modules\People\Models\Employee;
use App\Support\Documents\Document;
use App\Support\Documents\HasDocumentWorkflow;
use App\Support\Models\Attachable;
use App\Support\Models\HasAttachmentsAndNotes;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A leave request (P26). Approved requests count against the balance and fill
 * paid / unpaid leave days in the month's attendance; nothing is posted.
 *
 * @property int $id
 * @property int $employee_id
 * @property int $leave_type_id
 * @property Carbon $from_date
 * @property Carbon $to_date
 * @property string $days
 * @property string|null $reason
 * @property-read Employee $employee
 * @property-read LeaveType $leaveType
 */
class LeaveRequest extends Model implements Attachable, Document
{
    use HasAttachmentsAndNotes, HasDocumentWorkflow, LogsActivity;

    protected $fillable = ['number', 'employee_id', 'leave_type_id', 'from_date', 'to_date', 'days', 'reason', 'created_by'];

    protected function casts(): array
    {
        return ['from_date' => 'date', 'to_date' => 'date', 'days' => 'decimal:2', 'approved_at' => 'datetime', 'posted_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function documentType(): string
    {
        return 'leave_request';
    }

    public function documentDate(): CarbonInterface
    {
        return $this->from_date;
    }

    public function permissionKey(): string
    {
        return 'leave';
    }

    public function showUrl(): string
    {
        return route('payroll.leave.show', $this);
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    /** @return BelongsTo<LeaveType, $this> */
    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'from_date', 'to_date', 'days', 'leave_type_id'])->logOnlyDirty()->useLogName('documents');
    }
}
