<?php

namespace App\Modules\People\Models;

use App\Modules\Core\Models\Currency;
use App\Modules\People\Concerns\IsPartyProfile;
use App\Modules\People\Database\Factories\CustomerFactory;
use App\Support\Models\Attachable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A customer. Its ledger is kept in the customer's own currency.
 *
 * @property int $id
 * @property int|null $dimension1_id default analytic dimension values (P11)
 * @property int|null $dimension2_id
 * @property string $currency_code
 * @property string|null $company
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $country
 * @property string|null $billing_address
 * @property string|null $shipping_address
 * @property string|null $credit_limit credit limit in the customer's currency (NULL = none)
 * @property int|null $payment_days days to pay from the invoice date
 * @property string|null $tax_status registered | unregistered | exempt (P7)
 * @property array<string, string>|null $tax_ids tax and identity numbers, keyed by the country pack's fields
 * @property string|null $payment_terms
 * @property string|null $notes
 * @property string|null $default_incoterm
 * @property string|null $default_incoterm_place
 * @property string|null $default_port_of_discharge
 */
#[UseFactory(CustomerFactory::class)]
class Customer extends Model implements Attachable
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory, IsPartyProfile;

    protected $fillable = [
        'dimension1_id', 'dimension2_id',
        'party_id', 'code', 'name', 'company', 'currency_code', 'email', 'phone', 'country',
        'billing_address', 'shipping_address', 'tax_ids', 'tax_status', 'payment_terms', 'credit_limit', 'payment_days', 'default_incoterm', 'default_incoterm_place', 'default_port_of_discharge', 'notes', 'is_active',
    ];

    protected function casts(): array
    {
        return ['tax_ids' => 'array', 'is_active' => 'boolean', 'credit_limit' => 'decimal:2', 'payment_days' => 'integer'];
    }

    public static function codeType(): string
    {
        return 'customer';
    }

    public function permissionKey(): string
    {
        return 'customers';
    }

    /** @return BelongsTo<Currency, $this> */
    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }
}
