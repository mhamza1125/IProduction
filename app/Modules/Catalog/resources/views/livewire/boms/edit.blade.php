<div>
    <x-page-header :title="'BOM · '.$item->name.' · version '.$bom->version" :description="$item->code">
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

        <x-card :title="__('Components')" :padding="false">
            <div class="relative overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-sunken text-xs uppercase text-subtle">
                        <tr>
                            <th class="px-3 py-2 text-start">{{ __('Component') }}</th>
                            <th class="px-3 py-2 text-start">{{ __('Variant') }}</th>
                            <th class="px-3 py-2 text-end">{{ __('Base quantity') }}<div class="font-normal normal-case text-subtle">{{ __('0 = per variant only') }}</div></th>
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
                                    <select wire:model="lines.{{ $i }}.component_variant_id" @disabled(! $editable) aria-label="{{ __('Variant') }}" class="w-40 rounded-md border-0 py-1.5 text-sm ring-1 ring-line-strong bg-surface disabled:bg-hover disabled:text-subtle disabled:cursor-not-allowed">
                                        <option value="">{{ __('Any / by override') }}</option>
                                        @foreach ($variantsByItem[(int) $line['component_item_id']] ?? [] as $id => $label) <option value="{{ $id }}">{{ $label }}</option> @endforeach
                                    </select>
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
    </form>

    @if ($savedLines->isNotEmpty() && $variantCount > 1)
        <form class="mt-6" wire:key="bom-grid-{{ $gridBy }}-{{ $gridVersion }}"
              x-data="{ cells: @js($grid['cells']), from: {},
                        copy(to) { const f = this.from[to]; if (! f) return; for (const l in this.cells) { this.cells[l][to] = this.cells[l][f]; } this.from[to] = ''; },
                        clear(col) { for (const l in this.cells) { this.cells[l][col] = ''; } } }"
              x-on:submit.prevent="$wire.saveGrid(cells)" data-save-shortcut>
            <x-form-errors :for="['grid']" />
            <x-card :title="__('Variant quantities')" :description="__('Every cell starts with the base quantity. Type only what differs for a size or variant; leave a cell empty to use the base. Saved as variant overrides.')">
                <x-slot:actions>
                    <label class="flex items-center gap-2 text-sm text-muted">
                        {{ __('Columns') }}
                        <select wire:model.live="gridBy" class="rounded-md border-0 py-1.5 ps-3 pe-8 text-sm ring-1 ring-line-strong bg-surface text-fg">
                            @foreach ($gridModes as $k => $label) <option value="{{ $k }}">{{ $label }}</option> @endforeach
                        </select>
                    </label>
                </x-slot:actions>
                @unless ($editable)
                    <div class="mb-4 flex items-center justify-between gap-4 rounded-md bg-sunken px-4 py-2.5 text-sm text-muted">
                        <span class="min-w-0">{{ $bom->isDraft() ? __('You can view these quantities but not change them.') : __('This version is approved, so its quantities are locked. Make a new version to change them; this one stays in use until that one is approved.') }}</span>
                        @if (! $bom->isDraft() && auth()->user()?->can('boms.create'))
                            <x-button size="sm" variant="secondary" wire:click="newVersion" icon="plus" class="shrink-0">{{ __('New version') }}</x-button>
                        @endif
                    </div>
                @endunless
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-sunken text-xs uppercase text-subtle">
                            <tr>
                                <th class="px-3 py-2 text-start">{{ __('Component') }}</th>
                                <th class="px-3 py-2 text-end">{{ __('Base') }}</th>
                                @foreach ($gridColumns as $key => $label)
                                    <th class="px-2 py-2 text-center align-bottom">
                                        <div class="font-semibold text-fg normal-case">{{ $label }}</div>
                                        @if ($editable)
                                            <div class="mt-1 flex items-center justify-center gap-1 normal-case">
                                                <select x-model="from['{{ $key }}']" x-on:change="copy('{{ $key }}')" aria-label="{{ __('Copy column from') }}" class="w-20 rounded border-0 py-0.5 text-xs ring-1 ring-line bg-surface">
                                                    <option value="">{{ __('Copy…') }}</option>
                                                    @foreach ($gridColumns as $k2 => $l2) @if ($k2 !== $key) <option value="{{ $k2 }}">{{ $l2 }}</option> @endif @endforeach
                                                </select>
                                                <button type="button" x-on:click="clear('{{ $key }}')" class="text-xs text-subtle hover:text-danger" title="{{ __('Use the base for this column') }}">{{ __('Clear') }}</button>
                                            </div>
                                        @endif
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($savedLines as $line)
                                <tr wire:key="grid-line-{{ $line->id }}">
                                    <td class="px-3 py-2 whitespace-nowrap">{{ $line->componentItem->code }} <span class="text-muted">{{ $line->componentItem->name }}</span></td>
                                    <td class="px-3 py-2 text-end tabular whitespace-nowrap">@qty($line->quantity) <span class="text-subtle">{{ $units[$line->unit_id] ?? '' }}</span></td>
                                    @foreach ($gridColumns as $key => $label)
                                        <td class="px-2 py-1.5 text-center">
                                            @if ($grid['locked'][$line->id][$key] ?? false)
                                                <span class="text-xs text-warning" title="{{ __('Changed in the overrides list below (component or wastage).') }}">{{ __('see overrides') }}</span>
                                            @elseif ($editable)
                                                <template x-if="cells[{{ $line->id }}]['{{ $key }}'] === 'x'">
                                                    <button type="button" x-on:click="cells[{{ $line->id }}]['{{ $key }}'] = ''" class="rounded bg-sunken px-2 py-1 text-xs text-muted" title="{{ __('Select to use it again') }}">{{ __('Not used') }}</button>
                                                </template>
                                                <template x-if="cells[{{ $line->id }}]['{{ $key }}'] !== 'x'">
                                                    <span class="inline-flex items-center gap-1">
                                                        <input type="number" step="any" min="0" x-model="cells[{{ $line->id }}]['{{ $key }}']" placeholder="{{ \App\Support\Format::qty($line->quantity) }}"
                                                               aria-label="{{ $line->componentItem->code }} {{ $label }}"
                                                               x-bind:class="(cells[{{ $line->id }}]['{{ $key }}'] ?? '') !== '' ? 'bg-selected text-selected-fg font-semibold' : 'bg-surface'"
                                                               class="w-20 rounded-md border-0 py-1 text-end text-sm ring-1 ring-line-strong placeholder:italic placeholder:text-subtle">
                                                        <button type="button" x-on:click="cells[{{ $line->id }}]['{{ $key }}'] = 'x'" class="text-subtle hover:text-danger" title="{{ __('Not used for this column') }}" aria-label="{{ __('Not used for this column') }}"><x-icon name="x" class="size-3.5" /></button>
                                                    </span>
                                                </template>
                                            @else
                                                @php($v = $grid['cells'][$line->id][$key] ?? '')
                                                <span class="tabular {{ $v === '' ? 'italic text-subtle' : 'font-semibold' }}">{{ $v === 'x' ? __('Not used') : ($v === '' ? \App\Support\Format::qty($line->quantity) : \App\Support\Format::qty($v)) }}</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="px-4 py-2 text-xs text-subtle">{{ __('Numbers in italics are the base quantity; highlighted cells differ from it. A variant column beats a size or colour column. Save the components above before adding new ones here.') }}</p>
                @if ($editable)
                    <x-slot:footer>
                        <x-button type="submit" wire:loading.attr="disabled">{{ __('Save variant quantities') }}</x-button>
                    </x-slot:footer>
                @endif
            </x-card>
        </form>
    @else
        <x-card class="mt-6" :title="__('Variant quantities')" :description="__('Different quantities for each size or other variant.')">
            <p class="text-sm text-muted">
                @if ($savedLines->isEmpty())
                    {{ __('Add the components above and select Save; the grid then shows them here with one column per size or variant.') }}
                @else
                    {{ __('This item has only one variant, so there is nothing to vary. Give the item attributes such as Size (Catalog › Items, Attributes & combinations › Generate variants) to set quantities per size.') }}
                @endif
            </p>
        </x-card>
    @endif

    <div class="mt-6 grid gap-6 xl:grid-cols-2">
        <x-card :title="__('Variant overrides')" :description="__('Changes for some variants only, e.g. more leather for Large or red thread for Red.')">
            @if ($editable)
                <x-slot:actions><x-button size="sm" variant="secondary" wire:click="openOverride" icon="plus">{{ __('Add') }}</x-button></x-slot:actions>
            @endif
            <ul class="divide-y divide-line text-sm">
                @forelse ($overrides as $o)
                    <li class="flex items-start justify-between gap-3 py-2" wire:key="o-{{ $o->id }}">
                        <span>
                            <span class="font-medium">{{ $o->matchVariant ? 'Only '.$o->matchVariant->label : 'All '.$o->matchAttributeValue?->attribute->name.' = '.$o->matchAttributeValue?->value }}:</span>
                            @if ($o->removes_line)
                                {{ __('remove') }} {{ $o->line?->componentItem->code }}
                            @elseif ($o->line)
                                {{ $o->line->componentItem->code }} →
                                {{ $o->componentItem ? $o->componentItem->code : '' }}{{ $o->componentVariant ? ' '.$o->componentVariant->label : '' }}
                                {{ $o->quantity !== null ? 'qty '.\App\Support\Format::qty($o->quantity) : '' }}
                                {{ $o->wastage_percent !== null ? 'wastage '.$o->wastage_percent.'%' : '' }}
                            @else
                                {{ __('add') }} {{ $o->componentItem?->code }}{{ $o->componentVariant ? ' '.$o->componentVariant->label : '' }} × @qty($o->quantity)
                            @endif
                        </span>
                        @if ($editable)
                            <button type="button" wire:click="removeOverride({{ $o->id }})" class="text-xs text-subtle hover:text-danger">{{ __('Remove') }}</button>
                        @endif
                    </li>
                @empty
                    <li class="py-2 text-subtle">{{ __('No overrides.') }}</li>
                @endforelse
            </ul>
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
