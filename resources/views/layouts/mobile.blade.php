{{-- Phone layout (Y3): bottom navigation, installable as an app; nothing private is cached offline. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Support\Localization::direction() }}" class="h-full">
<head>
    @include('partials.head')
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <meta name="theme-color" content="#0f1f3d">
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        // The service worker caches built CSS/JS and icons only, never pages or data.
        if ('serviceWorker' in navigator) { navigator.serviceWorker.register('{{ asset('sw.js') }}', { scope: '/m/' }).catch(() => {}); }
    </script>
</head>
<body class="min-h-full bg-page pb-20 text-fg">
    <header class="sticky top-0 z-30 flex h-12 items-center gap-2 bg-topbar px-4 text-white">
        <span class="truncate text-sm font-semibold">{{ $title ?? app(\App\Modules\Core\Services\Settings::class)->get('company.name') }}</span>
        <a href="{{ route('dashboard') }}" class="ms-auto text-xs text-topbar-fg underline hover:text-white">{{ __('Full site') }}</a>
    </header>
    <main class="mx-auto max-w-xl px-4 py-4">{{ $slot }}</main>
    <nav class="fixed inset-x-0 bottom-0 z-30 grid grid-cols-2 border-t border-line bg-chrome text-center text-xs" aria-label="{{ __('Mobile') }}">
        <a href="{{ route('mobile.home') }}" wire:navigate @class(['py-3', 'text-link font-semibold' => request()->routeIs('mobile.home')])>{{ __('Dashboard') }}</a>
        <a href="{{ route('mobile.approvals') }}" wire:navigate @class(['py-3', 'text-link font-semibold' => request()->routeIs('mobile.approval*')])>{{ __('Approvals') }}</a>
    </nav>
    <x-toasts />
</body>
</html>
