import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { init, buildCsv, pluralize, STORAGE_KEY } from '../../src/bundle/Resources/public/js/modules/saved-list.js';
import { init as initShare } from '../../src/bundle/Resources/public/js/modules/saved-list-share.js';
import { makeDom } from './helpers/dom.mjs';

const flush = () => new Promise((resolve) => setImmediate(resolve));

const TOGGLE = (code) => `<button type="button" class="save-toggle" data-helse="saved-list-toggle" data-code="${code}"
    data-label-add="Save" data-label-added="Saved" data-aria-add="Save ${code}" data-aria-remove="Remove ${code}"
    aria-pressed="false" aria-label="Save ${code}"><span data-save-label>Save</span></button>`;

const COUNT = '<a class="saved-list-link"><span data-helse="saved-list-count" hidden></span></a>';

const PAGE = ({ mode = 'personal', items = null } = {}) => `
<div class="saved-list" data-helse="saved-list" data-mode="${mode}" data-products-url="/en/_helse/saved-list/products" data-count-label="%count% saved product|%count% saved products"${items === null ? '' : ` data-items="${items}"`}>
    <div data-saved-list-loading hidden></div>
    <div data-saved-list-empty hidden></div>
    <div data-saved-list-toolbar hidden>
        <p data-saved-list-count></p>
        <button type="button" data-saved-list-clear>Clear all</button>
        <div data-helse="saved-list-share" role="group">
            <button type="button" data-share-copy data-copied-label="Link copied"><span data-share-copy-label>Copy link</span></button>
            <button type="button" data-share-native hidden></button>
            <a data-share-email data-email-subject="Products I wanted to share" data-email-body="Take a look at these products: %url%"></a>
            <a data-share-whatsapp></a>
            <a data-share-x></a>
        </div>
        <div role="group">
            <button type="button" data-helse="saved-list-print"></button>
            <button type="button" data-saved-list-csv></button>
        </div>
    </div>
    <div data-saved-list-shared-toolbar>
        <p data-saved-list-count></p>
        <button type="button" data-saved-list-merge>Save these to my list</button>
        <span data-saved-list-merged hidden>Saved to your list</span>
    </div>
    <div class="saved-list-print-root"><ul data-saved-list-print data-csv-name="Name" data-csv-code="Code" data-csv-type="Type" data-csv-price="Price"></ul><div data-saved-list-grid></div></div>
</div>`;

const stored = (win) => JSON.parse(win.localStorage.getItem(STORAGE_KEY) ?? 'null');

const store = (win, codes) => win.localStorage.setItem(STORAGE_KEY, JSON.stringify(codes.map((code, i) => ({ code, addedAt: 1000 + i }))));

// The products endpoint: every code in `known` is resolved, anything else is reported missing.
const fakeFetch = (win, known = {}) => {
    const calls = [];
    win.fetch = async (url) => {
        calls.push(url);
        const codes = decodeURIComponent(new URL(url, 'https://shop.test').searchParams.get('codes') ?? '').split(',').filter(Boolean);
        const cards = {};
        const rows = [];
        const missing = [];
        codes.forEach((code) => {
            if (known[code]) {
                cards[code] = `<div class="product-card" data-card="${code}">${TOGGLE(code)}</div>`;
                rows.push({ code, name: known[code].name, type: known[code].type ?? 'Vitamins', price: known[code].price ?? null });
            } else {
                missing.push(code);
            }
        });

        return { ok: true, json: async () => ({ cards, rows, missing }) };
    };

    return calls;
};

test('a toggle adds and removes the product and persists the list', () => {
    const win = makeDom(TOGGLE('A1'));
    const button = win.document.querySelector('button');

    init(win.document);
    button.click();

    assert.equal(button.getAttribute('aria-pressed'), 'true');
    assert.equal(button.querySelector('[data-save-label]').textContent, 'Saved');
    assert.equal(button.getAttribute('aria-label'), 'Remove A1');
    assert.deepEqual(stored(win).map((entry) => entry.code), ['A1']);
    assert.equal(typeof stored(win)[0].addedAt, 'number');

    button.click();

    assert.equal(button.getAttribute('aria-pressed'), 'false');
    assert.equal(button.querySelector('[data-save-label]').textContent, 'Save');
    assert.equal(button.getAttribute('aria-label'), 'Save A1');
    assert.deepEqual(stored(win), []);
});

