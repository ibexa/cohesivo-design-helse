import { test } from 'node:test';
import assert from 'node:assert/strict';
import { init } from '../../src/bundle/Resources/public/js/modules/catalog-filters.js';
import { makeDom } from './helpers/dom.mjs';

const STORAGE_KEY = 'helse.filtersCollapsed.v1';

// The shape helse_commerce storefront/component/product_grid.html.twig renders: the filter form inside the shell,
// the sort select in the toolbar outside the form, bound to it through its `form` attribute.
const markup = ({ bounds = '' } = {}) => `
<div data-helse="catalog-filters">
    <form id="product_list" name="product_list" method="get">
        <section class="filter-shell">
            <button type="button" data-helse-filter-toggle aria-expanded="true" aria-controls="filters-content"
                aria-label="Hide filters" data-label-show="Show filters" data-label-hide="Hide filters" disabled>Filters</button>
            <input type="search" name="product_list[query]" form="product_list">
            <span data-helse-filter-status data-label="Updating…" aria-live="polite"></span>
            <div id="filters-content" class="filter-shell__content">
                <input type="checkbox" name="product_list[filters][product_type][]" value="vitamins" form="product_list">
                <input type="radio" name="product_list[filters][product_availability]" value="" checked form="product_list">
                <input type="radio" name="product_list[filters][product_availability]" value="1" form="product_list">
                <div data-helse="price-filter"${bounds}>
                    <input type="number" name="product_list[filters][product_price][min_price]" min="0" form="product_list">
                    <input type="number" name="product_list[filters][product_price][max_price]" form="product_list">
                </div>
                <button type="submit" data-helse-filter-submit>Apply</button>
            </div>
        </section>
    </form>
    <select name="product_list[sort]" form="product_list">
        <option value="">Default</option><option value="name_asc">A-Z</option>
    </select>
</div>`;

const setup = (options = {}, before = () => {}) => {
    const win = makeDom(markup(options));
    const doc = win.document;
    const form = doc.querySelector('form');
    const submits = [];

    form.requestSubmit = () => submits.push('requestSubmit');
    before(win);
    init(doc);

    return {
        win,
        doc,
        form,
        submits,
        toggle: doc.querySelector('[data-helse-filter-toggle]'),
        content: doc.getElementById('filters-content'),
        change: (element) => element.dispatchEvent(new win.Event('change', { bubbles: true })),
    };
};

test('collapsing persists "1" and hides the filters from focus and assistive technology', () => {
    const { win, toggle, content } = setup();

    toggle.click();

    assert.equal(win.localStorage.getItem(STORAGE_KEY), '1');
    assert.equal(toggle.getAttribute('aria-expanded'), 'false');
    assert.equal(toggle.getAttribute('aria-label'), 'Show filters');
    assert.ok(content.hasAttribute('inert'));

    toggle.click();

    assert.equal(win.localStorage.getItem(STORAGE_KEY), '0');
    assert.equal(toggle.getAttribute('aria-expanded'), 'true');
    assert.equal(content.hasAttribute('inert'), false);
});

test('a stored "1" starts collapsed; nothing stored starts expanded', () => {
    const collapsed = setup({}, (win) => win.localStorage.setItem(STORAGE_KEY, '1'));

    assert.equal(collapsed.toggle.getAttribute('aria-expanded'), 'false');
    assert.ok(collapsed.content.hasAttribute('inert'));

    const expanded = setup();

    assert.equal(expanded.toggle.getAttribute('aria-expanded'), 'true');
    assert.equal(expanded.content.hasAttribute('inert'), false);
});

test('a radio change submits the form', () => {
    const { doc, submits, change } = setup();
    const radio = doc.querySelector('input[type="radio"][value="1"]');

    radio.checked = true;
    change(radio);

    assert.deepEqual(submits, ['requestSubmit']);
});

test('a checkbox change submits the form', () => {
    const { doc, submits, change } = setup();

    change(doc.querySelector('input[type="checkbox"]'));

    assert.equal(submits.length, 1);
});

