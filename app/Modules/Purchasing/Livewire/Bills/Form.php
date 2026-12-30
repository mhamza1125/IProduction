<?php

namespace App\Modules\Purchasing\Livewire\Bills;

use App\Modules\Core\Services\DocumentNumber;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\TaxGroup;
use App\Modules\Finance\Services\TaxEngine;
use App\Modules\People\Models\Vendor;
use App\Modules\Purchasing\Models\GoodsReceipt;
use App\Modules\Purchasing\Models\GoodsReceiptLine;
use App\Modules\Purchasing\Models\VendorBill;
use App\Support\Database\Atomic;
use App\Support\Decimal;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Draft vendor bill: a vendor's posted, not yet billed receipt lines, and expense or service
 * lines charged to an account (rent, repairs, freight) with no goods receipt.
 */
class Form extends Component
{
    #[Locked]
    public ?VendorBill $bill = null;

    #[Url(as: 'receipt')]
    public ?int $receiptId = null;

    public ?int $vendor_id = null;

    public string $vendor_invoice_number = '';

    public ?string $bill_date = null;

    public ?string $due_date = null;

    public string $tax_amount = '0';

    /** Input tax group (P7): when chosen, the tax is calculated from the goods amount. */
    public int|string|null $tax_group_id = null;

    public string $charges_amount = '0';

    public string $deductions_amount = '0';

    public string $notes = '';

    /** @var array<int, string> goods receipt line id => quantity to bill */
    public array $quantities = [];

    /** @var list<array{gl_account_id: string, description: string, amount: string}> services and expenses with no goods receipt */
    public array $expenseLines = [];

    public function mount(?VendorBill $bill = null): void
    {
        if ($bill?->exists) {
            abort_unless($bill->isDraft(), 403, 'Only drafts can be edited.');
            $this->bill = $bill;
            $this->fill(array_map(fn ($v) => $v ?? '', $bill->only(['vendor_invoice_number', 'tax_amount', 'charges_amount', 'deductions_amount', 'notes'])));
            $this->vendor_id = $bill->vendor_id;
            $this->tax_group_id = $bill->tax_group_id;
            $this->bill_date = $bill->bill_date->format('Y-m-d');
            $this->due_date = $bill->due_date?->format('Y-m-d');
            $this->quantities = $bill->lines->whereNotNull('goods_receipt_line_id')->mapWithKeys(fn ($l) => [$l->goods_receipt_line_id => Decimal::round($l->quantity, 4)])->all();
            $this->expenseLines = $bill->lines->whereNull('goods_receipt_line_id')->map(fn ($l) => ['gl_account_id' => (string) $l->gl_account_id, 'description' => (string) $l->description, 'amount' => (string) $l->amount])->values()->all();

            return;
        }

        $this->bill_date = now()->format('Y-m-d');

        if ($this->receiptId) {
            $receipt = GoodsReceipt::query()->findOrFail($this->receiptId);
            $this->vendor_id = $receipt->vendor_id;
            foreach ($receipt->lines as $line) {
                $left = Decimal::sub($line->payable_qty, $line->billed_qty, 4);
                if (Decimal::compare($left, '0') > 0) {
                    $this->quantities[$line->id] = $left;
                }
            }
        }
    }

    public function addExpenseLine(): void
    {
        $this->expenseLines[] = ['gl_account_id' => '', 'description' => '', 'amount' => ''];
    }

    public function removeExpenseLine(int $i): void
    {
        unset($this->expenseLines[$i]);
        $this->expenseLines = array_values($this->expenseLines);
    }

    public function updatedVendorId(): void
    {
        $this->quantities = [];
        $vendor = Vendor::query()->find($this->vendor_id);
        $this->tax_group_id = $vendor ? app(TaxEngine::class)->defaultGroup('purchases', $vendor->tax_status, null) : null;
    }

