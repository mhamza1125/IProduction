<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="16x16 32x32 48x48">
<title>{{ isset($title) && $title ? __($title).' · ' : '' }}{{ app(\App\Modules\Core\Services\Settings::class)->get('company.name') }}</title>
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    // Set the theme before the page paints, so it never flashes (same rules as resources/js/theme.js).
    (() => {
        if ('alwaysLight' in document.documentElement.dataset) return; // sign-in pages
        let saved = null;
        try { saved = localStorage.getItem('theme'); } catch (e) {}
        // "dim" was a third theme until December 2026; it now means dark.
        const dark = saved === 'dark' || saved === 'dim'
            || (saved !== 'light' && window.matchMedia('(prefers-color-scheme: dark)').matches);
        document.documentElement.classList.toggle('dark', dark);
        // Collapsed sidebar (icons only), remembered per browser; see layouts/app.
        try { if (localStorage.getItem('nav-collapsed') === '1') document.documentElement.dataset.nav = 'collapsed'; } catch (e) {}
    })();
</script>
@vite(['resources/css/app.css', 'resources/js/app.js'])
