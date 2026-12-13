<div>
    <x-page-header :title="$vendor ? 'Edit vendor' : 'New vendor'" :description="$vendor?->code" />

    <form wire:submit="save" data-save-shortcut class="max-w-4xl space-y-6">
<x-form-errors />
        <x-card :title="__('Vendor')">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-input :label="__('Code')" wire:model="code" :help="$vendor ? null : 'Leave empty to number automatically.'" />
                <x-input :label="__('Name')" wire:model="name" required autofocus />
                <x-input :label="__('Contact person')" wire:model="contact_person" />
                <x-input :label="__('Phone')" wire:model="phone" />
                <x-input :label="__('Email')" type="email" wire:model="email" />
                @foreach (regional()->pack()->taxIdFields('vendor') as $field)<x-input :label="$field->label" wire:model="tax_ids.{{ $field->key }}" :help="$field->help" wire:key="tax-{{ $field->key }}" />@endforeach
                <x-select :label="__('Tax status')" wire:model="tax_status" :options="\App\Modules\Finance\Models\TaxRule::PARTY_STATUSES" :placeholder="__('Not set')" :help="__('Decides the default tax on documents.')" />
                @include('finance::partials.dimension-defaults')
                <x-textarea :label="__('Address')" wire:model="address" rows="2" class="sm:col-span-2" />
                <x-input :label="__('Payment terms')" wire:model="payment_terms" :placeholder="__('e.g. 15 days')" />
                <x-input :label="__('Over-receipt tolerance (%)')" type="number" step="0.01" min="0" max="100" wire:model="over_receipt_percent"
                         :help="__('Leave empty to use the company default.')" />
                @unless ($vendor)
                    <x-select :label="__('Same business as contractor')" wire:model="linked_contractor_id" :options="$contractors" :placeholder="__('Not a contractor')"
                              :help="__('Link if this vendor also takes contractor jobs. Their ledgers can then be seen together.')" class="sm:col-span-2" />
                @endunless
            </div>
                    <x-custom-fields.inputs entity="vendor" class="mt-4" />
</x-card>

        <x-card>
            <div class="space-y-4">
                <x-textarea :label="__('Notes')" wire:model="notes" rows="2" />
                <x-checkbox wire:model="is_active" :label="__('Active')" :help="__('Inactive vendors cannot be used on new documents.')" />
            </div>
            <x-slot:footer>
                <x-button variant="secondary" :href="$vendor ? route('people.vendors.show', $vendor) : route('people.vendors.index')">{{ __('Cancel') }}</x-button>
                <x-button type="submit" wire:loading.attr="disabled">{{ __('Save') }}</x-button>
            </x-slot:footer>
        </x-card>
    </form>
</div>
