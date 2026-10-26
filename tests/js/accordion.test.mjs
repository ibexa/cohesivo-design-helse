import { test } from 'node:test';
import assert from 'node:assert/strict';
import { init } from '../../src/bundle/Resources/public/js/modules/accordion.js';
import { makeDom } from './helpers/dom.mjs';

const ITEM = `<details class="faq__item" data-helse="accordion-item" id="i">
    <summary class="faq__summary"><h3>Q</h3></summary>
    <div class="faq__panel"><div class="faq__panel-inner">A</div></div>
</details>`;

const setup = ({ reduced = false, html = ITEM } = {}) => {
    const win = makeDom(html);

    win.matchMedia = (query) => ({ matches: reduced && query === '(prefers-reduced-motion: reduce)' });
    init(win.document);

    const item = win.document.getElementById('i');

    return {
        win,
        item,
        summary: item.querySelector('summary'),
        panel: item.querySelector('.faq__panel'),
        click: (element) => {
            const event = new win.MouseEvent('click', { bubbles: true, cancelable: true });

            element.dispatchEvent(event);

            return event;
        },
        end: (panel) => {
            const event = new win.Event('transitionend', { bubbles: true });

            event.propertyName = 'grid-template-rows';
            panel.dispatchEvent(event);
        },
    };
};

test('a click opens the item at once: open is set and the default toggle is prevented', () => {
    const { item, summary, click } = setup();
    const event = click(summary);

    assert.ok(event.defaultPrevented);
    assert.ok(item.hasAttribute('open'));
    assert.equal(item.dataset.state, 'open');
});

test('a second click starts closing, and open is removed only after transitionend', () => {
    const { item, summary, panel, click, end } = setup();

    click(summary);
    click(summary);

    assert.equal(item.dataset.state, 'closed');
    assert.ok(item.hasAttribute('open'), 'still open while the panel animates shut');

    end(panel);

    assert.ok(!item.hasAttribute('open'));
});

test('transitionend of something else inside the panel does not close the item', () => {
    const { item, summary, panel, click, win } = setup();

    click(summary);
    click(summary);

    const other = new win.Event('transitionend', { bubbles: true });

    other.propertyName = 'opacity';
    panel.dispatchEvent(other);

    assert.ok(item.hasAttribute('open'));
});

test('reopening while it closes cancels the close', () => {
    const { item, summary, panel, click, end } = setup();

    click(summary);
    click(summary);
    click(summary);
    end(panel);

    assert.ok(item.hasAttribute('open'));
    assert.equal(item.dataset.state, 'open');
});

test('with reduced motion the click is left to the browser', () => {
    const { item, summary, click } = setup({ reduced: true });
    const event = click(summary);

    assert.ok(!event.defaultPrevented);
    assert.ok(item.hasAttribute('open'), 'the native toggle ran');
    assert.equal(item.dataset.state, undefined, 'no animation state is set');
});

test('several items open independently', () => {
    const { win, click } = setup({ html: `${ITEM}<details class="faq__item" data-helse="accordion-item" id="j"><summary>Q2</summary><div class="faq__panel">B</div></details>` });
    const [a, b] = win.document.querySelectorAll('details');

    click(a.querySelector('summary'));
    click(b.querySelector('summary'));

    assert.ok(a.hasAttribute('open') && b.hasAttribute('open'));
});

test('a second init binds once: one click still toggles once', () => {
    const { win, item, summary, click } = setup();

    init(win.document);
    click(summary);

    assert.ok(item.hasAttribute('open'));
    assert.equal(item.dataset.state, 'open');
});
