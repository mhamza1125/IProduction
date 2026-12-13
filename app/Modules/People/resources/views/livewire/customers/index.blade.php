<div>
    <x-page-header :title="__('Customers')" :description="__('Each customer has one currency; their ledger is kept in that currency.')">
        @can('customers.create')
            <x-button :href="route('people.customers.create')" icon="plus">{{ __('New customer') }}</x-button>
        @endcan
    </x-page-header>

    <x-card :padding="false">
        <x-table.toolbar :placeholder="__('Search code, name, company, email…')" dates :export="auth()->user()->can('customers.export')">
            <select wire:model.live="status" aria-label="{{ __('Status') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="active">{{ __('Active') }}</option>
                <option value="inactive">{{ __('Inactive') }}</option>
                <option value="">{{ __('All') }}</option>
            </select>
            <select wire:model.live="currency" aria-label="{{ __('Currency') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="">{{ __('All currencies') }}</option>
                @foreach ($currencies as $code)
                    <option value="{{ $code }}">{{ $code }}</option>
                @endforeach
            </select>
            <x-custom-fields.filters entity="customer" />
        </x-table.toolbar>

        <x-table :empty="__('No customers found.')">
            <x-slot:head>
                <x-table.th sortable="code" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Code') }}</x-table.th>
                <x-table.th sortable="name" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Name') }}</x-table.th>
                <x-table.th sortable="currency_code" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Currency') }}</x-table.th>
                <x-table.th sortable="country" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Country') }}</x-table.th>
                <x-table.th>{{ __('Contact') }}</x-table.th>
                <x-table.th>{{ __('Status') }}</x-table.th>
            <x-custom-fields.heads entity="customer" /></x-slot:head>
            @php(app(\App\Modules\Core\Services\CustomFields::class)->prime($customers))
            @foreach ($customers as $c)
                <tr wire:key="c-{{ $c->id }}" class="hover:bg-hover">
                    <x-table.td class="font-mono"><a href="{{ route('people.customers.show', $c) }}" wire:navigate class="text-link hover:underline">{{ $c->code }}</a></x-table.td>
                    <x-table.td class="font-medium">{{ $c->name }} @if ($c->company)<span class="text-subtle">· {{ $c->company }}</span>@endif</x-table.td>
                    <x-table.td class="font-mono">{{ $c->currency_code }}</x-table.td>
                    <x-table.td>{{ $c->country }}</x-table.td>
                    <x-table.td class="text-subtle">{{ collect([$c->email, $c->phone])->filter()->implode(' · ') }}</x-table.td>
                    <x-table.td><x-status :status="$c->is_active ? 'active' : 'inactive'" /></x-table.td>
                <x-custom-fields.cells entity="customer" :model="$c" /></tr>
            @endforeach
        </x-table>
        @if ($customers->hasPages())
            <div class="border-t border-line px-4 py-3">{{ $customers->links() }}</div>
        @endif
    </x-card>
</div>
