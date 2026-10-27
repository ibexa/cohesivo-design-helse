import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import { currentTheme, init, STORAGE_KEY } from '../../src/bundle/Resources/public/js/modules/theme-toggle.js';
import { makeDom } from './helpers/dom.mjs';

const BUTTON = '<button data-helse="theme-toggle" aria-pressed="false"><span id="inner"></span></button>';

test('the storage key matches the no-FOUC head script', () => {
    const partial = fs.readFileSync(new URL('../../src/bundle/Resources/views/themes/helse/layout/_no_fouc_script.html.twig', import.meta.url), 'utf8');

    assert.match(partial, new RegExp(`localStorage\\.getItem\\('${STORAGE_KEY}'\\)`));
});

test('a click flips light to dark, persists it and sets aria-pressed', () => {
    const win = makeDom(BUTTON);
    init(win.document);

    win.document.getElementById('inner').click();

    assert.equal(win.document.documentElement.dataset.theme, 'dark');
    assert.equal(win.localStorage.getItem('helse-theme'), 'dark');
    assert.equal(win.document.querySelector('button').getAttribute('aria-pressed'), 'true');

    win.document.querySelector('button').click();
    assert.equal(win.document.documentElement.dataset.theme, 'light');
    assert.equal(win.document.querySelector('button').getAttribute('aria-pressed'), 'false');
});

test('starts from the effective theme: prefers-color-scheme dark flips to light', () => {
    const win = makeDom(BUTTON, { prefersDark: true });
    init(win.document);

    assert.equal(win.document.querySelector('button').getAttribute('aria-pressed'), 'true');
    win.document.querySelector('button').click();

    assert.equal(win.document.documentElement.dataset.theme, 'light');
});

test('a stored theme wins over the OS preference when no attribute is set', () => {
    const win = makeDom(BUTTON, { prefersDark: true });
    win.localStorage.setItem('helse-theme', 'light');
    init(win.document);

    win.document.querySelector('button').click();

    assert.equal(win.document.documentElement.dataset.theme, 'dark');
});

test('the design default (data-default-theme) wins over the OS preference', () => {
    const win = makeDom(BUTTON, { prefersDark: false });
    win.document.documentElement.setAttribute('data-default-theme', 'dark');

    assert.equal(currentTheme(win), 'dark');
    init(win.document);
    assert.equal(win.document.querySelector('button').getAttribute('aria-pressed'), 'true');

    win.document.querySelector('button').click();
    assert.equal(win.document.documentElement.dataset.theme, 'light');
    assert.equal(win.localStorage.getItem('helse-theme'), 'light');
});

test('a stored choice wins over the design default', () => {
    const win = makeDom(BUTTON, { prefersDark: true });
    win.document.documentElement.setAttribute('data-default-theme', 'dark');
    win.localStorage.setItem('helse-theme', 'light');

    assert.equal(currentTheme(win), 'light');
});

test('an unknown design default falls through to the OS preference', () => {
    const win = makeDom(BUTTON, { prefersDark: true });
    win.document.documentElement.setAttribute('data-default-theme', 'sepia');

    assert.equal(currentTheme(win), 'dark');
});

test('aria-pressed is set on init even when the markup ships without it', () => {
    const win = makeDom('<button data-helse="theme-toggle"></button>');
    init(win.document);

    assert.equal(win.document.querySelector('button').getAttribute('aria-pressed'), 'false');
});

test('storage throwing still toggles', () => {
    const win = makeDom(BUTTON);
    const boom = () => { throw new Error('blocked'); };
    Object.defineProperty(win, 'localStorage', { value: { getItem: boom, setItem: boom } });
    init(win.document);

    win.document.querySelector('button').click();

    assert.equal(win.document.documentElement.dataset.theme, 'dark');
});

test('other clicks and later-injected toggles are handled by the delegated listener', () => {
    const win = makeDom('<p id="p"></p>');
    init(win.document);

    win.document.getElementById('p').click();
    assert.equal(win.document.documentElement.dataset.theme, undefined);

    win.document.body.insertAdjacentHTML('beforeend', BUTTON);
    win.document.querySelector('button').click();
    assert.equal(win.document.documentElement.dataset.theme, 'dark');
});
