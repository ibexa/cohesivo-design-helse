// The cart page's "Updating…" spinner for `[data-helse="cart"]`, bound by modules/cart-lines.js. The storefront cart
// script recalculates the cart over REST when a quantity changes, a line is removed or the cart is cleared, and only
// tells the page when it starts (`ibexa-cart:prepare-request` on document, with the request's identifier) and when it
// succeeds (`ibexa-cart:cart-data-changed` on <body>). This module:
// - counts the requests that change the cart (CHANGES) and marks the cart `cart--busy` with `aria-busy` on its summary
//   while one is pending, so the summary dims and the status in the header shows a spinner;
// - says "Updating…" in that `aria-live` status (`[data-helse="cart-status"]`, its text in `data-label`) 150 ms after
//   the request, so a fast update never flashes it;
// - clears on each successful update, and after 8 s in any case: a failed request sends no event at all.

const CHANGES = new Set([
    'ibexa-rest-cart-cart_entry-update',
    'ibexa-rest-cart_entry-remove',
    'ibexa-rest-cart-empty',
]);
const STATUS_DELAY_MS = 150;
const SAFETY_TIMEOUT_MS = 8000;
const bound = new WeakSet();

export const bind = (cart) => {
    if (bound.has(cart)) {
        return;
    }
    bound.add(cart);

    const doc = cart.ownerDocument;
    const status = cart.querySelector('[data-helse="cart-status"]');
    const summary = cart.querySelector('.ibexa-store-maincart__summary-wrapper');
    let pending = 0;
    let delay = null;
    let safety = null;

    const clear = () => {
        clearTimeout(delay);
        clearTimeout(safety);
        delay = null;
        safety = null;
        pending = 0;
        if (status) {
            status.textContent = '';
        }
        cart.classList.remove('cart--busy');
        summary?.removeAttribute('aria-busy');
    };

    const start = () => {
        pending += 1;
        clearTimeout(safety);
        safety = setTimeout(clear, SAFETY_TIMEOUT_MS);
        if (delay !== null || cart.classList.contains('cart--busy')) {
            return;
        }
        delay = setTimeout(() => {
            delay = null;
            if (status) {
                status.textContent = status.dataset.label || '';
            }
            cart.classList.add('cart--busy');
            summary?.setAttribute('aria-busy', 'true');
        }, STATUS_DELAY_MS);
    };

    doc.addEventListener('ibexa-cart:prepare-request', (event) => {
        if (CHANGES.has(event.detail?.requestIdentifier)) {
            start();
        }
    });
    doc.body.addEventListener('ibexa-cart:cart-data-changed', () => {
        if (pending > 0) {
            pending -= 1;
        }
        if (pending === 0) {
            clear();
        }
    });
};
