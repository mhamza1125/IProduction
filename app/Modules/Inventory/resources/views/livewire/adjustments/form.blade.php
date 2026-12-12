<div>
    <x-page-header :title="$adjustment ? 'Edit '.$adjustment->number : 'New stock adjustment'" :description="__('Positive quantity adds stock (a new Adjustment lot unless you pick a lot). Negative removes it (the chosen lot, else oldest first).')" />

    <form wire:submit="save" data-save-shortcut class="space-y-6">
<x-form-errors />
        <x-card class="max-w-4xl">
            <div class="grid gap-4 sm:grid-cols-3">
                <x-date-input :label="__('Date')" wire:model="adjustment_date" required />
                <x-select :label="__('Reason')" wire:model="reason_id" :options="$reasons" :placeholder="__('Choose…')" required />
                <x-input :label="__('Notes')" wire:model="notes" />
            </div>
        </x-card>

        <x-card :title="__('Lines')" :padding="false">
            <div class="relative overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-sunken text-xs uppercase text-subtle">
                        <tr>
                            <th class="px-3 py-2 text-start">{{ __('Item') }}</th><th class="px-3 py-2 text-start">{{ __('Location') }}</th><th class="px-3 py-2 text-start">{{ __('Stage') }}</th>
                            <th class="px-3 py-2 text-start">{{ __('Status') }}</th><th class="px-3 py-2 text-start">{{ __('Lot') }}</th><th class="px-3 py-2 text-end">{{ __('Qty (±') }})</th>
                            @if ($canSeeCost) <th class="px-3 py-2 text-end">{{ __('Unit cost') }}</th> @endif
                            <th class="px-3 py-2"><span class="sr-only">{{ __('Remove') }}</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($lines as $i => $line)
                            <tr wire:key="al-{{ $i }}" class="align-top">
                                <td class="px-3 py-2">
                                    <select wire:model.live="lines.{{ $i }}.item_variant_id" aria-label="{{ __('Item') }}" class="w-72 rounded-md border-0 py-1.5 text-sm ring-1 ring-line-strong bg-surface">
                                        <option value="">{{ __('Choose…') }}</option>
                                        @foreach ($variants as $id => $label) <option value="{{ $id }}">{{ $label }}</option> @endforeach
                                    </select>
                                    @error("lines.$i.item_variant_id") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                </td>
                                <td class="px-3 py-2"><select wire:model="lines.{{ $i }}.location_id" aria-label="{{ __('Location') }}" class="w-36 rounded-md border-0 py-1.5 text-sm ring-1 ring-line-strong bg-surface">@foreach ($locations as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></td>
                                <td class="px-3 py-2"><select wire:model="lines.{{ $i }}.stage_id" aria-label="{{ __('Stage') }}" class="w-32 rounded-md border-0 py-1.5 text-sm ring-1 ring-line-strong bg-surface"><option value="">—</option>@foreach ($stages as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></td>
                                <td class="px-3 py-2"><select wire:model="lines.{{ $i }}.status" aria-label="{{ __('Status') }}" class="w-32 rounded-md border-0 py-1.5 text-sm ring-1 ring-line-strong bg-surface">@foreach ($statuses as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></td>
                                <td class="px-3 py-2">
                                    <select wire:model="lines.{{ $i }}.lot_id" aria-label="{{ __('Lot') }}" class="w-36 rounded-md border-0 py-1.5 text-sm ring-1 ring-line-strong bg-surface">
                                        <option value="">{{ __('New lot / oldest first') }}</option>
                                        @foreach ($lotsByVariant[(int) $line['item_variant_id']] ?? [] as $id => $number)<option value="{{ $id }}">{{ $number }}</option>@endforeach
                                    </select>
                                    @error("lines.$i.lot_id") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                </td>
                                <td class="px-3 py-2">
                                    <input type="number" step="any" wire:model="lines.{{ $i }}.quantity" aria-label="{{ __('Quantity') }}" class="w-24 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface">
                                    @error("lines.$i.quantity") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                </td>
                                @if ($canSeeCost)
                                    <td class="px-3 py-2"><input type="number" step="any" min="0" wire:model="lines.{{ $i }}.unit_cost" aria-label="{{ __('Unit cost') }}" placeholder="{{ __('item default') }}" class="w-28 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface"></td>
                                @endif
                                <td class="px-3 py-2 text-end"><button type="button" wire:click="removeLine({{ $i }})" class="p-1 text-subtle hover:text-danger" aria-label="{{ __('Remove') }}"><x-icon name="trash" class="size-4" /></button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @error('lines') <p class="px-4 py-2 text-xs text-danger">{{ $message }}</p> @enderror
            <x-slot:footer>
                <x-button variant="secondary" size="sm" wire:click="addLine" icon="plus" class="me-auto">{{ __('Add line') }}</x-button>
                <x-scan-input class="me-4" />
                <x-button variant="secondary" :href="$adjustment ? route('inventory.adjustments.show', $adjustment) : route('inventory.adjustments.index')">{{ __('Cancel') }}</x-button>
                <x-button type="submit" wire:loading.attr="disabled">{{ __('Save draft') }}</x-button>
            </x-slot:footer>
        </x-card>
    </form>
</div>
