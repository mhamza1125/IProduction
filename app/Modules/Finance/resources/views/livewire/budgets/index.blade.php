<div>
    <x-page-header :title="__('Budgets')" :description="__('Budget versions per fiscal year, by account and month. One version per year is active: Budget vs actual and the budget check use it.')">
        @can('budgets.create')<x-button icon="plus" wire:click="create">{{ __('New budget') }}</x-button>@endcan
    </x-page-header>

    @if ($showForm)
        <form wire:submit="save" class="mb-6 max-w-3xl">
<x-form-errors />
            <x-card :title="$copyFrom ? __('New version from a copy') : __('New budget')">
                <div class="grid gap-4 sm:grid-cols-3">
                    <x-input :label="__('Code')" wire:model="code" required :help="__('Used in the import file, e.g. FY27-ORIGINAL.')" />
                    <x-input :label="__('Name')" wire:model="name" required />
                    @unless ($copyFrom)
                        <x-date-input :label="__('Any date in the fiscal year')" wire:model="year_date" required />
                    @endunless
                </div>
                <x-slot:footer>
                    <x-button type="button" variant="ghost" wire:click="$set('showForm', false)">{{ __('Cancel') }}</x-button>
                    <x-button type="submit">{{ __('Create') }}</x-button>
                </x-slot:footer>
            </x-card>
        </form>
    @endif

    <x-card :padding="false" class="mb-6">
        <x-table.toolbar :placeholder="__('Search code or name…')" />
        <x-table :empty="__('No budgets yet.')">
            <x-slot:head>
                <x-table.th sortable="code" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Code') }}</x-table.th><x-table.th>{{ __('Name') }}</x-table.th>
                <x-table.th sortable="year_start" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Fiscal year from') }}</x-table.th>
                <x-table.th align="right">{{ __('Lines') }}</x-table.th><x-table.th>{{ __('Status') }}</x-table.th><x-table.th></x-table.th>
            </x-slot:head>
            @foreach ($budgets as $b)
                <tr wire:key="bud-{{ $b->id }}">
                    <x-table.td class="font-mono"><a href="{{ route('finance.budgets.edit', $b) }}" wire:navigate class="text-link hover:underline">{{ $b->code }}</a></x-table.td>
                    <x-table.td>{{ $b->name }}</x-table.td>
                    <x-table.td>@date($b->year_start)</x-table.td>
                    <x-table.td align="right">{{ $b->lines_count }}</x-table.td>
                    <x-table.td>@if ($b->is_active)<x-badge color="green">{{ __('Active') }}</x-badge>@else<span class="text-xs text-subtle">{{ __('Other version') }}</span>@endif</x-table.td>
                    <x-table.td align="right">
                        @if (! $b->is_active)
                            @can('budgets.edit')<x-button size="sm" variant="ghost" wire:click="activate({{ $b->id }})">{{ __('Make active') }}</x-button>@endcan
                            @can('budgets.delete')<x-button size="sm" variant="ghost" wire:click="delete({{ $b->id }})" wire:confirm="{{ __('Delete this budget version?') }}">{{ __('Delete') }}</x-button>@endcan
                        @endif
                        @can('budgets.create')<x-button size="sm" variant="ghost" wire:click="create({{ $b->id }})">{{ __('New version') }}</x-button>@endcan
                    </x-table.td>
                </tr>
            @endforeach
        </x-table>
        @if ($budgets->hasPages())<div class="border-t border-line px-4 py-3">{{ $budgets->links() }}</div>@endif
    </x-card>

    @can('budgets.edit')
        <form wire:submit="saveControl" class="max-w-3xl">
<x-form-errors :for="['control', 'purchase_account_id']" />
            <x-card :title="__('Budget check')" :description="__('When an expense, expense payment or purchase order would take its account over the active budget to date: warn, or let only a user with Budget override approve it.')">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-select :label="__('Check')" wire:model="control" :options="$modes" />
                    <x-select :label="__('Purchase orders count against')" wire:model="purchase_account_id" :options="$accounts" :placeholder="__('Not checked')" />
                </div>
                <x-slot:footer><x-button type="submit">{{ __('Save') }}</x-button></x-slot:footer>
            </x-card>
        </form>
    @endcan
</div>
