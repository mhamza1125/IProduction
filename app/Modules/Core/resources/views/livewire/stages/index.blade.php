<div>
    <x-page-header :title="__('Production stages')" :description="__('Steps a product goes through, e.g. Stitching → Stamping → Leather Attach. Routes on items use these.')">
        @can('stages.create')
            <x-button wire:click="create" icon="plus">{{ __('New stage') }}</x-button>
        @endcan
    </x-page-header>

    <x-card :padding="false" class="max-w-3xl">
        <x-table :empty="__('No stages yet.')">
            <x-slot:head>
                <x-table.th align="right">{{ __('Order') }}</x-table.th>
                <x-table.th>{{ __('Stage') }}</x-table.th>
                <x-table.th>{{ __('Description') }}</x-table.th>
                <x-table.th>{{ __('Status') }}</x-table.th>
                <x-table.th align="right"><span class="sr-only">{{ __('Actions') }}</span></x-table.th>
            </x-slot:head>
            @foreach ($stages as $stage)
                <tr wire:key="s-{{ $stage->id }}">
                    <x-table.td align="right">{{ $stage->sort_order }}</x-table.td>
                    <x-table.td class="font-medium">{{ $stage->name }}</x-table.td>
                    <x-table.td class="text-subtle">{{ $stage->description }}</x-table.td>
                    <x-table.td><x-status :status="$stage->is_active ? 'active' : 'inactive'" /></x-table.td>
                    <x-table.td align="right" class="whitespace-nowrap">
                        @can('stages.edit')
                            <x-button variant="ghost" size="sm" wire:click="edit({{ $stage->id }})">{{ __('Edit') }}</x-button>
                        @endcan
                        @can('stages.delete')
                            <x-button variant="ghost" size="sm" wire:click="delete({{ $stage->id }})" wire:confirm="Delete {{ $stage->name }}?">{{ __('Delete') }}</x-button>
                        @endcan
                    </x-table.td>
                </tr>
            @endforeach
        </x-table>
    </x-card>

    <x-modal wire:model="showForm" :title="$editingId ? 'Edit stage' : 'New stage'">
        <form wire:submit="save" id="stage-form" class="grid gap-4">
<x-form-errors />
            <x-input :label="__('Name')" wire:model="name" required />
            <x-textarea :label="__('Description')" wire:model="description" rows="2" />
            <x-input :label="__('Sort order')" type="number" min="0" wire:model="sort_order" required class="w-32" />
            <x-checkbox wire:model="is_active" :label="__('Active')" />
        </form>
        <x-slot:footer>
            <x-button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-button>
            <x-button type="submit" form="stage-form">{{ __('Save') }}</x-button>
        </x-slot:footer>
    </x-modal>
</div>
