<div>
    <x-page-header :title="$title" :description="match ($group) {
        'products' => __('Finished goods you make and sell.'),
        'semi-finished' => __('Parts and part-made goods you make and use in other products (e.g. cut palms), kept in stock.'),
        'materials' => __('What you buy in to make your products: raw materials, trims and packing.'),
        default => __('Raw materials, semi-finished and finished goods. Stock and documents use each item\'s variants.'),
    }">
        @can(\App\Modules\Catalog\Models\Item::ability($group === '' ? 'any' : $group, 'create'))
            <x-button :href="route('catalog.items.create', match ($group) { 'materials' => ['type' => 'raw_material'], 'products' => ['type' => 'finished_good'], 'semi-finished' => ['type' => 'semi_finished'], default => [] })" icon="plus">
                {{ match ($group) { 'products' => __('New product'), 'semi-finished' => __('New semi-finished'), 'materials' => __('New material'), default => __('New item') } }}
            </x-button>
        @endcan
    </x-page-header>

    <nav class="mb-4 flex gap-1 border-b border-line text-sm" aria-label="{{ __('Item lists') }}">
        @foreach (['products' => [__('Products'), 'catalog.products.index'], 'semi-finished' => [__('Semi-finished'), 'catalog.semi-finished.index'], 'materials' => [__('Materials'), 'catalog.materials.index'], '' => [__('All items'), 'catalog.items.index']] as $key => [$label, $route])
            @continue(! auth()->user()->can($key === '' ? 'items.view' : \App\Modules\Catalog\Models\Item::ability($key, 'view')))
            <a href="{{ route($route) }}" wire:navigate @class(['-mb-px border-b-2 px-3 py-2', 'border-primary font-semibold text-fg' => $group === $key, 'border-transparent text-muted hover:text-fg' => $group !== $key])>{{ $label }}</a>
        @endforeach
    </nav>

    <x-card :padding="false">
        <x-table.toolbar :placeholder="__('Search code, name, description…')" :export="auth()->user()->can('items.export')">
            {{-- Each tab is one type already; the filter is only for All items. --}}
            @if ($group === '')
            <select wire:model.live="type" aria-label="{{ __('Type') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="">{{ __('All types') }}</option>
                @foreach ($types as $key => $label) <option value="{{ $key }}">{{ $label }}</option> @endforeach
            </select>
            @endif
            <select wire:model.live="category" aria-label="{{ __('Category') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="">{{ __('All categories') }}</option>
                @foreach ($categories as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
            </select>
            <select wire:model.live="status" aria-label="{{ __('Status') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="active">{{ __('Active') }}</option>
                <option value="inactive">{{ __('Inactive') }}</option>
                <option value="">{{ __('All') }}</option>
            </select>
            <x-custom-fields.filters entity="item" />
        </x-table.toolbar>

        <x-table :empty="__('No items found.')">
            <x-slot:head>
                <x-table.th sortable="code" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Code') }}</x-table.th>
                <x-table.th sortable="name" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Name') }}</x-table.th>
                @if ($group === '')
                <x-table.th sortable="type" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Type') }}</x-table.th>
                @endif
                <x-table.th>{{ __('Category') }}</x-table.th>
                <x-table.th>{{ __('Unit') }}</x-table.th>
                <x-table.th>{{ __('Use') }}</x-table.th>
                <x-table.th align="right">{{ __('Variants') }}</x-table.th>
                <x-table.th>{{ __('Status') }}</x-table.th>
            <x-custom-fields.heads entity="item" /></x-slot:head>
            @php(app(\App\Modules\Core\Services\CustomFields::class)->prime($items))
            @foreach ($items as $item)
                <tr wire:key="i-{{ $item->id }}" class="hover:bg-hover">
                    <x-table.td class="font-mono"><a href="{{ route('catalog.items.show', $item) }}" wire:navigate class="text-link hover:underline">{{ $item->code }}</a></x-table.td>
                    <x-table.td class="font-medium">{{ $item->name }}</x-table.td>
                    @if ($group === '')<x-table.td>{{ $types[$item->type] }}</x-table.td>@endif
                    <x-table.td>{{ $item->category?->name }}</x-table.td>
                    <x-table.td>{{ $item->stockUnit->symbol }}</x-table.td>
                    <x-table.td class="whitespace-nowrap text-xs text-subtle">{{ collect(['Buy' => $item->can_buy, 'Make' => $item->can_make, 'Sell' => $item->can_sell])->filter()->keys()->implode(' · ') }}</x-table.td>
                    <x-table.td align="right">{{ $item->variants_count }}</x-table.td>
                    <x-table.td><x-status :status="$item->is_active ? 'active' : 'inactive'" /></x-table.td>
                <x-custom-fields.cells entity="item" :model="$item" /></tr>
            @endforeach
        </x-table>
        @if ($items->hasPages())
            <div class="border-t border-line px-4 py-3">{{ $items->links() }}</div>
        @endif
    </x-card>
</div>
