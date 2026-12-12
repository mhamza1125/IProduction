<?php

namespace App\Modules\Purchasing\Livewire\DebitNotes;

use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Purchasing\Models\DebitNote;
use App\Modules\Purchasing\Models\VendorBill;
use App\Modules\Purchasing\Services\DebitNotes;
use App\Support\Documents\Document;
use App\Support\Documents\DocumentException;
use App\Support\Livewire\HandlesDocumentActions;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class Show extends Component
{
    use HandlesDocumentActions;

    #[Locked]
    public DebitNote $note;

    public ?int $apply_bill_id = null;

    public string $apply_amount = '';

    public ?int $refund_account_id = null;

    public string $refund_amount = '';

    public string $refund_date = '';

    public function mount(DebitNote $note): void
    {
        $this->note = $note;
        $this->refund_date = now()->format('Y-m-d');
    }

    protected function document(): Model&Document
    {
        return $this->note;
    }

    protected function postDocument(?string $overrideReason): void
    {
        app(DebitNotes::class)->post($this->note, $overrideReason);
    }

    #[On('document-updated')]
    public function refreshDocument(): void
    {
        $this->note->refresh();
    }

    public function applyToBill(DebitNotes $notes): void
    {
        $this->authorize('debit_notes.post');
        $this->validate(['apply_bill_id' => ['required', Rule::exists('vendor_bills', 'id')], 'apply_amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2']]);
        $this->attempt(fn () => $notes->apply($this->note, VendorBill::query()->findOrFail($this->apply_bill_id), (string) $this->apply_amount), __('Set against the bill.'), 'apply_amount');
    }

    public function refund(DebitNotes $notes): void
    {
        $this->authorize('debit_notes.post');
        $this->validate(['refund_account_id' => ['required', Rule::exists('money_accounts', 'id')->where('is_active', true)], 'refund_amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'], 'refund_date' => ['required', 'date_format:Y-m-d']]);
        $this->attempt(fn () => $notes->refund($this->note, MoneyAccount::query()->findOrFail($this->refund_account_id), (string) $this->refund_amount, Carbon::parse($this->refund_date)), __('Refund recorded.'), 'refund_amount');
    }

    public function delete(): void
    {
        $this->authorize('debit_notes.delete');
        abort_unless($this->note->isDraft(), 403);
        $this->note->lines()->delete();
        $this->note->delete();
        session()->flash('toast', __('Draft deleted.'));
        $this->redirectRoute('purchasing.debit-notes.index', navigate: true);
    }

    private function attempt(callable $action, string $message, string $field): void
    {
        try {
            $action();
        } catch (DocumentException $e) {
            $this->addError($field, $e->getMessage());

            return;
        }
        $this->reset('apply_amount', 'refund_amount');
        $this->note->refresh();
        $this->dispatch('toast', message: $message);
    }

    public function render(): View
    {
        return view('purchasing::livewire.debit-notes.show', [
            'lines' => $this->note->lines()->get(),
            'openBills' => VendorBill::query()->where('vendor_id', $this->note->vendor_id)->whereNotNull('posted_at')->whereColumn('paid_amount', '<', 'total')->orderBy('bill_date')->get()
                ->mapWithKeys(fn ($b) => [$b->id => $b->number.' · '.__('balance').' '.$b->balance()]),
            'accounts' => MoneyAccount::query()->active()->where('currency_code', base_currency())->orderBy('name')->pluck('name', 'id'),
        ])->title($this->note->number);
    }
}
