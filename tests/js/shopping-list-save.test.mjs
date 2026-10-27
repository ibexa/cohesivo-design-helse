import { test } from 'node:test';
import assert from 'node:assert/strict';
import { init } from '../../src/bundle/Resources/public/js/modules/shopping-list-save.js';
import { makeDom } from './helpers/dom.mjs';

const CHANGED = 'ibexa-shopping-list:shopping-lists-data-changed';

const PILL = `<button type="button" class="save-pill" data-helse="shopping-list-pill" data-product-code="SOAP1"
    data-label-add="Save" data-label-added="Saved" data-aria-add="Save Soap to your list" data-aria-remove="Remove Soap from your list"
    data-max-number-of-entries-message="Your list is full." aria-pressed="false" aria-label="Save Soap to your list" disabled>
    <span data-save-label>Save</span></button>`;

const flush = () => new Promise((resolve) => setImmediate(resolve));

// The storefront's shopping-list service (window.ibexaShoppingList): its lists, and add/remove that answer with the
// changed list and fire the data-changed event, as the stock service does.
const fakeService = (win, lists = null, { failWith = null } = {}) => {
    const calls = [];
    const service = {
        lists,
        getShoppingLists() {
            return this.lists === null ? null : { ShoppingList: this.lists };
        },
        changed() {
            win.document.body.dispatchEvent(new win.CustomEvent(CHANGED, { detail: { shoppingList: service } }));
        },
        async addShoppingListEntries(identifier, codes) {
            calls.push(['add', identifier, codes]);
            if (failWith) {
                throw Object.assign(new Error('HTTP'), { response: { status: failWith } });
            }
            const list = this.lists.find((item) => item.identifier === identifier)
                ?? { identifier: 'wish-1', isDefault: true, entries: [] };
            list.entries = [...list.entries, ...codes.map((code) => ({ identifier: `e-${code}`, product: { code } }))];
            this.lists = [list, ...this.lists.filter((item) => item !== list)];
            this.changed();

            return { ShoppingList: list };
        },
        async removeShoppingListEntries(identifier, entryIdentifiers) {
            calls.push(['remove', identifier, entryIdentifiers]);
            const list = this.lists.find((item) => item.identifier === identifier);
            list.entries = list.entries.filter((entry) => !entryIdentifiers.includes(entry.identifier));
            this.changed();

            return { ShoppingList: list };
        },
    };
    win.ibexaShoppingList = service;

    return { service, calls };
};

const setup = (lists, options) => {
    const win = makeDom(PILL);
    const fake = fakeService(win, lists, options);

    init(win.document);

    return { win, ...fake, pill: win.document.querySelector('[data-helse="shopping-list-pill"]') };
};

test('the pill stays disabled until the lists load, then shows the saved state from them', () => {
    const { win, service, pill } = setup(null);

    assert.equal(pill.disabled, true);
    service.lists = [{ identifier: 'wish-1', isDefault: true, entries: [{ identifier: 'e1', product: { code: 'SOAP1' } }] }];
    service.changed();

    assert.equal(pill.disabled, false);
    assert.equal(pill.getAttribute('aria-pressed'), 'true');
    assert.equal(pill.querySelector('[data-save-label]').textContent, 'Saved');
    assert.equal(pill.getAttribute('aria-label'), 'Remove Soap from your list');
    assert.ok(win);
});

test('a click saves an unsaved product to the default list, creating it when there is none', async () => {
    const { pill, calls } = setup([]);

    assert.equal(pill.disabled, false);
    pill.click();
    await flush();

    assert.deepEqual(calls, [['add', 'default', ['SOAP1']]]);
    assert.equal(pill.getAttribute('aria-pressed'), 'true');
    assert.equal(pill.querySelector('[data-save-label]').textContent, 'Saved');
});

test('a click on a saved product removes its entry from the default list', async () => {
    const { pill, calls } = setup([
        { identifier: 'other', isDefault: false, entries: [] },
        { identifier: 'wish-1', isDefault: true, entries: [{ identifier: 'e1', product: { code: 'SOAP1' } }] },
    ]);

    assert.equal(pill.getAttribute('aria-pressed'), 'true');
    pill.click();
    await flush();

    assert.deepEqual(calls, [['remove', 'wish-1', ['e1']]]);
    assert.equal(pill.getAttribute('aria-pressed'), 'false');
    assert.equal(pill.getAttribute('aria-label'), 'Save Soap to your list');
});

test('a full list notifies with the pill message and leaves the product unsaved', async () => {
    const { win, pill } = setup([{ identifier: 'wish-1', isDefault: true, entries: [] }], { failWith: 406 });
    const notes = [];

    win.document.body.addEventListener('ibexa-store-notify', (event) => notes.push(event.detail));
    pill.click();
    await flush();

    assert.deepEqual(notes, [{ label: null, message: 'Your list is full.', type: 'error' }]);
    assert.equal(pill.getAttribute('aria-pressed'), 'false');
    assert.equal(pill.disabled, false);
});

test('the click does not reach the product card link around it', () => {
    const win = makeDom(`<a href="/p">${PILL}</a>`);
    let followed = 0;

    fakeService(win, []);
    win.document.querySelector('a').addEventListener('click', () => { followed += 1; });
    init(win.document);
    win.document.querySelector('[data-helse="shopping-list-pill"]').click();

    assert.equal(followed, 0);
});

test('init twice binds once', async () => {
    const { win, pill, calls } = setup([]);

    init(win.document);
    pill.click();
    await flush();

    assert.equal(calls.length, 1);
});

const MENU = `<div class="ibexa-store-add-to-shopping-list ibexa-store-add-to-shopping-list--collapsed" data-helse="shopping-list-menu">
    <button type="button" class="ibexa-store-add-to-shopping-list__toggler-btn" aria-pressed="false" aria-expanded="false"
        data-label-add="Save" data-label-added="Saved"><span data-save-label>Save</span></button>
    <div class="ibexa-sl-shopping-lists-list__lists-list"></div></div>`;

const row = (identifier, checked) => `<div class="ibexa-sl-shopping-lists-list-item"><input type="checkbox" class="ibexa-sl-shopping-lists-list-item__checkbox" value="${identifier}"${checked ? ' checked' : ''}></div>`;

test('the menu pill follows the stock rows and popup state', async () => {
    const win = makeDom(MENU);

    init(win.document);
    const menu = win.document.querySelector('[data-helse="shopping-list-menu"]');
    const toggler = menu.querySelector('button');
    const rows = menu.querySelector('.ibexa-sl-shopping-lists-list__lists-list');

    rows.innerHTML = row('a', false) + row('b', true);
    await flush();
    assert.equal(toggler.getAttribute('aria-pressed'), 'true');
    assert.equal(toggler.querySelector('[data-save-label]').textContent, 'Saved');

    menu.classList.remove('ibexa-store-add-to-shopping-list--collapsed');
    await flush();
    assert.equal(toggler.getAttribute('aria-expanded'), 'true');

    rows.querySelector('[value="b"]').checked = false;
    rows.querySelector('[value="b"]').dispatchEvent(new win.Event('change', { bubbles: true }));
    assert.equal(toggler.getAttribute('aria-pressed'), 'false');
});