test('a saved product renders pressed on load and the count badge shows the size', () => {
    const win = makeDom(TOGGLE('A1') + TOGGLE('B2') + COUNT);

    store(win, ['B2', 'C3']);
    init(win.document);

    const [a, b] = win.document.querySelectorAll('[data-helse="saved-list-toggle"]');
    const count = win.document.querySelector('[data-helse="saved-list-count"]');

    assert.equal(a.getAttribute('aria-pressed'), 'false');
    assert.equal(b.getAttribute('aria-pressed'), 'true');
    assert.equal(count.textContent, '2');
    assert.equal(count.hidden, false);
});

test('a toggle click does not follow the stretched card link', () => {
    const win = makeDom(`<a href="#product" id="link">${TOGGLE('A1')}</a>`);
    let followed = false;

    win.document.getElementById('link').addEventListener('click', () => { followed = true; });
    init(win.document);
    win.document.querySelector('button').click();

    assert.equal(followed, false);
});

test('corrupt storage reads as an empty list and does not throw', () => {
    const win = makeDom(TOGGLE('A1') + COUNT);

    win.localStorage.setItem(STORAGE_KEY, '{');
    assert.doesNotThrow(() => init(win.document));

    assert.equal(win.document.querySelector('button').getAttribute('aria-pressed'), 'false');
    assert.equal(win.document.querySelector('[data-helse="saved-list-count"]').hidden, true);
});

test('invalid entries are dropped and the rest sorted by addedAt', () => {
    const win = makeDom(COUNT);

    win.localStorage.setItem(STORAGE_KEY, JSON.stringify([{ code: 'B', addedAt: 2 }, { code: 3 }, null, 'x', { code: 'A', addedAt: 1 }]));
    init(win.document);

    assert.equal(win.document.querySelector('[data-helse="saved-list-count"]').textContent, '2');
});

test('blocked storage still lets the toggle work for the page view', () => {
    const win = makeDom(TOGGLE('A1'));

    Object.defineProperty(win, 'localStorage', { get() { throw new Error('SecurityError'); }, configurable: true });
    init(win.document);
    win.document.querySelector('button').click();

    assert.equal(win.document.querySelector('button').getAttribute('aria-pressed'), 'true');
});

test('a storage event from another tab updates the count and the toggles', () => {
    const win = makeDom(TOGGLE('A1') + COUNT);

    init(win.document);
    store(win, ['A1', 'B2', 'C3']);
    win.dispatchEvent(new win.StorageEvent('storage', { key: STORAGE_KEY }));

    assert.equal(win.document.querySelector('[data-helse="saved-list-count"]').textContent, '3');
    assert.equal(win.document.querySelector('button').getAttribute('aria-pressed'), 'true');
});

test('init twice binds a toggle once', () => {
    const win = makeDom(TOGGLE('A1'));

    init(win.document);
    init(win.document);
    win.document.querySelector('button').click();

    assert.deepEqual(stored(win).map((entry) => entry.code), ['A1']);
});

test('the CSV has a BOM, CRLF lines and every field quoted', () => {
    const csv = buildCsv(
        [{ code: 'A1', name: 'Crème "Luxe", 50ml', type: 'Skin care', price: '£16.00' }, { code: 'B2', name: 'Beta', type: 'Vitamins', price: null }],
        { name: 'Name', code: 'Code', type: 'Type', price: 'Price' },
    );

    assert.ok(csv.startsWith('\uFEFF"Name","Code","Type","Price"\r\n'));
    assert.equal(csv, '\uFEFF"Name","Code","Type","Price"\r\n"Crème ""Luxe"", 50ml","A1","Skin care","£16.00"\r\n"Beta","B2","Vitamins",""');
});

test('a formula behind whitespace, a tab or a carriage return is prefixed too; plain text is not', () => {
    const csv = buildCsv(
        [{ code: ' =1+1', name: '\t=1', type: '\r=1', price: '-2' }, { code: 'B2', name: 'Vitamin C', type: ' plain', price: null }],
        { name: 'Name', code: 'Code', type: 'Type', price: 'Price' },
    );

    assert.equal(csv, '\uFEFF"Name","Code","Type","Price"\r\n"\'\t=1","\' =1+1","\'\r=1","\'-2"\r\n"Vitamin C","B2"," plain",""');
});

test('a cell that starts a spreadsheet formula is prefixed with an apostrophe', () => {
    const csv = buildCsv(
        [{ code: '=1+1', name: '+cmd', type: '-2', price: '@SUM(A1)' }, { code: 'B2', name: 'Beta 2 = 3', type: 'a-b', price: null }],
        { name: 'Name', code: 'Code', type: 'Type', price: 'Price' },
    );

    assert.equal(csv, '\uFEFF"Name","Code","Type","Price"\r\n"\'+cmd","\'=1+1","\'-2","\'@SUM(A1)"\r\n"Beta 2 = 3","B2","a-b",""');
});

