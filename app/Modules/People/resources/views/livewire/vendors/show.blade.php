<x-people::profile :record="$vendor" resource="vendors"
                   :edit-route="route('people.vendors.edit', $vendor)" :index-route="route('people.vendors.index')">
    <x-slot:details>
        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <x-people::detail :label="__('Code')" :value="$vendor->code" />
            <x-people::detail :label="__('Contact person')" :value="$vendor->contact_person" />
            <x-people::detail :label="__('Phone')" :value="$vendor->phone" />
            <x-people::detail :label="__('Email')" :value="$vendor->email" />
            @foreach (regional()->pack()->taxIdFields('vendor') as $field)<x-people::detail :label="$field->label" :value="$vendor->tax_ids[$field->key] ?? null" />@endforeach
            <x-people::detail :label="__('Payment terms')" :value="$vendor->payment_terms" />
            <x-people::detail :label="__('Over-receipt tolerance')" :value="$vendor->over_receipt_percent !== null ? $vendor->over_receipt_percent.'%' : 'Company default'" />
            <x-people::detail :label="__('Address')" :value="$vendor->address" class="sm:col-span-2" />
            <x-people::detail :label="__('Notes')" :value="$vendor->notes" class="sm:col-span-2 lg:col-span-3" />
        <x-custom-fields.details :model="$vendor" /></dl>
    </x-slot:details>
    <x-slot:side>
        @includeIf('purchasing::partials.vendor-summary', ['vendor' => $vendor])
        @if ($linkedContractor)
            <x-card :title="__('Also a contractor')">
                <a href="{{ route('people.contractors.show', $linkedContractor) }}" wire:navigate class="text-sm text-link hover:underline">{{ $linkedContractor->label() }}</a>
            </x-card>
        @endif
    </x-slot:side>
</x-people::profile>
