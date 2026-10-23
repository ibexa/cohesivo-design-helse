import { test } from 'node:test';
import assert from 'node:assert/strict';
import { init } from '../../src/bundle/Resources/public/js/modules/mobile-nav.js';
import { makeDom } from './helpers/dom.mjs';

const PAGE = `<input type="checkbox" id="mobile-nav-toggle" data-helse="mobile-nav">
<label for="mobile-nav-toggle" tabindex="-1" data-helse="mobile-nav-open">open</label>
<button id="other">x</button>`;

const escape = (win) => win.document.dispatchEvent(new win.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));

test('Escape closes the open panel and focuses the open label', () => {
    const win = makeDom(PAGE);
    init(win.document);
    const box = win.document.getElementById('mobile-nav-toggle');
    box.checked = true;

    escape(win);

    assert.equal(box.checked, false);
    assert.equal(win.document.activeElement, win.document.querySelector('label'));
});

test('Escape while closed leaves focus alone', () => {
    const win = makeDom(PAGE);
    init(win.document);
    win.document.getElementById('other').focus();

    escape(win);

    assert.equal(win.document.activeElement.id, 'other');
});

test('other keys do not close it', () => {
    const win = makeDom(PAGE);
    init(win.document);
    const box = win.document.getElementById('mobile-nav-toggle');
    box.checked = true;

    win.document.dispatchEvent(new win.KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));

    assert.equal(box.checked, true);
});

test('without the checkbox init is a no-op', () => {
    assert.doesNotThrow(() => init(makeDom('<p></p>').document));
});
