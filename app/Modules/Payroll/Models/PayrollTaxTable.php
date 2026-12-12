<?php

namespace App\Modules\Payroll\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Salary income tax slabs for a tax year (P24). The table with the latest
 * effective_from on or before the payroll month applies.
 *
 * @property int $id
 * @property string $name
 * @property Carbon $effective_from
 * @property list<array{from: string, to: string|null, fixed: string, rate: string}> $slabs
 * @property string|null $surcharge_threshold
 * @property string|null $surcharge_rate
 * @property string|null $notes
 */
class PayrollTaxTable extends Model
{
    use LogsActivity;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'slabs' => 'array', 'surcharge_threshold' => 'decimal:2', 'surcharge_rate' => 'decimal:4'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->logOnlyDirty()->dontSubmitEmptyLogs()->useLogName('payroll');
    }
}
