// ⌘K search overlay (layout/search_overlay.html.twig), ported from the headless SearchOverlay.tsx.
//
// Progressive enhancement: the header trigger `[data-helse="search-open"]` is a real link to the search page. Here a
// plain click on it opens the overlay instead; a modified click (new tab) is left to the browser.
//
// The overlay is a native modal <dialog>: showModal() makes the page behind it inert, and Esc closes it through the
// dialog's own `cancel`. Every way of closing ends in the `close` event, which aborts the pending request, unlocks
// page scroll and returns focus to whatever had it before opening.
//
// Querying: input is debounced, a query under MIN_QUERY_LENGTH characters (after trim) shows the hint and fetches
// nothing, every keystroke aborts the previous request, and an answer that is no longer the pending one is dropped,
// so a stale response never overwrites a newer one. The endpoint answers 200 with `error: true` on a server problem;
// a network failure or a body of the wrong shape shows the same error text.
//
// The texts come from data- attributes on the dialog (`%query%` and `%count%` are filled in here) and everything is
// inserted with textContent, so a hostile name, snippet or query stays text.

export const MIN_QUERY_LENGTH = 2;
// SearchSuggestController::MAX_QUERY_LENGTH; the input's maxlength says the same, this also covers a script-set value.
export const MAX_QUERY_LENGTH = 200;
export const DEBOUNCE_MS = 250;

const SELECTOR = '[data-helse="search-overlay"]';
const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]), [tabindex]';

// A plain left click: a modified one means "open the link elsewhere", which must keep working.
const isPlainClick = (event) => event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey;

// `split/join`, not `replace`: a query such as `$&` would otherwise be read as a replacement pattern.
const fill = (template, placeholder, value) => (template ?? '').split(placeholder).join(value);

