<?php

namespace App\Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * One line of a bank statement: + money in, − money out.
 *
 * @property int $id
 * @property int $bank_statement_id
 * @property int $money_account_id
 * @property Carbon $line_date
 * @property string|null $description
 * @property string|null $reference
 * @property string $amount
 * @property string|null $balance
 * @property int|null $bank_reconciliation_id
 */
class BankStatementLine extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['line_date' => 'date', 'amount' => 'decimal:2', 'balance' => 'decimal:2'];
    }

    /** @return BelongsTo<BankStatement, $this> */
    public function statement(): BelongsTo
    {
        return $this->belongsTo(BankStatement::class, 'bank_statement_id');
    }

    public function isMatched(): bool
    {
        return DB::table('bank_matches')->where('bank_statement_line_id', $this->id)->exists();
    }
}
