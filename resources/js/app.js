import './pos';

// Shortcut: "/" focuses global search (ignored while typing in a field). Esc on search blurs it.
// Esc for modal/dropdown is handled by each Alpine component (x-on:keydown.escape.window).
document.addEventListener('keydown', (e) => {
    const t = e.target;
    const typing = t.matches?.('input, textarea, select, [contenteditable]');
    const search = document.getElementById('global-search');
    // F3 opens POS; the sidebar link exists only for users who may use it. Already there: keep the cart, no reload.
    const pos = e.key === 'F3' && document.querySelector('a[href="/pos"]');
    if (pos) {
        e.preventDefault();
        if (location.pathname !== '/pos') location.href = '/pos';
    } else if (e.key === '/' && !typing && !e.ctrlKey && !e.metaKey && !e.altKey && search) {
        e.preventDefault();
        search.focus();
    } else if (e.key === 'Escape' && t === search) {
        search.blur();
    }
});
