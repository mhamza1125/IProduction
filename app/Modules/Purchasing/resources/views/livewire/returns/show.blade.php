<div>
    <x-page-header :title="'Purchase return '.$return->number" :description="$return->vendor->name.' · '.\App\Support\Format::date($return->return_date).' · '.$return->reason">
        @if ($return->isDraft())
            @can('purchase_returns.delete') <x-button variant="ghost" icon="trash" wire:click="delete" wire:confirm="{{ __('Delete draft?') }}">{{ __('Delete') }}</x-button> @endcan
        @endif
    </x-page-header>
    <div class="mb-6"><x-document-actions :document="$return" :print-route="route('purchasing.returns.print', $return)" /></div>
    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-card :padding="false" :title="__('Lines')">
                <x-table>
                    <x-slot:head><x-table.th>{{ __('Item') }}</x-table.th><x-table.th>{{ __('Lot') }}</x-table.th><x-table.th>{{ __('From') }}</x-table.th><x-table.th align="right">{{ __('Qty') }}</x-table.th><x-table.th align="right">{{ __('Rate') }}</x-table.th><x-table.th align="right">{{ __('Amount') }}</x-table.th></x-slot:head>
                    @foreach ($lines as $l)
                        <tr><x-table.td wide>{{ $l->variant->fullLabel() }}</x-table.td><x-table.td class="font-mono text-xs">{{ $l->lot->lot_number }}</x-table.td><x-table.td>{{ \Illuminate\Support\Str::headline($l->status) }} · {{ $l->location->name }}</x-table.td><x-table.td align="right">@qty($l->quantity) {{ $l->variant->item->stockUnit->symbol }}</x-table.td><x-table.td align="right">@money($l->rate, null, 4)</x-table.td><x-table.td align="right">@money($l->amount)</x-table.td></tr>
                    @endforeach
                    <tr class="font-semibold"><x-table.td colspan="5">{{ __('Total') }} {{ base_currency() }}</x-table.td><x-table.td align="right">@money($return->total)</x-table.td></tr>
                </x-table>
            </x-card>
            <x-card :title="__('Attachments')"><livewire:core::shared.attachments :model="$return" :key="'a-'.$return->id" /></x-card>
        </div>
        <div class="space-y-6">
            <x-card :title="__('Details')">
                <dl class="grid gap-3">
                    <x-people::detail :label="__('Goods receipt')"><a href="{{ route('purchasing.receipts.show', $return->goods_receipt_id) }}" wire:navigate class="font-mono text-link hover:underline">{{ $return->receipt->number }}</a></x-people::detail>
                    <x-people::detail :label="__('Replacement required')" :value="$return->replacement_required ? 'Yes' : 'No'" />
                    <x-people::detail :label="__('Notes')" :value="$return->notes" />
                </dl>
            </x-card>
            <x-card :title="__('Notes')"><livewire:core::shared.notes :model="$return" :key="'n-'.$return->id" /></x-card>
            <x-card :title="__('History')"><livewire:core::shared.activity-history :model="$return" :key="'h-'.$return->id" /></x-card>
        </div>
    </div>
</div>
