<?php

namespace App\Modules\Payroll\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A public holiday: not a working day, so not an absence.
 *
 * @property int $id
 * @property Carbon $holiday_date
 * @property string $name
 */
class Holiday extends Model
{
    use LogsActivity;

    protected $fillable = ['holiday_date', 'name'];

    protected function casts(): array
    {
        return ['holiday_date' => 'date'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('holidays')->logFillable()->logOnlyDirty();
    }
}
