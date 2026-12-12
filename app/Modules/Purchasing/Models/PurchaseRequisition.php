<?php

namespace App\Modules\Purchasing\Models;

use App\Models\User;
use App\Modules\Core\Models\Lookup;
use App\Modules\Production\Models\Ptc;
use App\Modules\Sales\Models\SalesOrder;
use App\Support\Documents\Document;
use App\Support\Documents\HasApprovalAmount;
use App\Support\Documents\HasDocumentWorkflow;
use App\Support\Models\Attachable;
use App\Support\Models\HasAttachmentsAndNotes;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A purchase requisition (X4): items the store or production needs, approved
 * through the document workflow (with X3 amount levels on the estimated total),
 * then ordered from vendors. Nothing is posted.
 *
 * Statuses: draft → approved (open) → partly_ordered → ordered, or closed
 * (rest not needed), rejected (by an approver) or cancelled.
 *
 * @property int $id
 * @property Carbon $requisition_date
 * @property Carbon|null $required_date
 * @property int|null $department_id
 * @property int|null $sales_order_id
 * @property int|null $ptc_id
 * @property string $reason
 * @property string $estimated_total
 * @property int|null $created_by
 * @property Carbon|null $closed_at
 * @property string|null $close_reason
 * @property-read Lookup|null $department
 * @property-read SalesOrder|null $salesOrder
 * @property-read Ptc|null $ptc
 * @property-read User|null $creator
 * @property-read Collection<int, PurchaseRequisitionLine> $lines
 */
class PurchaseRequisition extends Model implements Attachable, Document, HasApprovalAmount
{
    use HasAttachmentsAndNotes, HasDocumentWorkflow, LogsActivity;

    public const PARTLY_ORDERED = 'partly_ordered';

    public const ORDERED = 'ordered';

    public const CLOSED = 'closed';

    public const REJECTED = 'rejected';

    /** Statuses whose lines can still be ordered. */
    public const ORDERABLE = ['approved', self::PARTLY_ORDERED];

    protected $fillable = ['number', 'requisition_date', 'required_date', 'department_id', 'sales_order_id', 'ptc_id', 'reason', 'estimated_total', 'created_by'];

    protected function casts(): array
    {
        return ['requisition_date' => 'date', 'required_date' => 'date', 'estimated_total' => 'decimal:2', 'approved_at' => 'datetime',
            'posted_at' => 'datetime', 'cancelled_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    /** @return list<string> */
    public function mutableWhenLocked(): array
    {
        return ['closed_at', 'close_reason'];
    }

    public function documentType(): string
    {
        return 'purchase_requisition';
    }

    public function documentDate(): CarbonInterface
    {
        return $this->requisition_date;
    }

    public function permissionKey(): string
    {
        return 'purchase_requisitions';
    }

    /** @return array{0: string, 1: string} */
    public function approvalAmount(): array
    {
        return [(string) $this->estimated_total, base_currency()];
    }

    public function showUrl(): string
    {
        return route('purchasing.requisitions.show', $this);
    }

    /** @return HasMany<PurchaseRequisitionLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseRequisitionLine::class)->orderBy('sort_order');
    }

    /** @return BelongsTo<Lookup, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Lookup::class, 'department_id')->withTrashed();
    }

    /** @return BelongsTo<SalesOrder, $this> */
    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    /** @return BelongsTo<Ptc, $this> */
    public function ptc(): BelongsTo
    {
        return $this->belongsTo(Ptc::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'required_date', 'reason', 'estimated_total', 'close_reason'])->logOnlyDirty()->useLogName('documents');
    }
}
