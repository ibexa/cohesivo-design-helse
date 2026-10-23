import { test, mock } from 'node:test';
import assert from 'node:assert/strict';
import { init, SHOW_DELAY_MS, HOLD_MS, FADE_MS, SAFETY_TIMEOUT_MS } from '../../src/bundle/Resources/public/js/modules/nav-progress.js';
import { makeDom } from './helpers/dom.mjs';

const PAGE = `<div data-helse="nav-progress" data-stage="hidden"></div>
<a id="same" href="/b">same origin</a><a id="ext" href="https://other.test/x">ext</a>
<a id="hash" href="#top">hash</a><a id="cur" href="/a?x=1#h">current</a><a id="dl" href="/f.pdf" download>dl</a>
<a id="blank" href="/c" target="_blank">blank</a><a id="prevented" href="/d">p</a>`;

const setup = (beforeInit = () => {}) => {
    mock.timers.enable({ apis: ['setTimeout'] });
    const win = makeDom(PAGE, { url: 'https://shop.test/a?x=1' });
    // jsdom has its own timers; route them through the mocked global ones.
    win.setTimeout = (fn, ms) => setTimeout(fn, ms);
    win.clearTimeout = (id) => clearTimeout(id);
    beforeInit(win);
    init(win.document);

    return { win, bar: win.document.querySelector('[data-helse]'), click: (id, opts = {}) => win.document.getElementById(id).dispatchEvent(new win.MouseEvent('click', { bubbles: true, cancelable: true, button: 0, ...opts })) };
};
const teardown = () => mock.timers.reset();

test('a same-origin left click shows the bar after the show delay', () => {
    const { bar, click } = setup();

    click('same');
    assert.equal(bar.dataset.stage, 'hidden');
    mock.timers.tick(SHOW_DELAY_MS);
    assert.equal(bar.dataset.stage, 'showing');
    teardown();
});

test('pageshow runs complete, then fading, then hidden', () => {
    const { win, bar, click } = setup();

    click('same');
    mock.timers.tick(SHOW_DELAY_MS);
    win.dispatchEvent(new win.Event('pageshow'));
    assert.equal(bar.dataset.stage, 'complete');
    mock.timers.tick(HOLD_MS);
    assert.equal(bar.dataset.stage, 'fading');
    mock.timers.tick(FADE_MS);
    assert.equal(bar.dataset.stage, 'hidden');
    teardown();
});

test('finishing before the show delay never flashes the bar', () => {
    const { win, bar, click } = setup();

    click('same');
    win.dispatchEvent(new win.Event('pageshow'));
    mock.timers.tick(SHOW_DELAY_MS);
    assert.equal(bar.dataset.stage, 'hidden');
    teardown();
});

test('the safety timeout finishes a navigation that never happens', () => {
    const { bar, click } = setup();

    click('same');
    mock.timers.tick(SAFETY_TIMEOUT_MS);
    assert.equal(bar.dataset.stage, 'complete');
    teardown();
});

for (const [name, id, opts] of [
    ['ctrl-click', 'same', { ctrlKey: true }],
    ['meta-click', 'same', { metaKey: true }],
    ['shift-click', 'same', { shiftKey: true }],
    ['middle click', 'same', { button: 1 }],
    ['external link', 'ext', {}],
    ['hash link', 'hash', {}],
    ['link to the current page', 'cur', {}],
    ['download link', 'dl', {}],
    ['target=_blank', 'blank', {}],
]) {
    test(`${name} does not start progress`, () => {
        const { bar, click } = setup();

        click(id, opts);
        mock.timers.tick(SHOW_DELAY_MS * 2);
        assert.equal(bar.dataset.stage, 'hidden');
        teardown();
    });
}

test('a click already default-prevented does not start progress', () => {
    // Registered before init so it runs first among the capture listeners.
    const { win, bar, click } = setup((w) => w.document.addEventListener('click', (e) => e.preventDefault(), { capture: true }));

    click('prevented');
    mock.timers.tick(SHOW_DELAY_MS * 2);
    assert.equal(bar.dataset.stage, 'hidden');
    teardown();
});

test('without the bar element init is a no-op', () => {
    const win = makeDom('<a href="/b">x</a>');

    assert.doesNotThrow(() => init(win.document));
});
