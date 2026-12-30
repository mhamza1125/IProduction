{{-- Finance Setup: taxes, exchange rates and dimensions (cost centres) on one page each, joined by tabs. --}}
@php
    $u = auth()->user();
    $tabs = array_filter([
        $u?->can('tax_codes.view') ? ['finance.taxes', route('finance.taxes'), __('Taxes')] : null,
        $u?->can('exchange_rates.view') ? ['finance.exchange-rates', route('finance.exchange-rates'), __('Exchange rates')] : null,
        $u?->can('dimensions.view') ? ['finance.dimensions', route('finance.dimensions'), __('Dimensions (cost centres)')] : null,
    ]);
@endphp
<nav class="mb-4 flex flex-wrap gap-1 border-b border-line" aria-label="{{ __('Finance setup') }}">
    @foreach ($tabs as [$name, $url, $label])
        <a href="{{ $url }}" wire:navigate @class([
            '-mb-px border-b-2 px-3 py-2 text-sm font-medium',
            'border-primary text-fg' => request()->routeIs($name),
            'border-transparent text-muted hover:text-fg' => ! request()->routeIs($name),
        ])>{{ $label }}</a>
    @endforeach
</nav>
