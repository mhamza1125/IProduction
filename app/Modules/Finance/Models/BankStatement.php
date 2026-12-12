<?php

namespace App\Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * An imported bank statement file.
 *
 * @property int $id
 * @property int $money_account_id
 * @property Carbon|null $period_from
 * @property Carbon|null $period_to
 * @property string|null $opening_balance
 * @property string|null $closing_balance
 * @property string $file_name
 */
class BankStatement extends Model
{
    use LogsActivity;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['period_from' => 'date', 'period_to' => 'date', 'opening_balance' => 'decimal:2', 'closing_balance' => 'decimal:2'];
    }

    /** @return HasMany<BankStatementLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(BankStatementLine::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['money_account_id', 'file_name', 'period_from', 'period_to', 'closing_balance'])->useLogName('documents');
    }
}
