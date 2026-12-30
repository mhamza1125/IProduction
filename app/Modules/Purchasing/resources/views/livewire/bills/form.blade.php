<div>
    <x-page-header :title="$bill ? 'Edit '.$bill->number : 'New vendor bill'" :description="__('Bill the vendor\'s posted receipts, and services or expenses with no goods receipt. Billed quantity cannot exceed accepted quantity unless approved.')" />
    <form wire:submit="save" data-save-shortcut class="space-y-6">
<x-form-errors />
        <x-card class="max-w-5xl">
            <div class="grid gap-4 sm:grid-cols-4">
                <x-select :label="__('Vendor')" wire:model.live="vendor_id" :options="$vendors" :placeholder="__('Choose…')" required class="sm:col-span-2" :disabled="(bool) $bill" />
                <x-input :label="__('Vendor invoice no.')" wire:model="vendor_invoice_number" required />
                <x-date-input :label="__('Bill date')" wire:model="bill_date" required />
                <x-date-input :label="__('Due date')" wire:model="due_date" />
                <x-select :label="__('Input tax')" wire:model.live="tax_group_id" :options="$taxGroups" :placeholder="__('Enter the amount')" />
                @if (! $tax_group_id)<x-input :label="__('Tax')" type="number" step="0.01" min="0" wire:model="tax_amount" />@endif
                <x-input :label="__('Charges')" type="number" step="0.01" min="0" wire:model="charges_amount" />
                <x-input :label="__('Deductions')" type="number" step="0.01" min="0" wire:model="deductions_amount" />
                <x-input :label="__('Notes')" wire:model="notes" class="sm:col-span-4" />
            </div>
        </x-card>
        <x-card :title="__('Received lines to bill')" :padding="false">
            <x-table :empty="__('Choose a vendor with posted receipts that are not fully billed.')">
                <x-slot:head><x-table.th>{{ __('Receipt') }}</x-table.th><x-table.th>{{ __('Item') }}</x-table.th><x-table.th align="right">{{ __('Payable') }}</x-table.th><x-table.th align="right">{{ __('Billed') }}</x-table.th><x-table.th align="right">{{ __('Rate') }}</x-table.th><x-table.th align="right">{{ __('Bill now') }}</x-table.th></x-slot:head>
                @foreach ($openLines as $l)
                    <tr wire:key="bl-{{ $l->id }}">
                        <x-table.td class="font-mono text-xs">{{ $l->receipt->number }}</x-table.td>
                        <x-table.td wide>{{ $l->variant->fullLabel() }}</x-table.td>
                        <x-table.td align="right">@qty($l->payable_qty) {{ $l->orderLine->unit->symbol }}</x-table.td>
                        <x-table.td align="right">@qty($l->billed_qty)</x-table.td>
                        <x-table.td align="right">@money($l->rate, null, 4)</x-table.td>
                        <x-table.td align="right">
                            <input type="number" step="any" min="0" wire:model="quantities.{{ $l->id }}" aria-label="{{ __('Quantity to bill') }}" class="w-24 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface">
                            @error("quantities.{$l->id}") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                        </x-table.td>
                    </tr>
                @endforeach
            </x-table>
            @error('quantities') <p class="px-4 py-2 text-sm text-danger">{{ $message }}</p> @enderror
        </x-card>
        <x-card :title="__('Expense and service lines')" :description="__('Services and expenses with no goods receipt (rent, repairs, freight, utilities): the account charged and the amount.')" :padding="false">
            <x-table :empty="__('No expense lines.')">
                <x-slot:head><x-table.th>{{ __('Account') }}</x-table.th><x-table.th>{{ __('Description') }}</x-table.th><x-table.th align="right">{{ __('Amount') }}</x-table.th><x-table.th></x-table.th></x-slot:head>
                @foreach ($expenseLines as $i => $e)
                    <tr wire:key="el-{{ $i }}">
                        <x-table.td><x-select wire:model="expenseLines.{{ $i }}.gl_account_id" :options="$expenseAccounts" :placeholder="__('Choose…')" aria-label="{{ __('Account') }}" /></x-table.td>
                        <x-table.td><x-input wire:model="expenseLines.{{ $i }}.description" aria-label="{{ __('Description') }}" /></x-table.td>
                        <x-table.td><x-input type="number" step="0.01" min="0" wire:model="expenseLines.{{ $i }}.amount" aria-label="{{ __('Amount') }}" /></x-table.td>
                        <x-table.td><x-button size="sm" variant="ghost" icon="trash" wire:click="removeExpenseLine({{ $i }})" aria-label="{{ __('Remove line') }}" /></x-table.td>
                    </tr>
                @endforeach
            </x-table>
            <div class="border-t border-line p-3"><x-button size="sm" variant="secondary" icon="plus" wire:click="addExpenseLine">{{ __('Add expense line') }}</x-button></div>
            <x-slot:footer>
                <x-button variant="secondary" :href="$bill ? route('purchasing.bills.show', $bill) : route('purchasing.bills.index')">{{ __('Cancel') }}</x-button>
                <x-button type="submit">{{ __('Save draft') }}</x-button>
            </x-slot:footer>
        </x-card>
    </form>
</div>
