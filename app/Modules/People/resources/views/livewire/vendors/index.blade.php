<div>
    <x-page-header :title="__('Vendors')" :description="'Suppliers of materials and goods. Vendor ledgers are in '.base_currency().'.'">
        @can('vendors.create')
            <x-button :href="route('people.vendors.create')" icon="plus">{{ __('New vendor') }}</x-button>
        @endcan
    </x-page-header>

    <x-card :padding="false">
        <x-table.toolbar :placeholder="__('Search code, name, contact, tax ID…')" dates :export="auth()->user()->can('vendors.export')">
            <select wire:model.live="status" aria-label="{{ __('Status') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="active">{{ __('Active') }}</option>
                <option value="inactive">{{ __('Inactive') }}</option>
                <option value="">{{ __('All') }}</option>
            </select>
            <x-custom-fields.filters entity="vendor" />
        </x-table.toolbar>

        <x-table :empty="__('No vendors found.')">
            <x-slot:head>
                <x-table.th sortable="code" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Code') }}</x-table.th>
                <x-table.th sortable="name" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Name') }}</x-table.th>
                <x-table.th>{{ __('Contact') }}</x-table.th>
                <x-table.th>{{ __('Tax ID') }}</x-table.th>
                <x-table.th>{{ __('Status') }}</x-table.th>
            <x-custom-fields.heads entity="vendor" /></x-slot:head>
            @php(app(\App\Modules\Core\Services\CustomFields::class)->prime($vendors))
            @foreach ($vendors as $v)
                <tr wire:key="v-{{ $v->id }}" class="hover:bg-hover">
                    <x-table.td class="font-mono"><a href="{{ route('people.vendors.show', $v) }}" wire:navigate class="text-link hover:underline">{{ $v->code }}</a></x-table.td>
                    <x-table.td class="font-medium">{{ $v->name }}</x-table.td>
                    <x-table.td class="text-subtle">{{ collect([$v->contact_person, $v->phone])->filter()->implode(' · ') }}</x-table.td>
                    <x-table.td>{{ \App\Support\Regional\Regional::summary(regional()->pack()->taxIdFields('vendor'), $v->tax_ids) }}</x-table.td>
                    <x-table.td><x-status :status="$v->is_active ? 'active' : 'inactive'" /></x-table.td>
                <x-custom-fields.cells entity="vendor" :model="$v" /></tr>
            @endforeach
        </x-table>
        @if ($vendors->hasPages())
            <div class="border-t border-line px-4 py-3">{{ $vendors->links() }}</div>
        @endif
    </x-card>
</div>
