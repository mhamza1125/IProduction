<?php

namespace App\Modules\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property int $id
 * @property string $number
 * @property string|null $voucher_type CPV, BPV, CRV, BRV, CV or JV (journals that are vouchers)
 * @property string|null $voucher_number
 * @property Carbon $journal_date
 * @property string $currency_code
 * @property string|null $exchange_rate base-currency units per 1 unit (FX accounting)
 * @property string $description
 * @property string|null $source_type
 * @property int|null $source_id
 * @property int|null $reverses_journal_id
 * @property int|null $created_by
 * @property-read string|null $lines_sum_debit with withSum('lines', 'debit')
 */
class Journal extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    public const VOUCHER_TYPES = [
        'CPV' => 'Cash Payment Voucher', 'BPV' => 'Bank Payment Voucher', 'CRV' => 'Cash Receipt Voucher',
        'BRV' => 'Bank Receipt Voucher', 'CV' => 'Contra Voucher', 'JV' => 'Journal Voucher',
    ];

    public function voucherLabel(): string
    {
        return self::VOUCHER_TYPES[$this->voucher_type ?? ''] ?? 'Journal';
    }

    protected function casts(): array
    {
        return ['exchange_rate' => 'decimal:8', 'journal_date' => 'date'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Journals are immutable. Post a reversal instead.'));
        static::deleting(fn () => throw new LogicException('Journals are immutable. Post a reversal instead.'));
    }

    /** @return HasMany<JournalLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    /** @return MorphTo<Model, $this> */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<Journal, $this> */
    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_journal_id');
    }

    /** @return HasOne<Journal, $this> */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_journal_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
