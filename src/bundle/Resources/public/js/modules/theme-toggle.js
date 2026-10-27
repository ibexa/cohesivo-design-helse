// Light/dark toggle for `[data-helse="theme-toggle"]` buttons (components/theme_toggle.html.twig).
// The current theme is read at click time, never cached, so it cannot drift from what the no-FOUC head script
// (layout/_no_fouc_script.html.twig) applied. Order: the <html data-theme> attribute, the stored choice, the design's
// default (<html data-default-theme>, set by the dark Site Factory design), then the OS preference.
// Keep STORAGE_KEY and the order in sync with that script.

export const STORAGE_KEY = 'helse-theme';
const SELECTOR = '[data-helse="theme-toggle"]';

const storedTheme = (win) => {
    try {
        const stored = win.localStorage.getItem(STORAGE_KEY);

        return stored === 'light' || stored === 'dark' ? stored : null;
    } catch {
        // Storage blocked (private mode): fall back to the OS preference.
        return null;
    }
};

const designDefault = (win) => {
    const value = win.document.documentElement.getAttribute('data-default-theme');

    return value === 'light' || value === 'dark' ? value : null;
};

export const currentTheme = (win) => {
    const explicit = win.document.documentElement.getAttribute('data-theme');

    if (explicit === 'light' || explicit === 'dark') {
        return explicit;
    }

    return storedTheme(win) ?? designDefault(win) ?? (win.matchMedia?.('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
};

const syncPressed = (win, theme) => {
    win.document.querySelectorAll(SELECTOR).forEach((button) => {
        button.setAttribute('aria-pressed', String(theme === 'dark'));
    });
};

export const toggleTheme = (win) => {
    const next = currentTheme(win) === 'dark' ? 'light' : 'dark';

    win.document.documentElement.setAttribute('data-theme', next);
    try {
        win.localStorage.setItem(STORAGE_KEY, next);
    } catch {
        // The theme still applies to this page view; it just won't persist.
    }
    syncPressed(win, next);

    return next;
};

// One delegated listener per document covers every toggle, including ones injected later; init() may run again
// for each new fragment, so the listener is bound once and only the aria-pressed sync repeats.
const bound = new WeakSet();

export const init = (root = document) => {
    const doc = root.ownerDocument ?? root;
    const win = doc.defaultView;

    syncPressed(win, currentTheme(win));
    if (bound.has(doc)) {
        return;
    }
    bound.add(doc);
    doc.addEventListener('click', (event) => {
        if (event.target.closest?.(SELECTOR)) {
            toggleTheme(win);
        }
    });
};
