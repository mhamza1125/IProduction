<?php

namespace App\Modules\People\Models;

use App\Modules\People\Concerns\IsPartyProfile;
use App\Modules\People\Database\Factories\VendorFactory;
use App\Support\Models\Attachable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A supplier. Vendor ledgers are in base currency.
 *
 * @property int $id
 * @property int|null $dimension1_id default analytic dimension values (P11)
 * @property int|null $dimension2_id
 * @property string|null $contact_person
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $address
 * @property string|null $tax_status registered | unregistered | exempt (P7)
 * @property array<string, string>|null $tax_ids tax and identity numbers, keyed by the country pack's fields
 * @property string|null $payment_terms
 * @property string|null $over_receipt_percent
 * @property string|null $notes
 */
#[UseFactory(VendorFactory::class)]
class Vendor extends Model implements Attachable
{
    /** @use HasFactory<VendorFactory> */
    use HasFactory, IsPartyProfile;

    protected $fillable = [
        'dimension1_id', 'dimension2_id',
        'party_id', 'code', 'name', 'contact_person', 'phone', 'email', 'address', 'tax_ids', 'tax_status',
        'payment_terms', 'over_receipt_percent', 'notes', 'is_active',
    ];

    protected function casts(): array
    {
        return ['tax_ids' => 'array', 'is_active' => 'boolean', 'over_receipt_percent' => 'decimal:2'];
    }

    public static function codeType(): string
    {
        return 'vendor';
    }

    public function permissionKey(): string
    {
        return 'vendors';
    }
}
