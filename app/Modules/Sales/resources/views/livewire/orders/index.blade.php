<div>
    <x-page-header :title="__('Sales orders')" :description="__('The customer\'s order is the single source of ordered quantity and price, in the customer\'s currency.')">
        @can('sales_orders.create') <x-button :href="route('sales.orders.create')" icon="plus">{{ __('New sales order') }}</x-button> @endcan
    </x-page-header>
    <x-card :padding="false">
        <x-table.toolbar :placeholder="__('Search number, customer, customer PO…')" dates :export="auth()->user()->can('sales_orders.export')">
            <select wire:model.live="status" aria-label="{{ __('Status') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="">{{ __('All statuses') }}</option>@foreach ($statuses as $s)<option value="{{ $s }}">{{ \Illuminate\Support\Str::headline($s) }}</option>@endforeach
            </select>
            <x-checkbox wire:model.live="late" :label="__('Late only')" />
            <x-custom-fields.filters entity="sales_order" />
        </x-table.toolbar>
        <x-table :empty="__('No sales orders.')">
            <x-slot:head>
                <x-table.th sortable="number" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Number') }}</x-table.th>
                <x-table.th sortable="order_date" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Date') }}</x-table.th>
                <x-table.th>{{ __('Customer') }}</x-table.th><x-table.th>{{ __('Customer PO') }}</x-table.th>
                <x-table.th sortable="due_date" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Due') }}</x-table.th>
                <x-table.th sortable="total" :sort-field="$sortField" :sort-direction="$sortDirection" align="right">{{ __('Total') }}</x-table.th><x-table.th>{{ __('Status') }}</x-table.th>
            <x-custom-fields.heads entity="sales_order" /></x-slot:head>
            @php(app(\App\Modules\Core\Services\CustomFields::class)->prime($orders))
            @foreach ($orders as $o)
                <tr wire:key="so-{{ $o->id }}">
                    <x-table.td class="font-mono"><a href="{{ route('sales.orders.show', $o) }}" wire:navigate class="text-link hover:underline">{{ $o->number }}</a></x-table.td>
                    <x-table.td>@date($o->order_date)</x-table.td>
                    <x-table.td>{{ $o->customer->name }}</x-table.td>
                    <x-table.td>{{ $o->customer_po_number }}</x-table.td>
                    <x-table.td @class(['text-danger font-medium' => $o->isOpen() && $o->due_date?->isPast()])>@date($o->due_date)</x-table.td>
                    <x-table.td align="right">@money($o->total, $o->currency_code)</x-table.td>
                    <x-table.td><x-status :status="$o->status" /></x-table.td>
                <x-custom-fields.cells entity="sales_order" :model="$o" /></tr>
            @endforeach
        </x-table>
        @if ($orders->hasPages()) <div class="border-t border-line px-4 py-3">{{ $orders->links() }}</div> @endif
    </x-card>
</div>
