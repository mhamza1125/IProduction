<div>
    <x-page-header :title="__('Chart of accounts')" :description="__('Groups add up the accounts under them and take no postings. System accounts are used by automatic postings and cannot be deleted or change type. Control accounts need a customer, vendor, employee or contractor on every line.')">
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
                @if ($tree)
                    <x-table.th>{{ __('Code') }}</x-table.th>
                    <x-table.th>{{ __('Name') }}</x-table.th>
                    <x-table.th>{{ __('Type') }}</x-table.th>
                    @if ($showBalances) <x-table.th align="right">{{ __('Balance') }}</x-table.th> @endif
                @else
                    <x-table.th sortable="code" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Code') }}</x-table.th>
                    <x-table.th sortable="name" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Name') }}</x-table.th>
                    <x-table.th sortable="type" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Type') }}</x-table.th>
                    <x-table.th>{{ __('Parent') }}</x-table.th>
                @endif
                <x-table.th>{{ __('Status') }}</x-table.th>
                <x-table.th align="right"><span class="sr-only">{{ __('Actions') }}</span></x-table.th>
            </x-slot:head>
            @foreach ($tree ? $rows : $accounts->map(fn ($a) => ['account' => $a, 'depth' => 0]) as $row)
                @php($account = $row['account'])
                <tr wire:key="a-{{ $account->id }}" @class(['bg-sunken' => $tree && $account->is_group])>
                    <x-table.td class="font-mono">{{ $account->code }}</x-table.td>
                    <x-table.td @class(['font-semibold' => $account->is_group, 'font-medium' => ! $account->is_group])>
                        <span style="padding-inline-start: {{ $row['depth'] * 1.25 }}rem">{{ $account->name }}</span>
                        @if ($account->is_group) <x-badge color="zinc" class="ms-1">{{ __('Group') }}</x-badge> @endif
                        @if ($account->is_control) <x-badge color="amber" class="ms-1">{{ __('Control') }}</x-badge> @endif
                        @if ($account->system_key) <x-badge color="blue" class="ms-1">{{ __('System') }}</x-badge> @endif
                    </x-table.td>
                    <x-table.td>{{ $types[$account->type] ?? $account->type }}</x-table.td>
                    @if ($tree)
                        @if ($showBalances)
                            <x-table.td align="right" @class(['tabular-nums', 'font-semibold' => $account->is_group])>
                                @isset($totals[$account->id]['balance']) @money($totals[$account->id]['balance'], base_currency()) @endisset
                            </x-table.td>
                        @endif
                    @else
                        <x-table.td class="text-subtle">{{ $account->parent?->code }}</x-table.td>
                    @endif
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
        @if (! $tree && $accounts->hasPages())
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
            <x-select :label="__('Under group')" wire:model="parent_id" :options="$parents" :placeholder="__('Top level')" class="sm:col-span-2" :help="__('Groups of the same type. Only accounts that are not groups take postings.')" />
            <x-checkbox wire:model="is_group" :label="__('Group account (a heading that adds up the accounts under it)')" class="sm:col-span-2" />
            <x-textarea :label="__('Description')" wire:model="description" rows="2" class="sm:col-span-2" />
            <x-checkbox wire:model="is_active" :label="__('Active')" class="sm:col-span-2" />
        </form>
        <x-slot:footer>
            <x-button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-button>
            <x-button type="submit" form="account-form">{{ __('Save') }}</x-button>
        </x-slot:footer>
    </x-modal>
</div>
