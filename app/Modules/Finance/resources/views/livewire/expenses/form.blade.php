<div>
    <x-page-header :title="$expense ? __('Edit :number', ['number' => $expense->number]) : __('New expense bill')" :description="__('A bill for services or other expenses owed to a vendor, paid later with a payment.')" />
    <form wire:submit="save" data-save-shortcut>
<x-form-errors />
        <x-card>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <x-date-input :label="__('Date')" wire:model="expense_date" required />
                <x-select :label="__('Expense head')" wire:model="expense_account_id" :options="$heads" :placeholder="__('Choose…')" required class="lg:col-span-2" />
                @if ($expense?->money_account_id)
                    <x-select :label="__('Payment')" wire:model.live="payment" :options="['now' => 'Paid now', 'payable' => 'Payable to a vendor']" />
                @else
                    <p class="text-sm text-muted sm:col-span-2">{{ __('An expense bill is owed to a vendor and paid later with a payment. To record an expense paid on the spot, make a payment to an expense head.') }}
                        @can('payments.create') <a href="{{ route('finance.payments.create', ['kind' => 'expense']) }}" wire:navigate class="text-link hover:underline">{{ __('New expense payment') }}</a> @endcan</p>
                @endif
                @if ($payment === 'now')
                    <x-select :label="__('Paid from')" wire:model="money_account_id" :options="$accounts" :placeholder="__('Choose…')" required />
                    <x-select :label="__('Vendor (optional)')" wire:model="vendor_id" :options="$vendors" placeholder="—" />
                @else
                    <x-select :label="__('Payable to')" wire:model="vendor_id" :options="$vendors" :placeholder="__('Choose…')" required class="lg:col-span-2" />
                @endif
                <x-input :label="'Amount ('.base_currency().')'" type="number" step="any" min="0" wire:model="amount" required />
                <x-input :label="__('Reference')" wire:model="reference" />
                <x-textarea :label="__('Notes')" wire:model="notes" rows="2" class="lg:col-span-3" />
            </div>
            <div class="mt-6 flex justify-end gap-2">
                <x-button variant="ghost" :href="$expense ? route('finance.expenses.show', $expense) : route('finance.expenses.index')">{{ __('Cancel') }}</x-button>
                <x-button type="submit">{{ __('Save draft') }}</x-button>
            </div>
        </x-card>
    </form>
</div>
