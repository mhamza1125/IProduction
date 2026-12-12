<div>
    <x-page-header :title="$budget->code" :description="__('Fiscal year from :date. Amounts in :currency, positive in the account\'s usual direction (expenses as spending, income as earning).', ['date' => \App\Support\Format::date($budget->year_start), 'currency' => base_currency()])">
        @can('imports.view')
            <x-button variant="secondary" :href="route('core.imports', ['type' => 'budget_lines'])" icon="arrow-down-tray">{{ __('Import from Excel') }}</x-button>
        @endcan
        @can('reports.view')
            <x-button variant="secondary" :href="route('reports.show', ['key' => 'budget-vs-actual', 'f' => ['budget' => $budget->id]])">{{ __('Budget vs actual') }}</x-button>
        @endcan
    </x-page-header>

    <form wire:submit="save" data-save-shortcut class="space-y-4">
<x-form-errors />
        <x-card class="max-w-xl">
            <x-input :label="__('Name')" wire:model="name" required />
        </x-card>
        <x-card :padding="false">
            <div class="relative overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-sunken text-xs uppercase text-subtle">
                        <tr>
                            <th class="px-2 py-2 text-start">{{ __('Account') }}</th>
                            @if ($dim1->isNotEmpty())<th class="px-2 py-2 text-start">{{ __('Dim. 1') }}</th>@endif
                            @if ($dim2->isNotEmpty())<th class="px-2 py-2 text-start">{{ __('Dim. 2') }}</th>@endif
                            @foreach ($months as $label)<th class="px-1 py-2 text-end">{{ $label }}</th>@endforeach
                            <th class="px-2 py-2 text-end">{{ __('Year') }}</th><th></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($rows as $i => $row)
                            <tr wire:key="bl-{{ $i }}" class="align-top">
                                <td class="px-2 py-1">
                                    <select wire:model="rows.{{ $i }}.account_id" aria-label="{{ __('Account') }}" class="w-56 rounded-md border-0 bg-surface py-1 text-sm ring-1 ring-line-strong"><option value="">{{ __('Choose…') }}</option>@foreach ($accounts as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
                                    @error("rows.$i.account_id")<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                                </td>
                                @if ($dim1->isNotEmpty())<td class="px-2 py-1"><select wire:model="rows.{{ $i }}.dimension1_id" aria-label="{{ __('Dimension 1') }}" class="w-24 rounded-md border-0 bg-surface py-1 text-sm ring-1 ring-line-strong"><option value="">—</option>@foreach ($dim1 as $id => $c)<option value="{{ $id }}">{{ $c }}</option>@endforeach</select></td>@endif
                                @if ($dim2->isNotEmpty())<td class="px-2 py-1"><select wire:model="rows.{{ $i }}.dimension2_id" aria-label="{{ __('Dimension 2') }}" class="w-24 rounded-md border-0 bg-surface py-1 text-sm ring-1 ring-line-strong"><option value="">—</option>@foreach ($dim2 as $id => $c)<option value="{{ $id }}">{{ $c }}</option>@endforeach</select></td>@endif
                                @foreach ($months as $m => $label)
                                    <td class="px-1 py-1"><input type="number" step="any" min="0" wire:model="rows.{{ $i }}.{{ $m }}" aria-label="{{ $label }}" class="w-24 rounded-md border-0 bg-surface py-1 text-end text-sm ring-1 ring-line-strong">@error("rows.$i.$m")<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror</td>
                                @endforeach
                                <td class="px-2 py-1 text-end tabular">{{ \App\Support\Format::money(\App\Support\Decimal::sum(array_map(fn ($m) => is_numeric($row[$m] ?? null) ? (string) $row[$m] : '0', array_keys($months)))) }}</td>
                                <td class="whitespace-nowrap px-2 py-1 text-end">
                                    <button type="button" wire:click="spread({{ $i }})" class="text-xs text-link hover:underline" title="{{ __('Type the yearly total in the first month, then spread it over the year.') }}">{{ __('Spread') }}</button>
                                    <button type="button" wire:click="removeRow({{ $i }})" class="p-1 text-subtle hover:text-danger" aria-label="{{ __('Remove') }}"><x-icon name="trash" class="size-4" /></button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @error('rows')<p class="px-4 py-2 text-sm text-danger">{{ $message }}</p>@enderror
            <x-slot:footer>
                <x-button type="button" variant="secondary" size="sm" icon="plus" wire:click="addRow" class="me-auto">{{ __('Add line') }}</x-button>
                <span class="text-sm font-semibold">{{ __('Total') }} {{ base_currency() }} {{ \App\Support\Format::money($total) }}</span>
                <x-button variant="secondary" :href="route('finance.budgets.index')">{{ __('Back') }}</x-button>
                @can('budgets.edit')<x-button type="submit">{{ __('Save') }}</x-button>@endcan
            </x-slot:footer>
        </x-card>
    </form>
</div>
