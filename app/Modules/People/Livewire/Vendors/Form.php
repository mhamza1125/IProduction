<?php

namespace App\Modules\People\Livewire\Vendors;

use App\Modules\Finance\Models\TaxRule;
use App\Modules\People\Models\Contractor;
use App\Modules\People\Models\Vendor;
use App\Support\Database\Atomic;
use App\Support\Livewire\WithCustomFields;
use App\Support\Regional\Regional;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Form extends Component
{
    use WithCustomFields;

    #[Locked]
    public ?Vendor $vendor = null;

    public string $code = '';

    public string $name = '';

    public string $contact_person = '';

    public string $phone = '';

    public string $email = '';

    public string $address = '';

    /** @var array<string, string> the country pack's tax and identity numbers */
    public array $tax_ids = [];

    /** registered | unregistered | exempt: decides the default tax group (P7). */
    public string $tax_status = '';

    /** Default analytic dimension values (P11). */
    public int|string|null $dimension1_id = null;

    public int|string|null $dimension2_id = null;

    public string $payment_terms = '';

    public string $over_receipt_percent = '';

    public string $notes = '';

    public bool $is_active = true;

    /** Same business as this contractor (shares the party, so both ledgers can be seen together). */
    public ?int $linked_contractor_id = null;

    public function customFieldEntity(): string
    {
        return 'vendor';
    }

    public function mount(?Vendor $vendor = null): void
    {
        $this->mountCustomFields($vendor?->exists ? $vendor : null);
        if ($vendor?->exists) {
            $this->vendor = $vendor;
            $this->tax_ids = array_map('strval', $vendor->tax_ids ?? []);
            $this->tax_status = (string) $vendor->tax_status;
            $this->dimension1_id = $vendor->dimension1_id;
            $this->dimension2_id = $vendor->dimension2_id;
            $this->fill(array_map(fn ($v) => $v ?? '', $vendor->only([
                'code', 'name', 'contact_person', 'phone', 'email', 'address', 'payment_terms', 'notes', 'is_active',
            ])));
            $this->over_receipt_percent = (string) $vendor->over_receipt_percent;
            $this->linked_contractor_id = Contractor::query()->where('party_id', $vendor->party_id)->value('id');
        }
    }

    public function save(): void
    {
        $this->authorize($this->vendor ? 'vendors.edit' : 'vendors.create');
        $this->validateCustomFields();
        $taxFields = regional()->pack()->taxIdFields('vendor');
        [$taxRules, $taxMessages, $taxAttributes] = Regional::fieldValidation($taxFields, 'tax_ids', null);
        $this->validate($taxRules, $taxMessages, $taxAttributes);

        $data = $this->validate([
            'tax_status' => ['nullable', Rule::in(array_keys(TaxRule::PARTY_STATUSES))],
            'dimension1_id' => ['nullable', Rule::exists('dimension_values', 'id')],
            'dimension2_id' => ['nullable', Rule::exists('dimension_values', 'id')],
            'code' => ['nullable', 'string', 'max:30', Rule::unique('vendors', 'code')->ignore($this->vendor?->id)],
            'name' => ['required', 'string', 'max:150'],
            'contact_person' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:1000'],
            'payment_terms' => ['nullable', 'string', 'max:150'],
            'over_receipt_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['boolean'],
            'linked_contractor_id' => ['nullable', Rule::exists('contractors', 'id')->whereNull('deleted_at')],
        ]);

        $link = $data['linked_contractor_id'];
        unset($data['linked_contractor_id']);
        $data = array_map(fn ($v) => $v === '' ? null : $v, $data);

        // A fresh model per attempt: a retry after a duplicate code must not reuse the code the failed attempt took.
        $vendor = Atomic::save(function () use ($data, $taxFields, $link) {
            $vendor = $this->vendor ?? new Vendor;

            if (! $vendor->exists && $link) {
                $data['party_id'] = Contractor::query()->findOrFail($link)->party_id;
            }

            $vendor->fill($data + ['tax_ids' => Regional::cleanFields($taxFields, $this->tax_ids)])->save();

            return $vendor;
        }, retry: $this->vendor === null);

        $this->saveCustomFields($vendor);
        session()->flash('toast', $this->vendor ? 'Vendor updated.' : "Vendor {$vendor->code} created.");
        $this->redirectRoute('people.vendors.show', $vendor, navigate: true);
    }

    public function render(): View
    {
        return view('people::livewire.vendors.form', [
            'contractors' => Contractor::query()->active()->orderBy('name')->get()->mapWithKeys(fn (Contractor $c) => [$c->id => $c->label()]),
        ])->title($this->vendor ? 'Edit vendor' : 'New vendor');
    }
}
