<div>
    <x-page-header :title="__('Quotations')" :description="__('Offers to customers. Accepted quotations become sales orders; revisions keep the earlier versions.')">
        @can('quotations.create') <x-button :href="route('sales.quotations.create')" icon="plus">{{ __('New quotation') }}</x-button> @endcan
    </x-page-header>
    <x-card :padding="false">
        <x-table.toolbar :placeholder="__('Search number or customer…')" dates :export="auth()->user()->can('quotations.export')">
            <select wire:model.live="status" aria-label="{{ __('Status') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="">{{ __('All statuses') }}</option>
                @foreach (\App\Modules\Sales\Models\Quotation::STATUSES as $s) <option value="{{ $s }}">{{ __(\Illuminate\Support\Str::headline($s)) }}</option> @endforeach
            </select>
        </x-table.toolbar>
        <x-table :empty="__('No quotations.')">
            <x-slot:head>
                <x-table.th sortable="number" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Number') }}</x-table.th>
                <x-table.th>{{ __('Customer') }}</x-table.th>
                <x-table.th sortable="quote_date" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Date') }}</x-table.th>
                <x-table.th sortable="valid_until" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Valid until') }}</x-table.th>
                <x-table.th align="right" sortable="total" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Total') }}</x-table.th><x-table.th>{{ __('Status') }}</x-table.th>
            </x-slot:head>
            @foreach ($quotes as $q)
                <tr wire:key="q-{{ $q->id }}">
                    <x-table.td class="font-mono"><a href="{{ route('sales.quotations.show', $q) }}" wire:navigate class="text-link hover:underline">{{ $q->label() }}</a></x-table.td>
                    <x-table.td>{{ $q->customer->name }}</x-table.td>
                    <x-table.td>@date($q->quote_date)</x-table.td>
                    <x-table.td>@date($q->valid_until)</x-table.td>
                    <x-table.td align="right">@money($q->total, $q->currency_code)</x-table.td>
                    <x-table.td><x-status :status="$q->status" /></x-table.td>
                </tr>
            @endforeach
        </x-table>
        @if ($quotes->hasPages()) <div class="border-t border-line px-4 py-3">{{ $quotes->links() }}</div> @endif
    </x-card>
</div>
