// Cart page glue for `[data-helse="cart"]` (helse_commerce cart/component/maincart). The storefront cart script owns
// the cart: it renders a line per entry into the items container from its item template, and handles quantities,
// removal and the summary. This module only adds what the stock markup did not need:
// - each line the script inserts gets its product link (the script's REST data has no product URL; the page prints the
//   code and URL pairs in `data-product-urls`), its Helse quantity stepper (modules/quantity-stepper.js) and, for a
//   visitor without an account wish list, its saved-list toggle (modules/saved-list.js);
// - the lines printed for a visitor without JavaScript (`[data-helse="cart-static-lines"]`) are removed as soon as the
//   script renders the cart: when its first line is inserted, or on its first `ibexa-cart:cart-data-changed` on <body>
//   (an emptied cart inserts no line), whichever comes first, so the cart never shows both lists for long, or neither;
// - `data-enhanced` on the cart shows the controls that need the script (clear cart);
// - the "Updating…" spinner while the script recalculates the cart (modules/cart-busy.js).

import { bind as bindBusy } from './cart-busy.js';
import { init as initQuantityStepper } from './quantity-stepper.js';
import { init as initSavedList } from './saved-list.js';

const SELECTOR = '[data-helse="cart"]';
const ITEMS = '.ibexa-crt-maincart__items-container';
const bound = new WeakSet();

const productUrls = (cart) => {
    try {
        const pairs = JSON.parse(cart.dataset.productUrls || '[]');

        return new Map(Array.isArray(pairs) ? pairs.map(([code, url]) => [String(code), url]) : []);
    } catch {
        return new Map();
    }
};

const enhanceLine = (line, urls) => {
    line.querySelectorAll('[data-helse="cart-line-link"]').forEach((link) => {
        const url = urls.get(link.dataset.productCode);

        if (url && !link.hasAttribute('href')) {
            link.setAttribute('href', url);
        }
    });
    initQuantityStepper(line);
    initSavedList(line);
};

const bind = (cart) => {
    if (bound.has(cart)) {
        return;
    }
    bound.add(cart);

    const doc = cart.ownerDocument;
    const { MutationObserver } = doc.defaultView;
    const items = cart.querySelector(ITEMS);
    const urls = productUrls(cart);
    const removeStaticLines = () => cart.querySelector('[data-helse="cart-static-lines"]')?.remove();

    cart.dataset.enhanced = 'true';
    bindBusy(cart);

    if (items) {
        if (items.children.length > 0) {
            removeStaticLines();
        }
        [...items.children].forEach((line) => enhanceLine(line, urls));
        new MutationObserver((records) => {
            records.forEach((record) => record.addedNodes.forEach((node) => {
                if (node.nodeType === 1) {
                    removeStaticLines();
                    enhanceLine(node, urls);
                }
            }));
        }).observe(items, { childList: true });
    }

    doc.body.addEventListener('ibexa-cart:cart-data-changed', removeStaticLines, { once: true });
};

export const init = (root = document) => {
    if (root.matches?.(SELECTOR)) {
        bind(root);
    }
    root.querySelectorAll(SELECTOR).forEach(bind);
};
