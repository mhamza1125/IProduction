<?php

namespace App\Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One tax on a document line (or on a payment/receipt for withholding):
 * the base it was charged on and the amount, at the rate used then.
 *
 * @property int $id
 * @property string $taxable_type
 * @property int $taxable_id
 * @property int $tax_code_id
 * @property string $rate
 * @property string $base
 * @property string $amount
 * @property-read TaxCode $taxCode
 */
class TaxLine extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['rate' => 'decimal:4', 'base' => 'decimal:2', 'amount' => 'decimal:2'];
    }

    /** @return BelongsTo<TaxCode, $this> */
    public function taxCode(): BelongsTo
    {
        return $this->belongsTo(TaxCode::class);
    }

    /** @return MorphTo<Model, $this> */
    public function taxable(): MorphTo
    {
        return $this->morphTo();
    }
}
