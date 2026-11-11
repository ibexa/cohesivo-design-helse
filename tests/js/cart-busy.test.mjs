import { test } from 'node:test';
import assert from 'node:assert/strict';
import { bind } from '../../src/bundle/Resources/public/js/modules/cart-busy.js';
import { makeDom } from './helpers/dom.mjs';

// The parts of helse_commerce maincart.html.twig the spinner touches: the status in the header and the summary.
const MARKUP = `
<div class="cart ibexa-store-maincart" data-helse="cart">
    <span class="cart__status" data-helse="cart-status" data-label="Updating…" aria-live="polite"></span>
    <aside class="cart__aside ibexa-store-maincart__summary-wrapper"></aside>
</div>`;

const setup = (t) => {
    t.mock.timers.enable({ apis: ['setTimeout'] });

    const win = makeDom(MARKUP);
    const doc = win.document;
    const cart = doc.querySelector('[data-helse="cart"]');

    bind(cart);

    // What the storefront cart script dispatches: before each REST request, and after a successful update.
    const request = (requestIdentifier) => doc.dispatchEvent(new win.CustomEvent('ibexa-cart:prepare-request', { detail: { requestIdentifier } }));
    const changed = () => doc.body.dispatchEvent(new win.CustomEvent('ibexa-cart:cart-data-changed', { detail: {} }));

    return {
        cart,
        request,
        changed,
        status: () => cart.querySelector('[data-helse="cart-status"]').textContent,
        busy: () => cart.classList.contains('cart--busy') && cart.querySelector('aside').getAttribute('aria-busy') === 'true',
    };
};

test('a quantity change shows "Updating…" after 150 ms, and the update clears it', (t) => {
    const { request, changed, status, busy } = setup(t);

    request('ibexa-rest-cart-cart_entry-update');
    t.mock.timers.tick(149);
    assert.equal(busy(), false);
    assert.equal(status(), '');

    t.mock.timers.tick(1);
    assert.equal(busy(), true);
    assert.equal(status(), 'Updating…');

    changed();
    assert.equal(busy(), false);
    assert.equal(status(), '');
});

test('removing a line and clearing the cart show it too', (t) => {
    const { request, changed, busy } = setup(t);

    for (const identifier of ['ibexa-rest-cart_entry-remove', 'ibexa-rest-cart-empty']) {
        request(identifier);
        t.mock.timers.tick(150);
        assert.equal(busy(), true, identifier);
        changed();
    }
});

test('an update faster than 150 ms never shows it', (t) => {
    const { request, changed, busy } = setup(t);

    request('ibexa-rest-cart-cart_entry-update');
    t.mock.timers.tick(100);
    changed();
    t.mock.timers.tick(500);

    assert.equal(busy(), false);
});

test('requests that do not change the cart are ignored', (t) => {
    const { request, busy } = setup(t);

    ['ibexa-rest-cart-summary', 'ibexa-rest-cart-cart_view', 'ibexa-rest-cart-move-entries-to-shopping-list', undefined].forEach(request);
    t.mock.timers.tick(500);

    assert.equal(busy(), false);
});

test('two lines updating at once stay busy until both are done', (t) => {
    const { request, changed, busy } = setup(t);

    request('ibexa-rest-cart-cart_entry-update');
    request('ibexa-rest-cart-cart_entry-update');
    t.mock.timers.tick(150);
    changed();
    assert.equal(busy(), true);

    changed();
    assert.equal(busy(), false);
});

test('a failed request (no event) clears after 8 s', (t) => {
    const { request, busy, status } = setup(t);

    request('ibexa-rest-cart-cart_entry-update');
    t.mock.timers.tick(7999);
    assert.equal(busy(), true);

    t.mock.timers.tick(1);
    assert.equal(busy(), false);
    assert.equal(status(), '');
});

test('the initial cart load, which sends no change request, leaves it idle', (t) => {
    const { changed, busy } = setup(t);

    changed();
    t.mock.timers.tick(500);

    assert.equal(busy(), false);
});
