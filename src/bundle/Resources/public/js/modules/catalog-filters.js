// Catalog filters for `[data-helse="catalog-filters"]` (helse_commerce storefront/component/product_grid.html.twig),
// after headless FilterShell and PriceRangeFilter. Replaces the stock `ibexa-storefront-product-list-js`, which Helse
// never loads.
// The filters are a plain GET form with a submit button, so they work without JavaScript. This script:
// - folds the shell from its toggle (`aria-expanded`, the content `inert` while folded) and remembers the choice in
//   localStorage `helse.filtersCollapsed.v1` ("1" folded, "0" open; open by default; storage errors are ignored);
// - submits the form when a checkbox, radio or select of it changes (the sort select sits in the toolbar, outside the
//   <form>, bound by its `form` attribute), and when a price input is left after an edit or gets Enter;
// - builds a two-thumb range slider over the two price inputs when the price group carries numeric bounds
//   (`data-price-min`, `data-price-max`), and submits 400 ms after the last move;
// - says "Updating…" in the shell's `aria-live` status 150 ms after a submit, so a fast page load never flashes it;
// - hides the submit button, which only the no-JS form needs;
// - runs the stock "show more" button of a long choice list (the stock product list script would have).

const SELECTOR = '[data-helse="catalog-filters"]';
const STORAGE_KEY = 'helse.filtersCollapsed.v1';
const STATUS_DELAY_MS = 150;
const SAFETY_TIMEOUT_MS = 8000;
const SLIDER_DEBOUNCE_MS = 400;
const AUTO_SUBMIT = 'input[type="checkbox"], input[type="radio"], select';
const bound = new WeakSet();

const storage = (win) => {
    try {
        return win.localStorage;
    } catch {
        return null;
    }
};

const readCollapsed = (win) => {
    try {
        return storage(win)?.getItem(STORAGE_KEY) === '1';
    } catch {
        return false;
    }
};

const writeCollapsed = (win, collapsed) => {
    try {
        storage(win)?.setItem(STORAGE_KEY, collapsed ? '1' : '0');
    } catch {
        // Storage blocked or full: the fold still works for this page.
    }
};

// The element belongs to the form by nesting or by its `form` attribute.
const ownedBy = (element, form) => element.form === form
    || form.contains(element)
    || (form.id !== '' && element.getAttribute('form') === form.id);

const bindCollapse = (root, win) => {
    const toggle = root.querySelector('[data-helse-filter-toggle]');
    const content = toggle && root.ownerDocument.getElementById(toggle.getAttribute('aria-controls') || '');

    if (!toggle || !content) {
        return;
    }

    const apply = (collapsed) => {
        toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        const label = collapsed ? toggle.dataset.labelShow : toggle.dataset.labelHide;

        if (label) {
            toggle.setAttribute('aria-label', label);
        }
        content.toggleAttribute('inert', collapsed);
        root.classList.toggle('catalog-filters--collapsed', collapsed);
    };

    // Without JavaScript the toggle cannot fold anything, so it is rendered disabled and enabled here.
    toggle.disabled = false;
    apply(readCollapsed(win));
    toggle.addEventListener('click', () => {
        const collapsed = toggle.getAttribute('aria-expanded') === 'true';

        apply(collapsed);
        writeCollapsed(win, collapsed);
    });
};

const pendingState = (root, content, onReset) => {
    const status = root.querySelector('[data-helse-filter-status]');
    let delay = null;
    let safety = null;

    const clear = () => {
        clearTimeout(delay);
        clearTimeout(safety);
        delay = null;
        safety = null;
        if (status) {
            status.textContent = '';
        }
        root.classList.remove('catalog-filters--pending');
        content?.removeAttribute('aria-busy');
        onReset?.();
    };

    const start = () => {
        if (delay !== null) {
            return;
        }
        delay = setTimeout(() => {
            if (status) {
                status.textContent = status.dataset.label || '';
            }
            root.classList.add('catalog-filters--pending');
            content?.setAttribute('aria-busy', 'true');
        }, STATUS_DELAY_MS);
        // The page normally unloads first; a download or a blocked navigation must not leave the shell dimmed.
        safety = setTimeout(clear, SAFETY_TIMEOUT_MS);
    };

    return { start, clear };
};

const number = (value) => (value === '' || value === undefined || Number.isNaN(Number(value)) ? null : Number(value));