test('the BOM is written as an escape in the source, not as an invisible character', () => {
    const source = readFileSync(new URL('../../src/bundle/Resources/public/js/modules/saved-list.js', import.meta.url), 'utf8');

    assert.ok(!source.includes('\uFEFF'), 'a literal U+FEFF is invisible in review');
    assert.ok(source.includes('\\uFEFF'));
});

test('the count label picks the plural form of the page language', () => {
    assert.equal(pluralize('%count% saved product|%count% saved products', 1, 'en'), '1 saved product');
    assert.equal(pluralize('%count% saved product|%count% saved products', 0, 'en'), '0 saved products');
    assert.equal(pluralize('%count% produit|%count% produits', 0, 'fr'), '0 produit');
    const pl = '%count% zapisany produkt|%count% zapisane produkty|%count% zapisanych produktów';
    assert.equal(pluralize(pl, 1, 'pl'), '1 zapisany produkt');
    assert.equal(pluralize(pl, 3, 'pl'), '3 zapisane produkty');
    assert.equal(pluralize(pl, 5, 'pl'), '5 zapisanych produktów');
    assert.equal(pluralize(pl, 22, 'pl'), '22 zapisane produkty');
});

test('the list page fetches the saved cards, renders them and prunes missing codes', async () => {
    const win = makeDom(COUNT + PAGE());
    const calls = fakeFetch(win, { A1: { name: 'Alpha', price: '£1.00' }, B2: { name: 'Beta' } });
    const doc = win.document;

    store(win, ['A1', 'GONE', 'B2']);
    init(doc);

    assert.equal(doc.querySelector('[data-saved-list-loading]').hidden, false);
    await flush();

    assert.equal(calls.length, 1);
    assert.match(calls[0], /^\/en\/_helse\/saved-list\/products\?codes=A1%2CGONE%2CB2$/);
    assert.deepEqual([...doc.querySelectorAll('[data-saved-list-grid] [data-card]')].map((card) => card.dataset.card), ['A1', 'B2']);
    assert.equal(doc.querySelector('[data-saved-list-loading]').hidden, true);
    assert.equal(doc.querySelector('[data-saved-list-toolbar]').hidden, false);
    assert.equal(doc.querySelector('[data-saved-list-toolbar] [data-saved-list-count]').textContent, '2 saved products');
    assert.deepEqual(stored(win).map((entry) => entry.code), ['A1', 'B2']);
    assert.equal(doc.querySelector('[data-helse="saved-list-count"]').textContent, '2');
    // The cards' own toggles are bound and pressed.
    assert.equal(doc.querySelector('[data-card="A1"] button').getAttribute('aria-pressed'), 'true');
    // The print list mirrors the rows.
    const rows = [...doc.querySelectorAll('[data-saved-list-print] li')];
    assert.equal(rows.length, 2);
    assert.match(rows[0].textContent, /Alpha/);
    assert.match(rows[0].textContent, /A1/);
    assert.match(rows[0].textContent, /£1\.00/);
});

test('the list page asks for the cards in batches of 48, the server cap per request', async () => {
    const win = makeDom(COUNT + PAGE());
    const codes = Array.from({ length: 60 }, (_, i) => `P${i + 1}`);
    const calls = fakeFetch(win, Object.fromEntries(codes.map((code) => [code, { name: code }])));

    store(win, codes);
    init(win.document);
    await flush();
    await flush();

    const batches = calls.map((url) => decodeURIComponent(new URL(url, 'https://shop.test').searchParams.get('codes')).split(','));
    assert.deepEqual(batches.map((batch) => batch.length), [48, 12]);
    assert.equal(win.document.querySelectorAll('[data-saved-list-grid] [data-card]').length, 60);
});

test('unsaving a card on the list page removes it, and the last one leaves the empty state', async () => {
    const win = makeDom(PAGE());
    fakeFetch(win, { A1: { name: 'Alpha' } });
    const doc = win.document;

    store(win, ['A1']);
    init(doc);
    await flush();
    doc.querySelector('[data-card="A1"] button').click();
    await flush();

    assert.equal(doc.querySelectorAll('[data-saved-list-grid] [data-card]').length, 0);
    assert.equal(doc.querySelector('[data-saved-list-empty]').hidden, false);
    assert.equal(doc.querySelector('[data-saved-list-toolbar]').hidden, true);
});

