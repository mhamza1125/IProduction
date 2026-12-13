<div>
    <x-page-header :title="__('Purchase orders')" :description="__('A purchase order is only a commitment. Stock and the vendor balance change when goods are received.')">
        @can('purchase_orders.create')
            <x-button :href="route('purchasing.orders.create')" icon="plus">{{ __('New purchase order') }}</x-button>
        @endcan
    </x-page-header>
    <x-card :padding="false">
        <x-table.toolbar :placeholder="__('Search number or vendor…')" dates :export="auth()->user()->can('purchase_orders.export')">
            <select wire:model.live="status" aria-label="{{ __('Status') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="">{{ __('All statuses') }}</option>
                @foreach ($statuses as $s) <option value="{{ $s }}">{{ \Illuminate\Support\Str::headline($s) }}</option> @endforeach
            </select>
            <x-custom-fields.filters entity="purchase_order" />
        </x-table.toolbar>
        <x-table :empty="__('No purchase orders.')">
            <x-slot:head>
                <x-table.th sortable="number" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Number') }}</x-table.th>
                <x-table.th sortable="order_date" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Date') }}</x-table.th>
                <x-table.th>{{ __('Vendor') }}</x-table.th><x-table.th>{{ __('Expected') }}</x-table.th>
                <x-table.th sortable="total" :sort-field="$sortField" :sort-direction="$sortDirection" align="right">{{ __('Total') }} ({{ base_currency() }})</x-table.th>
                <x-table.th>{{ __('Status') }}</x-table.th>
            <x-custom-fields.heads entity="purchase_order" /></x-slot:head>
            @php(app(\App\Modules\Core\Services\CustomFields::class)->prime($orders))
            @foreach ($orders as $o)
                <tr wire:key="po-{{ $o->id }}">
                    <x-table.td class="font-mono"><a href="{{ route('purchasing.orders.show', $o) }}" wire:navigate class="text-link hover:underline">{{ $o->number }}</a></x-table.td>
                    <x-table.td>@date($o->order_date)</x-table.td>
                    <x-table.td>{{ $o->vendor->name }}</x-table.td>
                    <x-table.td>@date($o->expected_date)</x-table.td>
                    <x-table.td align="right">@money($o->total)</x-table.td>
                    <x-table.td><x-status :status="$o->status" /></x-table.td>
                <x-custom-fields.cells entity="purchase_order" :model="$o" /></tr>
            @endforeach
        </x-table>
        @if ($orders->hasPages()) <div class="border-t border-line px-4 py-3">{{ $orders->links() }}</div> @endif
    </x-card>
</div>
