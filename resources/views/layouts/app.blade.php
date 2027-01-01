{{-- Main application shell: sidebar navigation built from the module registry. --}}
@php
    $settings = app(\App\Modules\Core\Services\Settings::class);
    $user = auth()->user();
    $navigation = app(\App\Support\Modules\ModuleRegistry::class)->navigationFor($user);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Support\Localization::direction() }}" class="h-full">
<head>
    @include('partials.head')
</head>
<body class="h-full bg-page text-fg">
<div x-data="{
        sidebar: false,
        collapsed: document.documentElement.dataset.nav === 'collapsed',
        toggleNav() {
            this.collapsed = ! this.collapsed;
            this.collapsed ? document.documentElement.dataset.nav = 'collapsed' : delete document.documentElement.dataset.nav;
            try { localStorage.setItem('nav-collapsed', this.collapsed ? '1' : '0'); } catch (e) {}
        },
        // Same breakpoint as the layout's lg: classes (64rem, so it follows the browser's text size and zoom).
        wide() { return window.matchMedia('(min-width: 64rem)').matches; },
        // Wide screens: collapse to icons or open again. Narrow screens: open or close the drawer.
        menuButton() { this.wide() ? this.toggleNav() : this.sidebar = ! this.sidebar; },
        findMenu() {
            if (! this.wide()) this.sidebar = true; else if (this.collapsed) this.toggleNav();
            this.$nextTick(() => document.getElementById('nav-search')?.focus());
        },
     }" x-on:keydown.window.ctrl.k.prevent="findMenu()" x-on:keydown.window.meta.k.prevent="findMenu()" class="min-h-full">
    {{-- Mobile sidebar backdrop --}}
    <div x-show="sidebar" x-cloak x-transition.opacity class="fixed inset-0 z-40 bg-black/50 lg:hidden" x-on:click="sidebar = false"></div>

    {{-- Sidebar --}}
    <aside
        :class="sidebar ? 'translate-x-0' : '-translate-x-full rtl:translate-x-full'"
        class="fixed inset-y-0 start-0 z-50 flex w-64 -translate-x-full rtl:translate-x-full flex-col bg-chrome transition-[transform,width] lg:translate-x-0 lg:rtl:translate-x-0 lg:navc:w-16"
    >
        <div class="flex h-14 shrink-0 items-center gap-2 bg-topbar px-4 text-white">
            @if ($logo = $settings->get('company.logo_path'))
                <img src="{{ Storage::disk('public')->url($logo) }}" alt="" class="h-8 w-auto rounded bg-white p-0.5">
            @endif
            <span class="truncate text-sm font-semibold lg:navc:hidden">{{ $settings->get('company.name') }}</span>
            <button type="button" class="ms-auto rounded p-1 text-topbar-fg hover:text-white lg:hidden focus:outline-none focus-visible:ring-2 focus-visible:ring-white" x-on:click="sidebar = false">
                <x-icon name="x" /><span class="sr-only">{{ __('Close menu') }}</span>
            </button>
        </div>

        <nav class="thin-scroll flex-1 space-y-1 overflow-y-auto border-e border-line px-3 py-4 lg:navc:px-2" aria-label="{{ __('Main') }}"
             x-data="{
                q: '',
                hit(text) { const s = this.q.trim().toLowerCase(); return s === '' || String(text).toLowerCase().includes(s); },
                go() { const a = [...$el.querySelectorAll('a[data-nav-item]')].find(el => el.offsetParent !== null); if (a) a.click(); },
             }">
            {{-- Menu search: filters the links below; Enter opens the first, Ctrl+K jumps here. --}}
            <div class="pb-2 lg:navc:hidden">
                <label for="nav-search" class="sr-only">{{ __('Search menu') }}</label>
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 start-0 flex items-center ps-2.5 text-subtle"><x-icon name="search" class="size-4" /></span>
                    <input id="nav-search" type="search" x-model="q" autocomplete="off" placeholder="{{ __('Search menu (Ctrl+K)') }}"
                           x-on:keydown.enter.prevent="go()" x-on:keydown.escape="q = ''; $el.blur()"
                           class="w-full rounded-md border-0 bg-surface py-1.5 ps-8 pe-2 text-sm text-fg ring-1 ring-line-strong placeholder:text-subtle focus:ring-2 focus:ring-brand-500">
                </div>
            </div>
            <button type="button" x-on:click="findMenu()" title="{{ __('Search menu') }} (Ctrl+K)"
                    class="mb-2 hidden w-full justify-center rounded-md py-1.5 text-subtle hover:bg-hover hover:text-fg lg:navc:flex">
                <x-icon name="search" class="size-5" /><span class="sr-only">{{ __('Search menu') }}</span>
            </button>

            <div class="space-y-0.5 pb-3" x-show="hit({{ \Illuminate\Support\Js::from(__('Dashboard')) }})">
                <x-nav.link :href="route('dashboard')" :active="request()->routeIs('dashboard')" icon="home" data-nav-item>{{ __('Dashboard') }}</x-nav.link>
            </div>

            @foreach ($navigation as $group => $items)
                @php($groupActive = collect($items)->contains(fn ($i) => $i->isActive()))
                @php($groupLabel = __($group))
                @php($itemLabels = collect($items)->map(fn ($i) => __($i->label))->all())
                <div class="border-t border-line pt-2 pb-1" x-data="{ open: $persist({{ $groupActive ? 'true' : 'false' }}).as('nav-{{ \Illuminate\Support\Str::slug($group) }}'), group: {{ \Illuminate\Support\Js::from($groupLabel) }}, labels: {{ \Illuminate\Support\Js::from($itemLabels) }} }"
                     @if ($groupActive) x-init="open = true" @endif
                     x-show="hit(group) || labels.some(l => hit(l))">
                    <button type="button" x-on:click="open = ! open" :aria-expanded="open"
                            class="lg:navc:hidden flex w-full items-center justify-between rounded px-2.5 pb-1.5 text-[11px] font-semibold uppercase tracking-wider text-subtle transition hover:text-fg focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">
                        {{ __($group) }}
                        <x-icon name="chevron-down" class="size-3.5 transition" ::class="open || q.trim() !== '' ? '' : '-rotate-90'" />
                    </button>
                    <div x-show="open || q.trim() !== '' || collapsed" x-collapse class="space-y-0.5">
                        @foreach ($items as $item)
                            <x-nav.link :href="route($item->route)" :active="$item->isActive()" :icon="$item->icon" data-nav-item
                                        x-show="hit(group) || hit({{ \Illuminate\Support\Js::from(__($item->label)) }})">{{ __($item->label) }}</x-nav.link>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </nav>
        <div class="border-e border-t border-line px-5 py-2 text-[11px] text-subtle lg:navc:hidden">{{ __('IProduction') }} {{ config('iproduction.version') }}</div>
    </aside>

    <div class="lg:ps-64 lg:navc:ps-16">
        {{-- Top bar --}}
        <header class="sticky top-0 z-30 flex h-14 items-center gap-3 bg-topbar px-4 text-topbar-fg shadow-sm sm:px-6">
            <button type="button" class="-ms-1 rounded p-1 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-white" x-on:click="menuButton()"
                    title="{{ __('Show or hide the menu') }}" :aria-expanded="wide() ? ! collapsed : sidebar">
                <x-icon name="menu" /><span class="sr-only">{{ __('Show or hide the menu') }}</span>
            </button>

            <div class="ms-auto flex items-center gap-1">
                {{-- User guide and videos: static pages in public/guide, opened in a new tab. --}}
                <a href="{{ asset('guide/index.html') }}" target="_blank" rel="noopener" title="{{ __('User guide and videos') }}"
                   class="flex items-center gap-1.5 rounded-md px-2 py-2 text-sm hover:bg-topbar-hover hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
                    <x-icon name="book-open" />
                    <span class="hidden sm:inline">{{ __('Guide') }}</span>
                </a>

                <x-unit-calculator />

                <livewire:core::inbox.bell />

                <x-theme-switch class="mx-1.5" />

                <div x-data="{ open: false }" class="relative" x-on:click.outside="open = false" x-on:keydown.escape="open = false">
                    <button type="button" x-on:click="open = !open" class="flex items-center gap-2 rounded-md px-2 py-1.5 text-sm hover:bg-topbar-hover hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-white" :aria-expanded="open">
                        <span class="flex size-7 items-center justify-center rounded-full bg-primary text-xs font-semibold text-white">{{ $user->initials() }}</span>
                        <span class="hidden max-w-40 truncate sm:block">{{ $user->name }}</span>
                    </button>
                    <div x-show="open" x-cloak x-transition class="absolute end-0 mt-1 w-48 rounded-md bg-raised py-1 text-fg shadow-lg ring-1 ring-line-strong/40">
                        <a href="{{ route('profile') }}" wire:navigate class="flex items-center gap-2 px-3 py-2 text-sm hover:bg-hover">
                            <x-icon name="user" class="size-4" /> {{ __('Profile') }}
                        </a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="flex w-full items-center gap-2 px-3 py-2 text-start text-sm hover:bg-hover hover:text-danger">
                                <x-icon name="logout" class="size-4" /> {{ __('Sign out') }}
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <main class="px-4 py-6 sm:px-6 lg:px-8">
            {{ $slot }}
        </main>
    </div>
</div>

<x-toasts />
</body>
</html>