test('an empty list shows the empty state without fetching', async () => {
    const win = makeDom(PAGE());
    const calls = fakeFetch(win);

    init(win.document);
    await flush();

    assert.equal(calls.length, 0);
    assert.equal(win.document.querySelector('[data-saved-list-empty]').hidden, false);
    assert.equal(win.document.querySelector('[data-saved-list-loading]').hidden, true);
});

test('clear all empties the list', async () => {
    const win = makeDom(PAGE());
    fakeFetch(win, { A1: { name: 'Alpha' } });

    store(win, ['A1']);
    init(win.document);
    await flush();
    win.document.querySelector('[data-saved-list-clear]').click();

    assert.deepEqual(stored(win), []);
    assert.equal(win.document.querySelector('[data-saved-list-empty]').hidden, false);
});

test('shared mode shows the shared codes and merge adds only the resolved ones', async () => {
    const win = makeDom(COUNT + PAGE({ mode: 'shared', items: 'A1,NOPE,B2' }));
    fakeFetch(win, { A1: { name: 'Alpha' }, B2: { name: 'Beta' } });
    const doc = win.document;

    store(win, ['Z9']);
    init(doc);
    await flush();

    assert.deepEqual([...doc.querySelectorAll('[data-saved-list-grid] [data-card]')].map((card) => card.dataset.card), ['A1', 'B2']);
    assert.equal(doc.querySelector('[data-saved-list-shared-toolbar] [data-saved-list-count]').textContent, '2 saved products');
    // Shared mode never prunes the visitor's own list.
    assert.deepEqual(stored(win).map((entry) => entry.code), ['Z9']);

    doc.querySelector('[data-saved-list-merge]').click();

    assert.deepEqual(stored(win).map((entry) => entry.code), ['Z9', 'A1', 'B2']);
    assert.equal(doc.querySelector('[data-saved-list-merge]').hidden, true);
    assert.equal(doc.querySelector('[data-saved-list-merged]').hidden, false);
    assert.equal(doc.querySelector('[data-helse="saved-list-count"]').textContent, '3');
});

test('the shared view hands its codes to the move when the hook is present', async () => {
    const win = makeDom(COUNT + PAGE({ mode: 'shared', items: 'A1,NOPE,B2' }) + '<div data-helse="saved-list-move"></div>');
    fakeFetch(win, { A1: { name: 'Alpha' }, B2: { name: 'Beta' } });
    const doc = win.document;
    const requests = [];

    doc.addEventListener('helse:saved-list-move-request', (event) => requests.push(event.target));
    init(doc);
    await flush();
    doc.querySelector('[data-saved-list-merge]').click();

    assert.deepEqual(stored(win).map((entry) => entry.code), ['A1', 'B2']);
    assert.deepEqual(requests, [doc]);
    assert.equal(doc.querySelector('[data-saved-list-merge]').hidden, true);
    // The move's notice is the one confirmation.
    assert.equal(doc.querySelector('[data-saved-list-merged]').hidden, true);
});

for (const [label, outcome, merged] of [
    ['nothing moved (the move is stopped or failed): the page confirms the save itself', { moved: [], kept: [], dropped: [] }, false],
    ['codes moved: the move notice is the confirmation', { moved: ['A1'], kept: [], dropped: [] }, true],
]) {
    test(`after the hand-off, ${label}`, async () => {
        const win = makeDom(PAGE({ mode: 'shared', items: 'A1' }) + '<div data-helse="saved-list-move"></div>');
        fakeFetch(win, { A1: { name: 'Alpha' } });
        const doc = win.document;

        init(doc);
        await flush();
        doc.querySelector('[data-saved-list-merge]').click();
        doc.dispatchEvent(new win.CustomEvent('helse:saved-list-move-done', { detail: outcome }));

        assert.equal(doc.querySelector('[data-saved-list-merged]').hidden, merged);
    });
}

test('a change the move announces on the document refreshes the toggles and the count', () => {
    const win = makeDom(TOGGLE('A1') + COUNT);

    store(win, ['A1', 'B2']);
    init(win.document);
    store(win, []);
    win.document.dispatchEvent(new win.CustomEvent('helse:saved-list-change'));

    assert.equal(win.document.querySelector('[data-helse="saved-list-count"]').hidden, true);
    assert.equal(win.document.querySelector('button').getAttribute('aria-pressed'), 'false');
});

