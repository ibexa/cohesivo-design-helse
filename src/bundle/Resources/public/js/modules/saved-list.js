// The saved list: the localStorage wish list of installs without the wish list bundle (headless lib/savedList and
// SavedListView). The list is the visitor's alone and lives in the browser, so the page HTML (cached for everyone)
// never carries it: everything below is filled in here.
//
// Storage (headless lib/savedList/storage.ts): `helse.savedList.v1`, a JSON array of `{code, addedAt}` sorted by
// `addedAt`. Invalid entries are dropped and storage errors swallowed (private mode, blocked storage: the list then
// works for the page view only). Other tabs' changes arrive through the `storage` event.
//
// Hooks:
// - `[data-helse="saved-list-toggle"][data-code]`: a product's Save button (components/product_save). Pressed while
//   the product is saved; its label and accessible name swap between `data-label-add` / `data-label-added` and
//   `data-aria-add` / `data-aria-remove`.
// - `[data-helse="saved-list-count"]`: the header badge (layout/_saved_list_link), the count, hidden while 0.
// - `[data-helse="saved-list"]`: the list page (saved_list/index.html.twig). It asks `data-products-url` for the
//   cards and rows of the codes, renders them, and drops the codes the server reports `missing` from the list.
//   `data-mode="shared"` shows the codes of `data-items` read-only, with "Save these to my list", which adds only the
//   codes that resolved. The page writes the codes it shows into its `data-codes` and fires `helse:saved-list-change`
//   for the share group (saved-list-share.js). With the move hook on the page (`[data-helse="saved-list-move"]`, a
//   visitor with an account wish list), "Save these to my list" writes the codes to the store and asks the move
//   (saved-list-move.js) to run with `helse:saved-list-move-request` on the document; the move's notice confirms it,
//   or, when the run's `helse:saved-list-move-done` reports nothing moved, the page's own "saved" line does.
//
// `readEntries` / `writeEntries` are the storage helpers the move shares. When the move changes the store it fires
// `helse:saved-list-change` on the document itself, and the toggles and the badge read the storage again.

import { init as initReveal } from './reveal.js';

export const STORAGE_KEY = 'helse.savedList.v1';
export const CHANGE_EVENT = 'helse:saved-list-change';

const TOGGLE = '[data-helse="saved-list-toggle"]';
const COUNT = '[data-helse="saved-list-count"]';
const LIST = '[data-helse="saved-list"]';
const MOVE = '[data-helse="saved-list-move"]';
const MOVE_REQUEST = 'helse:saved-list-move-request';
const MOVE_DONE = 'helse:saved-list-move-done';
const MAX_CODES = 100;
const CSV_NAME = 'saved-products.csv';

const bound = new WeakSet();
const stores = new WeakMap();

// ---- Storage ----

export const readEntries = (win) => {
    try {
        const parsed = JSON.parse(win.localStorage.getItem(STORAGE_KEY) ?? '[]');

        return Array.isArray(parsed)
            ? parsed.filter((entry) => entry && typeof entry.code === 'string' && typeof entry.addedAt === 'number')
                .sort((a, b) => a.addedAt - b.addedAt)
            : [];
    } catch {
        return [];
    }
};

export const writeEntries = (win, entries) => {
    try {
        win.localStorage.setItem(STORAGE_KEY, JSON.stringify(entries));
    } catch {
        // Blocked storage: the list still works for this page view.
    }
};

// One store per document: the entries in memory, and the views to refresh after every change.
const storeFor = (doc) => {
    if (stores.has(doc)) {
        return stores.get(doc);
    }
    const win = doc.defaultView;
    const store = {
        entries: readEntries(win),
        views: new Set(),
        codes() {
            return this.entries.map((entry) => entry.code);
        },
        has(code) {
            return this.entries.some((entry) => entry.code === code);
        },
        commit(next) {
            this.entries = next;
            writeEntries(win, next);
            this.emit();
        },
        emit() {
            syncControls(doc, this);
            this.views.forEach((view) => view());
        },
    };

    stores.set(doc, store);
    win.addEventListener('storage', (event) => {
        // `key` is null when another tab cleared the whole storage.
        if (event.key === STORAGE_KEY || event.key === null) {
            store.entries = readEntries(win);
            store.emit();
        }
    });
    // The move (saved-list-move.js) announces its own store writes on the document; the list page's event bubbles up
    // from the list itself and is not one of them.
    doc.addEventListener(CHANGE_EVENT, (event) => {
        if (event.target === doc) {
            store.entries = readEntries(win);
            store.emit();
        }
    });

    return store;
};

const add = (store, code) => {
    if (!store.has(code)) {
        store.commit([...store.entries, { code, addedAt: Date.now() }]);
    }
};

const remove = (store, code) => store.commit(store.entries.filter((entry) => entry.code !== code));

const prune = (store, codes) => {
    const gone = new Set(codes);
    const next = store.entries.filter((entry) => !gone.has(entry.code));

    if (next.length !== store.entries.length) {
        store.commit(next);
    }
};

