<?php

namespace App\Modules\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A cheque received from a customer or issued to a payee (P25).
 *
 * Received: in hand → deposited → cleared, or bounced / returned (both reverse the receipt).
 * Issued:   issued → cleared, or bounced / cancelled (both reverse the payment).
 *
 * @property int $id
 * @property string $direction received | issued
 * @property string $cheque_no
 * @property string|null $bank_name
 * @property Carbon $cheque_date
 * @property string $amount
 * @property string $currency_code
 * @property string|null $party_type
 * @property int|null $party_id
 * @property int|null $receipt_id
 * @property int|null $payment_id
 * @property int|null $money_account_id
 * @property string $status
 * @property Carbon|null $deposited_on
 * @property Carbon|null $cleared_on
 * @property Carbon|null $bounced_on
 * @property string|null $reason
 * @property int|null $clearing_journal_id
 * @property int|null $reversal_journal_id
 * @property-read Model|null $party
 * @property-read Receipt|null $receipt
 * @property-read Payment|null $payment
 * @property-read MoneyAccount|null $moneyAccount
 */
class Cheque extends Model
{
    use LogsActivity;

    public const RECEIVED = 'received';

    public const ISSUED = 'issued';

    public const STATUSES = [
        'in_hand' => 'In hand', 'deposited' => 'Deposited', 'issued' => 'Issued', 'cleared' => 'Cleared',
        'bounced' => 'Bounced', 'returned' => 'Returned to customer', 'cancelled' => 'Cancelled (stopped)',
    ];

    /** Still waiting to be cleared. */
    public const OPEN = ['in_hand', 'deposited', 'issued'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['cheque_date' => 'date', 'deposited_on' => 'date', 'cleared_on' => 'date', 'bounced_on' => 'date', 'amount' => 'decimal:2'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'cheque_date', 'money_account_id', 'deposited_on', 'cleared_on', 'bounced_on', 'reason'])
            ->logOnlyDirty()->dontSubmitEmptyLogs()->useLogName('cheques');
    }

    public function isPostDated(): bool
    {
        return in_array($this->status, self::OPEN, true) && $this->cheque_date->isAfter(now()->startOfDay());
    }

    /** @return MorphTo<Model, $this> */
    public function party(): MorphTo
    {
        return $this->morphTo()->withTrashed();
    }

    /** @return BelongsTo<Receipt, $this> */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class);
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<MoneyAccount, $this> */
    public function moneyAccount(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
