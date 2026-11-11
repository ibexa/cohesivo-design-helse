// "Add to cart" on a product card (`[data-helse="add-to-cart"][data-code]`, components/product_card.html.twig): the
// catalog grid's cards and the saved list's. The saved list's are inserted by modules/saved-list.js after the page
// loads, so the click is delegated from the document. A click puts one of the product into the cart through the storefront cart script (`window.ibexaCart`,
// booted on every helse_commerce page), which then updates the minicart itself; until the script has loaded the cart
// the click waits for its first `ibexa-cart:cart-data-changed`, at most 8 s.
// While it works the button is disabled. Then the label says `data-label-added` for 2 s, or the card's status
// (`[data-add-to-cart-status]`, a `role="status"` next to the button) says `data-label-failed`; the added label is
// announced there too.

const SELECTOR = '[data-helse="add-to-cart"]';
const ADDED_MS = 2000;
const LOAD_TIMEOUT_MS = 8000;
const bound = new WeakSet();

const cartLoaded = (win) => new Promise((resolve, reject) => {
    const cart = win.ibexaCart;

    if (!cart) {
        reject(new Error('No cart script on this page.'));

        return;
    }
    if (cart.isCartLoaded()) {
        resolve(cart);

        return;
    }

    const { body } = win.document;
    const timeout = win.setTimeout(() => {
        body.removeEventListener('ibexa-cart:cart-data-changed', loaded);
        reject(new Error('The cart did not load.'));
    }, LOAD_TIMEOUT_MS);
    function loaded() {
        win.clearTimeout(timeout);
        resolve(cart);
    }

    body.addEventListener('ibexa-cart:cart-data-changed', loaded, { once: true });
});

const add = async (button) => {
    const win = button.ownerDocument.defaultView;
    const label = button.querySelector('[data-add-to-cart-label]');
    const status = button.parentElement?.querySelector('[data-add-to-cart-status]');
    const idle = label?.textContent ?? '';
    const code = button.dataset.code ?? '';

    if (code === '' || button.disabled) {
        return;
    }
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    if (status) {
        status.textContent = '';
    }

    try {
        const cart = await cartLoaded(win);

        await cart.addProduct(code, 1);
        if (label) {
            label.textContent = button.dataset.labelAdded ?? idle;
        }
        if (status) {
            status.textContent = button.dataset.labelAdded ?? '';
        }
        win.setTimeout(() => {
            if (label) {
                label.textContent = idle;
            }
            button.disabled = false;
        }, ADDED_MS);
    } catch {
        if (status) {
            status.textContent = button.dataset.labelFailed ?? '';
        }
        button.disabled = false;
    } finally {
        button.removeAttribute('aria-busy');
    }
};

export const init = (root = document) => {
    const doc = root.ownerDocument ?? root;

    if (bound.has(doc)) {
        return;
    }
    bound.add(doc);

    doc.addEventListener('click', (event) => {
        const button = event.target.closest?.(SELECTOR);

        if (button) {
            event.preventDefault();
            add(button);
        }
    });
};
