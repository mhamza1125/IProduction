<?php

namespace App\Modules\Finance\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A budget version for one fiscal year (X6). One version per year is active:
 * reports and the budget check use it.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property Carbon $year_start
 * @property bool $is_active
 * @property string|null $notes
 * @property int|null $created_by
 * @property-read Collection<int, BudgetLine> $lines
 */
class Budget extends Model
{
    use LogsActivity;

    protected $fillable = ['code', 'name', 'year_start', 'is_active', 'notes', 'created_by'];

    protected function casts(): array
    {
        return ['year_start' => 'date', 'is_active' => 'boolean'];
    }

    /** @return HasMany<BudgetLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(BudgetLine::class);
    }

    /**
     * "Jul 2026" … for the twelve months, keyed m01..m12.
     *
     * @return array<string, string>
     */
    public function monthLabels(): array
    {
        $out = [];
        for ($m = 1; $m <= 12; $m++) {
            $out[sprintf('m%02d', $m)] = $this->year_start->copy()->addMonthsNoOverflow($m - 1)->format('M Y');
        }

        return $out;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['code', 'name', 'year_start', 'is_active', 'notes'])->logOnlyDirty()->dontSubmitEmptyLogs()->useLogName('finance');
    }
}
