<div>
    <x-page-header :title="__('Settings')" :description="__('Extra fields on items, customers, vendors, employees, orders, invoices, deliveries and PTCs, without code. A field that is no longer needed is made inactive: it is hidden and its values are kept.')" />
    @include('core::settings-tabs')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <select wire:model.live="entity" aria-label="{{ __('Record type') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
            @foreach ($entities as $key => $label)<option value="{{ $key }}">{{ __($label) }}</option>@endforeach
        </select>
        @can('custom_fields.edit')<x-button icon="plus" wire:click="create">{{ __('New field') }}</x-button>@endcan
    </div>

    @if ($showForm)
        <form wire:submit="save" data-save-shortcut class="mb-6 max-w-4xl">
<x-form-errors />
            <x-card :title="$fieldId ? __('Edit field') : __('New field')">
                <div class="grid gap-4 sm:grid-cols-3">
                    <x-input :label="__('Label')" wire:model="field.label" required />
                    <x-input :label="__('Key')" wire:model="field.key" required :help="__('Used in imports (column cf_key) and templates.')" />
                    <x-select :label="__('Type')" wire:model.live="field.type" :options="$types" required />
                    @if (in_array($field['type'] ?? '', ['choice', 'multi_choice'], true))
                        <x-textarea :label="__('Choices (one per line)')" wire:model="optionsText" rows="4" class="sm:col-span-3" />
                    @endif
                    <x-input :label="__('Default value')" wire:model="field.default_value" />
                    <x-input :label="__('Help text')" wire:model="field.help" />
                    <x-input :label="__('Display order')" type="number" min="0" wire:model="field.sort_order" required />
                    <x-select :label="__('Only for users who may see')" wire:model="field.permission" :options="$permissions" :placeholder="__('Everyone with access to the record')" />
                    <div class="space-y-2 pt-6 sm:col-span-2">
                        <x-checkbox wire:model="field.is_required" :label="__('Required')" />
                        <x-checkbox wire:model="field.show_in_list" :label="__('Show as a column and filter in the list')" />
                        <x-checkbox wire:model="field.is_active" :label="__('Active')" />
                    </div>
                </div>
                <x-slot:footer>
                    <x-button type="button" variant="ghost" wire:click="$set('showForm', false)">{{ __('Cancel') }}</x-button>
                    <x-button type="submit">{{ __('Save') }}</x-button>
                </x-slot:footer>
            </x-card>
        </form>
    @endif

    <x-card :padding="false" class="max-w-4xl">
        <x-table :empty="__('No custom fields for this record type yet.')">
            <x-slot:head><x-table.th>{{ __('Label') }}</x-table.th><x-table.th>{{ __('Key') }}</x-table.th><x-table.th>{{ __('Type') }}</x-table.th><x-table.th>{{ __('Options') }}</x-table.th><x-table.th></x-table.th></x-slot:head>
            @foreach ($list as $f)
                <tr wire:key="cf-{{ $f->id }}">
                    <x-table.td>{{ $f->label }}@if (! $f->is_active) <x-badge>{{ __('inactive') }}</x-badge>@endif</x-table.td>
                    <x-table.td class="font-mono text-xs">{{ $f->key }}</x-table.td>
                    <x-table.td>{{ __($types[$f->type] ?? $f->type) }}</x-table.td>
                    <x-table.td class="text-xs text-muted">{{ collect([$f->is_required ? __('required') : null, $f->show_in_list ? __('in list') : null, $f->permission ? __('restricted') : null])->filter()->implode(' · ') }}</x-table.td>
                    <x-table.td align="right">@can('custom_fields.edit')<x-button size="sm" variant="ghost" wire:click="edit({{ $f->id }})">{{ __('Edit') }}</x-button>@endcan</x-table.td>
                </tr>
            @endforeach
        </x-table>
    </x-card>
</div>
