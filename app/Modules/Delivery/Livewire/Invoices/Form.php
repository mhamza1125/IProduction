<?php

namespace App\Modules\Delivery\Livewire\Invoices;

use App\Modules\Delivery\Models\Invoice;
use App\Modules\Delivery\Services\Invoices;
use App\Modules\Finance\Models\TaxGroup;
use App\Modules\Finance\Services\TaxEngine;
use App\Modules\People\Models\Customer;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use App\Support\Livewire\WithCustomFields;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

class Form extends Component
{
    use WithCustomFields;

    #[Locked]
    public ?Invoice $invoice = null;

    #[Url(as: 'customer', except: null)]
    public ?int $customer_id = null;

    public string $invoice_date = '';

    public ?string $due_date = null;

    public string $payment_terms = '';

    public string $notes = '';

    /** Exchange rate for a foreign-currency invoice (FX accounting); empty = the rate table's rate on the date. */
    public string $exchange_rate = '';

    public bool $prices_include_tax = false;

    /** @var array<int, array{selected: bool, unit_price: string, discount: string, tax_rate: string, tax_group_id?: string}> delivery line id => line */
    public array $lines = [];

    public function customFieldEntity(): string
    {
        return 'invoice';
    }

    public function mount(?Invoice $invoice = null): void
    {
        $this->mountCustomFields($invoice?->exists ? $invoice : null);
        if ($invoice?->exists) {
            abort_unless($invoice->isDraft(), 403, 'Only drafts can be edited.');
            $this->invoice = $invoice;
            $this->customer_id = $invoice->customer_id;
            $this->invoice_date = $invoice->invoice_date->format('Y-m-d');
            $this->exchange_rate = (string) ($invoice->exchange_rate ?? '');
            $this->due_date = $invoice->due_date?->format('Y-m-d');
            $this->payment_terms = (string) $invoice->payment_terms;
            $this->notes = (string) $invoice->notes;
            $this->prices_include_tax = (bool) $invoice->prices_include_tax;
            foreach ($invoice->lines as $l) {
                $this->lines[$l->delivery_line_id] = ['selected' => true, 'unit_price' => Decimal::round($l->unit_price, 4), 'discount' => (string) $l->discount,
                    'tax_rate' => $l->tax_group_id ? '' : (string) $l->tax_rate, 'tax_group_id' => (string) $l->tax_group_id];
            }

            return;
        }
        $this->invoice_date = now()->format('Y-m-d');
        $this->payment_terms = (string) Customer::query()->whereKey($this->customer_id)->value('payment_terms');
    }

    public function updatedCustomerId(): void
    {
        $this->lines = [];
        $this->payment_terms = (string) Customer::query()->whereKey($this->customer_id)->value('payment_terms');
    }

    public function save(Invoices $invoices): void
    {
        $this->authorize($this->invoice ? 'invoices.edit' : 'invoices.create');
        $this->validateCustomFields();
        $this->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'invoice_date' => ['required', 'date'],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0'],
            'due_date' => ['nullable', 'date', 'after_or_equal:invoice_date'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'lines.*.discount' => ['nullable', 'numeric', 'min:0'],
            'lines.*.tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lines.*.tax_group_id' => ['nullable', 'integer', 'exists:tax_groups,id'],
            'prices_include_tax' => ['boolean'],
        ]);
        $chosen = [];
        foreach ($this->lines as $id => $l) {
            if ($l['selected']) {
                $row = ['delivery_line_id' => (int) $id, 'unit_price' => $l['unit_price'], 'discount' => $l['discount'], 'tax_rate' => $l['tax_rate']];
                if (array_key_exists('tax_group_id', $l)) {
                    $row['tax_group_id'] = $l['tax_group_id'] === '' ? null : $l['tax_group_id'];
                }
                $chosen[] = $row;
            }
        }
        try {
            $invoice = $invoices->save($this->invoice, ['customer_id' => $this->customer_id, 'invoice_date' => $this->invoice_date, 'due_date' => $this->due_date, 'payment_terms' => $this->payment_terms, 'notes' => $this->notes, 'prices_include_tax' => $this->prices_include_tax, 'exchange_rate' => $this->exchange_rate], $chosen);
        } catch (DocumentException $e) {
            $this->addError('lines', $e->getMessage());

            return;
        }
        $this->saveCustomFields($invoice);
        session()->flash('toast', "{$invoice->number} saved.");
        $this->redirectRoute('delivery.invoices.show', $invoice, navigate: true);
    }

    public function render(Invoices $invoices): View
    {
        $customer = $this->customer_id ? Customer::query()->find($this->customer_id) : null;
        $available = $customer ? $invoices->uninvoiced($customer, $this->invoice?->id) : collect();
        $taxes = app(TaxEngine::class);
        $hasGroups = TaxGroup::query()->where('is_active', true)->exists();
        foreach ($available as $dl) {
            if (! isset($this->lines[$dl->id])) {
                $this->lines[$dl->id] = ['selected' => false, 'unit_price' => Decimal::round($dl->orderLine->unit_price, 4), 'discount' => '', 'tax_rate' => $dl->orderLine->tax_rate === null ? '' : (string) $dl->orderLine->tax_rate];
                if ($hasGroups) {
                    // The tax rules' default for this customer and item (changing it needs tax_codes.override).
                    $this->lines[$dl->id]['tax_group_id'] = (string) $taxes->defaultGroup('sales', $customer?->tax_status, $dl->variant->item->tax_category ?? null);
                    if ($this->lines[$dl->id]['tax_group_id'] !== '') {
                        $this->lines[$dl->id]['tax_rate'] = '';
                    }
                }
            }
        }

        return view('delivery::livewire.invoices.form', [
            'customers' => Customer::query()->active()->orderBy('name')->get()->mapWithKeys(fn ($c) => [$c->id => $c->label().' ('.$c->currency_code.')']),
            'available' => $available,
            'canChangePrice' => auth()->user()->can('invoices.override'),
            'taxGroups' => TaxGroup::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'canChangeTax' => auth()->user()->can('tax_codes.override'),
        ])->title($this->invoice ? 'Edit '.$this->invoice->number : 'New invoice');
    }
}
