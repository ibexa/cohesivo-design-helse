import { test } from 'node:test';
import assert from 'node:assert/strict';
import { init, DEBOUNCE_MS, MAX_QUERY_LENGTH } from '../../src/bundle/Resources/public/js/modules/search-overlay.js';
import { init as initPortal } from '../../src/bundle/Resources/public/js/modules/portal-actions.js';
import { makeDom } from './helpers/dom.mjs';

// The hooks of layout/search_overlay.html.twig and the header trigger, with the English texts.
const PAGE = `
<a href="/en/search" id="trigger" data-helse="search-open" aria-keyshortcuts="Meta+K Control+K">Search</a>
<button id="elsewhere">x</button>
<dialog class="search-overlay" data-helse="search-overlay" aria-labelledby="search-overlay-title"
        data-suggest-url="/en/_helse/search/suggest" data-search-url="/en/search"
        data-hint="Type at least 2 characters." data-empty="No results for “%query%”."
        data-error="Search is unavailable right now." data-view-all="View all %count% results">
    <div class="search-overlay__panel">
        <h2 id="search-overlay-title">Search Helse</h2>
        <input type="text" id="search-overlay-input" data-helse="search-overlay-input" role="combobox"
               aria-expanded="false" aria-controls="search-overlay-listbox" aria-autocomplete="list">
        <button type="button" id="close" data-helse="search-overlay-close">x</button>
        <p data-helse="search-overlay-status" role="status" aria-live="polite">Type at least 2 characters.</p>
        <div data-helse="search-overlay-skeleton" hidden>
            <div class="search-overlay__skeleton-row"></div><div class="search-overlay__skeleton-row"></div>
            <div class="search-overlay__skeleton-row"></div><div class="search-overlay__skeleton-row"></div>
        </div>
        <ul id="search-overlay-listbox" data-helse="search-overlay-listbox" role="listbox"></ul>
        <template data-helse="search-overlay-view-all"><a class="search-overlay__view-all" href="/en/search"></a></template>
    </div>
</dialog>`;

const hit = (id, extra = {}) => ({ id, name: `Hit ${id}`, typeLabel: 'Article', snippet: `Snippet ${id}`, href: `/en/hit-${id}`, ...extra });

// Records whether anything prevented a click on `link` by the time it reaches the document, then cancels it there
// (after every page listener has run), because jsdom cannot navigate and would log that it could not.
const followLink = (win, link) => {
    let prevented = null;

    win.document.addEventListener('click', (event) => {
        if (event.target === link) {
            prevented = event.defaultPrevented;
            event.preventDefault();
        }
    });

    return () => prevented;
};

// Lets pending promise callbacks (fetch → json → render) run.
const flush = () => new Promise((resolve) => setImmediate(resolve));

const setup = ({ html = PAGE, initTwice = false, portalFirst = false } = {}) => {
    const win = makeDom(html);
    const doc = win.document;

    // A manual clock on the window the module schedules on.
    let now = 0;
    let timers = [];
    let nextId = 1;
    win.setTimeout = (fn, ms) => {
        const id = nextId++;

        timers.push({ id, fn, at: now + ms });

        return id;
    };
    win.clearTimeout = (id) => {
        timers = timers.filter((timer) => timer.id !== id);
    };
    const tick = (ms) => {
        now += ms;
        const due = timers.filter((timer) => timer.at <= now);

        timers = timers.filter((timer) => timer.at > now);
        due.forEach((timer) => timer.fn());
    };

    // Each fetch stays pending until the test answers it; like the real one, it rejects once aborted.
    const fetches = [];
    win.fetch = (url, { signal } = {}) => new Promise((resolve, reject) => {
        const call = {
            url,
            signal,
            answer: (body) => resolve({ ok: true, status: 200, json: async () => body }),
            fail: (error) => reject(error),
        };

        fetches.push(call);
        signal?.addEventListener('abort', () => reject(new win.DOMException('The operation was aborted.', 'AbortError')));
    });

    if (portalFirst) {
        initPortal(doc);
    }
    init(doc);
    if (initTwice) {
        init(doc);
    }

    const dialog = doc.querySelector('[data-helse="search-overlay"]');
    const input = doc.getElementById('search-overlay-input');
    const status = doc.querySelector('[data-helse="search-overlay-status"]');
    const skeleton = doc.querySelector('[data-helse="search-overlay-skeleton"]');
    const listbox = doc.getElementById('search-overlay-listbox');

    const key = (target, keyName, init = {}) => {
        const event = new win.KeyboardEvent('keydown', { key: keyName, bubbles: true, cancelable: true, ...init });

        target.dispatchEvent(event);

        return event;
    };
    const type = (value) => {
        input.value = value;
        input.dispatchEvent(new win.Event('input', { bubbles: true }));
    };
    const open = () => key(doc.body, 'k', { ctrlKey: true });
    const options = () => [...listbox.querySelectorAll('[role="option"]')];

    // Opens, types and answers the one fetch with `body`.
    const search = async (value, body) => {
        if (!dialog.open) {
            open();
        }
        type(value);
        tick(DEBOUNCE_MS);
        fetches.at(-1).answer(body);
        await flush();
    };

    return { win, doc, dialog, input, status, skeleton, listbox, fetches, tick, key, type, open, options, search };
};

