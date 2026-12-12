<div>
    <x-page-header :title="__('Settings')" :description="__('Credit check on sales order approval and on delivery: what the customer owes plus open orders, against the credit limit on the customer, and overdue invoices.')" />
    @include('core::settings-tabs')
    <form wire:submit="save" data-save-shortcut class="max-w-2xl">
<x-form-errors />
        <x-card>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-select :label="__('When a customer is over the limit or overdue')" wire:model="mode" :options="$modes" class="sm:col-span-2" />
                <x-input :label="__('Hold when an invoice is overdue by more than (days)')" type="number" min="0" max="365" wire:model="overdue_days" required />
            </div>
            @can('settings.edit')
                <x-slot:footer><x-button type="submit">{{ __('Save') }}</x-button></x-slot:footer>
            @endcan
        </x-card>
    </form>
</div>
