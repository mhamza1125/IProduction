{{-- Purchasing totals on the vendor page (base-currency values at order rates). --}}
@can('purchase_orders.view')
    @php($summary = app(\App\Modules\Purchasing\Services\VendorSummary::class)->for($vendor))
    <x-card :title="'Purchasing ('.base_currency().')'">
        <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
            @foreach ($summary as $label => $value)
                <dt class="text-subtle">{{ $label }}</dt><dd class="text-end tabular">@money($value)</dd>
            @endforeach
        </dl>
        <a href="{{ route('purchasing.orders.index', ['q' => $vendor->name]) }}" wire:navigate class="mt-2 inline-block text-sm text-link hover:underline">{{ __('Purchase orders') }}</a>
    </x-card>
@endcan
