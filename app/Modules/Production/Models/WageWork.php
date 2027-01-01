<?php

namespace App\Modules\Production\Models;

use App\Modules\Core\Models\Stage;
use App\Modules\People\Models\Contractor;
use App\Modules\People\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Piece work: pieces accepted from a wage employee or a contractor at a stage,
 * at the rate in force. Pending until another user approves it; only then is it
 * owed (wages payable or contractor payable). Rejected units are unpaid unless
 * approved (paid_rejected_qty).
 *
 * @property int $id
 * @property int|null $employee_id
 * @property int|null $contractor_id
 * @property int|null $paid_to_contractor_id
 * @property int|null $created_by
 * @property int|null $ptc_id
 * @property int|null $ptc_stage_id
 * @property int|null $stage_id
 * @property Carbon $work_date
 * @property string $quantity
 * @property string $rejected_qty
 * @property string $paid_rejected_qty
 * @property string $rate labour rate per piece
 * @property string|null $commission_rate contractor commission per piece, part of the product's cost
 * @property string $amount
 * @property string $status
 * @property int|null $journal_id
 * @property int|null $payroll_line_id
 * @property string|null $description
 * @property-read Employee|null $employee
 * @property-read Contractor|null $contractor
 * @property-read Ptc|null $ptc
 * @property-read Stage|null $stage
 */
class WageWork extends Model
{
    use LogsActivity;

    protected $table = 'wage_work';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['work_date' => 'date', 'quantity' => 'decimal:4', 'rejected_qty' => 'decimal:4', 'paid_rejected_qty' => 'decimal:4',
            'rate' => 'decimal:4', 'commission_rate' => 'decimal:4', 'amount' => 'decimal:2', 'approved_at' => 'datetime'];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<Contractor, $this> */
    public function contractor(): BelongsTo
    {
        return $this->belongsTo(Contractor::class);
    }

    /** The employee or contractor who did the work. */
    public function worker(): Employee|Contractor
    {
        return $this->employee ?? $this->contractor ?? throw new \LogicException("Wage work {$this->id} has no worker.");
    }

    /**
     * The team head (contractor) this employee's work is owed to; null when paid to the worker.
     *
     * @return BelongsTo<Contractor, $this>
     */
    public function paidTo(): BelongsTo
    {
        return $this->belongsTo(Contractor::class, 'paid_to_contractor_id');
    }

    /** @return BelongsTo<Ptc, $this> */
    public function ptc(): BelongsTo
    {
        return $this->belongsTo(Ptc::class);
    }

    /** @return BelongsTo<Stage, $this> */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(Stage::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'quantity', 'paid_rejected_qty', 'amount'])->logOnlyDirty()->useLogName('documents');
    }
}
