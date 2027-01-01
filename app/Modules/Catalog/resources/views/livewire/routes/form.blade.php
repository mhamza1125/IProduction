<div>
    <x-page-header :title="$productionRoute ? 'Route: '.$productionRoute->name : 'New route'" :description="__('PTCs copy the route when they are created; changes here only affect new PTCs.')">
        @if ($productionRoute)
            @can('routes.delete')
                <x-button variant="ghost" icon="trash" wire:click="delete" wire:confirm="{{ __('Delete this route?') }}">{{ __('Delete') }}</x-button>
            @endcan
        @endif
    </x-page-header>

    <form wire:submit="save" data-save-shortcut class="space-y-6">
<x-form-errors />
        <x-card class="max-w-4xl">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-select :label="__('Item')" wire:model="item_id" :options="$items" :placeholder="__('Choose an item that can be made…')" required :disabled="$this->itemLocked()" />
                <x-input :label="__('Route name')" wire:model="name" required />
                <x-checkbox wire:model="is_default" :label="__('Default route for this item')" />
                <x-checkbox wire:model="is_active" :label="__('Active')" />
                <x-textarea :label="__('Notes')" wire:model="notes" rows="2" class="sm:col-span-2" />
            </div>
        </x-card>

        <x-card :title="__('Stages')" :padding="false" :description="__('These are the standard piece rates. Which rate is paid: the worker\'s own rate for the stage and item (Production › Worker Rates), else their own rate for the stage, else the rate here. PTCs copy these rates when they are created.')">
            <div class="relative overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-sunken text-xs uppercase text-subtle">
                        <tr>
                            <th class="px-3 py-2 text-start">#</th>
                            <th class="px-3 py-2 text-start">{{ __('Stage') }}</th>
                            @if ($canSeeCost)
                                <th class="px-3 py-2 text-end">{{ __('Employee rate') }}</th>
                                <th class="px-3 py-2 text-center">{{ __('Contractor') }}<div class="font-normal normal-case text-subtle">{{ __('rate + commission = total') }}</div></th>
                                <th class="px-3 py-2 text-end">{{ __('Maker rate') }}</th>
                            @endif
                            <th class="px-3 py-2 text-start">{{ __('Machine') }}</th>
                            <th class="px-3 py-2 text-center">{{ __('Optional') }}</th>
                            <th class="px-3 py-2"><span class="sr-only">{{ __('Actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($lines as $i => $line)
                            <tr wire:key="line-{{ $i }}" class="align-top">
                                <td class="px-3 pt-3.5 pb-2 text-subtle tabular">{{ $i + 1 }}</td>
                                <td class="px-3 py-2">
                                    <select wire:model="lines.{{ $i }}.stage_id" aria-label="{{ __('Stage') }}" class="w-40 rounded-md border-0 py-1.5 text-sm ring-1 ring-line-strong bg-surface">
                                        <option value="">{{ __('Choose…') }}</option>
                                        @foreach ($stages as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
                                    </select>
                                    @error("lines.$i.stage_id") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                    <input type="text" wire:model="lines.{{ $i }}.instructions" placeholder="{{ __('Instructions') }}" aria-label="{{ __('Instructions') }}" class="mt-1 block w-40 rounded-md border-0 py-1 text-xs ring-1 ring-line bg-surface">
                                </td>
                                @if ($canSeeCost)
                                    <td class="px-3 py-2"><input type="number" step="any" min="0" wire:model="lines.{{ $i }}.wage_rate" aria-label="{{ __('Employee rate') }}" class="w-24 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface"></td>
                                    <td class="px-3 py-2">
                                        <div class="flex items-center justify-center gap-1 whitespace-nowrap" x-data="{ r: @js((string) $line['contractor_rate']), c: @js((string) ($line['contractor_commission'] ?? '')),
                                             get total() { const t = (parseFloat(this.r) || 0) + (parseFloat(this.c) || 0); return t ? (Math.round(t * 10000) / 10000).toLocaleString() : '—'; } }">
                                            <input type="number" step="any" min="0" x-model="r" wire:model="lines.{{ $i }}.contractor_rate" aria-label="{{ __('Contractor rate') }}" placeholder="{{ __('Rate') }}" class="w-[4.5rem] rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface placeholder:text-subtle">
                                            <span class="text-subtle">+</span>
                                            <input type="number" step="any" min="0" x-model="c" wire:model="lines.{{ $i }}.contractor_commission" aria-label="{{ __('Commission') }}" placeholder="{{ __('Comm.') }}" class="w-[4.5rem] rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface placeholder:text-subtle">
                                            <span class="text-subtle">=</span>
                                            <span class="w-[4.5rem] rounded-md bg-sunken py-1.5 pe-2 text-end text-sm font-semibold tabular text-fg" x-text="total" aria-label="{{ __('Total per piece') }}"></span>
                                        </div>
                                        @error("lines.$i.contractor_rate") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                        @error("lines.$i.contractor_commission") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                    </td>
                                    <td class="px-3 py-2"><input type="number" step="any" min="0" wire:model="lines.{{ $i }}.maker_rate" aria-label="{{ __('Maker rate') }}" class="w-24 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface">@error("lines.$i.maker_rate") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror</td>
                                @endif
                                <td class="px-3 py-2"><input type="text" wire:model="lines.{{ $i }}.machine" aria-label="{{ __('Machine') }}" class="w-28 rounded-md border-0 py-1.5 text-sm ring-1 ring-line-strong bg-surface"></td>
                                <td class="px-3 pt-4 pb-2 text-center"><input type="checkbox" wire:model="lines.{{ $i }}.is_optional" aria-label="{{ __('Optional') }}" class="size-4 rounded border-line-strong bg-surface text-brand-600"></td>
                                <td class="whitespace-nowrap px-3 py-2 text-end">
                                    <button type="button" wire:click="move({{ $i }}, -1)" class="p-1 text-subtle hover:text-muted" aria-label="{{ __('Move up') }}"><x-icon name="chevron-up" class="size-4" /></button>
                                    <button type="button" wire:click="move({{ $i }}, 1)" class="p-1 text-subtle hover:text-muted" aria-label="{{ __('Move down') }}"><x-icon name="chevron-down" class="size-4" /></button>
                                    <button type="button" wire:click="removeLine({{ $i }})" class="p-1 text-subtle hover:text-danger" aria-label="{{ __('Remove') }}"><x-icon name="trash" class="size-4" /></button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @error('lines') <p class="px-4 py-2 text-xs text-danger">{{ $message }}</p> @enderror
            <x-slot:footer>
                <x-button variant="secondary" size="sm" wire:click="addLine" icon="plus" class="me-auto">{{ __('Add stage') }}</x-button>
                @if ($canEdit)
                    <x-button type="submit" wire:loading.attr="disabled">{{ __('Save route') }}</x-button>
                @endif
            </x-slot:footer>
        </x-card>
    </form>
    @if ($productionRoute)
        <x-card class="mt-6" :title="__('History')" :description="__('Changes to this process flow, including its standard stage rates (old → new).')">
            <livewire:core::shared.activity-history :model="$productionRoute" :key="'h-'.$productionRoute->id" />
        </x-card>
    @endif
</div>
