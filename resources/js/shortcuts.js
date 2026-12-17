// Keyboard shortcuts for data entry.
//   Ctrl/Cmd + S  submits the form marked with data-save-shortcut
//   /             focuses the element marked with data-search-shortcut
document.addEventListener('keydown', (event) => {
    const mod = event.ctrlKey || event.metaKey;

    if (mod && event.key.toLowerCase() === 's') {
        // Only a form the user can see: a closed dialog's form stays in the page, hidden.
        // An open dialog's form wins over the page's own form behind it.
        const visible = [...document.querySelectorAll('form[data-save-shortcut]')]
            .filter((f) => f.getClientRects().length > 0);
        const form = visible.find((f) => f.closest('[role="dialog"]')) ?? visible[0];
        if (form) {
            event.preventDefault();
            form.requestSubmit();
        }
        return;
    }

    const typing = ['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName)
        || document.activeElement?.isContentEditable;

    if (event.key === '/' && !typing) {
        const search = [...document.querySelectorAll('[data-search-shortcut]')]
            .find((s) => s.getClientRects().length > 0);
        if (search) {
            event.preventDefault();
            search.focus();
        }
    }
});
