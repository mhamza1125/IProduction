<div>
    <x-page-header :title="__('BOMs')" :description="__('Bills of materials: the components needed for one unit. Create versions from the item page.')" />

    <x-card :padding="false">
        <x-table.toolbar :placeholder="__('Search item…')">
            <select wire:model.live="status" aria-label="{{ __('Status') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="current">{{ __('Active and drafts') }}</option>
                <option value="draft">{{ __('Drafts') }}</option>
                <option value="approved">{{ __('Approved') }}</option>
                <option value="superseded">{{ __('Superseded') }}</option>
                <option value="">{{ __('All') }}</option>
            </select>
        </x-table.toolbar>
        <x-table :empty="__('No BOMs.')">
            <x-slot:head>
                <x-table.th>{{ __('Item') }}</x-table.th>
                <x-table.th sortable="version" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Version') }}</x-table.th>
                <x-table.th sortable="effective_date" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Effective') }}</x-table.th>
                <x-table.th align="right">{{ __('Components') }}</x-table.th>
                <x-table.th>{{ __('Status') }}</x-table.th>
            </x-slot:head>
            @foreach ($boms as $b)
                <tr wire:key="b-{{ $b->id }}">
                    <x-table.td>{{ $b->item->code }} · {{ $b->item->name }}</x-table.td>
                    <x-table.td><a href="{{ route('catalog.boms.edit', $b) }}" wire:navigate class="font-medium text-link hover:underline">{{ __('v') }}{{ $b->version }}</a></x-table.td>
                    <x-table.td>@date($b->effective_date)</x-table.td>
                    <x-table.td align="right">{{ $b->lines_count }}</x-table.td>
                    <x-table.td><x-status :status="$b->is_active ? 'active' : $b->status" /></x-table.td>
                </tr>
            @endforeach
        </x-table>
        @if ($boms->hasPages())
            <div class="border-t border-line px-4 py-3">{{ $boms->links() }}</div>
        @endif
    </x-card>
</div>
