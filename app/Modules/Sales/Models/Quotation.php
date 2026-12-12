<?php

namespace App\Modules\Sales\Models;

use App\Modules\People\Models\Customer;
use App\Support\Models\Attachable;
use App\Support\Models\HasAttachmentsAndNotes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A sales quotation (P12). Statuses: draft → sent → accepted / rejected /
 * expired; a revision replaces it (status revised) and keeps the history.
 * Quotations post nothing.
 *
 * @property int $id
 * @property string $number
 * @property int $revision
 * @property int|null $previous_id
 * @property string $status
 * @property int $customer_id
 * @property string $currency_code
 * @property Carbon $quote_date
 * @property Carbon $valid_until
 * @property string|null $terms
 * @property string|null $notes
 * @property string $total
 * @property string|null $status_reason
 * @property int|null $created_by
 * @property-read Customer $customer
 */
class Quotation extends Model implements Attachable
{
    use HasAttachmentsAndNotes, LogsActivity;

    public const STATUSES = ['draft', 'sent', 'accepted', 'rejected', 'expired', 'revised'];

    /** Statuses in which the quotation can still be accepted or converted. */
    public const OPEN = ['draft', 'sent', 'accepted'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quote_date' => 'date', 'valid_until' => 'date', 'total' => 'decimal:2', 'revision' => 'integer', 'sent_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    public function permissionKey(): string
    {
        return 'quotations';
    }

    public function label(): string
    {
        return $this->number.($this->revision > 0 ? ' R'.$this->revision : '');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /** @return HasMany<QuotationLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(QuotationLine::class)->orderBy('sort_order');
    }

    /** @return HasMany<SalesOrder, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(SalesOrder::class);
    }

    /** @return BelongsTo<Quotation, $this> */
    public function previous(): BelongsTo
    {
        return $this->belongsTo(Quotation::class, 'previous_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'valid_until', 'total', 'terms', 'status_reason'])->logOnlyDirty()->dontSubmitEmptyLogs()->useLogName('documents');
    }
}
