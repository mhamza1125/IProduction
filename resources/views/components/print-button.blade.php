{{--
    Print link that offers the document type's print templates (Y2), when any exist:
    <x-print-button :url="route('purchasing.orders.print', $order)" type="purchase_order" />
--}}
@props(['url', 'type', 'label' => null])
@php
    $templates = app(\App\Support\Printing\Templates\PrintTemplates::class)->has($type) ? app(\App\Support\Printing\Templates\PrintTemplates::class)->templates($type) : collect();
    $with = fn (string $t) => $url.(str_contains($url, '?') ? '&' : '?').'template='.urlencode($t);
    $classes = 'inline-flex items-center gap-1.5 rounded-md px-3.5 py-2 text-sm font-medium text-muted hover:bg-hover';
@endphp
@if ($templates->isEmpty())
    <a href="{{ $url }}" target="_blank" class="{{ $classes }}"><x-icon name="printer" class="size-4" /> {{ $label ?? __('Print') }}</a>
@else
    <div x-data="{ open: false }" class="relative" x-on:click.outside="open = false">
        <button type="button" x-on:click="open = ! open" class="{{ $classes }}" aria-haspopup="true"><x-icon name="printer" class="size-4" /> {{ $label ?? __('Print') }} <x-icon name="chevron-down" class="size-3" /></button>
        <div x-show="open" x-cloak class="absolute z-20 mt-1 min-w-48 rounded-md bg-raised py-1 text-sm shadow-lg ring-1 ring-line">
            @foreach ($templates as $t)
                <a href="{{ $with((string) $t->id) }}" target="_blank" class="block px-3 py-1.5 hover:bg-hover">{{ $t->name }}@if ($t->is_default) <span class="text-xs text-subtle">({{ __('default') }})</span>@endif</a>
            @endforeach
            <a href="{{ $with('standard') }}" target="_blank" class="block px-3 py-1.5 text-muted hover:bg-hover">{{ __('Standard layout') }}</a>
        </div>
    </div>
@endif