const merge = (store, codes) => {
    const seen = new Set(store.codes());
    const base = Date.now();
    const additions = codes.filter((code) => !seen.has(code) && seen.add(code)).map((code, i) => ({ code, addedAt: base + i }));

    if (additions.length > 0) {
        store.commit([...store.entries, ...additions]);
    }
};

// ---- Toggles and the header badge ----

const setAttribute = (node, name, value) => {
    if (value && node.getAttribute(name) !== value) {
        node.setAttribute(name, value);
    }
};

const syncToggle = (button, store) => {
    const saved = store.has(button.dataset.code ?? '');
    const label = button.querySelector('[data-save-label]');
    const text = saved ? button.dataset.labelAdded : button.dataset.labelAdd;

    setAttribute(button, 'aria-pressed', saved ? 'true' : 'false');
    setAttribute(button, 'aria-label', saved ? button.dataset.ariaRemove : button.dataset.ariaAdd);
    if (label && text) {
        label.textContent = text;
    }
};

const syncCount = (badge, store) => {
    const count = store.entries.length;

    badge.textContent = String(count);
    badge.hidden = count === 0;
};

function syncControls(doc, store) {
    doc.querySelectorAll(TOGGLE).forEach((button) => syncToggle(button, store));
    doc.querySelectorAll(COUNT).forEach((badge) => syncCount(badge, store));
}

const bindToggle = (button, store) => {
    button.addEventListener('click', (event) => {
        // On a product card the toggle sits beside the stretched link: the click is the toggle's alone.
        event.preventDefault();
        event.stopPropagation();
        const code = button.dataset.code ?? '';

        if (code !== '') {
            (store.has(code) ? remove : add)(store, code);
        }
    });
    syncToggle(button, store);
};

// ---- Plural label and CSV ----

// Picks the form of a Symfony plural message (`one|other`, Polish `one|few|many`) for `count`, as the translator
// would for the page language, and puts the count in.
export const pluralize = (message, count, locale) => {
    const forms = message.split('|');
    let index = forms.length - 1;

    try {
        const category = new Intl.PluralRules(locale).select(count);

        if (category === 'one') {
            index = 0;
        } else if (category === 'few' && forms.length > 2) {
            index = 1;
        }
    } catch {
        index = count === 1 ? 0 : forms.length - 1;
    }

    return (forms[index] ?? forms[0]).replaceAll('%count%', String(count));
};

