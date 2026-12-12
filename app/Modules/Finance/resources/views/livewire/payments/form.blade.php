<div>
    <x-page-header :title="$payment ? 'Edit '.$payment->number : 'New payment'" :description="__('Allocated amounts settle bills; anything left over stays as an advance.')" />
    <form wire:submit="save" data-save-shortcut class="space-y-6">
<x-form-errors />
        <x-card class="max-w-4xl">
            <div class="grid gap-4 sm:grid-cols-3">
                <x-select :label="__('Paid to')" wire:model.live="payee_kind" :options="$kinds" required />
                @if ($payee_kind === 'expense')
                    <x-select :label="__('Expense head')" wire:model="expense_account_id" :options="$expenseAccounts" :placeholder="__('Choose…')" required class="sm:col-span-2" />
                @else
                    <x-select :label="$kinds[$payee_kind] ?? 'Payee'" wire:model.live="payee_id" :options="$payees" :placeholder="__('Choose…')" required class="sm:col-span-2" />
                @endif
                <x-select :label="__('From account')" wire:model="money_account_id" :options="$accounts" required />
                <x-select :label="__('Method')" wire:model="payment_method_id" :options="$methods" placeholder="—" />
                <x-date-input :label="__('Date')" wire:model="payment_date" required />
                <x-input :label="'Amount ('.base_currency().')'" type="number" step="0.01" min="0" wire:model="amount" required />
                @if (in_array($payee_kind, ['vendor', 'contractor'], true) && $withholdingCodes->isNotEmpty())
                    <x-select :label="__('Withholding tax')" wire:model="withholding_tax_code_id" :options="$withholdingCodes" :placeholder="__('None')" :help="__('Deducted from the amount: the bill is settled in full, the account pays the rest.')" />
                @endif
                <x-input :label="__('Reference')" wire:model="reference" />
                <x-input :label="__('Cheque no.')" wire:model="cheque_no" :help="__('Optional. Tracked in Finance › Cheques until it clears.')" />
                <x-date-input :label="__('Cheque date')" wire:model="cheque_date" :help="__('A later date makes it a post-dated cheque.')" />
                <x-input :label="__('Notes')" wire:model="notes" />
            </div>
        </x-card>

        @if ($payee_kind !== 'expense' && $payee_id)
            <x-card :title="__('Allocate to open items')" :padding="false">
                <x-slot:actions><x-button size="sm" variant="secondary" wire:click="payAllOpen">{{ __('Pay all open') }}</x-button></x-slot:actions>
                <x-table :empty="__('Nothing open for this payee. The whole amount will be an advance.')">
                    <x-slot:head><x-table.th>{{ __('Document') }}</x-table.th><x-table.th align="right">{{ __('Open balance') }}</x-table.th><x-table.th align="right">{{ __('Pay now') }}</x-table.th></x-slot:head>
                    @foreach ($open as $item)
                        @php($key = $item->getMorphClass().':'.$item->getKey())
                        <tr wire:key="o-{{ $key }}">
                            <x-table.td>{{ $item->payableLabel() }}</x-table.td>
                            <x-table.td align="right">@money($item->payableBalance())</x-table.td>
                            <x-table.td align="right"><input type="number" step="0.01" min="0" wire:model="allocations.{{ $key }}" aria-label="{{ __('Amount') }}" class="w-32 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface"></x-table.td>
                        </tr>
                    @endforeach
                </x-table>
            </x-card>
        @endif

        <div class="flex justify-end gap-2">
            <x-button variant="secondary" :href="$payment ? route('finance.payments.show', $payment) : route('finance.payments.index')">{{ __('Cancel') }}</x-button>
            <x-button type="submit">{{ __('Save draft') }}</x-button>
        </div>
    </form>
</div>
