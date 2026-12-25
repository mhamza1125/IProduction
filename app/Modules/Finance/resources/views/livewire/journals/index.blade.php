<div>
    <x-page-header :title="__('Vouchers')" :description="__('Every cash and bank payment (CPV, BPV), receipt (CRV, BRV), contra (CV) and journal voucher (JV), numbered by type. Posted vouchers are never edited; a mistake is reversed.')">
        @include('finance::partials.new-voucher')
    </x-page-header>
    @include('finance::partials.voucher-tabs')
    <x-card :padding="false">
        <x-table.toolbar :placeholder="__('Search voucher, journal or narration…')" dates :export="auth()->user()->can('journals.export')">
            <select wire:model.live="voucherType" aria-label="{{ __('Type') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="">{{ __('All vouchers') }}</option>
                @foreach ($types as $key => $label)
                    <option value="{{ $key }}">{{ $key }} · {{ __($label) }}</option>
                @endforeach
                <option value="all">{{ __('All journals (with automatic postings)') }}</option>
            </select>
        </x-table.toolbar>
        <x-table :empty="__('No vouchers yet.')">
            <x-slot:head>
                <x-table.th sortable="journal_date" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Date') }}</x-table.th>
                <x-table.th sortable="voucher_number" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Voucher') }}</x-table.th>
                <x-table.th sortable="number" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Journal') }}</x-table.th>
                <x-table.th>{{ __('Narration') }}</x-table.th><x-table.th>{{ __('Currency') }}</x-table.th><x-table.th align="right">{{ __('Amount') }}</x-table.th>
                <x-table.th align="right"><span class="sr-only">{{ __('Actions') }}</span></x-table.th>
            </x-slot:head>
            @foreach ($journals as $j)
                <tr wire:key="j-{{ $j->id }}">
                    <x-table.td>@date($j->journal_date)</x-table.td>
                    <x-table.td class="font-mono whitespace-nowrap">
                        @if ($j->voucher_number) {{ $j->voucher_number }} @else <span class="text-subtle">—</span> @endif
                    </x-table.td>
                    <x-table.td class="font-mono"><a href="{{ route('finance.journals.show', $j) }}" wire:navigate class="text-link hover:underline">{{ $j->number }}</a> @if ($j->reverses_journal_id)<x-badge color="amber">{{ __('reversal') }}</x-badge>@endif</x-table.td>
                    <x-table.td>{{ $j->description }}</x-table.td>
                    <x-table.td class="font-mono">{{ $j->currency_code }}</x-table.td>
                    <x-table.td align="right">@money($j->lines_sum_debit)</x-table.td>
                    <x-table.td align="right">
                        @if ($j->voucher_number)
                            @can('journals.print')
                                <a href="{{ route('finance.journals.print', $j) }}" target="_blank" class="text-sm text-link hover:underline">{{ __('Print') }}</a>
                            @endcan
                        @endif
                    </x-table.td>
                </tr>
            @endforeach
        </x-table>
        @if ($journals->hasPages())
            <div class="border-t border-line px-4 py-3">{{ $journals->links() }}</div>
        @endif
    </x-card>
</div>
