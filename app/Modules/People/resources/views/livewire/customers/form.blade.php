<div>
    <x-page-header :title="$customer ? 'Edit customer' : 'New customer'" :description="$customer?->code" />

    <form wire:submit="save" data-save-shortcut class="max-w-4xl space-y-6">
<x-form-errors />
        <x-card :title="__('Customer')">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-input :label="__('Code')" wire:model="code" :help="$customer ? null : 'Leave empty to number automatically.'" />
                <x-select :label="__('Currency')" wire:model="currency_code" :options="$currencies" :placeholder="__('Choose…')" required :disabled="$currencyLocked"
                          :help="$currencyLocked ? 'Fixed: this customer already has transactions.' : 'Invoices and the ledger use this currency.'" />
                <x-input :label="__('Name')" wire:model="name" required autofocus />
                <x-input :label="__('Company')" wire:model="company" />
                <x-input :label="__('Email')" type="email" wire:model="email" />
                <x-input :label="__('Phone')" wire:model="phone" />
                <x-input :label="__('Country')" wire:model="country" />
                @foreach (regional()->pack()->taxIdFields('customer') as $field)<x-input :label="$field->label" wire:model="tax_ids.{{ $field->key }}" :help="$field->help" wire:key="tax-{{ $field->key }}" />@endforeach
                <x-select :label="__('Tax status')" wire:model="tax_status" :options="\App\Modules\Finance\Models\TaxRule::PARTY_STATUSES" :placeholder="__('Not set')" :help="__('Decides the default tax on documents.')" />
                @include('finance::partials.dimension-defaults')
                <x-input :label="__('Payment terms')" wire:model="payment_terms" :placeholder="__('e.g. 30% advance, balance before shipment')" class="sm:col-span-2" />
                <x-input :label="__('Credit limit')" type="number" step="0.01" min="0" wire:model="credit_limit" :help="__('In the customer\'s currency. Empty = no limit.')" />
                <x-input :label="__('Days to pay')" type="number" min="0" max="365" wire:model="payment_days" :help="__('Sets the invoice due date.')" />
                <x-select :label="__('Usual Incoterm')" wire:model="default_incoterm" :options="\App\Modules\Delivery\Models\Invoice::INCOTERMS" :placeholder="__('None')" :help="__('Copied onto new invoices and proformas.')" />
                <x-input :label="__('Named place')" wire:model="default_incoterm_place" :placeholder="__('e.g. Karachi')" />
                <x-input :label="__('Usual port of discharge')" wire:model="default_port_of_discharge" class="sm:col-span-2" />
            </div>
                    <x-custom-fields.inputs entity="customer" class="mt-4" />
</x-card>

        <x-card :title="__('Addresses')">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-textarea :label="__('Billing address')" wire:model="billing_address" rows="3" />
                <div>
                    <x-textarea :label="__('Shipping address')" wire:model="shipping_address" rows="3" />
                    <button type="button" wire:click="copyBillingToShipping" class="mt-1 text-xs text-link hover:underline">{{ __('Same as billing') }}</button>
                </div>
            </div>
        </x-card>

        <x-card>
            <div class="space-y-4">
                <x-textarea :label="__('Notes')" wire:model="notes" rows="2" />
                <x-checkbox wire:model="is_active" :label="__('Active')" :help="__('Inactive customers cannot be used on new documents.')" />
            </div>
            <x-slot:footer>
                <x-button variant="secondary" :href="$customer ? route('people.customers.show', $customer) : route('people.customers.index')">{{ __('Cancel') }}</x-button>
                <x-button type="submit" wire:loading.attr="disabled">{{ __('Save') }}</x-button>
            </x-slot:footer>
        </x-card>
    </form>
</div>
