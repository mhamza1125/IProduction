<div>
    <x-page-header :title="__('Order approved items')" :description="__('Tick the lines to order, choose a vendor and rate for each. One draft purchase order is made per vendor; it goes through approval as usual.')" />

    <form wire:submit="createOrders" data-save-shortcut class="space-y-4">
<x-form-errors />
        <x-card :padding="false">
            <x-table :empty="__('No approved requisition lines are waiting to be ordered.')">
                <x-slot:head>
                    <x-table.th></x-table.th><x-table.th>{{ __('Requisition') }}</x-table.th><x-table.th>{{ __('Item') }}</x-table.th><x-table.th align="right">{{ __('Remaining') }}</x-table.th>
                    <x-table.th>{{ __('Vendor') }}</x-table.th><x-table.th align="right">{{ __('Order qty') }}</x-table.th><x-table.th align="right">{{ __('Rate') }} ({{ base_currency() }})</x-table.th>
                </x-slot:head>
                @foreach ($lines as $line)
                    <tr wire:key="ol-{{ $line->id }}" class="align-top">
                        <x-table.td><input type="checkbox" wire:model="rows.{{ $line->id }}.pick" aria-label="{{ __('Order this line') }}" class="size-4 rounded border-line-strong bg-surface"></x-table.td>
                        <x-table.td><a href="{{ route('purchasing.requisitions.show', $line->purchase_requisition_id) }}" wire:navigate class="font-mono text-link hover:underline">{{ $line->requisition->number }}</a><div class="text-xs text-subtle">{{ $line->requisition->creator?->name }}@if ($line->required_date ?? $line->requisition->required_date) · @date($line->required_date ?? $line->requisition->required_date)@endif</div></x-table.td>
                        <x-table.td>{{ $line->variant->sku }} · {{ $line->variant->item->name }}</x-table.td>
                        <x-table.td align="right">@qty($line->remaining()) {{ $line->unit->symbol }}</x-table.td>
                        <x-table.td>
                            <select wire:model="rows.{{ $line->id }}.vendor_id" aria-label="{{ __('Vendor') }}" class="w-56 rounded-md border-0 bg-surface py-1.5 text-sm ring-1 ring-line-strong"><option value="">{{ __('Choose…') }}</option>@foreach ($vendors as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
                            @error("rows.{$line->id}.vendor_id")<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                        </x-table.td>
                        <x-table.td align="right"><input type="number" step="any" min="0" wire:model="rows.{{ $line->id }}.quantity" aria-label="{{ __('Order qty') }}" class="w-24 rounded-md border-0 bg-surface py-1.5 text-end text-sm ring-1 ring-line-strong">@error("rows.{$line->id}.quantity")<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror</x-table.td>
                        <x-table.td align="right"><input type="number" step="any" min="0" wire:model="rows.{{ $line->id }}.rate" aria-label="{{ __('Rate') }}" class="w-28 rounded-md border-0 bg-surface py-1.5 text-end text-sm ring-1 ring-line-strong">@error("rows.{$line->id}.rate")<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror</x-table.td>
                    </tr>
                @endforeach
            </x-table>
            @error('rows')<p class="px-4 py-2 text-sm text-danger">{{ $message }}</p>@enderror
            <x-slot:footer>
                <x-date-input :label="__('Order date')" wire:model="order_date" class="me-auto w-40" />
                <x-button type="submit" wire:loading.attr="disabled">{{ __('Create purchase orders') }}</x-button>
            </x-slot:footer>
        </x-card>
    </form>
</div>
