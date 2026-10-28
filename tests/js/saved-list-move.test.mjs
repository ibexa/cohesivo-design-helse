import { test } from 'node:test';
import assert from 'node:assert/strict';
import { init, move } from '../../src/bundle/Resources/public/js/modules/saved-list-move.js';
import { STORAGE_KEY } from '../../src/bundle/Resources/public/js/modules/saved-list.js';
import { makeDom } from './helpers/dom.mjs';

const CHANGED = 'ibexa-shopping-list:shopping-lists-data-changed';
const PRODUCTS_URL = '/en/_helse/saved-list/products';
const ENTRIES_URL = '/api/ibexa/v2/shopping-list/default/entries';
const LIST_URL = '/en/user/shopping-list';

const METAS = '<meta name="CSRF-Token" content="tok-1"><meta name="SiteAccess" content="en">';

const HOOK = `<div class="saved-list-move" data-helse="saved-list-move" data-products-url="${PRODUCTS_URL}"
    data-entries-url="${ENTRIES_URL}" data-list-url="${LIST_URL}"
    data-text-moved="%count% saved products were moved to your wish list."
    data-text-full="%count% saved products were moved to your wish list. Your wish list is full, so %left% stay in Saved products."
    data-text-link="View wish list">
    <div class="notice saved-list-move__card" data-saved-list-move-card>
        <div class="notice__content" data-helse="saved-list-move-status" role="status" aria-live="polite"></div>
        <button type="button" class="notice__close" data-saved-list-move-dismiss aria-label="Dismiss" hidden></button>
    </div>
</div>`;

const flush = async () => {
    for (let i = 0; i < 5; i += 1) {
        await new Promise((resolve) => setImmediate(resolve));
    }
};

const store = (win, codes) => win.localStorage.setItem(STORAGE_KEY, JSON.stringify(codes.map((code, i) => ({ code, addedAt: 1000 + i }))));

const stored = (win) => JSON.parse(win.localStorage.getItem(STORAGE_KEY) ?? '[]').map((entry) => entry.code);

// The stock shopping-list service: its lists (null until loaded) and the data-changed event the test fires.
const fakeService = (win, defaultCodes = null) => {
    const service = {
        lists: defaultCodes === null ? null : [{ identifier: 'wish-1', isDefault: true, entries: defaultCodes.map((code) => ({ identifier: `e-${code}`, product: { code } })) }],
        reloads: 0,
        getShoppingLists() {
            return this.lists === null ? null : { ShoppingList: this.lists };
        },
        loadShoppingLists() {
            this.reloads += 1;

            return Promise.resolve({});
        },
    };
    win.ibexaShoppingList = service;

    return service;
};

const loadLists = (win, service, defaultCodes) => {
    service.lists = [
        { identifier: 'other', isDefault: false, entries: [{ identifier: 'e-X', product: { code: 'X' } }] },
        { identifier: 'default', entries: defaultCodes.map((code) => ({ identifier: `e-${code}`, product: { code } })) },
    ];
    win.document.body.dispatchEvent(new win.CustomEvent(CHANGED, { detail: { shoppingList: service } }));
};

// fetch: the products endpoint resolves every code but `missing`; the entries endpoint answers `post(codes)` (a status,
// or 'network' for a rejected fetch).
const fakeFetch = (win, { missing = [], post = () => 200, onProducts = () => {} } = {}) => {
    const calls = [];
    win.fetch = async (url, options = {}) => {
        if (String(url).startsWith(PRODUCTS_URL)) {
            calls.push({ url, method: 'GET' });
            onProducts();
            const codes = decodeURIComponent(new URL(url, 'https://shop.test').searchParams.get('codes') ?? '').split(',').filter(Boolean);

            return {
                ok: true,
                status: 200,
                json: async () => ({
                    cards: Object.fromEntries(codes.filter((code) => !missing.includes(code)).map((code) => [code, '<div></div>'])),
                    rows: codes.filter((code) => !missing.includes(code)).map((code) => ({ code, name: code, type: 'T', price: null })),
                    missing: codes.filter((code) => missing.includes(code)),
                }),
            };
        }
        const body = JSON.parse(options.body);
        const codes = body.ShoppingListEntriesAdd.entries.map((entry) => entry.productCode);
        calls.push({ url, method: options.method, headers: options.headers, credentials: options.credentials, codes });
        const status = post(codes);

        if (status === 'network') {
            throw new TypeError('Failed to fetch');
        }

        return { ok: status >= 200 && status < 300, status, json: async () => ({}) };
    };

    return calls;
};