    public function save(): void
    {
        $this->authorize($this->bill ? 'vendor_bills.edit' : 'vendor_bills.create');

        $data = $this->validate([
            'vendor_id' => ['required', Rule::exists('vendors', 'id')],
            'vendor_invoice_number' => ['required', 'string', 'max:60', Rule::unique('vendor_bills')->where('vendor_id', $this->vendor_id)->ignore($this->bill?->id)],
            'bill_date' => ['required', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:bill_date'],
            'tax_amount' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'charges_amount' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'deductions_amount' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'tax_group_id' => ['nullable', Rule::exists('tax_groups', 'id')->where('is_active', true)],
            'quantities.*' => ['nullable', 'numeric', 'min:0', 'decimal:0,4'],
            'expenseLines.*.gl_account_id' => ['nullable', 'integer', Rule::exists('gl_accounts', 'id')->where('is_active', true)->where('is_group', false)->whereIn('type', ['expense', 'cost', 'asset'])],
            'expenseLines.*.description' => ['nullable', 'string', 'max:255'],
            'expenseLines.*.amount' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999999999'],
        ], [], ['vendor_invoice_number' => 'vendor invoice number']);

        $lines = [];
        $goods = '0';
        foreach ($this->quantities as $lineId => $qty) {
            if (! is_numeric($qty) || Decimal::compare($qty, '0') <= 0) {
                continue;
            }
            $grnLine = GoodsReceiptLine::query()->with('receipt')->findOrFail($lineId);
            abort_unless($grnLine->receipt->vendor_id === (int) $data['vendor_id'] && $grnLine->receipt->posted_at !== null, 403);

            $left = Decimal::sub($grnLine->payable_qty, $grnLine->billed_qty, 4);
            if (Decimal::compare($qty, $left) > 0 && ! auth()->user()?->can('vendor_bills.override')) {
                $this->addError("quantities.$lineId", "Only {$left} left to bill.");

                return;
            }
            $amount = Decimal::mul($qty, $grnLine->rate);
            $goods = Decimal::add($goods, $amount);
            $lines[] = ['goods_receipt_line_id' => $grnLine->id, 'item_variant_id' => $grnLine->item_variant_id, 'quantity' => $qty, 'rate' => $grnLine->rate, 'amount' => $amount];
        }

        // Services and expenses: an account and an amount, no goods receipt.
        foreach ($this->expenseLines as $i => $e) {
            if ($e['gl_account_id'] === '' && $e['amount'] === '') {
                continue;
            }
            if ($e['gl_account_id'] === '' || ! is_numeric($e['amount'])) {
                $this->addError("expenseLines.$i.amount", __('Choose the account and enter the amount.'));

                return;
            }
            $amount = Decimal::round((string) $e['amount']);
            $goods = Decimal::add($goods, $amount);
            $lines[] = ['goods_receipt_line_id' => null, 'item_variant_id' => null, 'gl_account_id' => (int) $e['gl_account_id'],
                'description' => trim($e['description']) ?: null, 'quantity' => '1', 'rate' => $amount, 'amount' => $amount];
        }

        if ($lines === []) {
            $this->addError('quantities', __('Bill at least one received line or one expense line.'));

            return;
        }

        // Tax engine: the input tax group calculates the tax from the goods amount.
        $taxes = app(TaxEngine::class);
        $groupId = $data['tax_group_id'] ? (int) $data['tax_group_id'] : null;
        $vendor = Vendor::query()->findOrFail($data['vendor_id']);
        $default = $taxes->defaultGroup('purchases', $vendor->tax_status, null);
        if ($groupId !== $default && $groupId !== $this->bill?->tax_group_id && ! auth()->user()?->can('tax_codes.override')) {
            $this->addError('tax_group_id', __('Changing the default tax needs permission.'));

            return;
        }
        $taxDetail = [];
        if ($groupId !== null) {
            $result = $taxes->calculate([['amount' => $goods, 'codes' => $taxes->codes($groupId, Carbon::parse($data['bill_date']))]], false)[0];
            $data['tax_amount'] = $result['tax'];
            $taxDetail = $result['taxes'];
        }

        $total = Decimal::sub(Decimal::add(Decimal::add($goods, $data['tax_amount']), $data['charges_amount']), $data['deductions_amount']);

        $bill = Atomic::save(function () use ($data, $lines, $goods, $total, $groupId, $taxDetail, $taxes) {
            $bill = $this->bill ?? new VendorBill(['number' => app(DocumentNumber::class)->next('vendor_bill', Carbon::parse($data['bill_date'])), 'created_by' => auth()->id()]);
            $bill->fill([
                'vendor_id' => $data['vendor_id'], 'vendor_invoice_number' => $data['vendor_invoice_number'],
                'bill_date' => $data['bill_date'], 'due_date' => $data['due_date'] ?: null,
                'goods_amount' => $goods, 'tax_group_id' => $groupId, 'tax_amount' => $data['tax_amount'], 'charges_amount' => $data['charges_amount'],
                'deductions_amount' => $data['deductions_amount'], 'total' => $total, 'notes' => $data['notes'] ?: null,
            ])->save();
            $bill->lines()->delete();
            $bill->lines()->createMany($lines);
            $taxes->record($bill, $taxDetail);

            return $bill;
        }, retry: $this->bill === null);

        session()->flash('toast', "{$bill->number} saved as draft.");
        $this->redirectRoute('purchasing.bills.show', $bill, navigate: true);
    }

    public function render(): View
    {
        $open = $this->vendor_id ? GoodsReceiptLine::query()->with(['receipt', 'variant.item', 'orderLine.unit'])
            ->whereHas('receipt', fn ($q) => $q->where('vendor_id', $this->vendor_id)->whereNotNull('posted_at'))
            ->get()->filter(fn ($l) => Decimal::compare($l->payable_qty, $l->billed_qty) > 0 || isset($this->quantities[$l->id])) : collect();

        return view('purchasing::livewire.bills.form', [
            'vendors' => Vendor::query()->orderBy('name')->get()->mapWithKeys(fn ($v) => [$v->id => $v->label()]),
            'openLines' => $open,
            'taxGroups' => TaxGroup::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'expenseAccounts' => GlAccount::query()->postable()->whereIn('type', ['expense', 'cost', 'asset'])->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => "{$a->code} {$a->name}"]),
        ])->title($this->bill ? 'Edit '.$this->bill->number : 'New vendor bill');
    }
}
