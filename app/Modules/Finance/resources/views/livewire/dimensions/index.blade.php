<div>
    <x-page-header :title="__('Dimensions')" :description="__('Optional analytic dimensions such as Department or Product line. Journal lines carry their values; documents fill them from the item, customer, vendor or employee.')" />
    @include('finance::partials.setup-tabs')

    <form wire:submit="saveDimensions" class="space-y-6">
<x-form-errors />
        <div class="grid gap-6 lg:grid-cols-2">
            @foreach ([1, 2] as $slot)
                <x-card :title="__('Dimension :n', ['n' => $slot])">
                    <div class="space-y-3">
                        <x-input :label="__('Name')" wire:model="dims.{{ $slot }}.name" :placeholder="$slot === 1 ? __('e.g. Department') : __('e.g. Product line')" />
                        <x-checkbox wire:model="dims.{{ $slot }}.is_active" :label="__('In use')" />
                        <fieldset>
                            <legend class="text-sm font-medium text-muted">{{ __('Accounts that need a value') }}</legend>
                            <div class="mt-2 grid max-h-52 gap-1 overflow-y-auto sm:grid-cols-2">
                                @foreach ($accounts as $a)
                                    <x-checkbox wire:model="required.{{ $slot }}" value="{{ $a->id }}" :label="$a->code.' '.$a->name" />
                                @endforeach
                            </div>
                        </fieldset>
                    </div>
                    @if ($saved->get($slot))
                        <div class="mt-4 border-t border-line pt-3">
                            <div class="mb-2 flex items-center justify-between"><span class="text-sm font-medium">{{ __('Values') }}</span>
                                @can('dimensions.create')<x-button size="sm" variant="secondary" icon="plus" wire:click="createValue({{ $slot }})">{{ __('Add') }}</x-button>@endcan</div>
                            <ul class="divide-y divide-line text-sm">
                                @forelse ($saved->get($slot)->values as $v)
                                    <li class="flex items-center justify-between py-1.5" wire:key="dv-{{ $v->id }}">
                                        <span><span class="font-mono">{{ $v->code }}</span> {{ $v->name }} @unless ($v->is_active)<x-status status="inactive" />@endunless</span>
                                        <span>
                                            @can('dimensions.edit')<x-button size="sm" variant="ghost" wire:click="editValue({{ $v->id }})">{{ __('Edit') }}</x-button>@endcan
                                            @can('dimensions.delete')<x-button size="sm" variant="ghost" wire:click="deleteValue({{ $v->id }})" wire:confirm="{{ __('Delete this value?') }}">{{ __('Delete') }}</x-button>@endcan
                                        </span>
                                    </li>
                                @empty
                                    <li class="py-1.5 text-subtle">{{ __('No values yet.') }}</li>
                                @endforelse
                            </ul>
                        </div>
                    @endif
                </x-card>
            @endforeach
        </div>
        @can('dimensions.edit')<div><x-button type="submit">{{ __('Save dimensions') }}</x-button></div>@endcan
    </form>

    <x-modal wire:model="showValue" :title="$valueId ? __('Edit value') : __('New value')">
        <form wire:submit="saveValue" id="value-form" class="grid gap-4 sm:grid-cols-2">
<x-form-errors :for="['value_code', 'value_name']" />
            <x-input :label="__('Code')" wire:model="value_code" required />
            <x-input :label="__('Name')" wire:model="value_name" required />
            <x-checkbox wire:model="value_active" :label="__('Active')" />
        </form>
        <x-slot:footer>
            <x-button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-button>
            <x-button type="submit" form="value-form">{{ __('Save') }}</x-button>
        </x-slot:footer>
    </x-modal>
</div>
