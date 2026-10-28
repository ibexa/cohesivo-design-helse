// Moves Saved products (the browser's localStorage list, saved-list.js) into the signed-in customer's default wish list.
//
// Hook: `[data-helse="saved-list-move"]` (layout/_saved_list_move.html.twig), printed only for a visitor with an account
// wish list (`helse_has_account_wishlist()`): no hook, no storage read, no request. It carries URLs and template strings
// only (the page is cached per user context): `data-products-url` (helse.saved_list_products), `data-entries-url` (the
// REST add-to-default-list route), `data-list-url` (the default wish list page), `data-text-moved` (`%count%`),
// `data-text-full` (`%count%` moved, `%left%` kept) and `data-text-link`. The notice is the card
// `[data-saved-list-move-card]` (visually hidden until it has `data-open`) holding the live region
// `[data-helse="saved-list-move-status"]` (`role="status"`, always rendered and never `hidden`, so the text written into
// it is announced) and a `[data-saved-list-move-dismiss]` button (`hidden` while the card is closed).
//
// The move, once per page (and again on `helse:saved-list-move-request` from the shared saved-list view):
// 1. read the saved codes; none, or storage that throws: done;
// 2. resolve them through the products endpoint and drop the codes it reports `missing` (the REST endpoint would reject
//    the whole batch on one invalid code);
// 3. wait for the stock shopping-list service's lists (`window.ibexaShoppingList`, its data-changed event) and skip the
//    codes the default list already holds (one duplicate also rejects the whole batch);
// 4. POST the rest in one batch; on 406 (the list is full) one code at a time in saved order until a 406;
// 5. remove what moved from the store (read again first: a code saved in another tab meanwhile stays), announce
//    `helse:saved-list-change` on the document, and ask the service to reload its lists so the Save pills follow;
// 6. show the notice when anything moved.
// Any other failure (401, 403, 5xx, network, no CSRF meta) leaves the store as it was and stops the move for this page:
// the next page load tries again.

import { CHANGE_EVENT, readEntries, writeEntries, pluralize } from './saved-list.js';

const HOOK = '[data-helse="saved-list-move"]';
const STATUS = '[data-helse="saved-list-move-status"]';
const CHANGED = 'ibexa-shopping-list:shopping-lists-data-changed';
const MOVE_REQUEST = 'helse:saved-list-move-request';
const NOT_ACCEPTABLE = 406;
const MAX_CODES = 100;

const bound = new WeakSet();
const dismissable = new WeakSet();
// Hooks whose move failed on this page: no retry until the next page load.
const stopped = new WeakSet();

const meta = (doc, name) => doc.querySelector(`meta[name="${name}"]`)?.content ?? '';

const isDefault = (list) => list?.identifier === 'default' || list?.isDefault === true;

const listsOf = (service) => {
    const lists = service?.getShoppingLists?.()?.ShoppingList;

    return Array.isArray(lists) ? lists : null;
};

// The codes in the default wish list, once the stock service has loaded the lists. Listening starts before anything
// else, so the first data-changed event is not missed while the products request runs.
const accountCodes = (win) => new Promise((resolve) => {
    const doc = win.document;
    const done = (lists) => resolve(new Set((lists.find(isDefault)?.entries ?? []).map((entry) => entry.product?.code).filter(Boolean)));
    const current = listsOf(win.ibexaShoppingList);

    if (current) {
        done(current);

        return;
    }
    const onChange = (event) => {
        const lists = listsOf(event.detail?.shoppingList ?? win.ibexaShoppingList);

        if (lists) {
            doc.body.removeEventListener(CHANGED, onChange);
            done(lists);
        }
    };

    doc.body.addEventListener(CHANGED, onChange);
});