const bind = (dialog, doc) => {
    const win = doc.defaultView;
    const html = doc.documentElement;
    const input = dialog.querySelector('[data-helse="search-overlay-input"]');
    const status = dialog.querySelector('[data-helse="search-overlay-status"]');
    const skeleton = dialog.querySelector('[data-helse="search-overlay-skeleton"]');
    const listbox = dialog.querySelector('[data-helse="search-overlay-listbox"]');
    const viewAllTemplate = dialog.querySelector('[data-helse="search-overlay-view-all"]');
    const texts = dialog.dataset;

    let returnFocus = null;
    let savedOverflow = '';
    let timer = null;
    let pending = null; // the AbortController of the one request whose answer may still render
    let options = [];
    let active = -1;
    let viewAll = null;

    const showStatus = (text) => {
        status.textContent = text;
        if (skeleton) {
            skeleton.hidden = true;
        }
    };

    const showSkeleton = () => {
        status.textContent = '';
        if (skeleton) {
            skeleton.hidden = false;
        }
    };

    const setActive = (index) => {
        active = index;
        options.forEach((option, i) => {
            option.setAttribute('aria-selected', String(i === index));
            option.classList.toggle('is-active', i === index);
        });

        if (index < 0) {
            input.removeAttribute('aria-activedescendant');

            return;
        }
        input.setAttribute('aria-activedescendant', options[index].id);
        options[index].scrollIntoView?.({ block: 'nearest' });
    };

    const clearResults = () => {
        setActive(-1);
        listbox.replaceChildren();
        viewAll?.remove();
        viewAll = null;
        options = [];
        input.setAttribute('aria-expanded', 'false');
    };

    const cancelPending = () => {
        win.clearTimeout(timer);
        timer = null;
        pending?.abort();
        pending = null;
    };

    const showError = () => {
        clearResults();
        showStatus(texts.error);
    };

    // Only same-site style links: an href the server should never send (`javascript:`) is not rendered at all.
    const safeHref = (href) => {
        if (typeof href !== 'string' || href === '') {
            return null;
        }
        try {
            return ['http:', 'https:'].includes(new URL(href, doc.baseURI).protocol) ? href : null;
        } catch {
            return null;
        }
    };

    const option = (hit, index) => {
        const item = doc.createElement('li');
        const link = doc.createElement('a');

        // The <li> is presentational so the links are the listbox's options and keep working as links.
        item.setAttribute('role', 'none');
        link.className = 'search-overlay__option';
        link.id = `${listbox.id}-option-${index}`;
        link.href = hit.href;
        link.tabIndex = -1;
        link.setAttribute('role', 'option');
        link.setAttribute('aria-selected', 'false');

        [
            ['search-overlay__type', hit.typeLabel],
            ['search-overlay__name', hit.name],
            ['search-overlay__snippet', hit.snippet],
        ].forEach(([className, text]) => {
            if (typeof text !== 'string' || text === '') {
                return;
            }
            const span = doc.createElement('span');

            span.className = className;
            span.textContent = text;
            link.append(span);
        });

        link.addEventListener('mouseenter', () => setActive(index));
        item.append(link);

        return item;
    };

    const render = (query, data) => {
        const hits = data.hits
            .filter((hit) => hit && typeof hit === 'object' && safeHref(hit.href) !== null)
            .map((hit) => ({ ...hit, name: String(hit.name ?? '') }));

        clearResults();

        if (hits.length === 0) {
            showStatus(fill(texts.empty, '%query%', query));

            return;
        }

        showStatus('');
        listbox.append(...hits.map(option));
        options = [...listbox.querySelectorAll('[role="option"]')];
        input.setAttribute('aria-expanded', 'true');

        const total = Number(data.totalCount) || 0;

        if (total > hits.length && viewAllTemplate) {
            const separator = texts.searchUrl.includes('?') ? '&' : '?';

            viewAll = viewAllTemplate.content.firstElementChild.cloneNode(true);
            viewAll.href = `${texts.searchUrl}${separator}search[query]=${encodeURIComponent(query)}`;
            viewAll.textContent = fill(texts.viewAll, '%count%', String(total));
            listbox.after(viewAll);
        }
    };

    const run = (query) => {
        const controller = new win.AbortController();
        const separator = texts.suggestUrl.includes('?') ? '&' : '?';

        timer = null;

        let url;

        try {
            url = `${texts.suggestUrl}${separator}q=${encodeURIComponent(query)}`;
        } catch {
            // encodeURIComponent throws a URIError on a lone surrogate (a pasted broken character). This runs in the
            // debounce timer, so an uncaught throw would leave the skeleton up for good; show the error state instead.
            showError();

            return;
        }

        pending = controller;

        win.fetch(url, {
            signal: controller.signal,
            headers: { Accept: 'application/json' },
        })
            .then((response) => response.json())
            .then((data) => {
                if (pending !== controller) {
                    return;
                }
                pending = null;
                if (!data || data.error || !Array.isArray(data.hits)) {
                    showError();

                    return;
                }
                render(query, data);
            })
            .catch(() => {
                // An aborted request is no longer pending, so its AbortError is dropped here too.
                if (pending !== controller) {
                    return;
                }
                pending = null;
                showError();
            });
    };

    const onInput = () => {
        // Cut by code points, as the server's mb_substr() does: a cut by UTF-16 units can split an emoji and leave
        // a lone surrogate, which encodeURIComponent cannot encode.
        const query = Array.from(input.value.trim()).slice(0, MAX_QUERY_LENGTH).join('').trim();

        cancelPending();
        clearResults();

        if (query.length < MIN_QUERY_LENGTH) {
            showStatus(texts.hint);

            return;
        }

        showSkeleton();
        timer = win.setTimeout(() => run(query), DEBOUNCE_MS);
    };

    const open = (focusAfterClose) => {
        if (dialog.open) {
            return;
        }
        returnFocus = focusAfterClose;

        // A fresh start each time. Not done on close: a click on a result closes the dialog while the browser is
        // still to follow that link, and a link removed from the document is no longer followed.
        input.value = '';
        clearResults();
        showStatus(texts.hint);

        savedOverflow = html.style.overflow;
        html.style.overflow = 'hidden';
        dialog.showModal();
        input.focus();
    };

    const close = () => {
        if (dialog.open) {
            dialog.close();
        }
    };

    dialog.addEventListener('close', () => {
        cancelPending();
        html.style.overflow = savedOverflow;

        const target = returnFocus;

        returnFocus = null;
        target?.focus?.();
    });

    // The dialog fills the viewport around the panel, so a click whose target is the dialog itself is a backdrop click.
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            close();
        }
    });

    dialog.querySelector('[data-helse="search-overlay-close"]')?.addEventListener('click', close);

    listbox.addEventListener('click', (event) => {
        if (event.target.closest?.('[role="option"]') && isPlainClick(event)) {
            close();
        }
    });

    input.addEventListener('input', onInput);

    input.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            if (options.length === 0) {
                return;
            }
            event.preventDefault();
            const last = options.length - 1;

            if (event.key === 'ArrowDown') {
                setActive(active >= last ? 0 : active + 1);
            } else {
                setActive(active <= 0 ? last : active - 1);
            }

            return;
        }

        // isComposing: Enter that confirms an IME composition (Japanese, Chinese input) must not open a result.
        if (event.key === 'Enter' && !event.isComposing && active >= 0) {
            event.preventDefault();
            // A click, not location.assign(): the navigation progress bar starts on link clicks, as it does in headless.
            options[active].click();
            close();
        }
    });

    // Tab and Shift+Tab cycle within the dialog. The options are tabindex="-1", so they are not stops.
    dialog.addEventListener('keydown', (event) => {
        if (event.key !== 'Tab') {
            return;
        }
        const stops = [...dialog.querySelectorAll(FOCUSABLE)].filter((element) => element.tabIndex >= 0);

        if (stops.length === 0) {
            return;
        }
        const first = stops[0];
        const last = stops[stops.length - 1];

        if (event.shiftKey && doc.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && doc.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    });

    // ⌘K / Ctrl+K toggles from anywhere on the page.
    doc.addEventListener('keydown', (event) => {
        if (!(event.metaKey || event.ctrlKey) || event.altKey || event.key?.toLowerCase() !== 'k') {
            return;
        }
        event.preventDefault();
        if (dialog.open) {
            close();
        } else {
            open(doc.activeElement);
        }
    });

    // Capture on the window runs before the navigation progress bar's capture listener on the document, which
    // ignores a prevented click, so opening the overlay never starts the bar.
    win.addEventListener('click', (event) => {
        const trigger = event.target.closest?.('[data-helse="search-open"]');

        if (!trigger || event.defaultPrevented || !isPlainClick(event)) {
            return;
        }
        event.preventDefault();
        open(trigger);
    }, { capture: true });
};

export const init = (root = document) => {
    const dialog = root.querySelector(`${SELECTOR}:not([data-helse-bound])`);

    // Without the overlay (or without native <dialog> support) the trigger simply stays a link to the search page.
    if (!dialog || typeof dialog.showModal !== 'function') {
        return;
    }

    dialog.setAttribute('data-helse-bound', '');
    bind(dialog, root.ownerDocument ?? root);
};
