<div>
    <x-page-header title="{{ __('Settings') }}" description="{{ __('Modules this installation runs. Switching a module off hides its menus, pages, reports and permissions; its data is kept.') }}" />
    @include('core::settings-tabs')

    <form wire:submit="save" data-save-shortcut class="max-w-2xl">
<x-form-errors />
        <x-card>
            @if (modules()->licensed())
                <p class="mb-3 rounded-md bg-sunken p-3 text-sm text-muted">{{ __('The installed licence decides the modules; to change them, install a new licence (Settings › About).') }}</p>
            @endif
            <p class="text-sm">{{ __('Active edition') }}: <span class="font-semibold" data-edition>{{ $edition }}</span></p>
            @can('settings.edit')
                <div class="mt-3 flex flex-wrap gap-2">
                    @foreach ($editions as $key => $ed)
                        <x-button type="button" size="sm" variant="ghost" wire:click="useEdition('{{ $key }}')">{{ __($ed['label']) }}</x-button>
                    @endforeach
                </div>
            @endcan
            <div class="mt-4 space-y-3">
                @foreach ($optional as $key => $module)
                    <x-checkbox wire:model="enabled" value="{{ $key }}" label="{{ __($module->name()) }}"
                        help="{{ $module->dependencies() ? __('Needs').' '.collect($module->dependencies())->map(fn ($d) => __($optional[$d]?->name() ?? $d))->implode(', ') : '' }}" />
                @endforeach
                <p class="text-xs text-subtle">{{ __('Always on: Core, People, Catalog, Inventory, Finance, Reports, Opening balances.') }}</p>
            </div>
            @can('settings.edit')
                <x-slot:footer><x-button type="submit">{{ __('Save') }}</x-button></x-slot:footer>
            @endcan
        </x-card>
    </form>
</div>
