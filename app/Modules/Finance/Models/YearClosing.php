<?php

namespace App\Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * The year-end close of one fiscal year: its closing journals (is_closing) move the year's
 * income and expenses to Retained Earnings. It can be reversed and run again.
 *
 * @property int $id
 * @property Carbon $year_start
 * @property Carbon $year_end
 * @property string $status closed | reversed
 * @property string|null $reverse_reason
 * @property-read string $number
 */
class YearClosing extends Model
{
    use LogsActivity;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['year_start' => 'date', 'year_end' => 'date', 'closed_at' => 'datetime', 'reversed_at' => 'datetime'];
    }

    /** Journals show their source's number; a year close is named by its year end. */
    public function getNumberAttribute(): string
    {
        return 'Year end '.$this->year_end->format('Y-m-d');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('year_closings')->logOnly(['status', 'reverse_reason'])->logOnlyDirty();
    }
}
