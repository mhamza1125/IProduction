<?php

namespace App\Modules\People\Models;

use App\Modules\People\Concerns\IsPartyProfile;
use App\Modules\People\Database\Factories\ContractorFactory;
use App\Support\Models\Attachable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * An external business or person that takes jobs and is paid for agreed work.
 * Contractor ledgers are in base currency. Stock held by a contractor still belongs to the company.
 *
 * @property int $id
 * @property string|null $contact_person
 * @property array<string, string>|null $tax_ids tax and identity numbers, keyed by the country pack's fields
 * @property string|null $phone
 * @property string|null $address
 * @property list<string>|null $work_types
 * @property string $kind contractor | maker
 * @property string|null $notes
 */
#[UseFactory(ContractorFactory::class)]
class Contractor extends Model implements Attachable
{
    /** @use HasFactory<ContractorFactory> */
    use HasFactory, IsPartyProfile;

    /** Contractor: a team leader paid labour plus a commission per piece. Maker: an outside workshop paid its own rate. */
    public const KINDS = ['contractor' => 'Contractor', 'maker' => 'Maker'];

    public function isMaker(): bool
    {
        return $this->kind === 'maker';
    }

    /**
     * Active contractors and makers for a picker, makers marked.
     *
     * @return array<int, string>
     */
    public static function pickerOptions(): array
    {
        return self::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'kind'])
            ->mapWithKeys(fn (self $c) => [$c->id => $c->name.($c->isMaker() ? ' ('.__('maker').')' : '')])->all();
    }

    protected $fillable = [
        'party_id', 'code', 'name', 'kind', 'contact_person', 'tax_ids', 'phone', 'address', 'work_types', 'notes', 'is_active',
    ];

    protected function casts(): array
    {
        return ['tax_ids' => 'array', 'is_active' => 'boolean', 'work_types' => 'array'];
    }

    public static function codeType(): string
    {
        return 'contractor';
    }

    public function permissionKey(): string
    {
        return 'contractors';
    }
}
