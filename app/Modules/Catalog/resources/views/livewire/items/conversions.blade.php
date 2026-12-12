<div>
    <ul class="mb-3 space-y-1 text-sm">
        @forelse ($conversions as $c)
            <li class="flex items-center justify-between" wire:key="ic-{{ $c->id }}">
                <span>1 {{ $c->fromUnit->name }} = @qty($c->factor) {{ $c->toUnit->name }}</span>
                @if ($canEdit)
                    <button type="button" wire:click="remove({{ $c->id }})" class="text-xs text-subtle hover:text-danger">{{ __('Remove') }}</button>
                @endif
            </li>
        @empty
            <li class="text-subtle">{{ __('None. General conversions from Settings › Units apply.') }}</li>
        @endforelse
    </ul>
    @if ($canEdit)
        <form wire:submit="add" class="grid items-end gap-3 sm:grid-cols-[1fr_8rem_1fr_auto]">
<x-form-errors />
            <x-select label="1 ×" wire:model="from_unit_id" :options="$units" :placeholder="__('Unit…')" />
            <x-input :label="__('equals')" type="number" step="any" wire:model="factor" />
            <x-select :label="__('of')" wire:model="to_unit_id" :options="$units" :placeholder="__('Unit…')" />
            <x-button type="submit" variant="secondary">{{ __('Add') }}</x-button>
        </form>
    @endif
</div>
