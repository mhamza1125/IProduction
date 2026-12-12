<?php

namespace App\Modules\Purchasing\Models;

use App\Modules\People\Models\Vendor;
use App\Support\Decimal;
use App\Support\Documents\Document;
use App\Support\Documents\HasDocumentWorkflow;
use App\Support\Models\Attachable;
use App\Support\Models\HasAttachmentsAndNotes;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A vendor debit note (P10): reduces what we owe a vendor for a price
 * difference, short supply or a claim, with the input tax reversed. Applied to
 * open bills, or refunded by the vendor.
 *
 * @property int $id
 * @property string $number
 * @property string $status
 * @property int $vendor_id
 * @property int|null $vendor_bill_id
 * @property int|null $purchase_return_id
 * @property Carbon $note_date
 * @property string $reason
 * @property string $subtotal
 * @property string $tax_total
 * @property string $total
 * @property string $applied_amount
 * @property string $refunded_amount
 * @property string|null $notes
 * @property int|null $created_by
 * @property Carbon|null $posted_at
 * @property-read Vendor $vendor
 * @property-read VendorBill|null $bill
 */
class DebitNote extends Model implements Attachable, Document
{
    use HasAttachmentsAndNotes, HasDocumentWorkflow, LogsActivity;

    protected $fillable = ['number', 'vendor_id', 'vendor_bill_id', 'purchase_return_id', 'note_date', 'reason', 'notes', 'created_by'];

    protected function casts(): array
    {
        $money = array_fill_keys(['subtotal', 'tax_total', 'total', 'applied_amount', 'refunded_amount'], 'decimal:2');

        return ['note_date' => 'date', 'approved_at' => 'datetime', 'posted_at' => 'datetime', 'cancelled_at' => 'datetime'] + $money;
    }

    /** @return list<string> */
    public function mutableWhenLocked(): array
    {
        return ['applied_amount', 'refunded_amount'];
    }

    public function documentType(): string
    {
        return 'debit_note';
    }

    public function documentDate(): CarbonInterface
    {
        return $this->note_date;
    }

    public function permissionKey(): string
    {
        return 'debit_notes';
    }

    public function showUrl(): string
    {
        return route('purchasing.debit-notes.show', $this);
    }

    /** What is left to set against bills or be refunded. */
    public function unapplied(): string
    {
        return Decimal::sub(Decimal::sub($this->total, $this->applied_amount), $this->refunded_amount);
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class)->withTrashed();
    }

    /** @return BelongsTo<VendorBill, $this> */
    public function bill(): BelongsTo
    {
        return $this->belongsTo(VendorBill::class, 'vendor_bill_id');
    }

    /** @return HasMany<DebitNoteLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(DebitNoteLine::class)->orderBy('sort_order');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['vendor_id', 'vendor_bill_id', 'note_date', 'reason', 'total'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
