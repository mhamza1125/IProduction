<div>
    <x-page-header :title="__('Cash and bank accounts')" :description="__('The Cash Book is permanent. Foreign-currency accounts keep their balance in that currency.')">
        @can('accounts.create')
            <x-button wire:click="create" icon="plus">{{ __('New account') }}</x-button>
        @endcan
    </x-page-header>

    <x-card :padding="false">
        <x-table :empty="__('No accounts.')">
            <x-slot:head>
                <x-table.th>{{ __('Account') }}</x-table.th><x-table.th>{{ __('Type') }}</x-table.th><x-table.th>{{ __('Bank details') }}</x-table.th><x-table.th>{{ __('Currency') }}</x-table.th>
                @if ($canSeeBalance) <x-table.th align="right">{{ __('Balance') }}</x-table.th> @endif
                <x-table.th>{{ __('Status') }}</x-table.th><x-table.th align="right"><span class="sr-only">{{ __('Actions') }}</span></x-table.th>
            </x-slot:head>
            @foreach ($accounts as $a)
                <tr wire:key="ma-{{ $a->id }}">
                    <x-table.td class="font-medium">{{ $a->name }} @if ($a->system_key)<x-badge color="blue">{{ __('Permanent') }}</x-badge>@endif <div class="font-mono text-xs text-subtle">{{ $a->glAccount->code }}</div></x-table.td>
                    <x-table.td>{{ $types[$a->type] }}</x-table.td>
                    <x-table.td class="text-xs text-subtle">{{ collect([$a->bank_name, $a->branch, $a->account_number, $a->iban])->filter()->implode(' · ') }}</x-table.td>
                    <x-table.td class="font-mono">{{ $a->currency_code }}</x-table.td>
                    @if ($canSeeBalance) <x-table.td align="right" class="font-semibold">@money($balances[$a->id], $a->currency_code)</x-table.td> @endif
                    <x-table.td><x-status :status="$a->is_active ? 'active' : 'inactive'" /></x-table.td>
                    <x-table.td align="right" class="whitespace-nowrap">
                        @if ($canSeeBalance)
                            @can('ledgers.view') <x-button variant="ghost" size="sm" :href="route('finance.ledgers', ['type' => 'account', 'id' => $a->id])">{{ __('Statement') }}</x-button> @endcan
                        @endif
                        @can('accounts.edit') <x-button variant="ghost" size="sm" wire:click="edit({{ $a->id }})">{{ __('Edit') }}</x-button> @endcan
                    </x-table.td>
                </tr>
            @endforeach
        </x-table>
    </x-card>

    <x-modal wire:model="showForm" :title="$editingId ? 'Edit account' : 'New account'" max-width="xl">
        <form wire:submit="save" id="acct-form" class="grid gap-4 sm:grid-cols-2">
<x-form-errors />
            <x-input :label="__('Name')" wire:model="name" required class="sm:col-span-2" />
            <x-select :label="__('Type')" wire:model="type" :options="$types" required />
            <x-select :label="__('Currency')" wire:model="currency_code" :options="$currencies" required />
            <x-input :label="__('Bank name')" wire:model="bank_name" />
            <x-input :label="__('Branch')" wire:model="branch" />
            <x-input :label="__('Account title')" wire:model="account_title" />
            <x-input :label="__('Account number')" wire:model="account_number" />
            <x-input :label="__('IBAN')" wire:model="iban" class="sm:col-span-2" />
            <x-checkbox wire:model="allow_overdraft" :label="__('Allow overdraft')" :help="__('Otherwise payments cannot exceed the balance.')" />
            <x-checkbox wire:model="is_active" :label="__('Active')" />
            <x-textarea :label="__('Notes')" wire:model="notes" rows="2" class="sm:col-span-2" />
        </form>
        <x-slot:footer>
            <x-button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-button>
            <x-button type="submit" form="acct-form">{{ __('Save') }}</x-button>
        </x-slot:footer>
    </x-modal>
</div>
