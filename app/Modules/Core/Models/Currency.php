<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Database\Factories\CurrencyFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A currency the company deals in. base currency is the base currency.
 *
 * Exchange rates are not stored here: each foreign-currency document records
 * the rate the user entered for that transaction, plus the base currency equivalent.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $symbol
 * @property int $decimal_places
 * @property bool $is_base
 * @property bool $is_active
 */
#[UseFactory(CurrencyFactory::class)]
class Currency extends Model
{
    /** @use HasFactory<CurrencyFactory> */
    use HasFactory, LogsActivity;

    protected $fillable = ['code', 'name', 'symbol', 'decimal_places', 'is_active'];

    protected function casts(): array
    {
        return [
            'decimal_places' => 'integer',
            'is_base' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @param  Builder<Currency>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public static function base(): self
    {
        return static::query()->where('is_base', true)->firstOrFail();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }

    /** Makes $code the one base currency (the flag follows the base_currency setting). */
    public static function markBase(string $code): void
    {
        static::query()->where('is_base', true)->where('code', '!=', $code)->get()->each(fn (self $c) => $c->forceFill(['is_base' => false])->save());
        static::query()->where('code', $code)->get()->each(fn (self $c) => $c->forceFill(['is_base' => true, 'is_active' => true])->save());
    }
}
