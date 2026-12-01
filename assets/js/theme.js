// Light / dark theme.
// Loaded in <head> so the theme is set before the page is drawn (no white flash).
// The choice is remembered in this browser; the first visit follows the device setting.
(function () {
    const KEY = 'financetracker-theme';

    function saved() {
        try {
            return localStorage.getItem(KEY);
        } catch (e) {
            return null; // storage can be blocked, e.g. in private mode
        }
    }

    function apply(theme) {
        document.documentElement.setAttribute('data-theme', theme);
    }

    const prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
    apply(saved() || (prefersDark ? 'dark' : 'light'));

    window.toggleTheme = function () {
        const next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        apply(next);
        try {
            localStorage.setItem(KEY, next);
        } catch (e) { /* not saved, but still switched for this page */ }
        document.dispatchEvent(new CustomEvent('themechange', { detail: next }));
    };

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-theme-toggle]').forEach(function (button) {
            button.addEventListener('click', window.toggleTheme);
        });
    });
})();
