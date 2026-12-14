// Shortcut: "/" focuses global search (ignored while typing in a field). Esc on search blurs it.
// Esc for modal/dropdown is handled by each Alpine component (x-on:keydown.escape.window).
document.addEventListener('keydown', (e) => {
    const t = e.target;
    const typing = t.matches?.('input, textarea, select, [contenteditable]');
    const search = document.getElementById('global-search');
    if (e.key === '/' && !typing && !e.ctrlKey && !e.metaKey && !e.altKey && search) {
        e.preventDefault();
        search.focus();
    } else if (e.key === 'Escape' && t === search) {
        search.blur();
    }
});