test('a sort change outside the form, bound by its form attribute, submits it', () => {
    const { doc, submits, change } = setup();

    change(doc.querySelector('select'));

    assert.equal(submits.length, 1);
});

test('a price input submits on blur after an edit, not on its change event', () => {
    const { win, doc, submits, change } = setup();
    const min = doc.querySelector('input[name$="[min_price]"]');

    min.dispatchEvent(new win.FocusEvent('focus'));
    min.value = '10';
    change(min);
    assert.equal(submits.length, 0, 'change alone');

    min.dispatchEvent(new win.FocusEvent('blur'));
    assert.equal(submits.length, 1, 'blur after an edit');

});

test('a price input left without an edit does not submit', () => {
    const { win, doc, submits } = setup();
    const min = doc.querySelector('input[name$="[min_price]"]');

    min.dispatchEvent(new win.FocusEvent('focus'));
    min.dispatchEvent(new win.FocusEvent('blur'));

    assert.equal(submits.length, 0);
});

test('Enter in a price input submits once, instead of the native implicit submission', () => {
    const { win, doc, submits } = setup();
    const enter = new win.KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true });

    doc.querySelector('input[name$="[max_price]"]').dispatchEvent(enter);

    assert.equal(submits.length, 1);
    assert.ok(enter.defaultPrevented);
});

test('the query field does not submit on change (only by Enter, natively)', () => {
    const { doc, submits, change } = setup();

    change(doc.querySelector('input[type="search"]'));

    assert.equal(submits.length, 0);
});

test('the submit button is hidden once the script runs', () => {
    const { doc } = setup();

    assert.ok(doc.querySelector('[data-helse-filter-submit]').hidden);
});

test('a throwing localStorage does not break init or the toggle', () => {
    const { toggle, content } = setup({}, (win) => {
        Object.defineProperty(win, 'localStorage', { get: () => { throw new win.DOMException('blocked', 'SecurityError'); }, configurable: true });
    });

    assert.equal(toggle.getAttribute('aria-expanded'), 'true');
    toggle.click();
    assert.equal(toggle.getAttribute('aria-expanded'), 'false');
    assert.ok(content.hasAttribute('inert'));
});

test('init twice binds once', () => {
    const { doc, submits, toggle, change } = setup();

    init(doc);
    toggle.click();
    assert.equal(toggle.getAttribute('aria-expanded'), 'false', 'one toggle, not two');

    change(doc.querySelector('input[type="checkbox"]'));
    assert.equal(submits.length, 1);
});

test('the status says "Updating…" 150 ms after a submit, not before', (t) => {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    const { doc, change } = setup();
    const status = doc.querySelector('[data-helse-filter-status]');

    change(doc.querySelector('input[type="checkbox"]'));
    t.mock.timers.tick(149);
    assert.equal(status.textContent.trim(), '');

    t.mock.timers.tick(1);
    assert.equal(status.textContent.trim(), 'Updating…');
    assert.equal(doc.getElementById('filters-content').getAttribute('aria-busy'), 'true');
});

test('a second change while submitting does not submit again', () => {
    const { doc, submits, change } = setup();

    change(doc.querySelector('input[type="checkbox"]'));
    change(doc.querySelector('select'));

    assert.equal(submits.length, 1);
});

test('without price bounds no slider is built', () => {
    const { doc } = setup();

    assert.equal(doc.querySelectorAll('input[type="range"]').length, 0);
});

