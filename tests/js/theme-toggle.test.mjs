import { test } from 'node:test';
import assert from 'node:assert/strict';
import { currentTheme, initThemeToggle, STORAGE_KEY, toggleTheme } from '../../src/bundle/Resources/public/js/theme-toggle.js';

const fakeWindow = ({ stored = null, attr = null, prefersDark = false, storageThrows = false } = {}) => {
    const attrs = attr ? { 'data-theme': attr } : {};
    const store = stored ? { [STORAGE_KEY]: stored } : {};
    const listeners = {};
    const guard = () => { if (storageThrows) throw new Error('blocked'); };

    return {
        store,
        listeners,
        localStorage: {
            getItem: (k) => { guard(); return store[k] ?? null; },
            setItem: (k, v) => { guard(); store[k] = v; },
        },
        matchMedia: () => ({ matches: prefersDark }),
        document: {
            documentElement: {
                getAttribute: (n) => attrs[n] ?? null,
                setAttribute: (n, v) => { attrs[n] = v; },
            },
            addEventListener: (type, fn) => { listeners[type] = fn; },
        },
    };
};

test('the storage key matches the no-FOUC head script', async () => {
    const fs = await import('node:fs');
    const partial = fs.readFileSync(new URL('../../src/bundle/Resources/views/themes/helse/layout/_no_fouc_script.html.twig', import.meta.url), 'utf8');

    assert.match(partial, new RegExp(`localStorage\\.getItem\\('${STORAGE_KEY}'\\)`));
});

test('current theme prefers the html attribute, then storage, then the OS', () => {
    assert.equal(currentTheme(fakeWindow({ attr: 'dark', stored: 'light' })), 'dark');
    assert.equal(currentTheme(fakeWindow({ stored: 'dark' })), 'dark');
    assert.equal(currentTheme(fakeWindow({ prefersDark: true })), 'dark');
    assert.equal(currentTheme(fakeWindow()), 'light');
});

test('toggle flips, stamps <html> and persists', () => {
    const win = fakeWindow({ prefersDark: true });

    assert.equal(toggleTheme(win), 'light');
    assert.equal(win.document.documentElement.getAttribute('data-theme'), 'light');
    assert.equal(win.store[STORAGE_KEY], 'light');
    assert.equal(toggleTheme(win), 'dark');
});

test('blocked storage still toggles for the page view', () => {
    const win = fakeWindow({ storageThrows: true });

    assert.equal(toggleTheme(win), 'dark');
    assert.equal(win.document.documentElement.getAttribute('data-theme'), 'dark');
});

test('clicks inside a toggle button switch the theme, other clicks do not', () => {
    const win = fakeWindow();
    initThemeToggle(win);

    win.listeners.click({ target: { closest: () => null } });
    assert.equal(win.document.documentElement.getAttribute('data-theme'), null);

    win.listeners.click({ target: { closest: (s) => (s === '[data-helse-theme-toggle]' ? {} : null) } });
    assert.equal(win.document.documentElement.getAttribute('data-theme'), 'dark');
});