test('Ctrl+K opens the dialog, focuses the input and locks page scroll', () => {
    const { doc, dialog, input, open } = setup();
    const event = open();

    assert.ok(event.defaultPrevented, 'the browser shortcut is suppressed');
    assert.ok(dialog.open);
    assert.equal(doc.activeElement, input);
    assert.equal(doc.documentElement.style.overflow, 'hidden');
});

test('Meta+K (⌘K) toggles it: a second press closes it', () => {
    const { doc, dialog, key } = setup();

    key(doc.body, 'k', { metaKey: true });
    assert.ok(dialog.open);
    key(doc.body, 'K', { metaKey: true });
    assert.ok(!dialog.open);
});

test('a plain click on the trigger opens the overlay instead of following the link', () => {
    const { win, doc, dialog, input } = setup();
    const trigger = doc.getElementById('trigger');
    const event = new win.MouseEvent('click', { bubbles: true, cancelable: true, button: 0 });

    trigger.dispatchEvent(event);

    assert.ok(event.defaultPrevented);
    assert.ok(dialog.open);
    assert.equal(doc.activeElement, input);
});

test('a modified click on the trigger is left to the browser (open the search page in a new tab)', () => {
    const { win, doc, dialog } = setup();
    const event = new win.MouseEvent('click', { bubbles: true, cancelable: true, button: 0, metaKey: true });
    const prevented = followLink(win, doc.getElementById('trigger'));

    doc.getElementById('trigger').dispatchEvent(event);

    assert.equal(prevented(), false);
    assert.ok(!dialog.open);
});

test('typing one character shows the hint and fetches nothing', () => {
    const { status, skeleton, fetches, open, type, tick } = setup();

    open();
    type('h');
    tick(1000);

    assert.equal(fetches.length, 0);
    assert.equal(status.textContent, 'Type at least 2 characters.');
    assert.ok(skeleton.hidden);
});

test('spaces do not count towards the two characters', () => {
    const { fetches, open, type, tick } = setup();

    open();
    type(' h ');
    tick(1000);

    assert.equal(fetches.length, 0);
});

test('typing two characters fetches once, 250 ms later, and shows the skeleton meanwhile', () => {
    const { fetches, skeleton, status, open, type, tick } = setup();

    open();
    type('he');
    tick(DEBOUNCE_MS - 1);
    assert.equal(fetches.length, 0, 'debounced');
    assert.ok(!skeleton.hidden, 'the skeleton shows while the request is pending');
    assert.equal(skeleton.querySelectorAll('.search-overlay__skeleton-row').length, 4);
    assert.equal(status.textContent, '');

    tick(1);
    assert.equal(fetches.length, 1);
    assert.equal(fetches[0].url, '/en/_helse/search/suggest?q=he');
});

test('fast typing debounces to the last value', () => {
    const { fetches, open, type, tick } = setup();

    open();
    type('he');
    tick(100);
    type('hel');
    tick(100);
    type('hels');
    tick(DEBOUNCE_MS);

    assert.equal(fetches.length, 1);
    assert.equal(fetches[0].url, '/en/_helse/search/suggest?q=hels');
});

test('the query is URL-encoded, and a 500-character one is cut to the server\'s maximum', () => {
    const { fetches, open, type, tick } = setup();
    const long = `a&b=<c> "d" ${'x'.repeat(490)}`;

    open();
    type(long);
    tick(DEBOUNCE_MS);

    assert.equal(MAX_QUERY_LENGTH, 200);
    assert.equal(fetches[0].url, `/en/_helse/search/suggest?q=${encodeURIComponent(long.slice(0, 200))}`);
});