// `{resolved, missing}` from the products endpoint, or null when it fails.
const resolve = async (win, url, codes) => {
    const separator = url.includes('?') ? '&' : '?';
    const resolved = new Set();
    const missing = new Set();

    try {
        for (let start = 0; start < codes.length; start += MAX_CODES) {
            const batch = codes.slice(start, start + MAX_CODES);
            const response = await win.fetch(`${url}${separator}codes=${encodeURIComponent(batch.join(','))}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });

            if (!response.ok) {
                return null;
            }
            const data = await response.json();

            (data.rows ?? []).forEach((row) => resolved.add(row.code));
            (data.missing ?? []).forEach((code) => missing.add(code));
        }
    } catch {
        return null;
    }

    return { resolved, missing };
};

// The REST status of one POST; 0 for a network error.
const post = async (win, url, headers, codes) => {
    try {
        const response = await win.fetch(url, {
            method: 'POST',
            headers,
            credentials: 'same-origin',
            body: JSON.stringify({ ShoppingListEntriesAdd: { entries: codes.map((productCode) => ({ productCode })) } }),
        });

        return response.status;
    } catch {
        return 0;
    }
};

const ok = (status) => status >= 200 && status < 300;

// Removes `codes` from the store as it is now (another tab may have changed it).
const forget = (win, codes) => {
    const gone = new Set(codes);
    const entries = readEntries(win);
    const next = entries.filter((entry) => !gone.has(entry.code));

    if (next.length !== entries.length) {
        writeEntries(win, next);
    }
};

// `kept` is the number left behind by a full list (0: the plain notice).
const showNotice = (hook, moved, kept) => {
    const status = hook.querySelector(STATUS);
    const card = status?.closest('[data-saved-list-move-card]') ?? null;
    const dismiss = card?.querySelector('[data-saved-list-move-dismiss]') ?? null;

    if (!status || !card) {
        return;
    }
    const doc = hook.ownerDocument;
    const locale = doc.documentElement.lang || 'en';
    const template = kept > 0 ? hook.dataset.textFull : hook.dataset.textMoved;
    const link = doc.createElement('a');

    link.href = hook.dataset.listUrl ?? '';
    link.textContent = hook.dataset.textLink ?? '';
    if (dismiss && !dismissable.has(dismiss)) {
        dismissable.add(dismiss);
        dismiss.addEventListener('click', () => {
            card.removeAttribute('data-open');
            dismiss.hidden = true;
            status.replaceChildren();
        });
    }
    // The region stays in the accessibility tree throughout: only the card opens, then the text goes in.
    card.setAttribute('data-open', '');
    if (dismiss) {
        dismiss.hidden = false;
    }
    status.replaceChildren(`${pluralize(template ?? '', moved, locale).replaceAll('%left%', String(kept))} `, link);
};

const reloadLists = (win) => {
    const service = win.ibexaShoppingList;

    if (typeof service?.loadShoppingLists !== 'function') {
        return;
    }
    try {
        Promise.resolve(service.loadShoppingLists(service.userId ?? null)).catch(() => {});
    } catch {
        // The pills catch up on the next page.
    }
};

export async function move(win, hook) {
    const result = { moved: [], kept: [], dropped: [] };

    if (stopped.has(hook)) {
        return result;
    }
    // readEntries swallows storage errors (blocked, corrupt): an unreadable store is an empty one.
    const entries = readEntries(win);

    if (entries.length === 0) {
        return result;
    }
    const inAccount = accountCodes(win);
    // Once each: the REST endpoint rejects a whole batch that names a code twice (UniqueProductCodesInBatch), and two
    // tabs saving at once can leave a code twice in the store.
    const codes = [...new Set(entries.map((entry) => entry.code))];
    const products = await resolve(win, hook.dataset.productsUrl ?? '', codes);

    if (products === null) {
        stopped.add(hook);

        return result;
    }
    result.dropped = codes.filter((code) => products.missing.has(code));
    if (result.dropped.length > 0) {
        forget(win, result.dropped);
    }
    const present = await inAccount;
    const wanted = codes.filter((code) => products.resolved.has(code) && !products.missing.has(code));
    const already = wanted.filter((code) => present.has(code));
    const toPost = wanted.filter((code) => !present.has(code));
    const token = meta(win.document, 'CSRF-Token');

    let full = false;

    result.moved = [...already];
    if (toPost.length > 0) {
        if (token === '') {
            stopped.add(hook);

            return { ...result, moved: [] };
        }
        const headers = {
            Accept: 'application/json',
            'Content-Type': 'application/vnd.ibexa.api.ShoppingListEntriesAdd+json',
            'X-CSRF-Token': token,
        };
        const siteaccess = meta(win.document, 'SiteAccess');

        if (siteaccess !== '') {
            headers['X-Siteaccess'] = siteaccess;
        }
        const url = hook.dataset.entriesUrl ?? '';
        const status = await post(win, url, headers, toPost);

        if (ok(status)) {
            result.moved.push(...toPost);
        } else if (status === NOT_ACCEPTABLE) {
            // The list is full: what fits goes in, in saved order, until the first code that does not.
            for (const [i, code] of toPost.entries()) {
                const single = await post(win, url, headers, [code]);

                if (!ok(single)) {
                    result.kept = toPost.slice(i);
                    full = single === NOT_ACCEPTABLE;
                    if (!full) {
                        stopped.add(hook);
                    }
                    break;
                }
                result.moved.push(code);
            }
        } else {
            stopped.add(hook);

            return { ...result, moved: [] };
        }
    }
    if (result.moved.length === 0) {
        return result;
    }
    forget(win, result.moved);
    win.document.dispatchEvent(new win.CustomEvent(CHANGE_EVENT));
    reloadLists(win);
    showNotice(hook, result.moved.length, full ? result.kept.length : 0);

    return result;
}

const bindHook = (hook) => {
    const doc = hook.ownerDocument;
    const win = doc.defaultView;
    let running = null;
    let again = false;

    const run = () => {
        if (running) {
            again = true;

            return;
        }
        running = move(win, hook).catch(() => {}).finally(() => {
            running = null;
            if (again) {
                again = false;
                run();
            }
        });
    };

    doc.addEventListener(MOVE_REQUEST, run);
    run();
};

export const init = (root = document) => {
    const doc = root.ownerDocument ?? root;
    const hook = root.matches?.(HOOK) ? root : root.querySelector?.(HOOK);

    // One hook per page; a fragment inserted later never carries another.
    if (!hook || !doc.defaultView || bound.has(doc)) {
        return;
    }
    bound.add(doc);
    bindHook(hook);
};
