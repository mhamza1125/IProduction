<div>
    <x-page-header :title="$delivery ? 'Edit '.$delivery->number : 'New delivery'" :description="__('Choose a customer, then take quantities from any of their open order lines. All lines share one customer and currency.')" />
    <form wire:submit="save" data-save-shortcut class="space-y-6">
<x-form-errors />
        <x-card>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <x-select :label="__('Customer')" wire:model.live="customer_id" :options="$customers" :placeholder="__('Choose…')" required class="lg:col-span-2" />
                <x-date-input :label="__('Delivery date')" wire:model="delivery_date" required />
                <x-input :label="__('Shipment method')" wire:model="shipment_method" :placeholder="__('Sea, air, courier…')" />
                <x-input :label="__('Vehicle or courier')" wire:model="vehicle" />
                <x-input :label="__('Tracking number')" wire:model="tracking_number" />
                <x-textarea :label="__('Shipping address')" wire:model="shipping_address" rows="2" class="lg:col-span-2" />
                <x-textarea :label="__('Notes')" wire:model="notes" rows="2" class="lg:col-span-4" />
            </div>
                    <x-custom-fields.inputs entity="delivery" class="mt-4" />
</x-card>
        @if ($customer)
            <x-card :title="__('Open order lines')" :padding="false">
                <x-slot:actions><x-button size="sm" variant="secondary" wire:click="fillRemaining">{{ __('Take what is ready') }}</x-button></x-slot:actions>
                <x-table :empty="__('This customer has no open order lines.')">
                    <x-slot:head><x-table.th>{{ __('Order') }}</x-table.th><x-table.th>{{ __('Item') }}</x-table.th><x-table.th align="right">{{ __('Still to deliver') }}</x-table.th><x-table.th align="right">{{ __('Reserved') }}</x-table.th><x-table.th align="right">{{ __('Ready') }}</x-table.th><x-table.th align="right">{{ __('Deliver now') }}</x-table.th><x-table.th>{{ __('Reason if more') }}</x-table.th></x-slot:head>
                    @foreach ($rows as $r)
                        @php($l = $r['line'])
                        <tr wire:key="ol-{{ $l->id }}">
                            <x-table.td class="font-mono text-xs">{{ $l->order->number }} @if ($l->order->sells_rejected_stock)<x-badge color="red">{{ __('rejected stock') }}</x-badge>@endif</x-table.td>
                            <x-table.td wide>{{ $l->variant->fullLabel() }}</x-table.td>
                            <x-table.td align="right">@qty($r['remaining'])@if ((float) $r['on_deliveries'])<div class="text-xs text-subtle">+ @qty($r['on_deliveries']) {{ __('on other deliveries') }}</div>@endif</x-table.td>
                            <x-table.td align="right">@qty($r['reserved'])</x-table.td>
                            <x-table.td align="right">@qty($r['ready'])</x-table.td>
                            <x-table.td align="right"><input type="number" step="any" min="0" wire:model="quantities.{{ $l->id }}" aria-label="{{ __('Quantity') }}" class="w-28 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface"></x-table.td>
                            <x-table.td><input wire:model="overReasons.{{ $l->id }}" aria-label="{{ __('Reason') }}" class="w-48 rounded-md border-0 py-1.5 text-sm ring-1 ring-line-strong bg-surface"></x-table.td>
                        </tr>
                    @endforeach
                </x-table>
                @error('quantities') <p class="border-t border-line px-4 py-3 text-sm text-danger">{{ $message }}</p> @enderror
            </x-card>
        @endif
        <div class="flex justify-end gap-2">
            <x-button variant="ghost" :href="$delivery ? route('delivery.deliveries.show', $delivery) : route('delivery.deliveries.index')">{{ __('Cancel') }}</x-button>
            <x-button type="submit">{{ __('Save draft') }}</x-button>
        </div>
    </form>
</div>
