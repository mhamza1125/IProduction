{{--
    Layout for sign-in and password pages: the company on a navy panel, the form on white.
    Always light (data-always-light), whatever theme was used last on this computer.
--}}
@php
    $settings = app(\App\Modules\Core\Services\Settings::class);
    $logo = $settings->get('company.logo_path');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Support\Localization::direction() }}" class="h-full" data-always-light>
<head>
    @include('partials.head')
</head>
<body class="min-h-full bg-surface text-fg lg:grid lg:min-h-screen lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
    <div class="flex flex-col justify-between gap-10 bg-topbar px-6 py-6 text-topbar-fg sm:px-10 lg:px-14 lg:py-12">
        <div class="flex items-center gap-3">
            @if ($logo)
                <img src="{{ Storage::disk('public')->url($logo) }}" alt="" class="h-11 w-auto rounded-md bg-white p-1">
            @endif
            <p class="text-lg font-semibold text-white">{{ $settings->get('company.name') }}</p>
        </div>
        <div class="hidden lg:block">
            <p class="text-3xl font-semibold text-white">{{ __('IProduction') }}</p>
            <p class="mt-3 max-w-sm text-base leading-relaxed">{{ __('Orders, stock, people and accounts in one system.') }}</p>
        </div>
        <a href="{{ asset('guide/index.html') }}" target="_blank" rel="noopener"
           class="hidden items-center gap-2 self-start rounded text-sm hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-white lg:inline-flex">
            <x-icon name="book-open" /> {{ __('User guide and videos') }}
        </a>
    </div>

    <main class="flex items-center justify-center px-6 py-10 sm:px-10">
        <div class="w-full max-w-sm">
            @isset($heading)
                <h1 class="mb-8 text-2xl font-semibold">{{ $heading }}</h1>
            @endisset

            @if (session('status'))
                <p class="mb-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-700">{{ session('status') }}</p>
            @endif

            {{ $slot }}

            <p class="mt-8 text-center text-sm lg:hidden">
                <a href="{{ asset('guide/index.html') }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 text-link hover:underline">
                    <x-icon name="book-open" class="size-4" /> {{ __('User guide and videos') }}
                </a>
            </p>
        </div>
    </main>
</body>
</html>
