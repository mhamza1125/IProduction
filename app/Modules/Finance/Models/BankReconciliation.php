<?php

namespace App\Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A reconciliation of one bank account at a date. Finalized ones lock the
 * journal lines they cleared.
 *
 * @property int $id
 * @property int $money_account_id
 * @property Carbon $reconciliation_date
 * @property string $statement_balance
 * @property string $book_balance
 * @property string $uncleared_deposits
 * @property string $uncleared_payments
 * @property string $unrecorded
 * @property string $difference
 * @property string $status
 * @property Carbon|null $finalized_at
 */
class BankReconciliation extends Model
{
    use LogsActivity;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        $money = array_fill_keys(['statement_balance', 'book_balance', 'uncleared_deposits', 'uncleared_payments', 'unrecorded', 'difference'], 'decimal:2');

        return ['reconciliation_date' => 'date', 'finalized_at' => 'datetime'] + $money;
    }

    /** @return BelongsTo<MoneyAccount, $this> */
    public function moneyAccount(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class);
    }

    public function isFinalized(): bool
    {
        return $this->status === 'finalized';
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['reconciliation_date', 'statement_balance', 'difference', 'status'])->logOnlyDirty()->useLogName('documents');
    }
}
