import { test } from 'node:test';
import assert from 'node:assert/strict';
import { init } from '../../src/bundle/Resources/public/js/modules/add-to-cart-button.js';
import { makeDom } from './helpers/dom.mjs';

// The actions of a saved-list card (components/product_card.html.twig with `add_to_cart`), inside its stretched link's card.
const MARKUP = `
<article class="card">
    <a class="card__link" href="/en/product">Cream</a>
    <div class="product-card__actions">
        <button type="button" data-helse="add-to-cart" data-code="SOAP1" data-label-added="Added to cart" data-label-failed="Could not add to cart">
            <span data-add-to-cart-label>Add to cart</span><span class="sr-only"> Cream</span>
        </button>
        <span class="sr-only" role="status" data-add-to-cart-status></span>
    </div>
</article>`;

const flush = () => new Promise((resolve) => setImmediate(resolve));

// The storefront cart script's API as the module uses it.
const fakeCart = ({ loaded = true, fails = false } = {}) => ({
    added: [],
    loaded,
    isCartLoaded() {
        return this.loaded;
    },
    addProduct(code, quantity) {
        this.added.push([code, quantity]);

        return fails ? Promise.reject(new Error('HTTP 500')) : Promise.resolve({});
    },
});

const setup = (cart) => {
    const win = makeDom(MARKUP);
    const doc = win.document;

    if (cart) {
        win.ibexaCart = cart;
    }
    init(doc);
    init(doc);

    const button = doc.querySelector('[data-helse="add-to-cart"]');

    return {
        win,
        doc,
        button,
        label: () => button.querySelector('[data-add-to-cart-label]').textContent,
        status: () => doc.querySelector('[data-add-to-cart-status]').textContent,
    };
};

test('a click puts one of the product into the cart once and says so', async () => {
    const cart = fakeCart();
    const { button, label, status } = setup(cart);

    button.click();
    assert.equal(button.disabled, true);
    await flush();

    assert.deepEqual(cart.added, [['SOAP1', 1]]);
    assert.equal(label(), 'Added to cart');
    assert.equal(status(), 'Added to cart');
    assert.equal(button.hasAttribute('aria-busy'), false);
});

test('the click is the button\'s alone, not the card link\'s', () => {
    const { win, button } = setup(fakeCart());
    let defaultPrevented = null;

    win.document.addEventListener('click', (event) => {
        defaultPrevented = event.defaultPrevented;
    });
    button.click();

    assert.equal(defaultPrevented, true);
});

test('a failed add says so and enables the button again', async () => {
    const { button, label, status } = setup(fakeCart({ fails: true }));

    button.click();
    await flush();
    await flush();

    assert.equal(status(), 'Could not add to cart');
    assert.equal(label(), 'Add to cart');
    assert.equal(button.disabled, false);
});

test('before the cart has loaded, the add waits for it', async () => {
    const cart = fakeCart({ loaded: false });
    const { win, doc, button } = setup(cart);

    button.click();
    await flush();
    assert.deepEqual(cart.added, []);

    cart.loaded = true;
    doc.body.dispatchEvent(new win.CustomEvent('ibexa-cart:cart-data-changed'));
    await flush();

    assert.deepEqual(cart.added, [['SOAP1', 1]]);
});

test('without the cart script the button says it could not add', async () => {
    const { button, status } = setup(null);

    button.click();
    await flush();

    assert.equal(status(), 'Could not add to cart');
    assert.equal(button.disabled, false);
});

test('a disabled button (the cart refuses the product) adds nothing', async () => {
    const cart = fakeCart();
    const { button } = setup(cart);

    button.disabled = true;
    button.dispatchEvent(new button.ownerDocument.defaultView.MouseEvent('click', { bubbles: true }));
    await flush();

    assert.deepEqual(cart.added, []);
});
