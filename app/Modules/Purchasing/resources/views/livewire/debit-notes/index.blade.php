<div>
    <x-page-header :title="__('Debit notes')" :description="__('Claims against vendors: price differences, short supply, damage. They reduce what we owe and reverse the input tax.')">
        @can('debit_notes.create') <x-button :href="route('purchasing.debit-notes.create')" icon="plus">{{ __('New debit note') }}</x-button> @endcan
    </x-page-header>
    <x-card :padding="false">
        <x-table.toolbar :placeholder="__('Search number, reason, vendor…')" dates :export="auth()->user()->can('debit_notes.export')">
            <select wire:model.live="status" aria-label="{{ __('Status') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="">{{ __('All statuses') }}</option>
                @foreach (['draft', 'approved', 'posted', 'cancelled'] as $s) <option value="{{ $s }}">{{ __(\Illuminate\Support\Str::headline($s)) }}</option> @endforeach
            </select>
        </x-table.toolbar>
        <x-table :empty="__('No debit notes.')">
            <x-slot:head>
                <x-table.th sortable="number" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Number') }}</x-table.th>
                <x-table.th>{{ __('Vendor') }}</x-table.th>
                <x-table.th sortable="note_date" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Date') }}</x-table.th>
                <x-table.th>{{ __('Bill') }}</x-table.th><x-table.th>{{ __('Reason') }}</x-table.th>
                <x-table.th align="right" sortable="total" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Total') }}</x-table.th><x-table.th>{{ __('Status') }}</x-table.th>
            </x-slot:head>
            @foreach ($notes as $n)
                <tr wire:key="dn-{{ $n->id }}">
                    <x-table.td class="font-mono"><a href="{{ route('purchasing.debit-notes.show', $n) }}" wire:navigate class="text-link hover:underline">{{ $n->number }}</a></x-table.td>
                    <x-table.td>{{ $n->vendor->name }}</x-table.td>
                    <x-table.td>@date($n->note_date)</x-table.td>
                    <x-table.td class="font-mono text-xs">{{ $n->bill?->number }}</x-table.td>
                    <x-table.td class="text-muted">{{ $n->reason }}</x-table.td>
                    <x-table.td align="right">@money($n->total)</x-table.td>
                    <x-table.td><x-status :status="$n->status" /></x-table.td>
                </tr>
            @endforeach
        </x-table>
        @if ($notes->hasPages()) <div class="border-t border-line px-4 py-3">{{ $notes->links() }}</div> @endif
    </x-card>
</div>
