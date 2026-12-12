<div x-data="{ ask: null }">
    <x-page-header :title="'Sales order '.$order->number" :description="$order->customer->name.' · '.\App\Support\Format::date($order->order_date).($order->customer_po_number ? ' · PO '.$order->customer_po_number : '')">
        <x-status :status="$order->status" />
        @if ($order->sells_rejected_stock) <x-badge color="red">{{ __('Rejected stock sale') }}</x-badge> @endif
    </x-page-header>

    @if ($credit && ($credit['hold'] || $credit['limit'] !== null))
        <div @class(['mb-4 rounded-md p-3 text-sm', 'bg-sunken' => ! $credit['hold'], 'bg-sunken text-danger' => $credit['hold']]) data-credit-status>
            <strong>{{ $credit['hold'] ? __('Credit hold') : __('Credit') }}:</strong>
            {{ __('owes :owed, open orders :open, limit :limit', ['owed' => \App\Support\Format::money($credit['owed']), 'open' => \App\Support\Format::money($credit['open_orders']), 'limit' => $credit['limit'] === null ? __('none') : \App\Support\Format::money($credit['limit'])]) }} {{ $order->currency_code }}.
            @foreach ($credit['reasons'] as $r) <div>{{ $r }}</div> @endforeach
            @if ($credit['hold'] && $order->isDraft() && $creditMode === 'override')
                @can('credit.override')
                    <div class="mt-2 flex flex-wrap items-center gap-2">
                        <input wire:model="reason" placeholder="{{ __('Reason for overriding the credit hold') }}" aria-label="{{ __('Reason') }}" class="w-80 rounded-md border-0 bg-surface py-1.5 text-sm text-fg ring-1 ring-line-strong">
                        <x-button size="sm" variant="secondary" wire:click="approveWithCreditOverride">{{ __('Approve with override') }}</x-button>
                    </div>
                    @error('reason')<p class="text-danger">{{ $message }}</p>@enderror
                @endcan
            @endif
        </div>
    @endif

    <div class="mb-6 flex flex-wrap items-center gap-2">
        @if ($order->isDraft())
            @can('sales_orders.edit') <x-button variant="secondary" :href="route('sales.orders.edit', $order)" icon="pencil">{{ __('Edit') }}</x-button> @endcan
            @can('sales_orders.approve') @if (\App\Support\Documents\SeparationOfDuties::blocks($order)) <span class="text-xs text-subtle" title="{{ __('The person who created a document cannot approve it.') }}">{{ __('Awaiting approval by another user') }}</span> @else <x-button wire:click="approve" wire:confirm="Approve {{ $order->number }}?">{{ __('Approve') }}</x-button> @endif @endcan
            @can('sales_orders.delete') <x-button variant="ghost" icon="trash" wire:click="delete" wire:confirm="{{ __('Delete draft?') }}">{{ __('Delete') }}</x-button> @endcan
        @elseif ($order->isOpen())
            @can('sales_orders.override') <x-button variant="secondary" :href="route('sales.orders.edit', $order)" icon="pencil">{{ __('Edit (approved') }})</x-button> @endcan
            @can('planning.view') <x-button :href="route('sales.planning', ['order' => $order->id])">{{ __('Plan') }}</x-button> @endcan
            @if (\Illuminate\Support\Facades\Route::has('delivery.deliveries.create')) @can('deliveries.create') <x-button variant="secondary" :href="route('delivery.deliveries.create', ['customer' => $order->customer_id])">{{ __('Deliver') }}</x-button> @endcan @endif
            @if ($order->status === 'approved') @can('sales_orders.approve') <x-button variant="ghost" x-on:click="ask = 'draft'">{{ __('Return to draft') }}</x-button> @endcan @endif
            @can('sales_orders.cancel')
                <x-button variant="ghost" x-on:click="ask = 'cancel'">{{ __('Cancel order') }}</x-button>
                <x-button variant="ghost" x-on:click="ask = 'close'">{{ __('Close remaining') }}</x-button>
            @endcan
        @endif
        @if (! $order->isDraft() && \Illuminate\Support\Facades\Route::has('reports.order-cost'))
            @can('cost.view') <x-button variant="ghost" :href="route('reports.order-cost', $order)">{{ __('Order cost') }}</x-button> @endcan
        @endif
        @if (! $order->isDraft())
            @can('sales_orders.print') <a href="{{ route('sales.orders.print', $order) }}" target="_blank" class="inline-flex items-center gap-1.5 rounded-md px-3.5 py-2 text-sm font-medium text-muted hover:bg-hover"><x-icon name="printer" class="size-4" /> {{ __('Print') }}</a> @endcan
        @endif
        @if (! $order->isCancelled())
            @can('sales_orders.print') <a href="{{ route('sales.orders.proforma', $order) }}" target="_blank" class="inline-flex items-center gap-1.5 rounded-md px-3.5 py-2 text-sm font-medium text-muted hover:bg-hover"><x-icon name="printer" class="size-4" /> {{ __('Proforma invoice') }}</a> @endcan
        @endif
        <div x-show="ask" x-cloak class="mt-2 flex w-full flex-wrap items-end gap-2 rounded-md bg-sunken p-3">
            <x-input :label="__('Reason')" wire:model="reason" class="min-w-64 flex-1" />
            <x-button x-show="ask === 'cancel'" variant="danger" wire:click="cancel" x-on:click="ask = null">{{ __('Cancel order') }}</x-button>
            <x-button x-show="ask === 'close'" variant="danger" wire:click="close" x-on:click="ask = null">{{ __('Close remaining') }}</x-button>
            <x-button x-show="ask === 'draft'" wire:click="returnToDraft" x-on:click="ask = null">{{ __('Return to draft') }}</x-button>
            <x-button variant="ghost" x-on:click="ask = null">{{ __('Close') }}</x-button>
        </div>
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-card :title="__('Lines')" :padding="false">
                <x-table>
                    <x-slot:head>
                        <x-table.th>{{ __('Item') }}</x-table.th><x-table.th align="right">{{ __('Ordered') }}</x-table.th><x-table.th align="right">{{ __('Price') }}</x-table.th>
                        <x-table.th align="right">{{ __('Reserved') }}</x-table.th><x-table.th align="right">{{ __('On PO') }}</x-table.th><x-table.th align="right">{{ __('In production') }}</x-table.th>
                        <x-table.th align="right">{{ __('Delivered') }}</x-table.th><x-table.th align="right">{{ __('Invoiced') }}</x-table.th><x-table.th align="right">{{ __('Returned') }}</x-table.th><x-table.th align="right">{{ __('Remaining') }}</x-table.th>
                    </x-slot:head>
                    @foreach ($lines as $l)
                        @php($p = $pictures[$l->id] ?? null)
                        <tr wire:key="l-{{ $l->id }}">
                            <x-table.td wide>{{ $l->variant->fullLabel() }} @if ($l->description)<div class="text-xs text-subtle">{{ $l->description }}</div>@endif @if ($p)<div class="text-xs text-warning">{{ $p['blocker'] }} → {{ $p['next'] }}</div>@endif</x-table.td>
                            <x-table.td align="right">@qty($l->quantity) {{ $l->variant->item->stockUnit->symbol }}</x-table.td>
                            <x-table.td align="right">@money($l->unit_price, null, 4)</x-table.td>
                            <x-table.td align="right">@qty($reserved[$l->id] ?? '0')</x-table.td>
                            <x-table.td align="right">@qty($p['on_order'] ?? '0')</x-table.td>
                            <x-table.td align="right">@qty($p['in_production'] ?? '0')</x-table.td>
                            <x-table.td align="right">@qty($l->delivered_qty)</x-table.td>
                            <x-table.td align="right">@qty($l->invoiced_qty)</x-table.td>
                            <x-table.td align="right">@qty($l->returned_qty)</x-table.td>
                            <x-table.td align="right" class="font-semibold">@qty($l->remaining()) @if ((float) $l->closed_qty)<div class="text-xs font-normal text-subtle">{{ __('closed') }} @qty($l->closed_qty)</div>@endif</x-table.td>
                        </tr>
                    @endforeach
                    <tr class="font-semibold"><x-table.td colspan="2">{{ __('Total') }}</x-table.td><x-table.td colspan="8" align="right">@money($order->total, $order->currency_code)</x-table.td></tr>
                </x-table>
            </x-card>
            <x-card :title="__('Attachments')"><livewire:core::shared.attachments :model="$order" :key="'a-'.$order->id" /></x-card>
        </div>
        <div class="space-y-6">
            <x-card :title="__('Details')">
                <dl class="grid gap-3">
                    <x-people::detail :label="__('Customer')"><a href="{{ route('people.customers.show', $order->customer_id) }}" wire:navigate class="text-link hover:underline">{{ $order->customer->label() }}</a></x-people::detail>
                    <x-people::detail :label="__('Due date')" :value="\App\Support\Format::date($order->due_date)" />
                    <x-people::detail :label="__('Payment terms')" :value="$order->payment_terms" />
                    <x-people::detail :label="__('Shipping address')" :value="$order->shipping_address" />
                    <x-people::detail :label="__('Notes')" :value="$order->notes" />
                    @if ($order->close_reason) <x-people::detail :label="__('Close reason')" :value="$order->close_reason" /> @endif
                    @if ($order->cancel_reason) <x-people::detail :label="__('Cancel reason')" :value="$order->cancel_reason" /> @endif
                </dl>
            </x-card>
            <x-card :title="__('Linked supply')">
                <ul class="space-y-1 text-sm">
                    @forelse ($linked as $a)
                        <li>@if ($a->supply && method_exists($a->supply, 'order'))<a href="{{ route('purchasing.orders.show', $a->supply->purchase_order_id) }}" wire:navigate class="font-mono text-link hover:underline">{{ $a->supply->order->number }}</a>@else {{ class_basename($a->supply_type) }} @endif · @qty($a->quantity) {{ $a->variant->sku }} <x-status :status="$a->status" /></li>
                    @empty
                        <li class="text-subtle">{{ __('None yet.') }}</li>
                    @endforelse
                </ul>
            </x-card>
            <x-card :title="__('Notes')"><livewire:core::shared.notes :model="$order" :key="'n-'.$order->id" /></x-card>
            <x-card :title="__('History')"><livewire:core::shared.activity-history :model="$order" :key="'h-'.$order->id" /></x-card>
        </div>
    </div>
</div>
