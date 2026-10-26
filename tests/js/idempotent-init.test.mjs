import { test } from 'node:test';
import assert from 'node:assert/strict';
import { initAll, watchPreviewRefresh } from '../../src/bundle/Resources/public/js/helse.js';
import { makeDom } from './helpers/dom.mjs';

const MARKUP = `
<button data-helse="theme-toggle" aria-pressed="false"></button>
<input type="checkbox" id="nav" data-helse="mobile-nav" checked>
<label data-helse="mobile-nav-open" for="nav" tabindex="-1"></label>`;

test('double initAll then one theme click flips the theme exactly once', () => {
    const win = makeDom(MARKUP);

    initAll(win.document);
    initAll(win.document);
    win.document.querySelector('[data-helse="theme-toggle"]').click();

    assert.equal(win.document.documentElement.dataset.theme, 'dark');
});

test('double initAll then Escape focuses the label once', () => {
    const win = makeDom(MARKUP);
    const label = win.document.querySelector('label');
    let focused = 0;

    label.focus = () => { focused += 1; };
    initAll(win.document);
    initAll(win.document);
    win.document.dispatchEvent(new win.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));

    assert.equal(focused, 1);
});

test('double initAll then one copy click writes once', async () => {
    const win = makeDom(`<button data-helse="copy-button" data-copy-target="c" data-copied-label="Copied" hidden><span data-copy-label>Copy</span></button><code id="c">x</code>`);
    const writes = [];

    Object.defineProperty(win.navigator, 'clipboard', { value: { writeText: async (text) => { writes.push(text); } }, configurable: true });
    initAll(win.document);
    initAll(win.document);
    win.document.querySelector('button').click();
    await new Promise((resolve) => setImmediate(resolve));

    assert.deepEqual(writes, ['x']);
});

test('the Page Builder preview refresh event initialises markup inserted after load', () => {
    const win = makeDom('');

    Object.defineProperty(win.navigator, 'clipboard', { value: { writeText: async () => {} }, configurable: true });
    watchPreviewRefresh(win.document);
    win.document.body.insertAdjacentHTML('beforeend', `
        <section data-helse="carousel"><div data-carousel-track><div data-carousel-slide>A</div></div><div data-carousel-controls hidden></div></section>
        <button data-helse="copy-button" data-copy-target="c" data-copied-label="Copied" hidden><span data-copy-label>Copy</span></button><code id="c">x</code>
        <p class="reveal" id="late"></p>`);
    win.document.body.dispatchEvent(new win.CustomEvent('ibexa-post-update-blocks-preview', { detail: { blockIds: [] } }));

    assert.ok(!win.document.querySelector('[data-carousel-controls]').hidden);
    assert.ok(!win.document.querySelector('[data-helse="copy-button"]').hidden);
    assert.ok(win.document.getElementById('late').classList.contains('reveal-visible'));
});
