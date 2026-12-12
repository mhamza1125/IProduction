<div>
    <x-page-header :title="__('Units')" :description="__('Units of measure and conversions between them. Item-specific conversions are set on the item.')">
        @can('units.create')
            <x-button wire:click="createUnit" icon="plus">{{ __('New unit') }}</x-button>
        @endcan
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-2">
        <x-card :title="__('Units')" :padding="false">
            <x-table>
                <x-slot:head>
                    <x-table.th>{{ __('Name') }}</x-table.th>
                    <x-table.th>{{ __('Symbol') }}</x-table.th>
                    <x-table.th align="center">{{ __('Decimals') }}</x-table.th>
                    <x-table.th>{{ __('Status') }}</x-table.th>
                    <x-table.th align="right"><span class="sr-only">{{ __('Actions') }}</span></x-table.th>
                </x-slot:head>
                @foreach ($units as $unit)
                    <tr wire:key="u-{{ $unit->id }}">
                        <x-table.td class="font-medium">{{ $unit->name }}</x-table.td>
                        <x-table.td class="font-mono">{{ $unit->symbol }}</x-table.td>
                        <x-table.td align="center">{{ $unit->allows_decimal ? 'Yes' : 'No' }}</x-table.td>
                        <x-table.td><x-status :status="$unit->is_active ? 'active' : 'inactive'" /></x-table.td>
                        <x-table.td align="right" class="whitespace-nowrap">
                            @can('units.edit')
                                <x-button variant="ghost" size="sm" wire:click="editUnit({{ $unit->id }})">{{ __('Edit') }}</x-button>
                            @endcan
                            @can('units.delete')
                                <x-button variant="ghost" size="sm" wire:click="deleteUnit({{ $unit->id }})" wire:confirm="Delete {{ $unit->name }}?">{{ __('Delete') }}</x-button>
                            @endcan
                        </x-table.td>
                    </tr>
                @endforeach
            </x-table>
        </x-card>

        <x-card :title="__('Conversions')" :padding="false">
            <x-slot:actions>
                @can('units.edit')
                    <x-button size="sm" variant="secondary" wire:click="createConversion" icon="plus">{{ __('Add') }}</x-button>
                @endcan
            </x-slot:actions>
            <x-table :empty="__('No conversions yet.')">
                <x-slot:head>
                    <x-table.th>{{ __('Conversion') }}</x-table.th>
                    <x-table.th align="right"><span class="sr-only">{{ __('Actions') }}</span></x-table.th>
                </x-slot:head>
                @foreach ($conversions as $c)
                    <tr wire:key="c-{{ $c->id }}">
                        <x-table.td>1 {{ $c->fromUnit->name }} = @qty($c->factor) {{ $c->toUnit->name }}</x-table.td>
                        <x-table.td align="right" class="whitespace-nowrap">
                            @can('units.edit')
                                <x-button variant="ghost" size="sm" wire:click="editConversion({{ $c->id }})">{{ __('Edit') }}</x-button>
                                <x-button variant="ghost" size="sm" wire:click="deleteConversion({{ $c->id }})" wire:confirm="{{ __('Delete this conversion?') }}">{{ __('Delete') }}</x-button>
                            @endcan
                        </x-table.td>
                    </tr>
                @endforeach
            </x-table>
        </x-card>
    </div>

    <x-modal wire:model="showUnit" :title="$unitId ? 'Edit unit' : 'New unit'">
        <form wire:submit="saveUnit" id="unit-form" class="grid gap-4 sm:grid-cols-2">
<x-form-errors :for="['allows_decimal', 'is_active', 'name', 'symbol']" />
            <x-input :label="__('Name')" wire:model="name" required />
            <x-input :label="__('Symbol')" wire:model="symbol" required />
            <x-checkbox wire:model="allows_decimal" :label="__('Decimal quantities allowed')" :help="__('Off for pieces, pairs, boxes.')" class="sm:col-span-2" />
            <x-checkbox wire:model="is_active" :label="__('Active')" class="sm:col-span-2" />
        </form>
        <x-slot:footer>
            <x-button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-button>
            <x-button type="submit" form="unit-form">{{ __('Save') }}</x-button>
        </x-slot:footer>
    </x-modal>

    <x-modal wire:model="showConversion" :title="__('Unit conversion')">
        <form wire:submit="saveConversion" id="conversion-form" class="grid gap-4 sm:grid-cols-3">
<x-form-errors :for="['factor', 'from_unit_id', 'to_unit_id']" />
            <x-select label="1 ×" wire:model="from_unit_id" :options="$unitOptions" :placeholder="__('Unit…')" required />
            <x-input :label="__('equals')" type="number" step="any" wire:model="factor" required />
            <x-select :label="__('of')" wire:model="to_unit_id" :options="$unitOptions" :placeholder="__('Unit…')" required />
        </form>
        <x-slot:footer>
            <x-button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-button>
            <x-button type="submit" form="conversion-form">{{ __('Save') }}</x-button>
        </x-slot:footer>
    </x-modal>
</div>
