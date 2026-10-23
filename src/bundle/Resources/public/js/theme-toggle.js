// Light/dark toggle for `[data-helse-theme-toggle]` buttons (components/theme_toggle.html.twig).
// The current theme is read from storage/OS preference at click time, never cached, so it cannot drift from
// what the no-FOUC head script (layout/_no_fouc_script.html.twig) applied. Keep STORAGE_KEY in sync with it.

export const STORAGE_KEY = 'helse-theme';

const storedTheme = (win) => {
    try {
        const stored = win.localStorage.getItem(STORAGE_KEY);

        return stored === 'light' || stored === 'dark' ? stored : null;
    } catch {
        // Storage blocked (private mode): fall back to the OS preference.
        return null;
    }
};

export const currentTheme = (win) => {
    const explicit = win.document.documentElement.getAttribute('data-theme');

    if (explicit === 'light' || explicit === 'dark') {
        return explicit;
    }

    return storedTheme(win) ?? (win.matchMedia?.('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
};

export const toggleTheme = (win) => {
    const next = currentTheme(win) === 'dark' ? 'light' : 'dark';

    win.document.documentElement.setAttribute('data-theme', next);
    try {
        win.localStorage.setItem(STORAGE_KEY, next);
    } catch {
        // The theme still applies to this page view; it just won't persist.
    }

    return next;
};

// One delegated listener covers every toggle, including ones injected later.
export const initThemeToggle = (win = window) => {
    win.document.addEventListener('click', (event) => {
        if (event.target.closest?.('[data-helse-theme-toggle]')) {
            toggleTheme(win);
        }
    });
};
