import { test } from 'node:test';
import assert from 'node:assert/strict';
import { init } from '../../src/bundle/Resources/public/js/modules/quantity-stepper.js';
import { makeDom } from './helpers/dom.mjs';

const stepper = ({ value = '1', max = '', disabled = false } = {}) => `<div class="quantity-stepper" data-helse="quantity-stepper">
    <button type="button" class="quantity-stepper__button" data-step="-1" aria-label="Decrease"${disabled ? ' disabled' : ''}></button>
    <input class="quantity-stepper__input" name="quantity" type="number" min="1" value="${value}"${max ? ` max="${max}"` : ''}${disabled ? ' disabled="disabled"' : ''}>
    <button type="button" class="quantity-stepper__button" data-step="1" aria-label="Increase"${disabled ? ' disabled' : ''}></button>
</div>`;

const setup = (options) => {
    const win = makeDom(stepper(options));
    const doc = win.document;
    const events = [];
    const input = doc.querySelector('input');

    input.addEventListener('input', () => events.push(`input:${input.value}`));
    input.addEventListener('change', () => events.push(`change:${input.value}`));
    init(doc);

    return { win, doc, input, events, minus: doc.querySelector('[data-step="-1"]'), plus: doc.querySelector('[data-step="1"]') };
};

const flush = () => new Promise((resolve) => setImmediate(resolve));

test('minus is disabled at the minimum of 1', () => {
    const { minus, plus } = setup();

    assert.ok(minus.disabled);
    assert.ok(!plus.disabled);
});

test('plus raises the value and fires input then change, so the cart script sees it', () => {
    const { input, minus, plus, events } = setup();

    plus.click();

    assert.equal(input.value, '2');
    assert.deepEqual(events, ['input:2', 'change:2']);
    assert.ok(!minus.disabled);
});

test('the events bubble, as a typed value would', () => {
    const { doc, plus } = setup();
    const seen = [];

    doc.body.addEventListener('change', (event) => seen.push(event.target.value));
    plus.click();

    assert.deepEqual(seen, ['2']);
});

test('minus lowers the value and stops at the minimum', () => {
    const { input, minus, events } = setup({ value: '2' });

    minus.click();
    assert.equal(input.value, '1');
    assert.ok(minus.disabled);

    minus.disabled = false;
    minus.click();
    assert.equal(input.value, '1');
    assert.deepEqual(events, ['input:1', 'change:1'], 'no events when nothing changed');
});

test('plus stops at max', () => {
    const { input, plus } = setup({ value: '4', max: '5' });

    plus.click();
    assert.equal(input.value, '5');
    assert.ok(plus.disabled);
});

test('an empty or invalid value steps from the minimum', () => {
    const { input, plus } = setup({ value: '' });

    plus.click();
    assert.equal(input.value, '2');
});

test('typing a value updates the buttons', () => {
    const { win, input, minus } = setup();

    input.value = '3';
    input.dispatchEvent(new win.Event('input', { bubbles: true }));

    assert.ok(!minus.disabled);
});

test('a disabled input keeps both buttons disabled', () => {
    const { minus, plus } = setup({ value: '3', disabled: true });

    assert.ok(minus.disabled);
    assert.ok(plus.disabled);
});

test('the cart script disabling the input while it adds disables the buttons, and re-enabling it syncs them', async () => {
    const { input, minus, plus } = setup({ value: '3' });

    input.disabled = true;
    await flush();
    assert.ok(minus.disabled);
    assert.ok(plus.disabled);

    // The cart script resets the quantity to 1 without an event, then enables the input again.
    input.value = '1';
    input.disabled = false;
    await flush();
    assert.ok(minus.disabled);
    assert.ok(!plus.disabled);
});

test('init twice binds once', () => {
    const { doc, input, plus, events } = setup();

    init(doc);
    plus.click();

    assert.equal(input.value, '2');
    assert.deepEqual(events, ['input:2', 'change:2']);
});

test('init on a fragment root that is itself a stepper binds it', () => {
    const win = makeDom('');
    const holder = win.document.createElement('div');

    holder.innerHTML = stepper({ value: '1' });
    win.document.body.append(holder);
    const root = holder.firstElementChild;

    init(root);
    root.querySelector('[data-step="1"]').click();

    assert.equal(root.querySelector('input').value, '2');
});

test('a document without steppers is a no-op', () => {
    const win = makeDom('<p>nothing</p>');

    assert.doesNotThrow(() => init(win.document));
});