// A cell that starts with = + - or @ (after any leading whitespace), or with a tab or carriage return, is a formula to a
// spreadsheet; an apostrophe in front makes it text (CSV injection).
const FORMULA = /^(?:\s*[=+\-@]|[\t\r])/;
const quote = (value) => {
    const text = String(value ?? '');

    return `"${(FORMULA.test(text) ? `'${text}` : text).replaceAll('"', '""')}"`;
};

// The CSV of the rows (headless SavedListExport): a UTF-8 BOM (U+FEFF) so Excel reads accents right, CRLF line ends and
// every field quoted, the header row included.
export const buildCsv = (rows, headers) => `\uFEFF${[
    [headers.name, headers.code, headers.type, headers.price],
    ...rows.map((row) => [row.name, row.code, row.type, row.price ?? '']),
].map((fields) => fields.map(quote).join(',')).join('\r\n')}`;

const download = (doc, text) => {
    const win = doc.defaultView;
    const url = win.URL.createObjectURL(new win.Blob([text], { type: 'text/csv;charset=utf-8;' }));
    const link = doc.createElement('a');

    link.href = url;
    link.download = CSV_NAME;
    // Firefox follows a programmatic click only on an attached link.
    doc.body.appendChild(link);
    link.click();
    link.remove();
    win.URL.revokeObjectURL(url);
};

// ---- The list page ----

const bindList = (root, store) => {
    const doc = root.ownerDocument;
    const win = doc.defaultView;
    const shared = root.dataset.mode === 'shared';
    const sharedCodes = (root.dataset.items ?? '').split(',').map((code) => code.trim()).filter(Boolean);
    const part = (name) => root.querySelector(`[data-saved-list-${name}]`);
    const loading = part('loading');
    const empty = part('empty');
    const toolbar = shared ? part('shared-toolbar') : part('toolbar');
    const grid = part('grid');
    const print = part('print');
    const headers = {
        name: print?.dataset.csvName ?? 'Name',
        code: print?.dataset.csvCode ?? 'Code',
        type: print?.dataset.csvType ?? 'Type',
        price: print?.dataset.csvPrice ?? 'Price',
    };
    const locale = doc.documentElement.lang || 'en';
    // What the server answered, by code: {card, row}; and the codes it reported missing.
    const loaded = new Map();
    const missing = new Set();
    const items = new Map();
    let request = 0;

    const codes = () => (shared ? sharedCodes : store.codes());
    const shown = () => codes().filter((code) => loaded.has(code));

    const item = (code) => {
        if (!items.has(code)) {
            const node = doc.createElement('div');

            node.className = 'listing-grid__item reveal';
            node.innerHTML = loaded.get(code).card;
            items.set(code, node);
        }

        return items.get(code);
    };

    const printRow = ({ row }) => {
        const li = doc.createElement('li');
        const name = doc.createElement('div');
        const meta = doc.createElement('div');
        const parts = [`${headers.code}: ${row.code}`, `${headers.type}: ${row.type}`];

        if (row.price) {
            parts.push(`${headers.price}: ${row.price}`);
        }
        li.className = 'saved-list-print-row';
        name.className = 'saved-list-print-name';
        name.textContent = row.name;
        meta.className = 'saved-list-print-meta';
        meta.textContent = parts.join(' · ');
        li.append(name, meta);

        return li;
    };

    const paint = () => {
        const visible = shown();

        if (loading) {
            loading.hidden = true;
        }
        if (empty) {
            empty.hidden = visible.length > 0;
        }
        if (toolbar) {
            toolbar.hidden = !shared && visible.length === 0;
        }
        root.querySelectorAll('[data-saved-list-count]').forEach((node) => {
            node.textContent = pluralize(root.dataset.countLabel ?? '%count%', visible.length, locale);
        });
        visible.forEach((code, i) => item(code).style.setProperty('--reveal-delay', `${Math.min(i, 6) * 60}ms`));
        grid?.replaceChildren(...visible.map(item));
        print?.replaceChildren(...visible.map((code) => printRow(loaded.get(code))));
        if (grid) {
            init(grid);
            initReveal(grid);
        }
        root.dataset.codes = visible.join(',');
        root.dispatchEvent(new win.CustomEvent(CHANGE_EVENT, { bubbles: true, detail: { codes: visible } }));
    };

    const fetchCodes = async (wanted) => {
        const url = root.dataset.productsUrl ?? '';
        const separator = url.includes('?') ? '&' : '?';

        for (let start = 0; start < wanted.length; start += MAX_CODES) {
            const batch = wanted.slice(start, start + MAX_CODES);
            const response = await win.fetch(`${url}${separator}codes=${encodeURIComponent(batch.join(','))}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }
            const data = await response.json();

            (data.rows ?? []).forEach((row) => {
                if (typeof data.cards?.[row.code] === 'string') {
                    loaded.set(row.code, { card: data.cards[row.code], row });
                }
            });
            (data.missing ?? []).forEach((code) => missing.add(code));
        }
    };

    const render = async () => {
        const wanted = codes().filter((code) => !loaded.has(code) && !missing.has(code));

        if (wanted.length === 0) {
            paint();

            return;
        }
        const current = ++request;

        if (loading && grid?.childElementCount === 0) {
            loading.hidden = false;
        }
        try {
            await fetchCodes(wanted);
        } catch {
            // A failed request leaves the codes saved; they load again next time.
        }
        if (current !== request) {
            return;
        }
        // The shared list is not the visitor's: only the personal one drops what no longer exists.
        if (!shared && missing.size > 0) {
            prune(store, [...missing]);
        }
        paint();
    };

    if (!shared) {
        store.views.add(() => {
            render();
        });
    }
    part('clear')?.addEventListener('click', () => store.commit([]));
    part('csv')?.addEventListener('click', () => download(doc, buildCsv(shown().map((code) => loaded.get(code).row), headers)));
    const mergeButton = part('merge');

    mergeButton?.addEventListener('click', () => {
        // Only codes that resolved here: a stale or made-up code in a shared link never reaches the visitor's list.
        merge(store, shown());
        mergeButton.hidden = true;
        const done = part('merged');
        const confirm = () => {
            if (done) {
                done.hidden = false;
            }
        };

        // With an account wish list the codes go on into it, and the move's notice is the confirmation; when the move
        // moves nothing (stopped on this page, the lists did not load) the page confirms the save to Saved products.
        if (doc.querySelector(MOVE)) {
            doc.addEventListener(MOVE_DONE, (event) => {
                if ((event.detail?.moved ?? []).length === 0) {
                    confirm();
                }
            }, { once: true });
            doc.dispatchEvent(new win.CustomEvent(MOVE_REQUEST));

            return;
        }
        confirm();
    });
    render();
};

// ---- init ----

const each = (root, selector, bind) => {
    const nodes = root.matches?.(selector) ? [root, ...root.querySelectorAll(selector)] : [...root.querySelectorAll(selector)];

    nodes.forEach((node) => {
        if (!bound.has(node)) {
            bound.add(node);
            bind(node);
        }
    });
};

export function init(root = document) {
    const doc = root.ownerDocument ?? root;
    const hooks = `${TOGGLE}, ${COUNT}, ${LIST}`;

    // A page with none of the hooks never reads the storage.
    if (!doc.defaultView || (!root.matches?.(hooks) && !root.querySelector(hooks))) {
        return;
    }
    const store = storeFor(doc);

    each(root, TOGGLE, (button) => bindToggle(button, store));
    each(root, COUNT, (badge) => syncCount(badge, store));
    each(root, LIST, (list) => bindList(list, store));
}
