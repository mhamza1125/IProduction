<?php

namespace App\Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One month-end exchange revaluation of a currency.
 *
 * @property int $id
 * @property Carbon $revaluation_date
 * @property string $currency_code
 * @property string $rate
 * @property string $adjustment
 * @property int|null $journal_id
 * @property int|null $reversal_journal_id
 */
class FxRevaluation extends Model
{
    protected $table = 'fx_revaluations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['revaluation_date' => 'date', 'rate' => 'decimal:8', 'adjustment' => 'decimal:2'];
    }
}
