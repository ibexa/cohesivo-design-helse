import { test, mock } from 'node:test';
import assert from 'node:assert/strict';
import { init } from '../../src/bundle/Resources/public/js/modules/copy-button.js';
import { makeDom } from './helpers/dom.mjs';

const MARKUP = `<div class="code-block">
    <button type="button" data-helse="copy-button" data-copy-target="c1" data-copied-label="Copied" hidden><span data-copy-label>Copy</span></button>
    <pre><code id="c1">a &lt; b
second line</code></pre>
</div>`;

const setup = ({ clipboard } = {}) => {
    const win = makeDom(MARKUP);

    if (clipboard) {
        Object.defineProperty(win.navigator, 'clipboard', { value: clipboard, configurable: true });
    }
    init(win.document);

    return { win, button: win.document.querySelector('button'), label: win.document.querySelector('[data-copy-label]') };
};

const flush = () => new Promise((resolve) => setImmediate(resolve));

test('the button stays hidden without the Clipboard API', () => {
    const { button } = setup();

    assert.ok(button.hidden);
});

test('the button is shown when writeText exists', () => {
    const { button } = setup({ clipboard: { writeText: async () => {} } });

    assert.ok(!button.hidden);
});

test('a click writes the code text, swaps the label and reverts it after 2000 ms', async (t) => {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    const writeText = mock.fn(async () => {});
    const { button, label } = setup({ clipboard: { writeText } });

    button.click();
    await flush();

    assert.deepEqual(writeText.mock.calls.map((call) => call.arguments[0]), ['a < b\nsecond line']);
    assert.equal(label.textContent, 'Copied');

    t.mock.timers.tick(1999);
    assert.equal(label.textContent, 'Copied');
    t.mock.timers.tick(1);
    assert.equal(label.textContent, 'Copy');
});

test('a rejected write leaves the label unchanged and raises nothing', async () => {
    const { button, label } = setup({ clipboard: { writeText: async () => { throw new Error('denied'); } } });

    button.click();
    await flush();

    assert.equal(label.textContent, 'Copy');
});

test('a target that is gone is a no-op', async () => {
    const writeText = mock.fn(async () => {});
    const { win, button, label } = setup({ clipboard: { writeText } });

    win.document.getElementById('c1').remove();
    button.click();
    await flush();

    assert.equal(writeText.mock.callCount(), 0);
    assert.equal(label.textContent, 'Copy');
});

test('init twice binds once', async () => {
    const writeText = mock.fn(async () => {});
    const { win, button } = setup({ clipboard: { writeText } });

    init(win.document);
    button.click();
    await flush();

    assert.equal(writeText.mock.callCount(), 1);
});
