<?php

namespace App\Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A month-end cash count for one cash account: book balance, cash counted, the difference
 * (posted to Cash Over and Short when a second person closes it) and who did what.
 *
 * @property int $id
 * @property int $money_account_id
 * @property Carbon $period_end
 * @property string $book_balance
 * @property string $counted
 * @property string $difference
 * @property string|null $notes
 * @property string $status counted | closed | reopened
 * @property int|null $counted_by
 * @property int|null $closed_by
 * @property int|null $journal_id
 * @property string|null $reopen_reason
 */
class CashClosing extends Model
{
    use LogsActivity;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['period_end' => 'date', 'book_balance' => 'decimal:2', 'counted' => 'decimal:2', 'difference' => 'decimal:2',
            'counted_at' => 'datetime', 'closed_at' => 'datetime', 'reopened_at' => 'datetime'];
    }

    /** @return BelongsTo<MoneyAccount, $this> */
    public function moneyAccount(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('cash_closings')->logFillable()->logOnly(['status', 'counted', 'difference', 'reopen_reason'])->logOnlyDirty();
    }
}
