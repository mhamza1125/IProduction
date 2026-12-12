<div>
    <x-page-header :title="__('Bank file layouts')" :description="__('The salary transfer file each bank accepts: choose the columns, their order and headers, and the date and amount formats. Use it from a posted payroll.')">
        @can('bank_file_templates.create')<x-button icon="plus" wire:click="create">{{ __('New layout') }}</x-button>@endcan
    </x-page-header>

    <x-card :padding="false" class="mb-6">
        <x-table :empty="__('No layouts yet.')">
            <x-slot:head><x-table.th>{{ __('Name') }}</x-table.th><x-table.th>{{ __('For bank') }}</x-table.th><x-table.th>{{ __('Format') }}</x-table.th><x-table.th>{{ __('Columns') }}</x-table.th><x-table.th></x-table.th></x-slot:head>
            @foreach ($templates as $t)
                <tr wire:key="bft-{{ $t->id }}">
                    <x-table.td>{{ $t->name }}@if (! $t->is_active) <x-badge>{{ __('inactive') }}</x-badge>@endif</x-table.td>
                    <x-table.td>{{ $t->bank_match ?: __('Any bank') }}</x-table.td>
                    <x-table.td>{{ strtoupper($t->format) }}</x-table.td>
                    <x-table.td class="text-xs text-muted">{{ collect($t->columns)->pluck('header')->implode(' · ') }}</x-table.td>
                    <x-table.td align="right">
                        @can('bank_file_templates.edit')
                            <x-button size="sm" variant="ghost" wire:click="edit({{ $t->id }})">{{ __('Edit') }}</x-button>
                        @endcan
                        @can('bank_file_templates.delete')
                            <x-button size="sm" variant="ghost" wire:click="delete({{ $t->id }})" wire:confirm="{{ __('Delete this layout?') }}">{{ __('Delete') }}</x-button>
                        @endcan
                    </x-table.td>
                </tr>
            @endforeach
        </x-table>
    </x-card>

    @if ($showForm)
        <form wire:submit="save" data-save-shortcut>
<x-form-errors />
            <x-card :title="__('Layout')">
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <x-input :label="__('Name')" wire:model="template.name" required class="lg:col-span-2" />
                    <x-input :label="__('For employees banking with')" wire:model="template.bank_match" :help="__('Part of the bank name, e.g. Meezan. Empty = any bank.')" class="lg:col-span-2" />
                    <x-select :label="__('File type')" wire:model="template.format" :options="['csv' => 'CSV', 'xlsx' => 'Excel (xlsx)']" />
                    <x-select :label="__('Delimiter (CSV)')" wire:model="template.delimiter" :options="\App\Modules\Payroll\Models\BankFileTemplate::DELIMITERS" />
                    <x-select :label="__('Date format')" wire:model="template.date_format" :options="\App\Modules\Payroll\Models\BankFileTemplate::DATE_FORMATS" />
                    <x-select :label="__('Amount')" wire:model="template.amount_decimals" :options="['2' => '1234.50', '0' => '1235']" />
                    <x-select :label="__('Decimal mark')" wire:model="template.decimal_mark" :options="['.' => '1234.50', ',' => '1234,50']" />
                    <x-input :label="__('Narration')" wire:model="template.narration" :help="__('{month} and {run} are filled in.')" class="lg:col-span-2" />
                    <div class="space-y-2 pt-6"><x-checkbox wire:model="template.include_header" :label="__('First row has the headers')" /><x-checkbox wire:model="template.is_active" :label="__('Active')" /></div>
                </div>
                <table class="mt-6 w-full text-sm">
                    <thead><tr class="text-xs text-subtle"><th class="py-1 text-start">#</th><th class="text-start">{{ __('Field') }}</th><th class="text-start">{{ __('Header') }}</th><th class="text-start">{{ __('Fixed text') }}</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($columns as $i => $c)
                            <tr wire:key="col-{{ $i }}">
                                <td class="py-1 pe-2 text-subtle">{{ $i + 1 }}</td>
                                <td class="pe-2"><select wire:model="columns.{{ $i }}.field" aria-label="{{ __('Field') }}" class="w-full rounded-md border-0 bg-surface py-1.5 text-sm ring-1 ring-line-strong">@foreach (\App\Modules\Payroll\Models\BankFileTemplate::FIELDS as $k => $label)<option value="{{ $k }}">{{ __($label) }}</option>@endforeach</select></td>
                                <td class="pe-2"><input wire:model="columns.{{ $i }}.header" aria-label="{{ __('Header') }}" class="w-full rounded-md border-0 bg-surface py-1.5 text-sm ring-1 ring-line-strong"></td>
                                <td class="pe-2"><input wire:model="columns.{{ $i }}.value" aria-label="{{ __('Fixed text') }}" class="w-full rounded-md border-0 bg-surface py-1.5 text-sm ring-1 ring-line-strong"></td>
                                <td class="whitespace-nowrap">
                                    <x-button size="sm" variant="ghost" wire:click="moveColumn({{ $i }}, -1)">↑</x-button>
                                    <x-button size="sm" variant="ghost" wire:click="moveColumn({{ $i }}, 1)">↓</x-button>
                                    <x-button size="sm" variant="ghost" icon="trash" wire:click="removeColumn({{ $i }})">{{ __('Remove') }}</x-button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <x-slot:footer>
                    <x-button type="button" variant="secondary" icon="plus" wire:click="addColumn" class="me-auto">{{ __('Add column') }}</x-button>
                    <x-button type="button" variant="ghost" wire:click="$set('showForm', false)">{{ __('Cancel') }}</x-button>
                    <x-button type="submit">{{ __('Save') }}</x-button>
                </x-slot:footer>
            </x-card>
        </form>
    @endif
</div>