const posts = (calls) => calls.filter((call) => call.method === 'POST');

const setup = ({ codes = ['A', 'B'], metas = METAS, defaultCodes = [], fetch = {} } = {}) => {
    const win = makeDom(metas + HOOK);
    const service = fakeService(win, defaultCodes);
    const calls = fakeFetch(win, fetch);

    store(win, codes);

    return { win, service, calls, hook: win.document.querySelector('[data-helse="saved-list-move"]') };
};

const status = (win) => win.document.querySelector('[data-helse="saved-list-move-status"]');
const card = (win) => win.document.querySelector('[data-saved-list-move-card]');
const isOpen = (win) => card(win).hasAttribute('data-open');
// The live region and everything above it is never `hidden`: text written into a hidden region is often not announced.
const regionInTree = (win) => {
    for (let node = status(win); node; node = node.parentElement) {
        if (node.hidden) {
            return false;
        }
    }

    return true;
};

test('does nothing without saved products', async () => {
    const { win, calls, hook } = setup({ codes: [] });

    const result = await move(win, hook);

    assert.deepEqual(calls, []);
    assert.deepEqual(result, { moved: [], kept: [], dropped: [] });
    assert.equal(isOpen(win), false);
});

test('moves the saved codes into the default list and empties the store', async () => {
    const { win, calls, hook, service } = setup();
    const changes = [];

    win.document.addEventListener('helse:saved-list-change', () => changes.push(1));
    const result = await move(win, hook);

    assert.equal(posts(calls).length, 1);
    const [post] = posts(calls);
    assert.equal(post.url, ENTRIES_URL);
    assert.deepEqual(post.codes, ['A', 'B']);
    assert.deepEqual(post.headers, {
        Accept: 'application/json',
        'Content-Type': 'application/vnd.ibexa.api.ShoppingListEntriesAdd+json',
        'X-CSRF-Token': 'tok-1',
        'X-Siteaccess': 'en',
    });
    assert.equal(post.credentials, 'same-origin');
    assert.deepEqual(result.moved, ['A', 'B']);
    assert.deepEqual(stored(win), []);
    assert.equal(changes.length, 1);
    assert.equal(service.reloads, 1);
    assert.equal(isOpen(win), true);
    assert.equal(card(win).querySelector('[data-saved-list-move-dismiss]').hidden, false);
    const message = status(win);
    assert.match(message.textContent, /^2 saved products were moved to your wish list\./);
    assert.equal(message.querySelector('a').getAttribute('href'), LIST_URL);
    assert.equal(message.querySelector('a').textContent, 'View wish list');

    card(win).querySelector('[data-saved-list-move-dismiss]').click();
    assert.equal(isOpen(win), false);
    assert.equal(card(win).querySelector('[data-saved-list-move-dismiss]').hidden, true);
    assert.equal(status(win).textContent, '');
    assert.ok(regionInTree(win));
});

test('does not send codes already in the account list', async () => {
    const win = makeDom(METAS + HOOK);
    const service = fakeService(win);
    const calls = fakeFetch(win);
    const hook = win.document.querySelector('[data-helse="saved-list-move"]');

    store(win, ['A', 'B']);
    const running = move(win, hook);
    await flush();
    // The lists load after the move started: it waits for the change event.
    assert.equal(posts(calls).length, 0);
    loadLists(win, service, ['A']);
    const result = await running;

    assert.deepEqual(posts(calls).map((call) => call.codes), [['B']]);
    assert.deepEqual(stored(win), []);
    assert.deepEqual(result.moved.sort(), ['A', 'B']);
});

test('drops codes the products endpoint reports missing', async () => {
    const { win, calls, hook } = setup({ codes: ['A', 'C'], fetch: { missing: ['C'] } });

    const result = await move(win, hook);

    assert.deepEqual(posts(calls).map((call) => call.codes), [['A']]);
    assert.deepEqual(result.dropped, ['C']);
    assert.deepEqual(stored(win), []);
});

