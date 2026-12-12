<div>
    <x-page-header :title="__('Vendor bills')" :description="__('What vendors invoice for accepted receipts. Payments are allocated to bills.')">
        @can('vendor_bills.create') <x-button :href="route('purchasing.bills.create')" icon="plus">{{ __('New bill') }}</x-button> @endcan
    </x-page-header>
    <x-card :padding="false">
        <x-table.toolbar :placeholder="__('Search number, vendor invoice, vendor…')" dates :export="auth()->user()->can('vendor_bills.export')">
            <select wire:model.live="status" aria-label="{{ __('Status') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="">{{ __('All statuses') }}</option>
                @foreach (['draft', 'approved', 'posted', 'partly_paid', 'paid', 'cancelled'] as $s) <option value="{{ $s }}">{{ \Illuminate\Support\Str::headline($s) }}</option> @endforeach
            </select>
        </x-table.toolbar>
        <x-table :empty="__('No bills.')">
            <x-slot:head>
                <x-table.th sortable="number" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Number') }}</x-table.th>
                <x-table.th>{{ __('Vendor invoice') }}</x-table.th><x-table.th>{{ __('Vendor') }}</x-table.th>
                <x-table.th sortable="bill_date" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Date') }}</x-table.th>
                <x-table.th sortable="due_date" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Due') }}</x-table.th>
                <x-table.th align="right">{{ __('Total') }}</x-table.th><x-table.th align="right">{{ __('Balance') }}</x-table.th><x-table.th>{{ __('Status') }}</x-table.th>
            </x-slot:head>
            @foreach ($bills as $b)
                <tr wire:key="b-{{ $b->id }}">
                    <x-table.td class="font-mono"><a href="{{ route('purchasing.bills.show', $b) }}" wire:navigate class="text-link hover:underline">{{ $b->number }}</a></x-table.td>
                    <x-table.td>{{ $b->vendor_invoice_number }}</x-table.td>
                    <x-table.td>{{ $b->vendor->name }}</x-table.td>
                    <x-table.td>@date($b->bill_date)</x-table.td>
                    <x-table.td @class(['text-danger' => $b->due_date && $b->due_date->isPast() && (float) $b->balance() > 0])>@date($b->due_date)</x-table.td>
                    <x-table.td align="right">@money($b->total)</x-table.td>
                    <x-table.td align="right">@money($b->balance())</x-table.td>
                    <x-table.td><x-status :status="$b->status" /></x-table.td>
                </tr>
            @endforeach
        </x-table>
        @if ($bills->hasPages()) <div class="border-t border-line px-4 py-3">{{ $bills->links() }}</div> @endif
    </x-card>
</div>
