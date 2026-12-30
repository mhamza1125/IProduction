<div>
    <x-page-header :title="$heading" :description="$moneyMode
        ? ($amountField === 'credit' ? __('Money received into one cash or bank account from any source, spread over lines. It posts as a cash or bank receipt voucher (CRV / BRV).') : __('Money paid out of one cash or bank account, spread over lines. It posts as a cash or bank payment voucher (CPV / BPV).'))
        : __('A manual debit and credit entry. It must balance. Tag a party to put the line on their ledger; a debit to an employee can be marked to deduct from payroll.')" />
    <form wire:submit="save" data-save-shortcut class="space-y-6">
<x-form-errors />
        <x-card>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <x-date-input :label="__('Date')" wire:model="voucher_date" required />
                <x-select :label="__('Currency')" wire:model.live="currency_code" :options="$currencies" />
                <x-input :label="__('Description')" wire:model="description" required class="lg:col-span-2" />
                @if ($moneyMode)
                    <x-select :label="$amountField === 'credit' ? __('Received into') : __('Paid from')" wire:model="money_account_id" :options="$moneyAccounts" :placeholder="__('Choose…')" required class="lg:col-span-2" />
                @endif
            </div>
        </x-card>
        <x-card :title="__('Lines')" :padding="false">
            <x-table>
                <x-slot:head><x-table.th>{{ __('Account') }}</x-table.th><x-table.th>{{ __('Party') }}</x-table.th>@if ($moneyMode)<x-table.th align="right">{{ __('Amount') }}</x-table.th>@else<x-table.th align="right">{{ __('Debit') }}</x-table.th><x-table.th align="right">{{ __('Credit') }}</x-table.th>@endif<x-table.th>{{ __('Memo') }}</x-table.th>@foreach ($dimensions as $dim)<x-table.th>{{ $dim->name }}</x-table.th>@endforeach<x-table.th>{{ __('Payroll') }}</x-table.th><x-table.th></x-table.th></x-slot:head>
                @foreach ($lines as $i => $l)
                    <tr wire:key="jl-{{ $i }}">
                        <x-table.td><x-select wire:model="lines.{{ $i }}.account" :options="$accounts" :placeholder="__('Choose…')" aria-label="{{ __('Account') }}" /></x-table.td>
                        <x-table.td><x-select wire:model="lines.{{ $i }}.party" :options="$parties" placeholder="—" aria-label="{{ __('Party') }}" /></x-table.td>
                        @if ($moneyMode)
                            <x-table.td><x-input type="number" step="any" min="0" wire:model.blur="lines.{{ $i }}.{{ $amountField }}" aria-label="{{ __('Amount') }}" /></x-table.td>
                        @else
                            <x-table.td><x-input type="number" step="any" min="0" wire:model.blur="lines.{{ $i }}.debit" aria-label="{{ __('Debit') }}" /></x-table.td>
                            <x-table.td><x-input type="number" step="any" min="0" wire:model.blur="lines.{{ $i }}.credit" aria-label="{{ __('Credit') }}" /></x-table.td>
                        @endif
                        <x-table.td><x-input wire:model="lines.{{ $i }}.memo" aria-label="{{ __('Memo') }}" /></x-table.td>
                        @foreach ($dimensions as $slot => $dim)
                            <x-table.td><x-select wire:model="lines.{{ $i }}.dimension{{ $slot }}_id" :options="app(\App\Modules\Finance\Services\Dimensions::class)->options($slot)" placeholder="—" aria-label="{{ $dim->name }}" /></x-table.td>
                        @endforeach
                        <x-table.td><input type="checkbox" wire:model="lines.{{ $i }}.deduct_from_payroll" aria-label="{{ __('Deduct from payroll') }}" class="size-4 rounded border-line-strong bg-surface text-brand-600"></x-table.td>
                        <x-table.td><x-button size="sm" variant="ghost" icon="trash" wire:click="removeLine({{ $i }})" aria-label="{{ __('Remove line') }}" /></x-table.td>
                    </tr>
                @endforeach
                @if ($moneyMode)
                    <tr class="font-semibold"><x-table.td colspan="2">{{ __('Total') }}</x-table.td><x-table.td align="right">@money($amountField === 'credit' ? $credits : $debits)</x-table.td><x-table.td colspan="3"></x-table.td></tr>
                @else
                    <tr @class(['font-semibold', 'text-danger' => \App\Support\Decimal::compare($debits, $credits) !== 0])><x-table.td colspan="2">{{ __('Totals') }}</x-table.td><x-table.td align="right">@money($debits)</x-table.td><x-table.td align="right">@money($credits)</x-table.td><x-table.td colspan="3">{{ \App\Support\Decimal::compare($debits, $credits) !== 0 ? __('Not balanced') : '' }}</x-table.td></tr>
                @endif
            </x-table>
            <div class="border-t border-line p-3"><x-button size="sm" variant="secondary" icon="plus" wire:click="addLine">{{ __('Add line') }}</x-button></div>
            @error('lines') <p class="border-t border-line px-4 py-3 text-sm text-danger">{{ $message }}</p> @enderror
        </x-card>
        <div class="flex justify-end gap-2">
            <x-button variant="ghost" :href="$voucher ? route('finance.vouchers.show', $voucher) : route('finance.vouchers.index')">{{ __('Cancel') }}</x-button>
            <x-button type="submit">{{ __('Save draft') }}</x-button>
        </div>
    </form>
</div>
