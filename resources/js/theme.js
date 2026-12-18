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