test('the 200-character cut counts code points, so an emoji on the boundary is kept whole', () => {
    const { fetches, status, open, type, tick } = setup();
    // 199 code units, then a surrogate pair: a cut by code units would keep only its high half.
    const long = `${'x'.repeat(199)}😀${'y'.repeat(20)}`;

    open();
    type(long);
    tick(DEBOUNCE_MS);

    assert.equal(fetches.length, 1);
    assert.equal(fetches[0].url, `/en/_helse/search/suggest?q=${'x'.repeat(199)}${encodeURIComponent('😀')}`);
    assert.notEqual(status.textContent, 'Search is unavailable right now.');
});

test('a query that cannot be URL-encoded (a lone surrogate) shows the error state, not an endless skeleton', () => {
    const { fetches, status, skeleton, open, type, tick } = setup();

    open();
    type('he\uD800lse');
    assert.doesNotThrow(() => tick(DEBOUNCE_MS));

    assert.equal(fetches.length, 0);
    assert.equal(status.textContent, 'Search is unavailable right now.');
    assert.ok(skeleton.hidden);
});

test('Enter while an IME composition is open does not open a result', async () => {
    const { input, dialog, key, options, search } = setup();

    await search('helse', { hits: [hit(1)], totalCount: 1 });
    let clicked = 0;
    options()[0].addEventListener('click', (event) => { event.preventDefault(); clicked += 1; });

    key(input, 'ArrowDown');
    const enter = key(input, 'Enter', { isComposing: true });

    assert.ok(!enter.defaultPrevented);
    assert.equal(clicked, 0);
    assert.ok(dialog.open);
});

test('typing "hel" before the "he" answer arrives aborts "he", and the late "he" answer does not render', async () => {
    const { win, options, open, type, tick } = setup();

    // A fetch stand-in that ignores the abort signal, so the stale answer really arrives.
    const stale = [];
    win.fetch = (url, { signal } = {}) => new Promise((resolve) => {
        stale.push({ url, signal, answer: (body) => resolve({ ok: true, json: async () => body }) });
    });

    open();
    type('he');
    tick(DEBOUNCE_MS);
    type('hel');
    assert.ok(stale[0].signal.aborted, 'the "he" request is aborted on the next keystroke');

    tick(DEBOUNCE_MS);
    assert.equal(stale.length, 2);

    stale[1].answer({ hits: [hit(2)], totalCount: 1 });
    await flush();
    stale[0].answer({ hits: [hit(1), hit(9)], totalCount: 2 });
    await flush();

    assert.deepEqual(options().map((o) => o.textContent.includes('Hit 2')), [true]);
});

test('an aborted request that rejects with AbortError shows no error', async () => {
    const { status, fetches, open, type, tick } = setup();

    open();
    type('he');
    tick(DEBOUNCE_MS);
    type('hel');
    fetches[0].fail(new DOMException('aborted', 'AbortError'));
    await flush();

    assert.notEqual(status.textContent, 'Search is unavailable right now.');
});

test('results render as options with the type, name and snippet as text', async () => {
    const { input, options, skeleton, status, search } = setup();

    await search('helse', { hits: [hit(1), hit(2, { snippet: null })], totalCount: 2 });

    const [first, second] = options();

    assert.equal(options().length, 2);
    assert.equal(first.getAttribute('href'), '/en/hit-1');
    assert.equal(first.getAttribute('aria-selected'), 'false');
    assert.equal(first.querySelector('.search-overlay__type').textContent, 'Article');
    assert.equal(first.querySelector('.search-overlay__name').textContent, 'Hit 1');
    assert.equal(first.querySelector('.search-overlay__snippet').textContent, 'Snippet 1');
    assert.equal(second.querySelector('.search-overlay__snippet'), null, 'no empty snippet element');
    assert.equal(input.getAttribute('aria-expanded'), 'true');
    assert.ok(skeleton.hidden);
    assert.equal(status.textContent, '');
});

test('hostile names and snippets stay text, and a non-http href is not linked', async () => {
    const { dialog, options, search } = setup();

    await search('helse', {
        hits: [
            hit(1, { name: '<img src=x onerror="alert(1)">', snippet: '<script>alert(2)</script>' }),
            hit(2, { href: 'javascript:alert(3)' }),
        ],
        totalCount: 2,
    });

    assert.equal(dialog.querySelector('img'), null);
    assert.equal(dialog.querySelector('script'), null);
    assert.equal(options()[0].querySelector('.search-overlay__name').textContent, '<img src=x onerror="alert(1)">');
    assert.deepEqual(options().map((o) => o.getAttribute('href')), ['/en/hit-1']);
});

