<div>
    <x-page-header :title="__('BOM · :name · version :version', ['name' => $item->name, 'version' => $bom->version])" :description="$item->code">
        <x-status :status="$bom->is_active ? 'active' : $bom->status" />
        @if ($bom->isDraft())
            @can('boms.approve')
                @if (\App\Support\Documents\SeparationOfDuties::isCreator($bom->created_by)) <span class="text-xs text-subtle" title="{{ __('The person who created a document cannot approve it.') }}">{{ __('Awaiting approval by another user') }}</span> @else <x-button wire:click="approve" wire:confirm="Approve version {{ $bom->version }}? It becomes the active BOM and can no longer be edited.">{{ __('Approve') }}</x-button> @endif
            @endcan
            @can('boms.delete')
                <x-button variant="ghost" icon="trash" wire:click="deleteDraft" wire:confirm="{{ __('Delete this draft?') }}">{{ __('Delete draft') }}</x-button>
            @endcan
        @else
            @can('boms.create')
                <x-button variant="secondary" wire:click="newVersion">{{ __('New version') }}</x-button>
            @endcan
        @endif
        <x-button variant="ghost" :href="route('catalog.items.show', $item)">{{ __('Item') }}</x-button>
    </x-page-header>

    @unless ($bom->isDraft())
        <p class="mb-4 rounded-md bg-blue-50 px-3 py-2 text-sm text-blue-800 dark:bg-blue-500/10 dark:text-blue-300">
            {{ __('Approved') }} {{ $bom->approved_at ? \App\Support\Format::datetime($bom->approved_at) : '' }}. {{ __('Approved versions cannot change; create a new version to make changes.') }}
        </p>
    @endunless

    <form wire:submit="save" data-save-shortcut class="space-y-6">
