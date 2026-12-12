<div>
    <x-page-header :title="__('Chart of accounts')" :description="__('Accounts marked System are used by automatic postings and cannot be deleted or change type.')">
        @can('chart_of_accounts.create')
            <x-button wire:click="create" icon="plus">{{ __('New account') }}</x-button>
        @endcan
    </x-page-header>

    <x-card :padding="false">
        <x-table.toolbar :placeholder="__('Search code or name…')" :export="auth()->user()->can('chart_of_accounts.export')">
            <select wire:model.live="type" aria-label="{{ __('Type') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="">{{ __('All types') }}</option>
                @foreach ($types as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
            </select>
        </x-table.toolbar>

        <x-table>
            <x-slot:head>
                <x-table.th sortable="code" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Code') }}</x-table.th>
                <x-table.th sortable="name" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Name') }}</x-table.th>
                <x-table.th sortable="type" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Type') }}</x-table.th>
                <x-table.th>{{ __('Parent') }}</x-table.th>
                <x-table.th>{{ __('Status') }}</x-table.th>
                <x-table.th align="right"><span class="sr-only">{{ __('Actions') }}</span></x-table.th>
            </x-slot:head>
            @foreach ($accounts as $account)
                <tr wire:key="a-{{ $account->id }}">
                    <x-table.td class="font-mono">{{ $account->code }}</x-table.td>
                    <x-table.td class="font-medium">
                        {{ $account->name }}
                        @if ($account->system_key) <x-badge color="blue" class="ms-1">{{ __('System') }}</x-badge> @endif
                    </x-table.td>
                    <x-table.td>{{ $types[$account->type] ?? $account->type }}</x-table.td>
                    <x-table.td class="text-subtle">{{ $account->parent?->code }}</x-table.td>
                    <x-table.td><x-status :status="$account->is_active ? 'active' : 'inactive'" /></x-table.td>
                    <x-table.td align="right" class="whitespace-nowrap">
                        @can('chart_of_accounts.edit')
                            <x-button variant="ghost" size="sm" wire:click="edit({{ $account->id }})">{{ __('Edit') }}</x-button>
                        @endcan
                        @if (! $account->system_key)
                            @can('chart_of_accounts.delete')
                                <x-button variant="ghost" size="sm" wire:click="delete({{ $account->id }})" wire:confirm="Delete {{ $account->code }} {{ $account->name }}?">{{ __('Delete') }}</x-button>
                            @endcan
                        @endif
                    </x-table.td>
                </tr>
            @endforeach
        </x-table>
        @if ($accounts->hasPages())
            <div class="border-t border-line px-4 py-3">{{ $accounts->links() }}</div>
        @endif
    </x-card>

    <x-modal wire:model="showForm" :title="$editingId ? 'Edit account' : 'New account'">
        <form wire:submit="save" id="account-form" class="grid gap-4 sm:grid-cols-2">
<x-form-errors />
            <x-input :label="__('Code')" wire:model="code" required />
            <x-select :label="__('Type')" wire:model.live="accountType" :options="$types" required />
            @if (in_array($accountType, ['asset', 'liability', 'clearing'], true))
                <x-select :label="__('Balance sheet')" wire:model="term" :options="\App\Modules\Finance\Models\GlAccount::TERMS" required :help="__('Non-current: fixed assets and long-term loans (due after 12 months).')" />
            @endif
            <x-input :label="__('Name')" wire:model="name" required class="sm:col-span-2" />
            <x-select :label="__('Parent account')" wire:model="parent_id" :options="$parents" :placeholder="__('None')" class="sm:col-span-2" />
            <x-textarea :label="__('Description')" wire:model="description" rows="2" class="sm:col-span-2" />
            <x-checkbox wire:model="is_active" :label="__('Active')" class="sm:col-span-2" />
        </form>
        <x-slot:footer>
            <x-button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-button>
            <x-button type="submit" form="account-form">{{ __('Save') }}</x-button>
        </x-slot:footer>
    </x-modal>
</div>
