import { test } from 'node:test';
import assert from 'node:assert/strict';
import { initAll, watchBlockReplacement, watchPreviewRefresh } from '../../src/bundle/Resources/public/js/helse.js';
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

test('double initAll runs the saved-products move once', async () => {
    const win = makeDom(`<meta name="CSRF-Token" content="t"><meta name="SiteAccess" content="en">
        <div data-helse="saved-list-move" data-products-url="/p" data-entries-url="/e" data-list-url="/l" data-text-moved="%count%" data-text-full="%count% %left%" data-text-link="View">
            <div data-saved-list-move-card><div data-helse="saved-list-move-status" role="status" aria-live="polite"></div><button type="button" data-saved-list-move-dismiss hidden></button></div>
        </div>`);
    const calls = [];

    win.localStorage.setItem('helse.savedList.v1', JSON.stringify([{ code: 'A', addedAt: 1 }]));
    win.ibexaShoppingList = { getShoppingLists: () => ({ ShoppingList: [] }) };
    win.fetch = async (url, options = {}) => {
        calls.push(options.method ?? 'GET');

        return { ok: true, status: 200, json: async () => ({ rows: [{ code: 'A' }], cards: {}, missing: [] }) };
    };
    initAll(win.document);
    initAll(win.document);
    for (let i = 0; i < 5; i += 1) {
        await new Promise((resolve) => setImmediate(resolve));
    }

    assert.deepEqual(calls, ['GET', 'POST']);
});

// What Page Builder does when the editor opens (preview.js): the block's own HTML is copied and the copy replaces it.
const previewBlock = (html) => `<div data-ibexa-block-id="1"><div class="c-pb-block-preview__inner"><div id="copy">${html}</div></div></div>`;
const replaceWithCopy = (win) => {
    const target = win.document.getElementById('copy');
    const { innerHTML } = target;

    target.innerHTML = '';
    target.insertAdjacentHTML('beforeend', innerHTML);
};
const settle = () => new Promise((resolve) => setImmediate(resolve));
const inFrame = (win) => Object.defineProperty(win, 'parent', { value: {}, configurable: true });
const observeReveals = (win) => {
    const observed = [];

    win.IntersectionObserver = class {
        observe(element) { observed.push(element); }
    };

    return observed;
};

test('blocks that Page Builder replaced with a copy of their HTML are initialised again', async () => {
    const win = makeDom(previewBlock(`<p class="reveal"></p>
        <section data-helse="carousel"><div data-carousel-track><div data-carousel-slide>A</div><div data-carousel-slide>B</div></div><div data-carousel-controls hidden><button data-carousel-next></button></div></section>`));
    const observed = observeReveals(win);

    inFrame(win);
    initAll(win.document);
    watchBlockReplacement(win.document);
    replaceWithCopy(win);
    await settle();

    assert.ok(observed.includes(win.document.querySelector('.reveal')));
    win.document.querySelector('[data-carousel-next]').click();
    assert.ok(win.document.querySelectorAll('[data-carousel-slide]')[1].hasAttribute('data-active'));
});

test('a block that is only moved keeps its bindings and is not bound twice', async () => {
    const win = makeDom(`<div id="zone"></div>${previewBlock('<p class="reveal"></p>')}`);
    const observed = observeReveals(win);

    inFrame(win);
    initAll(win.document);
    watchBlockReplacement(win.document);
    win.document.getElementById('zone').append(win.document.querySelector('[data-ibexa-block-id]'));
    await settle();

    assert.equal(observed.length, 1);
});

test('outside a preview iframe nothing watches the page', async () => {
    const win = makeDom(previewBlock('<p class="reveal"></p>'));
    const observed = observeReveals(win);

    initAll(win.document);
    watchBlockReplacement(win.document);
    replaceWithCopy(win);
    await settle();

    assert.equal(observed.length, 1);
});
