<div>
    <x-page-header :title="__('Payments')" :description="__('Money paid to vendors, contractors, employees and expense heads.')">
        @can('payments.create') <x-button :href="route('finance.payments.create')" icon="plus">{{ __('New payment') }}</x-button> @endcan
    </x-page-header>
    @include('finance::partials.voucher-tabs')
    <x-card :padding="false">
        <x-table.toolbar :placeholder="__('Search number or reference…')" dates :export="auth()->user()->can('payments.export')">
            <select wire:model.live="kind" aria-label="{{ __('Paid to') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="">{{ __('All payees') }}</option>@foreach ($kinds as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
            </select>
        </x-table.toolbar>
        <x-table :empty="__('No payments.')">
            <x-slot:head>
                <x-table.th sortable="number" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Number') }}</x-table.th>
                <x-table.th sortable="payment_date" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Date') }}</x-table.th>
                <x-table.th>{{ __('Paid to') }}</x-table.th><x-table.th>{{ __('From') }}</x-table.th>
                <x-table.th sortable="amount" :sort-field="$sortField" :sort-direction="$sortDirection" align="right">{{ __('Amount') }}</x-table.th>
                <x-table.th align="right">{{ __('Advance') }}</x-table.th><x-table.th>{{ __('Status') }}</x-table.th>
            </x-slot:head>
            @foreach ($payments as $p)
                <tr wire:key="p-{{ $p->id }}">
                    <x-table.td class="font-mono"><a href="{{ route('finance.payments.show', $p) }}" wire:navigate class="text-link hover:underline">{{ $p->number }}</a></x-table.td>
                    <x-table.td>@date($p->payment_date)</x-table.td>
                    <x-table.td>{{ $p->payee?->name ?? $p->expenseAccount?->name }} <span class="text-xs text-subtle">{{ $kinds[$p->payee_kind] }}</span></x-table.td>
                    <x-table.td>{{ $p->moneyAccount->name }}</x-table.td>
                    <x-table.td align="right">@money($p->amount)</x-table.td>
                    <x-table.td align="right">{{ $p->payee_kind !== 'expense' && $p->isPosted() ? \App\Support\Format::money($p->unallocated()) : '' }}</x-table.td>
                    <x-table.td><x-status :status="$p->status" /></x-table.td>
                </tr>
            @endforeach
        </x-table>
        @if ($payments->hasPages()) <div class="border-t border-line px-4 py-3">{{ $payments->links() }}</div> @endif
    </x-card>
</div>
