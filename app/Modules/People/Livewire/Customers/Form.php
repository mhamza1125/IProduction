<?php

namespace App\Modules\People\Livewire\Customers;

use App\Modules\Core\Models\Currency;
use App\Modules\Delivery\Models\Invoice;
use App\Modules\Finance\Models\TaxRule;
use App\Modules\People\Models\Customer;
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
    public ?Customer $customer = null;

    public string $code = '';

    public string $name = '';

    public string $company = '';

    public string $currency_code = '';

    public string $email = '';

    public string $phone = '';

    public string $country = '';

    public string $billing_address = '';

    public string $shipping_address = '';

    /** @var array<string, string> the country pack's tax and identity numbers */
    public array $tax_ids = [];

    /** registered | unregistered | exempt: decides the default tax group (P7). */
    public string $tax_status = '';

    /** Default analytic dimension values (P11). */
    public int|string|null $dimension1_id = null;

    public int|string|null $dimension2_id = null;

    public string $payment_terms = '';

    /** Credit limit in the customer's currency (empty = none) and days to pay (P10). */
    public string $credit_limit = '';

    public string $payment_days = '';

    public string $default_incoterm = '';

    public string $default_incoterm_place = '';

    public string $default_port_of_discharge = '';

    public string $notes = '';

    public bool $is_active = true;

    public function customFieldEntity(): string
    {
        return 'customer';
    }

    public function mount(?Customer $customer = null): void
    {
        $this->mountCustomFields($customer?->exists ? $customer : null);
        if ($customer?->exists) {
            $this->customer = $customer;
            $this->tax_ids = array_map('strval', $customer->tax_ids ?? []);
            $this->tax_status = (string) $customer->tax_status;
            $this->dimension1_id = $customer->dimension1_id;
            $this->dimension2_id = $customer->dimension2_id;
            $this->fill(array_map(fn ($v) => $v ?? '', $customer->only([
                'code', 'name', 'company', 'currency_code', 'email', 'phone', 'country', 'billing_address',
                'shipping_address', 'payment_terms', 'credit_limit', 'payment_days', 'default_incoterm', 'default_incoterm_place', 'default_port_of_discharge', 'notes', 'is_active',
            ])));
        }
    }

    public function copyBillingToShipping(): void
    {
        $this->shipping_address = $this->billing_address;
    }

    public function save(): void
    {
        $this->authorize($this->customer ? 'customers.edit' : 'customers.create');
        $this->validateCustomFields();
        $taxFields = regional()->pack()->taxIdFields('customer');
        [$taxRules, $taxMessages, $taxAttributes] = Regional::fieldValidation($taxFields, 'tax_ids', null);
        $this->validate($taxRules, $taxMessages, $taxAttributes);

        $data = $this->validate([
            'tax_status' => ['nullable', Rule::in(array_keys(TaxRule::PARTY_STATUSES))],
            'dimension1_id' => ['nullable', Rule::exists('dimension_values', 'id')],
            'dimension2_id' => ['nullable', Rule::exists('dimension_values', 'id')],
            'code' => ['nullable', 'string', 'max:30', Rule::unique('customers', 'code')->ignore($this->customer?->id)],
            'name' => ['required', 'string', 'max:150'],
            'company' => ['nullable', 'string', 'max:150'],
            'currency_code' => ['required', Rule::exists('currencies', 'code')->where('is_active', true)],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:50'],
            'country' => ['nullable', 'string', 'max:80'],
            'billing_address' => ['nullable', 'string', 'max:1000'],
            'shipping_address' => ['nullable', 'string', 'max:1000'],
            'payment_terms' => ['nullable', 'string', 'max:150'],
            'credit_limit' => ['nullable', 'numeric', 'min:0', 'max:9999999999999', 'decimal:0,2'],
            'payment_days' => ['nullable', 'integer', 'between:0,365'],
            'default_incoterm' => ['nullable', Rule::in(array_keys(Invoice::INCOTERMS))],
            'default_incoterm_place' => ['nullable', 'string', 'max:100'],
            'default_port_of_discharge' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['boolean'],
        ]);

        // One currency per customer: once used, the currency is fixed.
        // A customer who needs another currency gets a separate account.
        if ($this->customer && $this->customer->currency_code !== $data['currency_code'] && $this->customer->isInUse()) {
            $this->addError('currency_code', __('This customer already has transactions in ').$this->customer->currency_code.'. Create a separate customer account for another currency.');

            return;
        }

        $data = array_map(fn ($v) => $v === '' ? null : $v, $data);

        // A fresh model per attempt: a retry after a duplicate code must not reuse the code the failed attempt took.
        $customer = Atomic::save(function () use ($data, $taxFields) {
            $customer = $this->customer ?? new Customer;
            $customer->fill($data + ['tax_ids' => Regional::cleanFields($taxFields, $this->tax_ids)])->save();

            return $customer;
        }, retry: $this->customer === null);

        $this->saveCustomFields($customer);
        session()->flash('toast', $this->customer ? 'Customer updated.' : "Customer {$customer->code} created.");
        $this->redirectRoute('people.customers.show', $customer, navigate: true);
    }

    public function render(): View
    {
        return view('people::livewire.customers.form', [
            'currencies' => Currency::query()
                ->where(fn ($q) => $q->where('is_active', true)->when($this->customer, fn ($q) => $q->orWhere('code', $this->customer?->currency_code)))
                ->orderByDesc('is_base')->orderBy('code')
                ->get()->mapWithKeys(fn (Currency $c) => [$c->code => $c->code.' · '.$c->name]),
            'currencyLocked' => $this->customer?->isInUse() ?? false,
        ])->title($this->customer ? 'Edit customer' : 'New customer');
    }
}
