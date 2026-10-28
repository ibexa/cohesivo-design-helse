import { test } from 'node:test';
import assert from 'node:assert/strict';
import { init } from '../../src/bundle/Resources/public/js/modules/cart-lines.js';
import { makeDom } from './helpers/dom.mjs';

// The cart page as helse_commerce maincart.html.twig prints it: the static lines (for a visitor without JavaScript)
// and the empty items container the storefront cart script fills from its item template.
const MARKUP = `
<div class="cart ibexa-store-maincart" data-helse="cart" data-product-urls='[["SOAP1","/en/product-catalog/cream"],["123","/en/product-catalog/vitamins?variant=123"]]'>
    <ol class="cart__static-lines" data-helse="cart-static-lines"><li class="cart-line">Cream</li></ol>
    <div class="ibexa-store-maincart__items-container ibexa-crt-maincart__items-container" role="list"></div>
</div>`;

// What the cart script inserts per entry (maincart_item.html.twig with its tokens replaced).
const line = (code, quantity = '1') => `<div class="cart-line ibexa-crt-maincart__item" role="listitem" data-cart-entry-identifier="e-${code}">
    <a class="cart-line__name" data-helse="cart-line-link" data-product-code="${code}">Name</a>
    <div class="quantity-stepper" data-helse="quantity-stepper">
        <button type="button" class="quantity-stepper__button" data-step="-1"></button>
        <input class="quantity-stepper__input ibexa-crt-maincart__quantity-input" type="number" min="1" value="${quantity}">
        <button type="button" class="quantity-stepper__button" data-step="1"></button>
    </div>
</div>`;

const flush = () => new Promise((resolve) => setImmediate(resolve));

const setup = () => {
    const win = makeDom(MARKUP);
    const doc = win.document;

    init(doc);

    return { win, doc, items: doc.querySelector('.ibexa-crt-maincart__items-container'), cart: doc.querySelector('[data-helse="cart"]') };
};

test('the cart is marked enhanced, so its script-only controls show', () => {
    const { cart } = setup();

    assert.equal(cart.dataset.enhanced, 'true');
});

test('a line the cart script inserts links its name to the product page', async () => {
    const { items } = setup();

    items.insertAdjacentHTML('beforeend', line('SOAP1'));
    items.insertAdjacentHTML('beforeend', line('123'));
    await flush();

    const links = [...items.querySelectorAll('[data-helse="cart-line-link"]')].map((link) => link.getAttribute('href'));

    assert.deepEqual(links, ['/en/product-catalog/cream', '/en/product-catalog/vitamins?variant=123']);
});

test('a line whose product URL is unknown keeps a name without a link', async () => {
    const { items } = setup();

    items.insertAdjacentHTML('beforeend', line('GONE'));
    await flush();

    assert.equal(items.querySelector('[data-helse="cart-line-link"]').hasAttribute('href'), false);
});

test('the quantity stepper of an inserted line works and fires change for the cart script', async () => {
    const { items } = setup();
    const changes = [];

    items.insertAdjacentHTML('beforeend', line('SOAP1', '2'));
    await flush();
    const input = items.querySelector('input');

    input.addEventListener('change', () => changes.push(input.value));
    items.querySelector('[data-step="1"]').click();

    assert.equal(input.value, '3');
    assert.deepEqual(changes, ['3']);
    assert.equal(items.querySelector('[data-step="-1"]').disabled, false);
});

test('the static lines go when the cart script first renders the cart', () => {
    const { win, doc } = setup();

    assert.ok(doc.querySelector('[data-helse="cart-static-lines"]'));
    doc.body.dispatchEvent(new win.CustomEvent('ibexa-cart:cart-data-changed', { detail: { cart: {} } }));

    assert.equal(doc.querySelector('[data-helse="cart-static-lines"]'), null);
});

test('the static lines go as soon as the cart script inserts its first line, even without a cart event', async () => {
    const { doc, items } = setup();

    items.insertAdjacentHTML('beforeend', line('SOAP1'));
    await flush();

    assert.equal(doc.querySelector('[data-helse="cart-static-lines"]'), null);
    assert.equal(items.querySelectorAll('.ibexa-crt-maincart__item').length, 1);
});

test('lines the cart script inserted before init also replace the static lines', () => {
    const win = makeDom(MARKUP);
    const doc = win.document;

    doc.querySelector('.ibexa-crt-maincart__items-container').insertAdjacentHTML('beforeend', line('SOAP1'));
    init(doc);

    assert.equal(doc.querySelector('[data-helse="cart-static-lines"]'), null);
    assert.equal(doc.querySelector('[data-helse="cart-line-link"]').getAttribute('href'), '/en/product-catalog/cream');
});

test('init twice binds once', async () => {
    const { doc, items } = setup();
    const changes = [];

    init(doc);
    items.insertAdjacentHTML('beforeend', line('SOAP1', '2'));
    await flush();
    const input = items.querySelector('input');

    input.addEventListener('change', () => changes.push(input.value));
    items.querySelector('[data-step="1"]').click();

    assert.deepEqual(changes, ['3']);
});

test('a page without a cart is left alone', () => {
    const win = makeDom('<p>No cart</p>');

    assert.doesNotThrow(() => init(win.document));
});

test('the saved-list toggle of an inserted line is bound, so a line saves to Saved products', async () => {
    const { items } = setup();

    items.insertAdjacentHTML('beforeend', `<div class="cart-line">
        <button type="button" class="save-toggle save-toggle--card" data-helse="saved-list-toggle" data-code="SOAP1" aria-pressed="false" aria-label="Save"
            data-label-add="Save" data-label-added="Saved" data-aria-add="Save" data-aria-remove="Remove"><span data-save-label>Save</span></button></div>`);
    await flush();
    const button = items.querySelector('[data-helse="saved-list-toggle"]');

    button.click();

    assert.equal(button.getAttribute('aria-pressed'), 'true');
});
