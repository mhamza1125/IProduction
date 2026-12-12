<div>
    <x-page-header :title="$transfer ? 'Edit '.$transfer->number : 'New transfer'" :description="__('Move money between two company accounts of the same currency. For different currencies use a Currency Conversion.')" />
    <form wire:submit="save" data-save-shortcut>
<x-form-errors />
        <x-card>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <x-date-input :label="__('Date')" wire:model="transfer_date" required />
                <x-select :label="__('From')" wire:model="from_account_id" :options="$accounts" :placeholder="__('Choose…')" required />
                <x-select :label="__('To')" wire:model="to_account_id" :options="$accounts" :placeholder="__('Choose…')" required />
                <x-input :label="__('Amount')" type="number" step="any" min="0" wire:model="amount" required />
                <x-input :label="__('Reference')" wire:model="reference" />
                <x-textarea :label="__('Notes')" wire:model="notes" rows="2" class="lg:col-span-3" />
            </div>
            <div class="mt-6 flex justify-end gap-2">
                <x-button variant="ghost" :href="$transfer ? route('finance.transfers.show', $transfer) : route('finance.transfers.index')">{{ __('Cancel') }}</x-button>
                <x-button type="submit">{{ __('Save draft') }}</x-button>
            </div>
        </x-card>
    </form>
</div>