test('with price bounds the two-thumb slider drives the inputs and submits after 400 ms', (t) => {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    const { win, doc, submits } = setup({ bounds: ' data-price-min="0" data-price-max="200"' });
    const ranges = doc.querySelectorAll('[data-helse="price-filter"] input[type="range"]');
    const min = doc.querySelector('input[name$="[min_price]"]');
    const max = doc.querySelector('input[name$="[max_price]"]');

    assert.equal(ranges.length, 2);
    assert.equal(ranges[0].min, '0');
    assert.equal(ranges[1].max, '200');
    assert.equal(ranges[1].value, '200', 'an empty maximum starts at the top of the track');

    ranges[0].value = '20';
    ranges[0].dispatchEvent(new win.Event('input', { bubbles: true }));
    assert.equal(min.value, '20');
    t.mock.timers.tick(300);
    ranges[0].value = '30';
    ranges[0].dispatchEvent(new win.Event('input', { bubbles: true }));
    t.mock.timers.tick(399);
    assert.equal(submits.length, 0, 'debounced');

    t.mock.timers.tick(1);
    assert.equal(submits.length, 1);
    assert.equal(min.value, '30');
    assert.equal(max.value, '', 'the untouched end stays unset');
});

test('a thumb cannot pass the other one', () => {
    const { win, doc } = setup({ bounds: ' data-price-min="0" data-price-max="200"' });
    const ranges = doc.querySelectorAll('input[type="range"]');

    ranges[1].value = '50';
    ranges[1].dispatchEvent(new win.Event('input', { bubbles: true }));
    ranges[0].value = '80';
    ranges[0].dispatchEvent(new win.Event('input', { bubbles: true }));

    assert.equal(ranges[0].value, '50');
    assert.equal(doc.querySelector('input[name$="[min_price]"]').value, '50');
});

test('the show more button of a long pill list unfolds and folds its extra pills', () => {
    const win = makeDom(`
<div data-helse="catalog-filters"><form>
    <div class="filter-pills">
        <label class="filter-pill ibexa-store-choice"><input type="checkbox"></label>
        <label class="filter-pill ibexa-store-choice ibexa-store-choice--more ibexa-store-choice--hidden"><input type="checkbox"></label>
        <button type="button" class="ibexa-store-filter__more-btn" data-show-more="Show more" data-show-less="Show less" aria-expanded="false" hidden>Show more</button>
    </div>
</form></div>`);
    const doc = win.document;

    init(doc);
    const button = doc.querySelector('.ibexa-store-filter__more-btn');
    const extra = doc.querySelector('.ibexa-store-choice--more');

    assert.equal(button.hidden, false, 'the script shows the button');
    assert.ok(doc.querySelector('[data-helse="catalog-filters"]').classList.contains('catalog-filters--enhanced'));

    button.click();
    assert.equal(extra.classList.contains('ibexa-store-choice--hidden'), false);
    assert.equal(button.getAttribute('aria-expanded'), 'true');
    assert.equal(button.textContent, 'Show less');

    button.click();
    assert.ok(extra.classList.contains('ibexa-store-choice--hidden'));
    assert.equal(button.textContent, 'Show more');
});

test('the toggle, disabled without JavaScript, is enabled by the script', () => {
    const { toggle } = setup();

    assert.equal(toggle.disabled, false);
});

test('an invalid field blocks the submit without latching: the next valid change submits once', () => {
    const { win, doc, form, submits, change } = setup();
    const min = doc.querySelector('input[name$="[min_price]"]');
    let reported = 0;

    form.reportValidity = () => {
        reported += 1;

        return false;
    };
    min.value = '-5';
    change(doc.querySelector('input[type="checkbox"]'));
    assert.equal(submits.length, 0, 'the browser would refuse it');
    assert.equal(reported, 1, 'the invalid field is reported');
    assert.equal(doc.querySelector('[data-helse="catalog-filters"]').classList.contains('catalog-filters--pending'), false);

    min.value = '5';
    change(doc.querySelector('select'));
    assert.equal(submits.length, 1);
    assert.equal(win.document.querySelector('input[type="checkbox"]').form, form);
});

test('the safety timeout releases the latch when a submit led nowhere', (t) => {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    const { doc, submits, change } = setup();

    change(doc.querySelector('input[type="checkbox"]'));
    t.mock.timers.tick(8000);
    change(doc.querySelector('select'));

    assert.equal(submits.length, 2);
});
