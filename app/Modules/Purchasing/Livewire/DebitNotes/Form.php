<?php

namespace App\Modules\Purchasing\Livewire\DebitNotes;

use App\Modules\Finance\Models\TaxGroup;
use App\Modules\People\Models\Vendor;
use App\Modules\Purchasing\Models\DebitNote;
use App\Modules\Purchasing\Models\PurchaseReturn;
use App\Modules\Purchasing\Models\VendorBill;
use App\Modules\Purchasing\Services\DebitNotes;
use App\Support\Documents\DocumentException;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

class Form extends Component
{
    #[Locked]
    public ?DebitNote $note = null;

    #[Url(as: 'vendor')]
    public ?int $vendor_id = null;

    #[Url(as: 'bill')]
    public ?int $vendor_bill_id = null;

    public ?int $purchase_return_id = null;

    public string $note_date = '';

    public string $reason = '';

    public string $notes = '';

    /** @var list<array{description: string, amount: string, tax_group_id: string}> */
    public array $lines = [];

    public function mount(?DebitNote $note = null): void
    {
        if ($note?->exists) {
            abort_unless($note->isDraft(), 403, 'Only drafts can be edited.');
            $this->note = $note;
            $this->fill($note->only(['vendor_id', 'vendor_bill_id', 'purchase_return_id', 'reason']));
            $this->notes = (string) $note->notes;
            $this->note_date = $note->note_date->format('Y-m-d');
            $this->lines = $note->lines->map(fn ($l) => ['description' => $l->description, 'amount' => (string) $l->amount, 'tax_group_id' => (string) $l->tax_group_id])->all();

            return;
        }
        $this->note_date = now()->format('Y-m-d');
        if ($this->vendor_bill_id && ($bill = VendorBill::query()->find($this->vendor_bill_id))) {
            $this->vendor_id = $bill->vendor_id;
        }
        $this->addLine();
    }

    public function addLine(): void
    {
        $bill = $this->vendor_bill_id ? VendorBill::query()->find($this->vendor_bill_id) : null;
        $this->lines[] = ['description' => '', 'amount' => '', 'tax_group_id' => (string) ($bill->tax_group_id ?? '')];
    }

    public function removeLine(int $i): void
    {
        unset($this->lines[$i]);
        $this->lines = array_values($this->lines);
    }

    public function save(DebitNotes $notes): void
    {
        $this->authorize($this->note ? 'debit_notes.edit' : 'debit_notes.create');
        $this->validate([
            'vendor_id' => ['required', Rule::exists('vendors', 'id')],
            'vendor_bill_id' => ['nullable', Rule::exists('vendor_bills', 'id')],
            'purchase_return_id' => ['nullable', Rule::exists('purchase_returns', 'id')],
            'note_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.description' => ['required', 'string', 'max:255'],
            'lines.*.amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999', 'decimal:0,2'],
            'lines.*.tax_group_id' => ['nullable', 'integer', Rule::exists('tax_groups', 'id')],
        ]);
        try {
            $note = $notes->save($this->note, ['vendor_id' => $this->vendor_id, 'vendor_bill_id' => $this->vendor_bill_id, 'purchase_return_id' => $this->purchase_return_id,
                'note_date' => $this->note_date, 'reason' => $this->reason, 'notes' => $this->notes], $this->lines);
        } catch (DocumentException $e) {
            $this->addError('reason', $e->getMessage());

            return;
        }
        session()->flash('toast', __(':number saved as draft.', ['number' => $note->number]));
        $this->redirectRoute('purchasing.debit-notes.show', $note, navigate: true);
    }

    public function render(): View
    {
        return view('purchasing::livewire.debit-notes.form', [
            'vendors' => Vendor::query()->orderBy('name')->get()->mapWithKeys(fn ($v) => [$v->id => $v->label()]),
            'bills' => $this->vendor_id ? VendorBill::query()->where('vendor_id', $this->vendor_id)->whereNotNull('posted_at')->latest('bill_date')->limit(100)->get()
                ->mapWithKeys(fn ($b) => [$b->id => $b->number.' · '.$b->vendor_invoice_number.' · '.__('balance').' '.$b->balance()]) : collect(),
            'returns' => $this->vendor_id ? PurchaseReturn::query()->where('vendor_id', $this->vendor_id)->whereNotNull('posted_at')->latest('return_date')->limit(100)->pluck('number', 'id') : collect(),
            'taxGroups' => TaxGroup::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
        ])->title($this->note ? __('Edit :number', ['number' => $this->note->number]) : __('New debit note'));
    }
}
