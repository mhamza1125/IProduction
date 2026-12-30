<div>
    <x-page-header :title="$invoice ? 'Edit '.$invoice->number : 'New invoice'" :description="__('Invoice dispatched delivery lines of one customer and currency. Tax is optional per line (leave it empty for exports).')" />
    <form wire:submit="save" data-save-shortcut class="space-y-6">
<x-form-errors />
        <x-card>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <x-select :label="__('Customer')" wire:model.live="customer_id" :options="$customers" :placeholder="__('Choose…')" required class="lg:col-span-2" />
                <x-date-input :label="__('Invoice date')" wire:model="invoice_date" required />
                <x-date-input :label="__('Due date')" wire:model="due_date" />
                @php($fxCurrency = $customer_id ? \App\Modules\People\Models\Customer::query()->whereKey($customer_id)->value('currency_code') : null)
                @if ($fxCurrency && $fxCurrency !== base_currency() && app(\App\Modules\Finance\Services\ExchangeRates::class)->enabled())
                    @php($tableRate = app(\App\Modules\Finance\Services\ExchangeRates::class)->rateOn($fxCurrency, \Illuminate\Support\Carbon::parse(\App\Support\Dates::isYmd($invoice_date) ? $invoice_date : now())))
                    <x-input type="number" step="any" min="0" :label="__('Exchange rate (:base per 1 :currency)', ['base' => base_currency(), 'currency' => $fxCurrency])" wire:model="exchange_rate"
                        :placeholder="$tableRate ?? ''" :help="$tableRate ? __('Empty: the rate on the date (:rate).', ['rate' => $tableRate]) : __('No rate on this date yet: type it here or add it in Finance Setup › Exchange rates.')" />
                @endif
                <x-input :label="__('Payment terms')" wire:model="payment_terms" />
                <x-textarea :label="__('Notes')" wire:model="notes" rows="2" class="lg:col-span-3" />
                <x-checkbox wire:model="prices_include_tax" :label="__('Prices include tax')" :help="__('The tax is worked back out of the line amounts.')" />
            </div>
                    <x-custom-fields.inputs entity="invoice" class="mt-4" />
</x-card>
        @if ($customer_id)
            <x-card :title="__('Dispatched, not yet invoiced')" :padding="false">
                <x-table :empty="__('Nothing dispatched is waiting to be invoiced.')">
                    <x-slot:head><x-table.th>{{ __('Invoice') }}</x-table.th><x-table.th>{{ __('Delivery · order') }}</x-table.th><x-table.th>{{ __('Item') }}</x-table.th><x-table.th align="right">{{ __('Qty') }}</x-table.th><x-table.th align="right">{{ __('Unit price') }}</x-table.th><x-table.th align="right">{{ __('Discount') }}</x-table.th>@if ($taxGroups->isNotEmpty())<x-table.th>{{ __('Tax group') }}</x-table.th>@endif<x-table.th align="right">{{ __('Tax') }} %</x-table.th></x-slot:head>
                    @foreach ($available as $dl)
                        <tr wire:key="il-{{ $dl->id }}">
                            <x-table.td><input type="checkbox" wire:model="lines.{{ $dl->id }}.selected" aria-label="{{ __('Invoice this line') }}" class="size-4 rounded border-line-strong text-link"></x-table.td>
                            <x-table.td class="font-mono text-xs">{{ $dl->delivery->number }} · {{ $dl->orderLine->order->number }}</x-table.td>
                            <x-table.td wide>{{ $dl->variant->fullLabel() }}</x-table.td>
                            <x-table.td align="right">@qty(\App\Support\Decimal::sub($dl->quantity, $dl->returned_qty, 4))</x-table.td>
                            <x-table.td align="right"><input type="number" step="any" min="0" wire:model="lines.{{ $dl->id }}.unit_price" @disabled(! $canChangePrice) aria-label="{{ __('Unit price') }}" class="w-28 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong disabled:bg-hover bg-surface"></x-table.td>
                            <x-table.td align="right"><input type="number" step="any" min="0" wire:model="lines.{{ $dl->id }}.discount" aria-label="{{ __('Discount') }}" class="w-24 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface"></x-table.td>
                            @if ($taxGroups->isNotEmpty())
                                <x-table.td><select wire:model.live="lines.{{ $dl->id }}.tax_group_id" @disabled(! $canChangeTax) aria-label="{{ __('Tax group') }}" class="rounded-md border-0 bg-surface py-1.5 text-sm ring-1 ring-line-strong disabled:bg-hover"><option value="">{{ __('No tax / flat rate') }}</option>@foreach ($taxGroups as $gid => $gname)<option value="{{ $gid }}">{{ $gname }}</option>@endforeach</select></x-table.td>
                            @endif
                            @php($hasGroup = ($lines[$dl->id]['tax_group_id'] ?? '') !== '')
                            <x-table.td align="right"><input type="number" step="any" min="0" max="100" wire:model="lines.{{ $dl->id }}.tax_rate" @disabled($hasGroup) placeholder="{{ __('none') }}" aria-label="{{ __('Tax rate') }}" class="w-20 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface"></x-table.td>
                        </tr>
                    @endforeach
                </x-table>
                @error('lines') <p class="border-t border-line px-4 py-3 text-sm text-danger">{{ $message }}</p> @enderror
            </x-card>
        @endif
        <div class="flex justify-end gap-2">
            <x-button variant="ghost" :href="$invoice ? route('delivery.invoices.show', $invoice) : route('delivery.invoices.index')">{{ __('Cancel') }}</x-button>
            <x-button type="submit">{{ __('Save draft') }}</x-button>
        </div>
    </form>
</div>
