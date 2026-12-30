<?php

namespace App\Modules\Finance\Livewire\Receipts;

use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Models\Receipt;
use App\Modules\Finance\Models\TaxCode;
use App\Modules\Finance\Services\Receipts;
use App\Modules\People\Models\Customer;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

class Form extends Component
{
    #[Locked]
    public ?Receipt $receipt = null;

    #[Url(as: 'customer', except: null)]
    public ?int $customer_id = null;

    public string $receipt_date = '';

    public string $amount = '';

    public ?int $money_account_id = null;

    public string $reference = '';

    /** Cheque details (P25); keeping it in hand posts to Cheques in Hand until it clears. */
    public string $cheque_no = '';

    public string $cheque_bank = '';

    public ?string $cheque_date = null;

    public bool $cheque_in_hand = false;

    public string $notes = '';

    /** Exchange rate for a foreign-currency receipt (FX accounting); empty = the rate table's rate on the date. */
    public string $exchange_rate = '';

    /** @var list<array{gl_account_id: int|string|null, amount: string, memo: string}> */
    public array $deductions = [];

    /** @var array<string, string> "type:id" => amount */
    public array $allocations = [];

    public function mount(?Receipt $receipt = null): void
    {
        if ($receipt?->exists) {
            abort_unless($receipt->isDraft(), 403, 'Only drafts can be edited.');
            $this->receipt = $receipt;
            $this->fill($receipt->only(['customer_id', 'money_account_id']));
            $this->receipt_date = $receipt->receipt_date->format('Y-m-d');
            $this->exchange_rate = (string) ($receipt->exchange_rate ?? '');
            $this->amount = (string) $receipt->amount;
            $this->reference = (string) $receipt->reference;
            $this->cheque_no = (string) $receipt->cheque_no;
            $this->cheque_bank = (string) $receipt->cheque_bank;
            $this->cheque_date = $receipt->cheque_date?->format('Y-m-d');
            $this->cheque_in_hand = $receipt->cheque_no !== null && str_starts_with((string) $receipt->moneyAccount->system_key, 'cheques_in_hand:');
            $this->notes = (string) $receipt->notes;
            $this->deductions = $receipt->deductions->map(fn ($d) => ['gl_account_id' => $d->gl_account_id, 'tax_code_id' => $d->tax_code_id, 'amount' => (string) $d->amount, 'memo' => (string) $d->memo])->all();
            foreach ($receipt->planned_allocations ?? [] as $a) {
                $this->allocations[$a['type'].':'.$a['id']] = (string) $a['amount'];
            }

            return;
        }
        $this->receipt_date = now()->format('Y-m-d');
    }

    public function addDeduction(): void
    {
        $this->deductions[] = ['gl_account_id' => null, 'tax_code_id' => null, 'amount' => '', 'memo' => ''];
    }

    public function removeDeduction(int $i): void
    {
        unset($this->deductions[$i]);
        $this->deductions = array_values($this->deductions);
    }

    public function updatedCustomerId(): void
    {
        $this->allocations = [];
        $this->money_account_id = null;
    }

    public function save(Receipts $receipts): void
    {
        $this->authorize($this->receipt ? 'receipts.edit' : 'receipts.create');
        $this->validate([
            // Only active customers in new receipts; a draft keeps the customer it already has.
            'customer_id' => ['required', Rule::exists('customers', 'id')->whereNull('deleted_at')
                ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $this->receipt?->customer_id))],
            'receipt_date' => ['required', 'date'],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'money_account_id' => [Rule::requiredIf(! $this->cheque_in_hand), 'nullable', 'exists:money_accounts,id'],
            'cheque_no' => [Rule::requiredIf($this->cheque_in_hand), 'nullable', 'string', 'max:30'],
            'cheque_bank' => ['nullable', 'string', 'max:100'],
            'cheque_date' => ['nullable', 'date_format:Y-m-d'],
            'cheque_in_hand' => ['boolean'],
            'deductions.*.gl_account_id' => ['required_without:deductions.*.tax_code_id', 'nullable', 'exists:gl_accounts,id'],
            'deductions.*.tax_code_id' => ['nullable', Rule::exists('tax_codes', 'id')->where('type', 'wht_sales')],
            'deductions.*.amount' => ['required', 'numeric', 'gt:0'],
            'allocations.*' => ['nullable', 'numeric', 'min:0'],
        ]);
        $alloc = [];
        foreach ($this->allocations as $key => $amount) {
            // Keys are "type:id"; anything else did not come from this screen.
            if (is_numeric($amount) && Decimal::compare((string) $amount, '0') > 0 && preg_match('/^[^:]+:\d+$/', (string) $key) === 1) {
                [$type, $id] = explode(':', (string) $key);
                $alloc[] = ['type' => $type, 'id' => (int) $id, 'amount' => (string) $amount];
            }
        }
        try {
            $receipt = $receipts->save($this->receipt, ['receipt_date' => $this->receipt_date, 'customer_id' => $this->customer_id, 'amount' => $this->amount, 'exchange_rate' => $this->exchange_rate,
                'money_account_id' => $this->money_account_id, 'reference' => $this->reference, 'notes' => $this->notes,
                'cheque_no' => $this->cheque_no, 'cheque_bank' => $this->cheque_bank, 'cheque_date' => $this->cheque_date, 'cheque_in_hand' => $this->cheque_in_hand], $this->deductions, $alloc);
        } catch (DocumentException $e) {
            $this->addError('amount', $e->getMessage());

            return;
        }
        session()->flash('toast', "{$receipt->number} saved.");
        $this->redirectRoute('finance.receipts.show', $receipt, navigate: true);
    }

    public function render(Receipts $receipts): View
    {
        $customer = $this->customer_id ? Customer::query()->find($this->customer_id) : null;
        $deducted = Decimal::sum(array_map(fn ($d) => is_numeric($d['amount']) ? (string) $d['amount'] : '0', $this->deductions));

        return view('finance::livewire.receipts.form', [
            'customers' => Customer::query()->active()->orderBy('name')->get()->mapWithKeys(fn ($c) => [$c->id => $c->label().' ('.$c->currency_code.')']),
            'customer' => $customer,
            'accounts' => MoneyAccount::query()->selectable()->where('currency_code', $customer->currency_code ?? 'none')->pluck('name', 'id'),
            'withholdingCodes' => TaxCode::query()->where('type', 'wht_sales')->where('is_active', true)->orderBy('code')->pluck('name', 'id'),
            'heads' => GlAccount::query()->postable()->whereIn('type', ['expense', 'cost'])->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => $a->code.' '.$a->name]),
            'invoices' => $customer ? $receipts->openFor($customer)->filter(fn ($i) => $i->receivableCurrency() === $customer->currency_code) : collect(),
            'net' => is_numeric($this->amount) ? Decimal::sub((string) $this->amount, $deducted) : null,
        ])->title($this->receipt ? 'Edit '.$this->receipt->number : 'New customer receipt');
    }
}