test('ArrowDown twice makes the second option active; the list wraps both ways', async () => {
    const { input, key, options, search } = setup();

    await search('helse', { hits: [hit(1), hit(2), hit(3)], totalCount: 3 });
    const [, second] = options();

    key(input, 'ArrowDown');
    key(input, 'ArrowDown');

    assert.equal(input.getAttribute('aria-activedescendant'), second.id);
    assert.equal(second.getAttribute('aria-selected'), 'true');
    assert.equal(options().filter((o) => o.getAttribute('aria-selected') === 'true').length, 1);

    key(input, 'ArrowDown');
    key(input, 'ArrowDown');
    assert.equal(input.getAttribute('aria-activedescendant'), options()[0].id, 'past the last wraps to the first');

    key(input, 'ArrowUp');
    assert.equal(input.getAttribute('aria-activedescendant'), options()[2].id, 'before the first wraps to the last');
});

test('arrow keys do nothing without results', () => {
    const { input, key, open } = setup();

    open();
    key(input, 'ArrowDown');

    assert.equal(input.hasAttribute('aria-activedescendant'), false);
});

test('hovering an option makes it active', async () => {
    const { win, input, options, search } = setup();

    await search('helse', { hits: [hit(1), hit(2)], totalCount: 2 });
    options()[1].dispatchEvent(new win.MouseEvent('mouseenter'));

    assert.equal(input.getAttribute('aria-activedescendant'), options()[1].id);
});

test('Enter opens the active result (a click on its link, so the progress bar sees it) and closes the overlay', async () => {
    const { input, dialog, key, options, search } = setup();

    await search('helse', { hits: [hit(1), hit(2)], totalCount: 2 });
    const visited = [];
    options()[1].addEventListener('click', (event) => {
        event.preventDefault(); // jsdom cannot navigate
        visited.push(event.currentTarget.getAttribute('href'));
    });

    key(input, 'ArrowDown');
    key(input, 'ArrowDown');
    const enter = key(input, 'Enter');

    assert.ok(enter.defaultPrevented);
    assert.deepEqual(visited, ['/en/hit-2']);
    assert.ok(!dialog.open);
});

test('Enter with no active option does nothing', async () => {
    const { input, dialog, key, search } = setup();

    await search('helse', { hits: [hit(1)], totalCount: 1 });
    const enter = key(input, 'Enter');

    assert.ok(!enter.defaultPrevented);
    assert.ok(dialog.open);
});

test('more results than suggestions add a "view all" link to the search page', async () => {
    const { dialog, search } = setup();

    await search(' he l ', { hits: [hit(1)], totalCount: 20 });
    const link = dialog.querySelector('.search-overlay__view-all');

    assert.equal(link.getAttribute('href'), '/en/search?search[query]=he%20l');
    assert.equal(link.textContent, 'View all 20 results');
});

test('no "view all" link when every result is listed', async () => {
    const { dialog, search } = setup();

    await search('helse', { hits: [hit(1)], totalCount: 1 });

    assert.equal(dialog.querySelector('.search-overlay__view-all'), null);
});

test('no hits renders the empty text with the query as text, not HTML', async () => {
    const { dialog, status, input, options, search } = setup();
    const query = '<img src=x onerror=alert(1)>';

    await search(query, { hits: [], totalCount: 0 });

    assert.equal(status.textContent, `No results for “${query}”.`);
    assert.equal(dialog.querySelector('img'), null);
    assert.equal(options().length, 0);
    assert.equal(input.getAttribute('aria-expanded'), 'false');
});

test('a query with $ patterns is inserted literally', async () => {
    const { status, search } = setup();

    await search("$& $' $1", { hits: [], totalCount: 0 });

    assert.equal(status.textContent, "No results for “$& $' $1”.");
});

test('error: true renders the error text', async () => {
    const { status, options, search } = setup();

    await search('helse', { hits: [], totalCount: 0, error: true });

    assert.equal(status.textContent, 'Search is unavailable right now.');
    assert.equal(options().length, 0);
});

test('a network failure or a body that is not the expected JSON renders the error text', async () => {
    for (const fail of [
        (call) => call.fail(new TypeError('Failed to fetch')),
        (call) => call.answer(null),
        (call) => call.answer({ hits: 'nope' }),
    ]) {
        const { status, fetches, skeleton, open, type, tick } = setup();

        open();
        type('helse');
        tick(DEBOUNCE_MS);
        fail(fetches[0]);
        await flush();

        assert.equal(status.textContent, 'Search is unavailable right now.');
        assert.ok(skeleton.hidden);
    }
});

test('deleting back below two characters shows the hint again and drops the results', async () => {
    const { status, options, type, search } = setup();

    await search('helse', { hits: [hit(1)], totalCount: 1 });
    type('h');

    assert.equal(options().length, 0);
    assert.equal(status.textContent, 'Type at least 2 characters.');
});

