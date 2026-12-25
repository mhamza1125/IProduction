<div>
    <x-page-header :title="$receipt ? 'Edit '.$receipt->number : 'New customer receipt'" :description="__('Everything stays in the customer\'s currency. Amount cleared from the customer = deductions + net received. Anything not set against an invoice stays as an advance.')" />
    <form wire:submit="save" data-save-shortcut class="space-y-6">
<x-form-errors />
        <x-card>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <x-select :label="__('Customer')" wire:model.live="customer_id" :options="$customers" :placeholder="__('Choose…')" required class="lg:col-span-2" />
                <x-date-input :label="__('Date')" wire:model="receipt_date" required />
                @php($fxCurrency = $customer_id ? \App\Modules\People\Models\Customer::query()->whereKey($customer_id)->value('currency_code') : null)
                @if ($fxCurrency && $fxCurrency !== base_currency() && app(\App\Modules\Finance\Services\ExchangeRates::class)->enabled())
                    @php($tableRate = app(\App\Modules\Finance\Services\ExchangeRates::class)->rateOn($fxCurrency, \Illuminate\Support\Carbon::parse(\App\Support\Dates::isYmd($receipt_date) ? $receipt_date : now())))
                    <x-input type="number" step="any" min="0" :label="__('Exchange rate (:base per 1 :currency)', ['base' => base_currency(), 'currency' => $fxCurrency])" wire:model="exchange_rate"
                        :placeholder="$tableRate ?? ''" :help="$tableRate ? __('Empty: the rate on the date (:rate).', ['rate' => $tableRate]) : __('No rate on this date yet: type it here or add it in Finance Setup › Exchange rates.')" />
                @endif
                <x-input :label="'Amount cleared'.($customer ? ' ('.$customer->currency_code.')' : '')" type="number" step="any" min="0" wire:model.blur="amount" required />
                <x-select :label="__('Deposit account')" wire:model="money_account_id" :options="$accounts" :placeholder="$customer ? 'Choose a '.$customer->currency_code.' account…' : 'Choose a customer first'" required class="lg:col-span-2" />
                <x-input :label="__('Reference')" wire:model="reference" />
                <x-input :label="__('Cheque no.')" wire:model="cheque_no" :help="__('Optional. A cheque is tracked in Finance › Cheques.')" />
                <x-input :label="__('Cheque bank')" wire:model="cheque_bank" />
                <x-date-input :label="__('Cheque date')" wire:model="cheque_date" :help="__('A later date makes it a post-dated cheque.')" />
                <x-checkbox wire:model="cheque_in_hand" :label="__('Keep as cheque in hand')" :help="__('Posts to Cheques in Hand; the bank is debited when the cheque clears. Leave off for a cheque already deposited.')" />
                <div class="text-sm"><span class="block font-medium text-muted">{{ __('Net received') }}</span><span class="mt-2 block text-lg font-semibold tabular">{{ $net !== null ? \App\Support\Format::money($net, $customer?->currency_code) : '—' }}</span></div>
                <x-textarea :label="__('Notes')" wire:model="notes" rows="2" class="lg:col-span-4" />
            </div>
        </x-card>
        <x-card :title="__('Deductions (tax, bank charges, commission…)')" :padding="false">
            <x-table :empty="__('No deductions.')">
                <x-slot:head><x-table.th>{{ __('Head') }}</x-table.th>@if ($withholdingCodes->isNotEmpty())<x-table.th>{{ __('Withholding tax') }}</x-table.th>@endif<x-table.th align="right">{{ __('Amount') }}</x-table.th><x-table.th>{{ __('Memo') }}</x-table.th><x-table.th></x-table.th></x-slot:head>
                @foreach ($deductions as $i => $d)
                    <tr wire:key="dd-{{ $i }}">
                        <x-table.td><x-select wire:model="deductions.{{ $i }}.gl_account_id" :options="$heads" :placeholder="__('Choose…')" aria-label="{{ __('Head') }}" /></x-table.td>
                        @if ($withholdingCodes->isNotEmpty())<x-table.td><x-select wire:model="deductions.{{ $i }}.tax_code_id" :options="$withholdingCodes" :placeholder="__('Not a tax')" aria-label="{{ __('Withholding tax') }}" /></x-table.td>@endif
                        <x-table.td><x-input type="number" step="any" min="0" wire:model.blur="deductions.{{ $i }}.amount" aria-label="{{ __('Amount') }}" /></x-table.td>
                        <x-table.td><x-input wire:model="deductions.{{ $i }}.memo" aria-label="{{ __('Memo') }}" /></x-table.td>
                        <x-table.td><x-button size="sm" variant="ghost" icon="trash" wire:click="removeDeduction({{ $i }})" aria-label="{{ __('Remove') }}" /></x-table.td>
                    </tr>
                @endforeach
            </x-table>
            <div class="border-t border-line p-3"><x-button size="sm" variant="secondary" icon="plus" wire:click="addDeduction">{{ __('Add deduction') }}</x-button></div>
        </x-card>
        @if ($customer)
            <x-card :title="__('Pay invoices')" :padding="false">
                <x-table :empty="__('No open invoices in this currency.')">
                    <x-slot:head><x-table.th>{{ __('Invoice') }}</x-table.th><x-table.th align="right">{{ __('Balance') }}</x-table.th><x-table.th align="right">{{ __('Pay now') }}</x-table.th></x-slot:head>
                    @foreach ($invoices as $inv)
                        @php($key = $inv->getMorphClass().':'.$inv->getKey())
                        <tr wire:key="inv-{{ $key }}">
                            <x-table.td>{{ $inv->receivableLabel() }}</x-table.td>
                            <x-table.td align="right">@money($inv->receivableBalance(), $customer->currency_code)</x-table.td>
                            <x-table.td align="right"><input type="number" step="any" min="0" wire:model="allocations.{{ $key }}" aria-label="{{ __('Amount') }}" class="w-32 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface"></x-table.td>
                        </tr>
                    @endforeach
                </x-table>
            </x-card>
        @endif
        <div class="flex justify-end gap-2">
            <x-button variant="ghost" :href="$receipt ? route('finance.receipts.show', $receipt) : route('finance.receipts.index')">{{ __('Cancel') }}</x-button>
            <x-button type="submit">{{ __('Save draft') }}</x-button>
        </div>
    </form>
</div>
