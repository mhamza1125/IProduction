<?php

namespace App\Modules\Finance\Models;

use App\Support\Decimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Budgeted amounts for one account (and optional dimension values) by month
 * of the fiscal year, in base currency (X6).
 *
 * @property int $id
 * @property int $budget_id
 * @property int $gl_account_id
 * @property int|null $dimension1_id
 * @property int|null $dimension2_id
 * @property string $line_key
 * @property string $m01
 * @property string $m02
 * @property string $m03
 * @property string $m04
 * @property string $m05
 * @property string $m06
 * @property string $m07
 * @property string $m08
 * @property string $m09
 * @property string $m10
 * @property string $m11
 * @property string $m12
 * @property-read Budget $budget
 * @property-read GlAccount $account
 * @property-read DimensionValue|null $dimension1
 * @property-read DimensionValue|null $dimension2
 */
class BudgetLine extends Model
{
    use LogsActivity;

    public const MONTHS = ['m01', 'm02', 'm03', 'm04', 'm05', 'm06', 'm07', 'm08', 'm09', 'm10', 'm11', 'm12'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return array_fill_keys(self::MONTHS, 'decimal:2');
    }

    public static function key(int $accountId, ?int $dimension1, ?int $dimension2): string
    {
        return $accountId.':'.($dimension1 ?? '').':'.($dimension2 ?? '');
    }

    /** Sum of months $from..$to (1-based, inclusive). */
    public function sumMonths(int $from = 1, int $to = 12): string
    {
        $sum = '0';
        for ($m = max(1, $from); $m <= min(12, $to); $m++) {
            $sum = Decimal::add($sum, (string) $this->getAttribute(self::MONTHS[$m - 1]));
        }

        return $sum;
    }

    /** @return BelongsTo<Budget, $this> */
    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class);
    }

    /** @return BelongsTo<GlAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'gl_account_id')->withTrashed();
    }

    /** @return BelongsTo<DimensionValue, $this> */
    public function dimension1(): BelongsTo
    {
        return $this->belongsTo(DimensionValue::class, 'dimension1_id');
    }

    /** @return BelongsTo<DimensionValue, $this> */
    public function dimension2(): BelongsTo
    {
        return $this->belongsTo(DimensionValue::class, 'dimension2_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(self::MONTHS)->logOnlyDirty()->dontSubmitEmptyLogs()->useLogName('finance');
    }
}
