// The wish list's Save pill (headless AddToListButton) on top of the storefront's shopping-list JavaScript.
//
// - `[data-helse="shopping-list-pill"]`: the bare pill on product cards and the product page. One click adds the
//   product to the default list or removes it, through the storefront's shopping-list service
//   (`window.ibexaShoppingList`, the `ibexa-storefront-shopping-list-js` entry). The service loads the visitor's lists
//   with their entries and fires `ibexa-shopping-list:shopping-lists-data-changed` after every load and change, so the
//   pill's state comes from there, never from the page HTML (which is cached for everyone). The pill is rendered
//   disabled and enabled once the lists have loaded; if they never load (no JavaScript, no permission), it stays so.
// - `[data-helse="shopping-list-menu"]`: the pill that opens the stock popup of lists. The stock script owns it; this
//   keeps its `aria-pressed` (a list holding the product is checked) and `aria-expanded` (the wrapper is not
//   `--collapsed`) in step with the stock markup.
// Either way the label swaps between the button's `data-label-add` / `data-label-added`, and its accessible name
// between `data-aria-add` / `data-aria-remove` when it has them.

const PILL = '[data-helse="shopping-list-pill"]';
const MENU = '[data-helse="shopping-list-menu"]';
const CHANGED = 'ibexa-shopping-list:shopping-lists-data-changed';
const NOT_ACCEPTABLE = 406;
const DEFAULT_IDENTIFIER = 'default';
const bound = new WeakSet();
const watchedDocs = new WeakSet();

// Writes only what changed: the menu observes its own subtree, so rewriting the same label would observe itself forever.
const setAttribute = (node, name, value) => {
    if (node.getAttribute(name) !== value) {
        node.setAttribute(name, value);
    }
};

const setSaved = (button, isSaved) => {
    setAttribute(button, 'aria-pressed', isSaved ? 'true' : 'false');
    const label = button.querySelector('[data-save-label]');
    const text = isSaved ? button.dataset.labelAdded : button.dataset.labelAdd;

    if (label && text && label.textContent !== text) {
        label.textContent = text;
    }
    const aria = isSaved ? button.dataset.ariaRemove : button.dataset.ariaAdd;

    if (aria) {
        setAttribute(button, 'aria-label', aria);
    }
};

const service = (doc) => doc.defaultView?.ibexaShoppingList ?? null;

const defaultList = (lists) => lists.find((list) => list.isDefault) ?? null;

const entryOf = (list, code) => list?.entries?.find((entry) => entry.product?.code === code) ?? null;

// The pill's state from the service's lists; null while they have not loaded.
const pillState = (pill) => {
    const lists = service(pill.ownerDocument)?.getShoppingLists()?.ShoppingList;

    if (!Array.isArray(lists)) {
        return null;
    }
    const list = defaultList(lists);

    return { list, entry: entryOf(list, pill.dataset.productCode) };
};

const syncPill = (pill) => {
    const state = pillState(pill);

    if (state === null || pill.getAttribute('aria-busy') === 'true') {
        return;
    }
    setSaved(pill, state.entry !== null);
    pill.disabled = false;
};

const notify = (doc, message) => {
    if (!message) {
        return;
    }
    doc.body.dispatchEvent(new doc.defaultView.CustomEvent('ibexa-store-notify', {
        detail: { label: null, message, type: 'error' },
    }));
};

const toggle = async (pill) => {
    const doc = pill.ownerDocument;
    const shoppingList = service(doc);
    const state = pillState(pill);

    if (!shoppingList || state === null || pill.getAttribute('aria-busy') === 'true') {
        return;
    }
    pill.setAttribute('aria-busy', 'true');
    pill.disabled = true;
    try {
        if (state.entry) {
            await shoppingList.removeShoppingListEntries(state.list.identifier, [state.entry.identifier]);
        } else {
            await shoppingList.addShoppingListEntries(state.list?.identifier ?? DEFAULT_IDENTIFIER, [pill.dataset.productCode]);
        }
    } catch (error) {
        if (error?.response?.status === NOT_ACCEPTABLE) {
            notify(doc, pill.dataset.maxNumberOfEntriesMessage);
        }
    } finally {
        pill.removeAttribute('aria-busy');
        pill.disabled = false;
        syncPill(pill);
    }
};

const bindPill = (pill) => {
    pill.addEventListener('click', (event) => {
        // On a product card the pill sits beside the stretched link: the click is the pill's alone.
        event.preventDefault();
        event.stopPropagation();
        toggle(pill);
    });
    syncPill(pill);
};

const syncMenu = (menu) => {
    const toggler = menu.querySelector('.ibexa-store-add-to-shopping-list__toggler-btn');

    if (!toggler) {
        return;
    }
    setSaved(toggler, menu.querySelector('.ibexa-sl-shopping-lists-list-item__checkbox:checked') !== null);
    setAttribute(toggler, 'aria-expanded', menu.classList.contains('ibexa-store-add-to-shopping-list--collapsed') ? 'false' : 'true');
};

const bindMenu = (menu) => {
    const { MutationObserver } = menu.ownerDocument.defaultView;

    // The stock script re-renders the list rows (and their checked state) and toggles `--collapsed` on the wrapper.
    new MutationObserver(() => syncMenu(menu)).observe(menu, { childList: true, subtree: true, attributes: true, attributeFilter: ['class'] });
    // A checkbox the visitor ticks changes before the script re-renders the rows.
    menu.addEventListener('change', () => syncMenu(menu));
    syncMenu(menu);
};

const watch = (doc) => {
    if (watchedDocs.has(doc)) {
        return;
    }
    watchedDocs.add(doc);
    doc.body.addEventListener(CHANGED, () => doc.querySelectorAll(PILL).forEach(syncPill));
};

const each = (root, selector, bind) => {
    const nodes = root.matches?.(selector) ? [root, ...root.querySelectorAll(selector)] : [...root.querySelectorAll(selector)];

    nodes.forEach((node) => {
        if (!bound.has(node)) {
            bound.add(node);
            bind(node);
        }
    });
};

export const init = (root = document) => {
    const doc = root.ownerDocument ?? root;

    if (doc.body) {
        watch(doc);
    }
    each(root, PILL, bindPill);
    each(root, MENU, bindMenu);
};