test('Escape closes, restores focus to the trigger and unlocks scroll; reopening starts empty', async () => {
    const { win, doc, dialog, input, status, options, key, open, search } = setup();
    const trigger = doc.getElementById('trigger');

    trigger.dispatchEvent(new win.MouseEvent('click', { bubbles: true, cancelable: true, button: 0 }));
    await search('helse', { hits: [hit(1)], totalCount: 1 });
    key(input, 'Escape');

    assert.ok(!dialog.open);
    assert.equal(doc.activeElement, trigger);
    assert.equal(doc.documentElement.style.overflow, '');

    open();
    assert.equal(input.value, '');
    assert.equal(options().length, 0);
    assert.equal(status.textContent, 'Type at least 2 characters.');
});

test('a click on a result closes the overlay but keeps the link in the document, so the browser follows it', async () => {
    const { win, dialog, options, search } = setup();

    await search('helse', { hits: [hit(1)], totalCount: 1 });
    const link = options()[0];
    link.addEventListener('click', (event) => event.preventDefault()); // jsdom cannot navigate
    link.dispatchEvent(new win.MouseEvent('click', { bubbles: true, cancelable: true, button: 0 }));

    assert.ok(!dialog.open);
    assert.ok(link.isConnected);
});

test('closing with Ctrl+K returns focus to what was focused before', () => {
    const { doc, dialog, open } = setup();
    const elsewhere = doc.getElementById('elsewhere');

    elsewhere.focus();
    open();
    open();

    assert.ok(!dialog.open);
    assert.equal(doc.activeElement, elsewhere);
});

test('a response arriving after closing is ignored', async () => {
    const { status, fetches, options, open, type, tick, key, input } = setup();

    open();
    type('helse');
    tick(DEBOUNCE_MS);
    key(input, 'Escape');
    assert.ok(fetches[0].signal.aborted, 'closing aborts the request');
    fetches[0].answer({ hits: [hit(1)], totalCount: 1 });
    await flush();

    assert.equal(options().length, 0);
    assert.notEqual(status.textContent, 'Search is unavailable right now.', 'the abort is not reported as an error');
});

test('the close button and a click on the backdrop close it; a click inside the panel does not', () => {
    const { win, doc, dialog, open } = setup();
    const click = (target) => target.dispatchEvent(new win.MouseEvent('click', { bubbles: true, cancelable: true }));

    open();
    click(doc.querySelector('.search-overlay__panel'));
    assert.ok(dialog.open);

    click(dialog);
    assert.ok(!dialog.open);

    open();
    click(doc.getElementById('close'));
    assert.ok(!dialog.open);
});

test('Tab and Shift+Tab wrap inside the dialog', async () => {
    const { doc, input, key, search } = setup();

    await search('helse', { hits: [hit(1)], totalCount: 20 });
    const viewAll = doc.querySelector('.search-overlay__view-all');

    viewAll.focus();
    const tab = key(viewAll, 'Tab');
    assert.ok(tab.defaultPrevented);
    assert.equal(doc.activeElement, input);

    const back = key(input, 'Tab', { shiftKey: true });
    assert.ok(back.defaultPrevented);
    assert.equal(doc.activeElement, viewAll);

    // In between, Tab is left to the browser.
    input.focus();
    assert.ok(!key(input, 'Tab').defaultPrevented);
});

test('a second init binds once: one shortcut opens it once', () => {
    const { doc, dialog, key } = setup({ initTwice: true });

    key(doc.body, 'k', { ctrlKey: true });

    assert.ok(dialog.open, 'a double binding would open and close it again');
});

test('a second init binds the trigger once', () => {
    const { win, doc, dialog } = setup({ initTwice: true });

    assert.doesNotThrow(() => doc.getElementById('trigger').dispatchEvent(new win.MouseEvent('click', { bubbles: true, cancelable: true, button: 0 })));
    assert.ok(dialog.open);
});

test('without the overlay markup init is a no-op and the trigger stays a link', () => {
    const win = makeDom('<a href="/en/search" data-helse="search-open">Search</a>');

    init(win.document);
    const prevented = followLink(win, win.document.querySelector('a'));
    win.document.querySelector('a').dispatchEvent(new win.MouseEvent('click', { bubbles: true, cancelable: true, button: 0 }));

    assert.equal(prevented(), false);
});

test('the search overlay still binds after portal-actions has run on the page', () => {
    const { dialog, key } = setup({ portalFirst: true });

    key(dialog.ownerDocument.body, 'k', { ctrlKey: true });

    assert.ok(dialog.open);
});
