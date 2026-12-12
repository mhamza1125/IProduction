<div>
    <x-page-header :title="__('Goods receipts')" :description="__('What actually arrived. Create a receipt from an open purchase order.')" />
    <x-card :padding="false">
        <x-table.toolbar :placeholder="__('Search number, PO, vendor, delivery note…')" dates :export="auth()->user()->can('goods_receipts.export')">
            <select wire:model.live="status" aria-label="{{ __('Status') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="">{{ __('All statuses') }}</option>
                @foreach (\App\Support\Documents\DocumentStatus::LABELS as $k => $v) <option value="{{ $k }}">{{ $v }}</option> @endforeach
            </select>
        </x-table.toolbar>
        <x-table :empty="__('No goods receipts.')">
            <x-slot:head>
                <x-table.th sortable="number" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Number') }}</x-table.th>
                <x-table.th sortable="receipt_date" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Date') }}</x-table.th>
                <x-table.th>{{ __('PO') }}</x-table.th><x-table.th>{{ __('Vendor') }}</x-table.th><x-table.th>{{ __('Delivery note') }}</x-table.th><x-table.th align="right">{{ __('Value') }}</x-table.th><x-table.th>{{ __('Status') }}</x-table.th>
            </x-slot:head>
            @foreach ($receipts as $r)
                <tr wire:key="r-{{ $r->id }}">
                    <x-table.td class="font-mono"><a href="{{ route('purchasing.receipts.show', $r) }}" wire:navigate class="text-link hover:underline">{{ $r->number }}</a></x-table.td>
                    <x-table.td>@date($r->receipt_date)</x-table.td>
                    <x-table.td class="font-mono text-xs">{{ $r->order->number }}</x-table.td>
                    <x-table.td>{{ $r->vendor->name }}</x-table.td>
                    <x-table.td>{{ $r->vendor_delivery_note }}</x-table.td>
                    <x-table.td align="right">@can('cost.view') @money($r->total_value) @endcan</x-table.td>
                    <x-table.td><x-status :status="$r->status" /></x-table.td>
                </tr>
            @endforeach
        </x-table>
        @if ($receipts->hasPages()) <div class="border-t border-line px-4 py-3">{{ $receipts->links() }}</div> @endif
    </x-card>
</div>
