<?php

namespace App\Modules\Sales\Livewire\Quotations;

use App\Modules\Catalog\Models\ItemVariant;
use App\Modules\People\Models\Customer;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Services\Quotations;
use App\Support\Documents\DocumentException;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Form extends Component
{
    #[Locked]
    public ?Quotation $quotation = null;

    public ?int $customer_id = null;

    public string $quote_date = '';

    public string $valid_until = '';

    public string $terms = '';

    public string $notes = '';

    /** @var list<array{item_variant_id: int|string|null, description: string, quantity: string, unit_price: string, tax_rate: string}> */
    public array $lines = [];

    public function mount(?Quotation $quotation = null): void
    {
        if ($quotation?->exists) {
            abort_unless($quotation->status === 'draft', 403, 'Only drafts can be edited.');
            $this->quotation = $quotation;
            $this->customer_id = $quotation->customer_id;
            $this->quote_date = $quotation->quote_date->format('Y-m-d');
            $this->valid_until = $quotation->valid_until->format('Y-m-d');
            $this->terms = (string) $quotation->terms;
            $this->notes = (string) $quotation->notes;
            $this->lines = $quotation->lines->map(fn ($l) => ['item_variant_id' => $l->item_variant_id, 'description' => (string) $l->description,
                'quantity' => rtrim(rtrim((string) $l->quantity, '0'), '.'), 'unit_price' => rtrim(rtrim((string) $l->unit_price, '0'), '.'), 'tax_rate' => (string) $l->tax_rate])->all();

            return;
        }
        $this->quote_date = now()->format('Y-m-d');
        $this->valid_until = now()->addDays(30)->format('Y-m-d');
        $this->addLine();
    }

    public function addLine(): void
    {
        $this->lines[] = ['item_variant_id' => null, 'description' => '', 'quantity' => '', 'unit_price' => '', 'tax_rate' => ''];
    }

    public function removeLine(int $i): void
    {
        unset($this->lines[$i]);
        $this->lines = array_values($this->lines);
    }

    public function save(Quotations $quotations): void
    {
        $this->authorize($this->quotation ? 'quotations.edit' : 'quotations.create');
        $this->validate([
            'customer_id' => ['required', Rule::exists('customers', 'id')->where('is_active', true)],
            'quote_date' => ['required', 'date_format:Y-m-d'],
            'valid_until' => ['required', 'date_format:Y-m-d', 'after_or_equal:quote_date'],
            'terms' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.item_variant_id' => ['required', Rule::exists('item_variants', 'id')],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999999999999', 'decimal:0,4'],
            'lines.*.unit_price' => ['required', 'numeric', 'min:0', 'max:99999999999999', 'decimal:0,4'],
            'lines.*.tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ], [], ['lines.*.item_variant_id' => 'item']);
        try {
            $quote = $quotations->save($this->quotation, ['customer_id' => $this->customer_id, 'quote_date' => $this->quote_date, 'valid_until' => $this->valid_until,
                'terms' => $this->terms, 'notes' => $this->notes], $this->lines);
        } catch (DocumentException $e) {
            $this->addError('lines', $e->getMessage());

            return;
        }
        session()->flash('toast', __(':number saved.', ['number' => $quote->label()]));
        $this->redirectRoute('sales.quotations.show', $quote, navigate: true);
    }

    public function render(): View
    {
        return view('sales::livewire.quotations.form', [
            'customers' => Customer::query()->active()->orderBy('name')->get()->mapWithKeys(fn ($c) => [$c->id => $c->label().' ('.$c->currency_code.')']),
            'variants' => ItemVariant::query()->with('item')->whereHas('item', fn ($q) => $q->where('can_sell', true)->where('is_active', true))->where('is_active', true)->orderBy('sku')->limit(2000)->get()->mapWithKeys(fn ($v) => [$v->id => $v->fullLabel()]),
        ])->title($this->quotation ? __('Edit :number', ['number' => $this->quotation->label()]) : __('New quotation'));
    }
}
