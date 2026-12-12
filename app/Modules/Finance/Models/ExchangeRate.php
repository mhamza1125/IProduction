<?php

namespace App\Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Base-currency units for 1 unit of a currency on a date.
 *
 * @property int $id
 * @property string $currency_code
 * @property Carbon $rate_date
 * @property string $rate
 * @property string $source
 */
class ExchangeRate extends Model
{
    use LogsActivity;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['rate_date' => 'date', 'rate' => 'decimal:8'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['currency_code', 'rate_date', 'rate'])->logOnlyDirty()->useLogName('settings');
    }
}