const bindSlider = (group, schedule) => {
    const low = number(group.dataset.priceMin);
    const high = number(group.dataset.priceMax);
    const [minInput, maxInput] = group.querySelectorAll('input[type="number"]');

    if (low === null || high === null || high <= low || !minInput || !maxInput) {
        return;
    }

    const doc = group.ownerDocument;
    const track = doc.createElement('div');
    const make = (end) => {
        const range = doc.createElement('input');

        range.type = 'range';
        range.min = String(low);
        range.max = String(high);
        range.step = '1';
        range.className = `price-range__thumb price-range__thumb--${end}`;
        // The number inputs are the labelled, keyboard-reachable controls; the slider is their pointer shortcut.
        range.tabIndex = -1;
        range.setAttribute('aria-hidden', 'true');

        return range;
    };
    const lowRange = make('min');
    const highRange = make('max');

    track.className = 'price-range';
    track.append(lowRange, highRange);
    group.append(track);

    const paint = () => {
        const span = high - low;

        track.style.setProperty('--range-from', `${((Number(lowRange.value) - low) / span) * 100}%`);
        track.style.setProperty('--range-to', `${((Number(highRange.value) - low) / span) * 100}%`);
    };
    const fromInputs = () => {
        lowRange.value = String(Math.min(Math.max(number(minInput.value) ?? low, low), high));
        highRange.value = String(Math.min(Math.max(number(maxInput.value) ?? high, low), high));
        paint();
    };
    const move = (range) => {
        if (range === lowRange && Number(lowRange.value) > Number(highRange.value)) {
            lowRange.value = highRange.value;
        }
        if (range === highRange && Number(highRange.value) < Number(lowRange.value)) {
            highRange.value = lowRange.value;
        }
        // An end at its bound is no filter at all, as in headless.
        if (range === lowRange) {
            minInput.value = Number(lowRange.value) <= low ? '' : lowRange.value;
        } else {
            maxInput.value = Number(highRange.value) >= high ? '' : highRange.value;
        }
        paint();
        schedule();
    };

    fromInputs();
    lowRange.addEventListener('input', () => move(lowRange));
    highRange.addEventListener('input', () => move(highRange));
    minInput.addEventListener('input', fromInputs);
    maxInput.addEventListener('input', fromInputs);
};

const bindMoreButtons = (root) => {
    root.querySelectorAll('.ibexa-store-filter__more-btn').forEach((button) => {
        const list = button.parentElement;

        button.hidden = false;
        button.addEventListener('click', () => {
            const expanded = button.getAttribute('aria-expanded') !== 'true';

            list.querySelectorAll('.ibexa-store-choice--more').forEach((choice) => choice.classList.toggle('ibexa-store-choice--hidden', !expanded));
            button.setAttribute('aria-expanded', expanded ? 'true' : 'false');
            button.textContent = expanded ? button.dataset.showLess : button.dataset.showMore;
        });
    });
};

const bind = (root) => {
    const form = root.querySelector('form');

    if (bound.has(root) || !form) {
        return;
    }
    bound.add(root);

    const win = root.ownerDocument.defaultView;
    const content = root.querySelector('[data-helse-filter-toggle]')
        && root.ownerDocument.getElementById(root.querySelector('[data-helse-filter-toggle]').getAttribute('aria-controls') || '');
    let submitting = false;
    const pending = pendingState(root, content, () => {
        submitting = false;
    });
    let debounce = null;

    const submit = () => {
        if (submitting) {
            return;
        }
        // A field the browser refuses (a negative price, say) blocks the submit with no `submit` event: say why, and
        // stay ready for the next change instead of latching.
        if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
            form.reportValidity?.();

            return;
        }
        submitting = true;
        clearTimeout(debounce);
        pending.start();
        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit();
        } else {
            form.submit();
        }
    };
    const schedule = () => {
        clearTimeout(debounce);
        debounce = setTimeout(submit, SLIDER_DEBOUNCE_MS);
    };

    root.classList.add('catalog-filters--enhanced');
    bindCollapse(root, win);
    bindMoreButtons(root);
    root.querySelectorAll('[data-helse-filter-submit]').forEach((button) => {
        button.hidden = true;
    });

    // A native submission (Enter in the query field) shows the status too.
    form.addEventListener('submit', () => pending.start());

    root.addEventListener('change', (event) => {
        const field = event.target;

        if (field.matches?.(AUTO_SUBMIT) && !field.closest('[data-helse="price-filter"]') && ownedBy(field, form)) {
            submit();
        }
    });

    root.querySelectorAll('[data-helse="price-filter"]').forEach((group) => {
        group.querySelectorAll('input[type="number"]').forEach((input) => {
            let before = input.value;

            input.addEventListener('focus', () => {
                before = input.value;
            });
            input.addEventListener('blur', () => {
                if (input.value !== before) {
                    before = input.value;
                    submit();
                }
            });
            input.addEventListener('keydown', (event) => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    submit();
                }
            });
        });
        bindSlider(group, schedule);
    });

    // Back from the next page through the back/forward cache: the shell must not stay "Updating…".
    win.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            submitting = false;
            pending.clear();
        }
    });
};

export const init = (root = document) => {
    if (root.matches?.(SELECTOR)) {
        bind(root);
    }
    root.querySelectorAll(SELECTOR).forEach(bind);
};
