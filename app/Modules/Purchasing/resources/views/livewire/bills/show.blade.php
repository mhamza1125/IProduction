<div>
    <x-page-header :title="'Vendor bill '.$bill->number" :description="$bill->vendor->name.' · invoice '.$bill->vendor_invoice_number.' · '.\App\Support\Format::date($bill->bill_date)">
        @if ($bill->isDraft())
            @can('vendor_bills.delete') <x-button variant="ghost" icon="trash" wire:click="delete" wire:confirm="{{ __('Delete draft?') }}">{{ __('Delete') }}</x-button> @endcan
        @endif
        @if ($bill->isPosted() && (float) $bill->balance() > 0)
            @can('payments.create') <x-button :href="route('finance.payments.create', ['kind' => 'vendor', 'payee' => $bill->vendor_id])" icon="banknotes">{{ __('Pay') }}</x-button> @endcan
        @endif
    </x-page-header>
    <div class="mb-6"><x-document-actions :document="$bill" :edit-route="route('purchasing.bills.edit', $bill)" :print-route="$bill->isDraft() ? null : route('purchasing.bills.print', $bill)" /></div>
    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-card :padding="false" :title="__('Lines')">
                <x-table>
                    <x-slot:head><x-table.th>{{ __('Receipt') }}</x-table.th><x-table.th>{{ __('Item') }}</x-table.th><x-table.th align="right">{{ __('Qty') }}</x-table.th><x-table.th align="right">{{ __('Rate') }}</x-table.th><x-table.th align="right">{{ __('Amount') }}</x-table.th></x-slot:head>
                    @foreach ($lines as $l)
                        <tr><x-table.td class="font-mono text-xs">{{ $l->receiptLine?->receipt->number ?? __('Expense') }}</x-table.td><x-table.td wide>{{ $l->isExpense() ? trim(($l->account?->code.' '.$l->account?->name).($l->description ? ' · '.$l->description : '')) : $l->variant?->fullLabel() }}</x-table.td><x-table.td align="right">@qty($l->quantity)</x-table.td><x-table.td align="right">@money($l->rate, null, 4)</x-table.td><x-table.td align="right">@money($l->amount)</x-table.td></tr>
                    @endforeach
                    <tr><x-table.td colspan="4">{{ __('Goods and services') }}</x-table.td><x-table.td align="right">@money($bill->goods_amount)</x-table.td></tr>
                    <tr><x-table.td colspan="4">{{ __('Tax') }}</x-table.td><x-table.td align="right">@money($bill->tax_amount)</x-table.td></tr>
                    <tr><x-table.td colspan="4">{{ __('Charges') }}</x-table.td><x-table.td align="right">@money($bill->charges_amount)</x-table.td></tr>
                    <tr><x-table.td colspan="4">{{ __('Deductions') }}</x-table.td><x-table.td align="right">−@money($bill->deductions_amount)</x-table.td></tr>
                    <tr class="font-semibold"><x-table.td colspan="4">{{ __('Total') }} {{ base_currency() }}</x-table.td><x-table.td align="right">@money($bill->total)</x-table.td></tr>
                    <tr><x-table.td colspan="4">{{ __('Paid') }}</x-table.td><x-table.td align="right">@money($bill->paid_amount)</x-table.td></tr>
                    <tr class="font-semibold"><x-table.td colspan="4">{{ __('Balance') }}</x-table.td><x-table.td align="right">@money($bill->balance())</x-table.td></tr>
                </x-table>
            </x-card>
            <x-card :title="__('Attachments')"><livewire:core::shared.attachments :model="$bill" :key="'a-'.$bill->id" /></x-card>
        </div>
        <div class="space-y-6">
            <x-card :title="__('Payments')">
                <ul class="space-y-1 text-sm">
                    @forelse ($payments as $p)
                        <li class="flex justify-between"><a href="{{ route('finance.payments.show', $p->payment_id) }}" wire:navigate class="font-mono text-link hover:underline">{{ $p->payment->number }}</a><span>@money($p->amount)</span></li>
                    @empty
                        <li class="text-subtle">{{ __('No payments yet.') }}</li>
                    @endforelse
                </ul>
            </x-card>
            <x-card :title="__('Notes')"><livewire:core::shared.notes :model="$bill" :key="'n-'.$bill->id" /></x-card>
            <x-card :title="__('History')"><livewire:core::shared.activity-history :model="$bill" :key="'h-'.$bill->id" /></x-card>
        </div>
    </div>
</div>
