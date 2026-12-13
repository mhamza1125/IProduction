<x-people::profile :record="$customer" resource="customers" :subtitle="$customer->currency_code"
                   :edit-route="route('people.customers.edit', $customer)" :index-route="route('people.customers.index')">
    <x-slot:details>
        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <x-people::detail :label="__('Code')" :value="$customer->code" />
            <x-people::detail :label="__('Currency')" :value="$customer->currency_code" />
            <x-people::detail :label="__('Company')" :value="$customer->company" />
            <x-people::detail :label="__('Email')" :value="$customer->email" />
            <x-people::detail :label="__('Phone')" :value="$customer->phone" />
            <x-people::detail :label="__('Country')" :value="$customer->country" />
            @foreach (regional()->pack()->taxIdFields('customer') as $field)<x-people::detail :label="$field->label" :value="$customer->tax_ids[$field->key] ?? null" />@endforeach
            <x-people::detail :label="__('Payment terms')" :value="$customer->payment_terms" class="sm:col-span-2" />
            @if ($credit)
                <x-people::detail :label="__('Credit limit')" :value="$credit['limit'] === null ? __('No limit') : \App\Support\Format::money($credit['limit'], $customer->currency_code)" />
                <x-people::detail :label="__('Owes + open orders')" :value="\App\Support\Format::money($credit['exposure'], $customer->currency_code).($credit['hold'] ? ' · '.__('Credit hold') : '')" />
                @foreach ($credit['reasons'] as $reason)<p class="text-sm text-danger sm:col-span-2" data-credit-hold>{{ $reason }}</p>@endforeach
            @endif
            <x-people::detail :label="__('Billing address')" :value="$customer->billing_address" />
            <x-people::detail :label="__('Shipping address')" :value="$customer->shipping_address" />
            <x-people::detail :label="__('Notes')" :value="$customer->notes" class="sm:col-span-2 lg:col-span-3" />
        <x-custom-fields.details :model="$customer" /></dl>
    </x-slot:details>
</x-people::profile>