<x-form-errors :for="['effective_date', 'lines', 'notes', 'output_quantity']" />
        <x-card>
            <div class="grid gap-4 sm:grid-cols-3">
                <x-date-input :label="__('Effective date')" wire:model="effective_date" required :disabled="! $editable" />
                <x-input :label="__('Output quantity')" type="number" step="any" min="0" wire:model="output_quantity" required :disabled="! $editable"
                         help="Components below are for this many {{ $item->stockUnit->symbol }}." />
                <x-input :label="__('Notes')" wire:model="notes" :disabled="! $editable" />
            </div>
        </x-card>

        @php($showVariants = $variantCount > 1 && $gridColumns)
        <x-card :title="__('Components')" :padding="false">
            <div class="relative overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-sunken text-xs uppercase text-subtle">
                        <tr>
                            <th class="px-3 py-2 text-start">{{ __('Component') }}</th>
                            <th class="px-3 py-2 text-start">{{ __('Component variant') }}<div class="font-normal normal-case text-subtle">{{ __('only if it has several') }}</div></th>
                            <th class="px-3 py-2 text-end">{{ __('Base quantity') }}<div class="font-normal normal-case text-subtle">{{ $showVariants ? __('default for all sizes') : '' }}</div></th>
                            <th class="px-3 py-2 text-start">{{ __('Unit') }}</th>
                            <th class="px-3 py-2 text-end">{{ __('Wastage') }} %</th>
                            <th class="px-3 py-2 text-start">{{ __('Issued at stage') }}</th>
                            <th class="px-3 py-2 text-center">{{ __('Optional') }}</th>
                            <th class="px-3 py-2"><span class="sr-only">{{ __('Remove') }}</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($lines as $i => $line)
                            <tr wire:key="bl-{{ $i }}-{{ $line['id'] ?? 'new' }}" class="align-top">
                                <td class="px-3 py-2">
                                    <select wire:model.live="lines.{{ $i }}.component_item_id" @disabled(! $editable) aria-label="{{ __('Component') }}" class="w-64 rounded-md border-0 py-1.5 text-sm ring-1 ring-line-strong bg-surface disabled:bg-hover disabled:text-subtle disabled:cursor-not-allowed">
                                        <option value="">{{ __('Choose…') }}</option>
                                        @foreach ($components as $id => $label) <option value="{{ $id }}">{{ $label }}</option> @endforeach
                                    </select>
                                    @error("lines.$i.component_item_id") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                </td>
                                <td class="px-3 py-2">
                                    @php($componentVariants = $variantsByItem[(int) $line['component_item_id']] ?? collect())
                                    @if ($componentVariants->count() > 1)
                                        <select wire:model="lines.{{ $i }}.component_variant_id" @disabled(! $editable) aria-label="{{ __('Component variant') }}" class="w-40 rounded-md border-0 py-1.5 text-sm ring-1 ring-line-strong bg-surface disabled:bg-hover disabled:text-subtle disabled:cursor-not-allowed">
                                            <option value="">{{ __('Same size as product') }}</option>
                                            @foreach ($componentVariants as $id => $label) <option value="{{ $id }}">{{ __('Always') }} {{ $label }}</option> @endforeach
                                        </select>
                                    @else
                                        <span class="text-subtle">—</span>
                                    @endif
                                    @error("lines.$i.component_variant_id") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                </td>
                                <td class="px-3 py-2">
                                    <input type="number" step="any" min="0" wire:model="lines.{{ $i }}.quantity" @disabled(! $editable) aria-label="{{ __('Quantity') }}" class="w-24 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface disabled:bg-hover disabled:text-subtle disabled:cursor-not-allowed">
                                    @error("lines.$i.quantity") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                </td>
                                <td class="px-3 py-2">
                                    <select wire:model="lines.{{ $i }}.unit_id" @disabled(! $editable) aria-label="{{ __('Unit') }}" class="w-24 rounded-md border-0 py-1.5 text-sm ring-1 ring-line-strong bg-surface disabled:bg-hover disabled:text-subtle disabled:cursor-not-allowed">
                                        @foreach ($units as $id => $symbol) <option value="{{ $id }}">{{ $symbol }}</option> @endforeach
                                    </select>
                                </td>
                                <td class="px-3 py-2"><input type="number" step="any" min="0" wire:model="lines.{{ $i }}.wastage_percent" @disabled(! $editable) aria-label="{{ __('Wastage percent') }}" class="w-20 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface disabled:bg-hover disabled:text-subtle disabled:cursor-not-allowed"></td>
                                <td class="px-3 py-2">
                                    <select wire:model="lines.{{ $i }}.stage_id" @disabled(! $editable) aria-label="{{ __('Stage') }}" class="w-36 rounded-md border-0 py-1.5 text-sm ring-1 ring-line-strong bg-surface disabled:bg-hover disabled:text-subtle disabled:cursor-not-allowed">
                                        <option value="">—</option>
                                        @foreach ($stages as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
                                    </select>
                                </td>
                                <td class="px-3 py-2 text-center"><input type="checkbox" wire:model="lines.{{ $i }}.is_optional" @disabled(! $editable) aria-label="{{ __('Optional') }}" class="size-4 rounded border-line-strong bg-surface text-brand-600 disabled:opacity-50"></td>
                                <td class="px-3 py-2 text-end">
                                    @if ($editable)
                                        <button type="button" wire:click="removeLine({{ $i }})" class="p-1 text-subtle hover:text-danger" aria-label="{{ __('Remove') }}"><x-icon name="trash" class="size-4" /></button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-3 py-6 text-center text-sm text-subtle">{{ __('No components yet.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @error('lines') <p class="px-4 py-2 text-sm text-danger">{{ $message }}</p> @enderror
            @if ($editable)
                <x-slot:footer>
                    <x-button variant="secondary" size="sm" wire:click="addLine" icon="plus" class="me-auto">{{ __('Add component') }}</x-button>
                    <x-button type="submit" wire:loading.attr="disabled">{{ __('Save') }}</x-button>
                </x-slot:footer>
            @endif
        </x-card>

        @if ($showVariants)
            {{-- Quantities per size or variant: their own table, so the components table stays narrow. Saved with the components. --}}
            <x-card class="mt-6" :title="__('Variant quantities')" :padding="false" :description="__('Each size\'s (or variant\'s) quantity per component. Empty uses the base quantity above; 0 means not used for that size. Saved with the components.')">
            
                <x-slot:actions>
                    <label class="flex items-center gap-2 text-sm text-muted">
                        {{ __('Columns') }}
                        <select wire:model.live="gridBy" class="rounded-md border-0 py-1.5 ps-3 pe-8 text-sm ring-1 ring-line-strong bg-surface text-fg">
                            @foreach ($gridModes as $k => $label) <option value="{{ $k }}">{{ $label }}</option> @endforeach
                        </select>
                    </label>
                </x-slot:actions>
            
                <div class="relative overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-sunken text-xs uppercase text-subtle">
                            <tr>
                                <th class="px-3 py-2 text-start">{{ __('Component') }}</th>
                                <th class="px-3 py-2 text-end">{{ __('Base') }}</th>
                            
                                @foreach ($gridColumns as $key => $label)
                                    <th class="bg-selected/40 px-2 py-2 text-center align-bottom" wire:key="col-{{ $key }}">
                                        <div class="font-semibold normal-case text-fg">{{ $label }}</div>
                                        @if ($editable)
                                            <div class="mt-1 flex items-center justify-center gap-1 normal-case">
                                                <select x-on:change="if ($event.target.value) { $wire.copyColumn($event.target.value, @js($key)); $event.target.value = '' }" aria-label="{{ __('Copy column from') }}" class="w-20 rounded border-0 py-0.5 text-xs ring-1 ring-line bg-surface">
                                                    <option value="">{{ __('Copy…') }}</option>
                                                    @foreach ($gridColumns as $k2 => $l2) @if ($k2 !== $key) <option value="{{ $k2 }}">{{ $l2 }}</option> @endif @endforeach
                                                </select>
                                                <button type="button" wire:click="clearColumn(@js($key))" class="text-xs text-subtle hover:text-danger" title="{{ __('Use the base quantity for this column') }}">{{ __('Clear') }}</button>
                                            </div>
                                        @endif
                                    </th>
                                @endforeach
                            
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($lines as $i => $line)
                                <tr wire:key="vq-{{ $i }}-{{ $line['id'] ?? 'new' }}">
                                    <td class="px-3 py-2">{{ $components[(int) $line['component_item_id']] ?? __('(choose a component above)') }}
                                        <span class="text-xs text-subtle">{{ $units[(int) ($line['unit_id'] ?? 0)] ?? '' }}</span></td>
                                    <td class="px-3 py-2 text-end tabular text-muted">{{ is_numeric($line['quantity']) ? \App\Support\Format::qty($line['quantity']) : '0' }}</td>
                                
                                    @foreach ($gridColumns as $key => $label)
                                        <td class="bg-selected/20 px-2 py-2 text-center" wire:key="cell-{{ $i }}-{{ $key }}">
                                            @if ($line['id'] && ($grid['locked'][$line['id']][$key] ?? false))
                                                <span class="text-xs text-warning" title="{{ __('Changed in Variant overrides below (component or wastage).') }}">{{ __('see overrides') }}</span>
                                            @else
                                                @php($cell = (string) ($cells[$i][$key] ?? ''))
                                                <input type="number" step="any" min="0" wire:model="cells.{{ $i }}.{{ $key }}" @disabled(! $editable)
                                                       placeholder="{{ is_numeric($line['quantity']) ? \App\Support\Format::qty($line['quantity']) : '0' }}" aria-label="{{ $label }}"
                                                       @class(['w-20 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong placeholder:italic placeholder:text-subtle disabled:cursor-not-allowed', 'bg-selected text-selected-fg font-semibold' => $cell !== '', 'bg-surface disabled:bg-hover' => $cell === ''])>
                                                @error("cells.$i.$key") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                            @endif
                                        </td>
                                    @endforeach
                                
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($editable)
                    <x-slot:footer><x-button type="submit" class="ms-auto" wire:loading.attr="disabled">{{ __('Save') }}</x-button></x-slot:footer>
                @endif
            </x-card>
        @endif
    </form>

    <div class="mt-6 grid gap-6 xl:grid-cols-2" x-data="{ showFor: '' }">
        <x-card class="xl:col-span-2" :padding="false" :title="__('Variant overrides')" :description="__('Changes for some variants only that the size columns cannot hold: another component (red thread for Red), other wastage, or an extra component.')">
            <x-slot:actions>
                <div class="flex items-center gap-2">
                    @if ($overrides->isNotEmpty() && $productVariants->count() > 1)
                        <label class="flex items-center gap-2 whitespace-nowrap text-sm text-muted">{{ __('Show for') }}
                            <select x-model="showFor" class="rounded-md border-0 bg-surface py-1.5 ps-3 pe-8 text-sm text-fg ring-1 ring-line-strong">
                                <option value="">{{ __('All variants') }}</option>
                                @foreach ($productVariants as $pv) <option value="{{ $pv->id }}">{{ $pv->label !== '' ? $pv->label : $pv->sku }}</option> @endforeach
                            </select>
                        </label>
                    @endif
                    @if ($editable)
                        <x-button size="sm" variant="secondary" wire:click="openOverride" icon="plus">{{ __('Add') }}</x-button>
                    @endif
                </div>
            </x-slot:actions>
            @if ($overrides->isEmpty())
                <p class="px-4 py-4 text-sm text-subtle">{{ __('No overrides.') }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-sunken text-xs uppercase text-subtle">
                            <tr>
                                <th class="px-4 py-2 text-start">{{ __('Applies to') }}</th>
                                <th class="px-4 py-2 text-start">{{ __('Component') }}</th>
                                <th class="px-4 py-2 text-start">{{ __('Change') }}</th>
                                <th class="px-4 py-2 text-end">{{ __('Quantity') }}</th>
                                <th class="px-4 py-2 text-end">{{ __('Wastage') }}</th>
                                <th class="px-4 py-2"><span class="sr-only">{{ __('Remove') }}</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($overrides as $o)
                                @php($unit = $o->unit?->symbol ?? $o->line?->unit?->symbol ?? $o->componentItem?->stockUnit?->symbol)
                                <tr wire:key="o-{{ $o->id }}" x-show="showFor === '' || @js($overrideTargets[$o->id] ?? []).includes(Number(showFor))">
                                    <td class="px-4 py-2">
                                        @if ($o->matchVariant)
                                            <span class="font-medium">{{ $o->matchVariant->label }}</span> <span class="text-xs text-subtle">{{ __('only') }}</span>
                                        @else
                                            <span class="font-medium">{{ $o->matchAttributeValue?->attribute->name }} = {{ $o->matchAttributeValue?->value }}</span>
                                            <span class="text-xs text-subtle">{{ trans_choice(':count variant|:count variants', count($overrideTargets[$o->id] ?? []), ['count' => count($overrideTargets[$o->id] ?? [])]) }}</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2">{{ $o->line?->componentItem->code ?? $o->componentItem?->code }} <span class="text-xs text-subtle">{{ $o->line?->componentItem->name ?? $o->componentItem?->name }}</span></td>
                                    <td class="px-4 py-2">
                                        @if ($o->removes_line)
                                            <span class="text-danger">{{ __('Not used') }}</span> <span class="text-xs text-subtle">{{ __('size column') }}</span>
                                        @elseif (! $o->line)
                                            <span class="text-success">{{ __('Extra component') }}</span>{{ $o->componentVariant ? ' · '.$o->componentVariant->label : '' }}
                                        @elseif ($o->componentItem || $o->componentVariant)
                                            {{ __('Use') }} {{ $o->componentItem?->code ?? $o->line->componentItem->code }}{{ $o->componentVariant ? ' '.$o->componentVariant->label : '' }}
                                        @else
                                            <span class="text-muted">{{ __('Other quantity') }}</span> <span class="text-xs text-subtle">{{ __('size column') }}</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2 text-end tabular">@if ($o->quantity !== null) @qty($o->quantity) <span class="text-xs text-subtle">{{ $unit }}</span> @else <span class="text-subtle">—</span> @endif</td>
                                    <td class="px-4 py-2 text-end tabular">{{ $o->wastage_percent !== null ? rtrim(rtrim((string) $o->wastage_percent, '0'), '.').'%' : '—' }}</td>
                                    <td class="px-4 py-2 text-end">
                                        @if ($editable)
                                            <button type="button" wire:click="removeOverride({{ $o->id }})" class="text-xs text-subtle hover:text-danger">{{ __('Remove') }}</button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>

        <x-card :title="__('Requirement preview')" :description="__('Required = quantity × component quantity ÷ output quantity × (1 + wastage %). Multi-level BOMs are expanded.')">
            <form wire:submit="explode" class="flex flex-wrap items-end gap-3">
<x-form-errors :for="['preview_quantity', 'preview_variant_id']" />
                <x-select :label="__('Variant')" wire:model="preview_variant_id" :options="$parentVariants" />
                <x-input :label="__('Quantity')" type="number" step="any" min="0" wire:model="preview_quantity" class="w-28" />
                <x-button type="submit" variant="secondary">{{ __('Calculate') }}</x-button>
            </form>
            @if ($previewError)
                <p class="mt-3 text-sm text-danger">{{ $previewError }}</p>
            @endif
            @if ($preview)
                <table class="mt-4 min-w-full text-sm">
                    <thead class="text-xs uppercase text-subtle"><tr><th class="py-1 text-start">{{ __('Component') }}</th><th class="py-1 text-end">{{ __('Required') }}</th><th class="py-1 text-start ps-2">{{ __('Stage') }}</th></tr></thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($preview as $row)
                            <tr>
                                <td class="py-1" style="padding-left: {{ ($row['level'] - 1) * 1.25 }}rem">
                                    {{ $row['label'] }}
                                    @if ($row['wastage'] > 0) <span class="text-xs text-subtle">(+@qty($row['wastage'])%)</span> @endif
                                    @if ($row['optional']) <x-badge>{{ __('optional') }}</x-badge> @endif
                                    @if ($row['has_bom']) <x-badge color="blue">{{ __('made') }}</x-badge> @endif
                                </td>
                                <td class="py-1 text-end tabular">@qty($row['quantity']) {{ $row['unit'] }}</td>
                                <td class="py-1 ps-2 text-subtle">{{ $row['stage'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </x-card>
    </div>

    <x-modal wire:model="showOverride" :title="__('Add override')" max-width="xl">
        <form wire:submit="saveOverride" id="override-form" class="grid gap-4">
<x-form-errors :for="['match', 'override_item_id', 'override_line_id', 'override_quantity', 'override_removes', 'override_variant_id', 'override_wastage']" />
            <x-select :label="__('Applies to')" wire:model="match" :options="$matchOptions" :placeholder="__('Choose…')" required :help="__('Variant-specific overrides win over attribute overrides.')" />
            <x-select :label="__('Change')" wire:model.live="override_line_id" :options="$savedLines->mapWithKeys(fn ($l) => [$l->id => 'Line: '.$l->componentItem->code.' '.$l->componentItem->name])->all()" :placeholder="__('Add an extra component')" />
            @if ($override_line_id)
                <x-checkbox wire:model.live="override_removes" :label="__('Remove this component for these variants')" />
            @endif
            @unless ($override_removes)
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-select label="{{ $override_line_id ? 'Replace component with' : 'Component' }}" wire:model.live="override_item_id" :options="$components" :placeholder="$override_line_id ? 'Keep component' : 'Choose…'" />
                    <x-select :label="__('Variant')" wire:model="override_variant_id" :options="$variantsByItem[(int) $override_item_id] ?? []" placeholder="—" />
                    <x-input :label="__('Quantity')" type="number" step="any" min="0" wire:model="override_quantity" :help="$override_line_id ? 'Empty = keep the line quantity.' : null" />
                    <x-input :label="__('Wastage %')" type="number" step="any" min="0" wire:model="override_wastage" :help="$override_line_id ? 'Empty = keep.' : null" />
                </div>
            @endunless
        </form>
        <x-slot:footer>
            <x-button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-button>
            <x-button type="submit" form="override-form">{{ __('Add override') }}</x-button>
        </x-slot:footer>
    </x-modal>
</div>
