<div>
    <x-page-header :title="__('Settings')" :description="__('Layouts for printing documents, without code: logo, header and footer text, which fields and columns appear, terms and signatures. Pick a template when printing; the default one is used otherwise.')" />
    @include('core::settings-tabs')

    <div class="mb-4 flex flex-wrap items-end gap-2">
        <select wire:model.live="type" aria-label="{{ __('Document') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
            @foreach ($types as $key => $label)<option value="{{ $key }}">{{ __($label) }}</option>@endforeach
        </select>
        @can('print_templates.edit')
            <x-button icon="plus" wire:click="create">{{ __('New template') }}</x-button>
            <form wire:submit="importFile" class="flex items-end gap-2">
                <input type="file" wire:model="file" accept=".json,application/json" aria-label="{{ __('Template file') }}" class="text-sm">
                <x-button type="submit" variant="secondary">{{ __('Import') }}</x-button>
                @error('file')<p class="text-xs text-danger">{{ $message }}</p>@enderror
            </form>
        @endcan
    </div>

    <x-card :padding="false" class="mb-6 max-w-4xl">
        <x-table :empty="__('No templates for this document: the standard layout is printed.')">
            <x-slot:head><x-table.th>{{ __('Name') }}</x-table.th><x-table.th>{{ __('Paper') }}</x-table.th><x-table.th></x-table.th></x-slot:head>
            @foreach ($list as $t)
                <tr wire:key="pt-{{ $t->id }}">
                    <x-table.td>{{ $t->name }}@if ($t->is_default) <x-badge color="green">{{ __('default') }}</x-badge>@endif</x-table.td>
                    <x-table.td>{{ strtoupper($t->settings['paper'] ?? 'a4') }} · {{ __($t->settings['orientation'] ?? 'portrait') }}</x-table.td>
                    <x-table.td align="right">
                        <a href="{{ route('core.print-templates.export', $t) }}" class="me-2 text-xs text-link hover:underline">{{ __('Export') }}</a>
                        @can('print_templates.edit')
                            <x-button size="sm" variant="ghost" wire:click="edit({{ $t->id }})">{{ __('Edit') }}</x-button>
                            <x-button size="sm" variant="ghost" wire:click="remove({{ $t->id }})" wire:confirm="{{ __('Delete this template?') }}">{{ __('Delete') }}</x-button>
                        @endcan
                    </x-table.td>
                </tr>
            @endforeach
        </x-table>
    </x-card>

    @if ($editing)
        <div class="grid gap-6 xl:grid-cols-2">
            <form wire:submit="save" data-save-shortcut>
<x-form-errors />
                <x-card :title="$templateId ? __('Edit template') : __('New template')">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-input :label="__('Name')" wire:model="name" required />
                        <div class="pt-6"><x-checkbox wire:model="isDefault" :label="__('Default for this document')" /></div>
                        <x-select :label="__('Paper')" wire:model.live="settings.paper" :options="$papers" />
                        <x-select :label="__('Orientation')" wire:model.live="settings.orientation" :options="['portrait' => __('Portrait'), 'landscape' => __('Landscape')]" />
                        <x-input :label="__('Font size (px)')" type="number" min="7" max="14" wire:model.live.debounce.500ms="settings.font_size" />
                        <x-select :label="__('Logo')" wire:model.live="settings.logo" :options="$logos" />
                        <x-textarea :label="__('Header text')" wire:model.live.debounce.700ms="settings.header_text" rows="2" />
                        <x-textarea :label="__('Footer text')" wire:model.live.debounce.700ms="settings.footer_text" rows="2" />
                    </div>
                    <p class="mt-4 text-sm font-medium">{{ __('Header fields') }}</p>
                    <div class="mt-1 grid gap-1 sm:grid-cols-3">
                        @foreach ($fieldOptions as $key => $label)
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model.live="settings.fields" value="{{ $key }}" class="size-4 rounded border-line-strong bg-surface"> {{ __($label) }}</label>
                        @endforeach
                    </div>
                    @if ($customOptions !== [])
                        <p class="mt-4 text-sm font-medium">{{ __('Custom fields') }}</p>
                        <div class="mt-1 grid gap-1 sm:grid-cols-3">
                            @foreach ($customOptions as $key => $label)
                                <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model.live="settings.custom_fields" value="{{ $key }}" class="size-4 rounded border-line-strong bg-surface"> {{ $label }}</label>
                            @endforeach
                        </div>
                    @endif
                    <p class="mt-4 text-sm font-medium">{{ __('Line columns (ticked ones print, in this order)') }}</p>
                    <div class="mt-1 space-y-1">
                        @foreach ($settings['columns'] ?? [] as $col)
                            <div class="flex items-center gap-2 text-sm" wire:key="col-{{ $col }}">
                                <input type="checkbox" wire:model.live="settings.columns" value="{{ $col }}" class="size-4 rounded border-line-strong bg-surface" checked> {{ __($columnOptions[$col] ?? $col) }}
                                <button type="button" wire:click="moveColumn('{{ $col }}', -1)" class="text-xs text-link">↑</button>
                                <button type="button" wire:click="moveColumn('{{ $col }}', 1)" class="text-xs text-link">↓</button>
                            </div>
                        @endforeach
                        @foreach (array_diff_key($columnOptions, array_flip($settings['columns'] ?? [])) as $key => $label)
                            <label class="flex items-center gap-2 text-sm text-muted"><input type="checkbox" wire:model.live="settings.columns" value="{{ $key }}" class="size-4 rounded border-line-strong bg-surface"> {{ __($label) }}</label>
                        @endforeach
                    </div>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        <x-checkbox wire:model.live="settings.show_totals" :label="__('Show totals')" />
                        <x-textarea :label="__('Signature blocks (one per line, up to 4)')" wire:model.live.debounce.700ms="signaturesText" rows="3" />
                        <x-textarea :label="__('Terms and conditions')" wire:model.live.debounce.700ms="settings.terms" rows="4" class="sm:col-span-2" />
                    </div>
                    <x-slot:footer>
                        <x-button type="button" variant="ghost" wire:click="$set('editing', false)">{{ __('Cancel') }}</x-button>
                        <x-button type="submit">{{ __('Save') }}</x-button>
                    </x-slot:footer>
                </x-card>
            </form>
            <x-card :title="__('Preview with sample data')" :padding="false">
                <iframe src="{{ $previewUrl }}" title="{{ __('Preview') }}" class="h-[48rem] w-full rounded-b-lg"></iframe>
            </x-card>
        </div>
    @endif
</div>
