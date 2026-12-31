// Themes: light and dark. Until the user picks one, the app follows the computer.
// The <head> sets the theme before the page paints, so there is no flash;
// this file keeps it in sync after Livewire navigation, a change on the computer,
// and a change in another tab (the user guide uses the same setting).
const KEY = 'theme';
const systemDark = window.matchMedia('(prefers-color-scheme: dark)');

export function currentTheme() {
    let saved = null;
    try {
        saved = localStorage.getItem(KEY);
    } catch (e) {
        // Storage blocked: follow the computer.
    }
    if (saved === 'light') {
        return 'light';
    }
    // "dim" was a third theme until December 2026: whoever still has it saved gets dark.
    if (saved === 'dark' || saved === 'dim') {
        return 'dark';
    }

    return systemDark.matches ? 'dark' : 'light';
}

export function applyTheme(theme = currentTheme()) {
    document.documentElement.classList.toggle('dark', theme === 'dark' && !('alwaysLight' in document.documentElement.dataset));
    window.dispatchEvent(new CustomEvent('theme-changed', { detail: theme }));
}

window.currentTheme = currentTheme;

window.setTheme = (theme) => {
    try {
        localStorage.setItem(KEY, theme);
    } catch (e) {
        // Storage can be blocked; the choice still applies to this page.
    }
    applyTheme(theme);
};

document.addEventListener('livewire:navigated', () => applyTheme());
systemDark.addEventListener('change', () => applyTheme());
window.addEventListener('storage', (event) => {
    if (event.key === KEY || event.key === null) {
        applyTheme();
    }
});

// The collapsed sidebar (layouts/app) lives on <html> too: keep it when Livewire swaps the page,
// before the new page is shown, so it never springs open.
const applyNav = () => {
    let collapsed = false;
    try { collapsed = localStorage.getItem('nav-collapsed') === '1'; } catch (e) {}
    if (collapsed) document.documentElement.dataset.nav = 'collapsed';
    else delete document.documentElement.dataset.nav;
};
document.addEventListener('livewire:navigating', (event) => event.detail?.onSwap?.(applyNav));
document.addEventListener('livewire:navigated', applyNav);

// Sidebar scroll: the menu is drawn again on every page change, which used to send it back to
// the top. Keep where it was and make sure the open page's link is in view.
const menu = () => document.querySelector('aside nav');
document.addEventListener('livewire:navigating', () => {
    const nav = menu();
    if (nav) sessionStorage.setItem('nav-scroll', String(nav.scrollTop));
});
const showActiveLink = () => {
    const nav = menu();
    if (! nav) return;
    const saved = Number(sessionStorage.getItem('nav-scroll'));
    if (saved) nav.scrollTop = saved;
    const active = nav.querySelector('a[aria-current="page"]');
    if (! active) return;
    const a = active.getBoundingClientRect(), n = nav.getBoundingClientRect();
    if (a.top < n.top || a.bottom > n.bottom) nav.scrollTop += a.top - n.top - n.height / 3;
};
// After Alpine has opened the active group (it may animate), on first load and every page change.
document.addEventListener('livewire:navigated', () => { requestAnimationFrame(showActiveLink); setTimeout(showActiveLink, 250); });