test('the CSV button downloads saved-products.csv built from the rows', async () => {
    const win = makeDom(PAGE());
    fakeFetch(win, { A1: { name: 'Alpha', price: '£1.00' } });
    const downloads = [];

    win.URL.createObjectURL = (blob) => { downloads.push({ blob }); return 'blob:x'; };
    win.URL.revokeObjectURL = () => {};
    win.HTMLAnchorElement.prototype.click = function click() { downloads.at(-1).name = this.download; };
    store(win, ['A1']);
    init(win.document);
    await flush();
    win.document.querySelector('[data-saved-list-csv]').click();

    assert.equal(downloads.length, 1);
    assert.equal(downloads[0].name, 'saved-products.csv');
    // The UTF-8 BOM is the first three bytes (text() decodes it away).
    assert.deepEqual([...new Uint8Array(await downloads[0].blob.arrayBuffer()).slice(0, 3)], [0xef, 0xbb, 0xbf]);
    assert.equal(await downloads[0].blob.text(), '"Name","Code","Type","Price"\r\n"Alpha","A1","Vitamins","£1.00"');
});

test('a failed request keeps the saved codes', async () => {
    const win = makeDom(PAGE());

    win.fetch = async () => { throw new Error('offline'); };
    store(win, ['A1']);
    init(win.document);
    await flush();

    assert.deepEqual(stored(win).map((entry) => entry.code), ['A1']);
    assert.equal(win.document.querySelector('[data-saved-list-loading]').hidden, true);
});

test('share links point at the list page with the current codes', async () => {
    const win = makeDom(PAGE(), { url: 'https://shop.test/en/_helse/list' });
    fakeFetch(win, { A1: { name: 'Alpha' }, B2: { name: 'Beta' } });
    const doc = win.document;

    store(win, ['A1', 'B2']);
    init(doc);
    initShare(doc);
    await flush();

    const url = 'https://shop.test/en/_helse/list?items=A1%2CB2';
    assert.equal(doc.querySelector('[data-share-whatsapp]').href, `https://wa.me/?text=${encodeURIComponent(url)}`);
    assert.equal(doc.querySelector('[data-share-x]').href, `https://twitter.com/intent/tweet?url=${encodeURIComponent(url)}`);
    assert.equal(
        doc.querySelector('[data-share-email]').href,
        `mailto:?subject=${encodeURIComponent('Products I wanted to share')}&body=${encodeURIComponent(`Take a look at these products: ${url}`)}`,
    );
});

test('copy link writes the URL and shows the copied label for two seconds', async (t) => {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    const win = makeDom(PAGE(), { url: 'https://shop.test/en/_helse/list' });
    const writes = [];

    Object.defineProperty(win.navigator, 'clipboard', { value: { writeText: async (text) => { writes.push(text); } }, configurable: true });
    win.document.querySelector('[data-helse="saved-list"]').dataset.codes = 'A1';
    initShare(win.document);
    const button = win.document.querySelector('[data-share-copy]');
    button.click();
    await Promise.resolve();
    await Promise.resolve();

    assert.deepEqual(writes, ['https://shop.test/en/_helse/list?items=A1']);
    assert.equal(button.querySelector('[data-share-copy-label]').textContent, 'Link copied');
    assert.equal(button.classList.contains('is-copied'), true);
    t.mock.timers.tick(2000);
    assert.equal(button.querySelector('[data-share-copy-label]').textContent, 'Copy link');
    assert.equal(button.classList.contains('is-copied'), false);
});

test('the native share button shows only with navigator.share, and print prints', async () => {
    const win = makeDom(PAGE(), { url: 'https://shop.test/en/_helse/list' });
    const shared = [];
    let printed = 0;

    win.navigator.share = async (data) => { shared.push(data); };
    win.print = () => { printed += 1; };
    win.document.querySelector('[data-helse="saved-list"]').dataset.codes = 'A1';
    initShare(win.document);
    initShare(win.document);
    const native = win.document.querySelector('[data-share-native]');

    assert.equal(native.hidden, false);
    native.click();
    win.document.querySelector('[data-helse="saved-list-print"]').click();
    await flush();

    assert.equal(shared.length, 1);
    assert.equal(shared[0].url, 'https://shop.test/en/_helse/list?items=A1');
    assert.equal(printed, 1);
});

test('without navigator.share the native button stays hidden', () => {
    const win = makeDom(PAGE());

    initShare(win.document);

    assert.equal(win.document.querySelector('[data-share-native]').hidden, true);
});
