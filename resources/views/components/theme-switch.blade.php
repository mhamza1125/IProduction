{{-- Light / dark switch for the top bar (resources/js/theme.js). --}}
<button type="button" role="switch" aria-label="{{ __('Dark theme') }}" title="{{ __('Light or dark theme') }}"
        x-data="{ dark: window.currentTheme() === 'dark' }"
        x-on:theme-changed.window="dark = $event.detail === 'dark'"
        x-on:click="setTheme(dark ? 'light' : 'dark')"
        :aria-checked="dark"
        {{ $attributes->class('relative flex h-8 w-15 shrink-0 items-center gap-1 rounded-full bg-topbar-hover px-1 ring-1 ring-inset ring-topbar-fg/30 transition hover:ring-topbar-fg focus:outline-none focus-visible:ring-2 focus-visible:ring-white') }}>
    {{-- The knob is placed by the theme class, so it is right before Alpine starts. --}}
    <span class="absolute start-1 top-1 size-6 rounded-full bg-white shadow transition-transform motion-reduce:transition-none dark:translate-x-7 dark:rtl:-translate-x-7"></span>
    {{-- Each icon is centred in a half the size of the knob, so it always sits in the middle of it. --}}
    <span class="relative grid size-6 place-items-center text-topbar dark:text-topbar-fg"><x-icon name="sun" class="size-4!" /></span>
    <span class="relative grid size-6 place-items-center text-topbar-fg dark:text-topbar"><x-icon name="moon" class="size-4!" /></span>
</button>
