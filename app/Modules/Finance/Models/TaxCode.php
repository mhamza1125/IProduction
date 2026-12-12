<?php

namespace App\Modules\Finance\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * One tax: rate, type, GL account and dates it applies on. Used codes are
 * deactivated or given an end date, never deleted (posted tax lines refer to them).
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $type
 * @property string $rate
 * @property bool $is_compound
 * @property int|null $gl_account_id
 * @property Carbon|null $effective_from
 * @property Carbon|null $effective_to
 * @property bool $is_active
 */
class TaxCode extends Model
{
    use LogsActivity;

    public const TYPES = [
        'output' => 'Output tax on sales', 'extra' => 'Further / extra tax on sales', 'input' => 'Input tax on purchases',
        'wht_sales' => 'Withholding on sales (deducted by customers)', 'wht_purchases' => 'Withholding on purchases (deducted from vendors)',
    ];

    /** Type => system account used when the code has no account of its own. */
    public const DEFAULT_ACCOUNTS = [
        'output' => 'taxes_payable', 'extra' => 'taxes_payable', 'input' => 'taxes_payable',
        'wht_sales' => 'withholding_receivable', 'wht_purchases' => 'withholding_payable',
    ];

    public const WITHHOLDING = ['wht_sales', 'wht_purchases'];

    protected $guarded = ['id'];

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true, 'is_compound' => false];

    protected function casts(): array
    {
        return ['rate' => 'decimal:4', 'is_compound' => 'boolean', 'is_active' => 'boolean', 'effective_from' => 'date', 'effective_to' => 'date'];
    }

    /** @return BelongsTo<GlAccount, $this> */
    public function glAccount(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class);
    }

    public function account(): GlAccount
    {
        return $this->glAccount ?? GlAccount::system(self::DEFAULT_ACCOUNTS[$this->type]);
    }

    public function appliesOn(CarbonInterface $date): bool
    {
        return $this->is_active
            && ($this->effective_from === null || $this->effective_from->startOfDay()->lte($date))
            && ($this->effective_to === null || $this->effective_to->endOfDay()->gte($date));
    }

    public function isWithholding(): bool
    {
        return in_array($this->type, self::WITHHOLDING, true);
    }

    public function isUsed(): bool
    {
        return TaxLine::query()->where('tax_code_id', $this->id)->exists();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logUnguarded()->logOnlyDirty()->useLogName('settings');
    }
}
