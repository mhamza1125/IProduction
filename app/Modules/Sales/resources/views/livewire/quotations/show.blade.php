<div>
    <x-page-header :title="__('Quotation :number', ['number' => $quotation->label()])" :description="$quotation->customer->name.' · '.\App\Support\Format::date($quotation->quote_date).' · '.__('valid until').' '.\App\Support\Format::date($quotation->valid_until)">
        <x-status :status="$quotation->status" />
    </x-page-header>

    <div class="mb-6 flex flex-wrap items-center gap-2">
        @if ($quotation->status === 'draft')
            @can('quotations.edit') <x-button variant="secondary" :href="route('sales.quotations.edit', $quotation)" icon="pencil">{{ __('Edit') }}</x-button>
                <x-button wire:click="send">{{ __('Mark as sent') }}</x-button> @endcan
            @can('quotations.delete') @if ($quotation->revision === 0) <x-button variant="ghost" icon="trash" wire:click="delete" wire:confirm="{{ __('Delete draft?') }}">{{ __('Delete') }}</x-button> @endif @endcan
        @endif
        @if (in_array($quotation->status, ['draft', 'sent'], true))
            @can('quotations.edit') <x-button variant="secondary" wire:click="accept">{{ __('Accepted by customer') }}</x-button> @endcan
        @endif
        @if (in_array($quotation->status, ['draft', 'sent', 'rejected', 'expired'], true))
            @can('quotations.create') <x-button variant="ghost" wire:click="revise">{{ __('New revision') }}</x-button> @endcan
        @endif
        @can('quotations.print') <a href="{{ route('sales.quotations.print', $quotation) }}" target="_blank" class="inline-flex items-center gap-1.5 rounded-md px-3.5 py-2 text-sm font-medium text-muted hover:bg-hover"><x-icon name="printer" class="size-4" /> {{ __('Print') }}</a> @endcan
    </div>
    @if ($quotation->status_reason)<p class="mb-4 text-sm text-muted">{{ $quotation->status_reason }}</p>@endif

    <div class="grid gap-6 lg:grid-cols-3">
        <x-card :title="__('Lines')" :padding="false" class="lg:col-span-2">
            <form wire:submit="convert">
<x-form-errors :for="['convertQty']" />
                <x-table>
                    <x-slot:head><x-table.th>{{ __('Item') }}</x-table.th><x-table.th align="right">{{ __('Qty') }}</x-table.th><x-table.th align="right">{{ __('Unit price') }}</x-table.th><x-table.th align="right">{{ __('Amount') }}</x-table.th><x-table.th align="right">{{ __('Ordered') }}</x-table.th>@if (in_array($quotation->status, \App\Modules\Sales\Models\Quotation::OPEN, true))<x-table.th align="right">{{ __('Order now') }}</x-table.th>@endif</x-slot:head>
                    @foreach ($lines as $l)
                        <tr wire:key="qsl-{{ $l->id }}">
                            <x-table.td>{{ $l->variant->fullLabel() }}@if ($l->description)<div class="text-xs text-subtle">{{ $l->description }}</div>@endif</x-table.td>
                            <x-table.td align="right">@qty($l->quantity)</x-table.td>
                            <x-table.td align="right">@money($l->unit_price, null, 4)</x-table.td>
                            <x-table.td align="right">@money($l->line_total)</x-table.td>
                            <x-table.td align="right">@qty($l->ordered_qty)</x-table.td>
                            @if (in_array($quotation->status, \App\Modules\Sales\Models\Quotation::OPEN, true))
                                <x-table.td align="right"><input type="number" step="any" min="0" wire:model="convertQty.{{ $l->id }}" aria-label="{{ __('Order now') }}" class="w-24 rounded-md border-0 bg-surface py-1 text-end text-sm ring-1 ring-line-strong"></x-table.td>
                            @endif
                        </tr>
                    @endforeach
                    <tr class="bg-sunken font-medium"><x-table.td>{{ __('Total') }}</x-table.td><x-table.td></x-table.td><x-table.td></x-table.td><x-table.td align="right">@money($quotation->total, $quotation->currency_code)</x-table.td><x-table.td></x-table.td>@if (in_array($quotation->status, \App\Modules\Sales\Models\Quotation::OPEN, true))<x-table.td></x-table.td>@endif</tr>
                </x-table>
                @if (in_array($quotation->status, \App\Modules\Sales\Models\Quotation::OPEN, true))
                    @canany(['quotations.edit'])<div class="flex justify-end border-t border-line p-3"><x-button type="submit">{{ __('Create sales order') }}</x-button></div>@endcanany
                @endif
            </form>
        </x-card>
        <div class="space-y-6">
            @if (in_array($quotation->status, ['draft', 'sent'], true))
                @can('quotations.edit')
                    <x-card :title="__('Rejected by customer')">
                        <form wire:submit="reject" class="space-y-3">
<x-form-errors :for="['reason']" />
                            <x-input :label="__('Reason')" wire:model="reason" />
                            <x-button type="submit" size="sm" variant="ghost">{{ __('Reject') }}</x-button>
                        </form>
                    </x-card>
                @endcan
            @endif
            <x-card :title="__('Revisions')">
                <ul class="space-y-1 text-sm">
                    @foreach ($revisions as $r)
                        <li><a href="{{ route('sales.quotations.show', $r) }}" wire:navigate class="font-mono text-link hover:underline">{{ $r->label() }}</a> · @date($r->quote_date) · @money($r->total) <x-status :status="$r->status" /></li>
                    @endforeach
                </ul>
            </x-card>
            @if ($orders->isNotEmpty())
                <x-card :title="__('Sales orders')">
                    <ul class="space-y-1 text-sm">@foreach ($orders as $o)<li><a href="{{ route('sales.orders.show', $o) }}" wire:navigate class="font-mono text-link hover:underline">{{ $o->number }}</a> <x-status :status="$o->status" /></li>@endforeach</ul>
                </x-card>
            @endif
        </div>
    </div>
    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <livewire:core::shared.attachments :model="$quotation" />
        <livewire:core::shared.notes :model="$quotation" />
    </div>
    <div class="mt-6"><livewire:core::shared.activity-history :model="$quotation" /></div>
</div>
