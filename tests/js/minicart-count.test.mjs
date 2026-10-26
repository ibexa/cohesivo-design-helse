import { test } from 'node:test';
import assert from 'node:assert/strict';
import { init } from '../../src/bundle/Resources/public/js/modules/minicart-count.js';
import { makeDom } from './helpers/dom.mjs';

const MARKUP = '<a class="minicart"><span class="minicart__counter" data-helse="minicart-count" data-count="0">0</span></a>';

const flush = () => new Promise((resolve) => setImmediate(resolve));

const setup = () => {
    const win = makeDom(MARKUP);

    init(win.document);

    return { win, counter: win.document.querySelector('[data-helse="minicart-count"]') };
};

test('the count attribute follows the text the cart script writes', async () => {
    const { counter } = setup();

    // The cart script sets innerText; jsdom has no innerText, and textContent is what it replaces.
    counter.textContent = '3';
    await flush();
    assert.equal(counter.dataset.count, '3');

    counter.textContent = '0';
    await flush();
    assert.equal(counter.dataset.count, '0');
});

test('the attribute is synced on init, for a count written before helse-js ran', () => {
    const win = makeDom(MARKUP.replace('>0<', '>2<'));

    init(win.document);

    assert.equal(win.document.querySelector('[data-helse="minicart-count"]').dataset.count, '2');
});

test('init twice observes once', async () => {
    const { win, counter } = setup();
    let writes = 0;
    const observer = new win.MutationObserver((records) => {
        writes += records.filter((record) => record.attributeName === 'data-count').length;
    });

    init(win.document);
    observer.observe(counter, { attributes: true });
    counter.textContent = '1';
    await flush();

    assert.equal(writes, 1);
});
