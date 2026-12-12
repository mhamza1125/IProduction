<x-card :title="__('Items')" :padding="false">
    <x-table>
        <x-slot:head>
            <x-table.th>{{ __('Item') }}</x-table.th><x-table.th align="right">{{ __('Requested') }}</x-table.th><x-table.th align="right">{{ __('Ordered') }}</x-table.th>
            <x-table.th align="right">{{ __('Closed') }}</x-table.th><x-table.th align="right">{{ __('Remaining') }}</x-table.th><x-table.th>{{ __('Required by') }}</x-table.th><x-table.th>{{ __('Purchase orders') }}</x-table.th>
        </x-slot:head>
        @foreach ($lines as $line)
            <tr wire:key="rl-{{ $line->id }}">
                <x-table.td>{{ $line->variant->sku }} · {{ $line->variant->item->name }}@if ($line->description)<div class="text-xs text-subtle">{{ $line->description }}</div>@endif @if ($line->preferredVendor)<div class="text-xs text-subtle">{{ __('Suggested: :vendor', ['vendor' => $line->preferredVendor->name]) }}</div>@endif</x-table.td>
                <x-table.td align="right">@qty($line->quantity) {{ $line->unit->symbol }}</x-table.td>
                <x-table.td align="right">@qty($line->ordered_qty)</x-table.td>
                <x-table.td align="right">@qty($line->closed_qty)</x-table.td>
                <x-table.td align="right">@qty($line->remaining())</x-table.td>
                <x-table.td>@if ($line->required_date ?? $doc->required_date)@date($line->required_date ?? $doc->required_date)@endif</x-table.td>
                <x-table.td>
                    @foreach ($orderLines->get($line->id, collect()) as $ol)
                        <a href="{{ route('purchasing.orders.show', $ol->purchase_order_id) }}" wire:navigate class="me-2 font-mono text-xs text-link hover:underline">{{ $ol->order->number }}</a><span class="me-2 text-xs text-subtle">@qty($ol->quantity) · <x-status :status="$ol->order->status" /></span>
                    @endforeach
                </x-table.td>
            </tr>
        @endforeach
    </x-table>
</x-card>

@php($canReject = $doc->isDraft() && auth()->user()->can('purchase_requisitions.approve') && ! \App\Support\Documents\SeparationOfDuties::isCreator($doc->created_by))
@php($canClose = in_array($doc->status, \App\Modules\Purchasing\Models\PurchaseRequisition::ORDERABLE, true) && auth()->user()->can('purchase_requisitions.cancel'))
@php($canOrder = in_array($doc->status, \App\Modules\Purchasing\Models\PurchaseRequisition::ORDERABLE, true) && auth()->user()->can('purchase_orders.create'))
@if ($canReject || $canClose || $canOrder)
    <x-card>
        <div class="flex flex-wrap items-end gap-2">
            @if ($canOrder)
                <x-button :href="route('purchasing.requisitions.order', ['requisition' => $doc->id])" icon="clipboard" class="me-auto">{{ __('Order these items') }}</x-button>
            @endif
            @if ($canReject || $canClose)
                <x-input :label="__('Reason')" wire:model="decisionReason" class="min-w-64" />
                @if ($canReject)<x-button variant="danger" wire:click="reject" wire:confirm="{{ __('Reject this requisition?') }}">{{ __('Reject') }}</x-button>@endif
                @if ($canClose)<x-button variant="secondary" wire:click="closeRest" wire:confirm="{{ __('Close the rest of this requisition? It will not be ordered.') }}">{{ __('Close the rest') }}</x-button>@endif
            @endif
        </div>
    </x-card>
@endif