test('keeps what does not fit when the list is full', async () => {
    const { win, calls, hook } = setup({ fetch: { post: (codes) => (codes.length > 1 || codes[0] === 'B' ? 406 : 200) } });

    const result = await move(win, hook);

    assert.deepEqual(posts(calls).map((call) => call.codes), [['A', 'B'], ['A'], ['B']]);
    assert.deepEqual(result.moved, ['A']);
    assert.deepEqual(result.kept, ['B']);
    assert.deepEqual(stored(win), ['B']);
    assert.match(status(win).textContent, /1 saved products were moved to your wish list\. Your wish list is full, so 1 stay in Saved products\./);
});

const keepsEverything = async (name, options) => {
    test(name, async () => {
        const { win, calls, hook, service } = setup(options);

        await move(win, hook);
        // Another run on the same page (a later init or a move request) does not retry.
        await move(win, hook);

        assert.ok(posts(calls).length <= 1);
        assert.deepEqual(stored(win), ['A', 'B']);
        assert.equal(isOpen(win), false);
        assert.equal(service.reloads, 0);
    });
};

keepsEverything('keeps everything on 403', { fetch: { post: () => 403 } });
keepsEverything('keeps everything on 401', { fetch: { post: () => 401 } });
keepsEverything('keeps everything on a network error', { fetch: { post: () => 'network' } });
keepsEverything('keeps everything without a CSRF meta', { metas: '<meta name="SiteAccess" content="en">' });

test('survives a localStorage that throws', async () => {
    const win = makeDom(METAS + HOOK);
    const calls = fakeFetch(win);

    fakeService(win, []);
    Object.defineProperty(win, 'localStorage', {
        value: { getItem() { throw new Error('SecurityError'); }, setItem() { throw new Error('SecurityError'); } },
        configurable: true,
    });

    await assert.doesNotReject(move(win, win.document.querySelector('[data-helse="saved-list-move"]')));
    assert.doesNotThrow(() => init(win.document));
    await flush();
    assert.deepEqual(calls, []);
});

test('keeps a code saved in another tab during the move', async () => {
    let win;
    const setupResult = setup({ fetch: { onProducts: () => store(win, ['A', 'B', 'D']) } });

    ({ win } = setupResult);
    await move(win, setupResult.hook);

    assert.deepEqual(posts(setupResult.calls).map((call) => call.codes), [['A', 'B']]);
    assert.deepEqual(stored(win), ['D']);
});

test('runs once per page', async () => {
    const { win, calls } = setup();

    init(win.document);
    init(win.document);
    await flush();

    assert.equal(calls.filter((call) => call.method === 'GET').length, 1);
    assert.equal(posts(calls).length, 1);
    assert.deepEqual(stored(win), []);
});

test('a move request from the shared view runs the move again', async () => {
    const { win, calls } = setup();

    init(win.document);
    await flush();
    store(win, ['E']);
    win.document.dispatchEvent(new win.CustomEvent('helse:saved-list-move-request'));
    await flush();

    assert.deepEqual(posts(calls).map((call) => call.codes), [['A', 'B'], ['E']]);
    assert.deepEqual(stored(win), []);
});

test('without the hook nothing is fetched', async () => {
    const win = makeDom(METAS);
    const calls = fakeFetch(win);

    store(win, ['A']);
    init(win.document);
    await flush();

    assert.deepEqual(calls, []);
});

test('the live region is in the accessibility tree before its text is written', async () => {
    const { win, hook } = setup();
    const seen = [];

    assert.ok(regionInTree(win));
    assert.equal(status(win).textContent, '');
    // Record, at the moment the text arrives, whether the region was hidden.
    new win.MutationObserver(() => seen.push(regionInTree(win))).observe(status(win), { childList: true });
    await move(win, hook);
    await flush();

    assert.ok(seen.length > 0);
    assert.ok(seen.every(Boolean));
    assert.equal(status(win).getAttribute('role'), 'status');
    assert.equal(status(win).getAttribute('aria-live'), 'polite');
});

test('a code saved twice is posted once', async () => {
    const win = makeDom(METAS + HOOK);
    const calls = fakeFetch(win);

    fakeService(win, []);
    win.localStorage.setItem(STORAGE_KEY, JSON.stringify([{ code: 'A', addedAt: 1 }, { code: 'B', addedAt: 2 }, { code: 'A', addedAt: 3 }]));
    const result = await move(win, win.document.querySelector('[data-helse="saved-list-move"]'));

    assert.deepEqual(posts(calls).map((call) => call.codes), [['A', 'B']]);
    assert.deepEqual(result.moved, ['A', 'B']);
    assert.deepEqual(stored(win), []);
});
