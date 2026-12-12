<div>
    <x-page-header :title="__('Labels')" :description="__('Label layouts for items, lots, locations and job cards. Labels print as PDF to any label printer (one label per page) or on A4 label sheets.')">
        @can('labels.create')<x-button wire:click="create" icon="plus">{{ __('New template') }}</x-button>@endcan
    </x-page-header>
    <x-card :padding="false">
        <x-table :empty="__('No label templates yet.')">
            <x-slot:head><x-table.th>{{ __('Name') }}</x-table.th><x-table.th>{{ __('For') }}</x-table.th><x-table.th>{{ __('Size') }}</x-table.th><x-table.th>{{ __('Barcode') }}</x-table.th><x-table.th>{{ __('Status') }}</x-table.th><x-table.th></x-table.th></x-slot:head>
            @foreach ($templates as $t)
                <tr wire:key="lt-{{ $t->id }}">
                    <x-table.td class="font-medium">{{ $t->name }}</x-table.td>
                    <x-table.td>{{ $entities[$t->entity] ?? $t->entity }}</x-table.td>
                    <x-table.td>{{ __(':w × :h mm', ['w' => (float) $t->width_mm, 'h' => (float) $t->height_mm]) }} · {{ $t->layout === 'sheet' ? __('A4 sheet') : __('Label roll') }}</x-table.td>
                    <x-table.td>{{ \App\Support\Barcodes\Barcodes::TYPES[$t->barcode] ?? $t->barcode }}</x-table.td>
                    <x-table.td><x-status :status="$t->is_active ? 'active' : 'inactive'" /></x-table.td>
                    <x-table.td align="right" class="whitespace-nowrap">
                        @can('labels.edit')<x-button size="sm" variant="ghost" wire:click="edit({{ $t->id }})">{{ __('Edit') }}</x-button>@endcan
                        @can('labels.delete')<x-button size="sm" variant="ghost" wire:click="delete({{ $t->id }})" wire:confirm="{{ __('Delete this template?') }}">{{ __('Delete') }}</x-button>@endcan
                    </x-table.td>
                </tr>
            @endforeach
        </x-table>
    </x-card>

    <x-modal wire:model="showForm" :title="$templateId ? __('Edit label template') : __('New label template')">
        <form wire:submit="save" id="label-form" class="grid gap-4 sm:grid-cols-2">
<x-form-errors />
            <x-input :label="__('Name')" wire:model="name" required class="sm:col-span-2" />
            <x-select :label="__('Labels for')" wire:model.live="entity" :options="$entities" />
            <x-select :label="__('Barcode')" wire:model="barcode" :options="\App\Support\Barcodes\Barcodes::TYPES" />
            <x-input :label="__('Width (mm)')" type="number" step="0.5" min="10" max="200" wire:model="width_mm" />
            <x-input :label="__('Height (mm)')" type="number" step="0.5" min="10" max="200" wire:model="height_mm" />
            <x-select :label="__('Layout')" wire:model="layout" :options="['roll' => __('Label roll (one label per page)'), 'sheet' => __('A4 sheet')]" />
            <x-input :label="__('Labels per row (A4 sheet)')" type="number" min="1" max="8" wire:model="per_row" />
            <fieldset class="sm:col-span-2">
                <legend class="text-sm font-medium text-muted">{{ __('Texts under the barcode, in the order ticked') }}</legend>
                <div class="mt-2 grid gap-1 sm:grid-cols-2">@foreach ($fieldOptions as $key => $label)<x-checkbox wire:model="fields" value="{{ $key }}" :label="__($label)" />@endforeach</div>
            </fieldset>
            <x-checkbox wire:model="is_active" :label="__('Active')" />
        </form>
        <x-slot:footer>
            <x-button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-button>
            <x-button type="submit" form="label-form">{{ __('Save') }}</x-button>
        </x-slot:footer>
    </x-modal>
</div>
