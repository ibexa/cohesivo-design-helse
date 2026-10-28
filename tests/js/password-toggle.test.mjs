import { test } from 'node:test';
import assert from 'node:assert/strict';
import { init } from '../../src/bundle/Resources/public/js/modules/password-toggle.js';
import { initAll } from '../../src/bundle/Resources/public/js/helse.js';
import { makeDom } from './helpers/dom.mjs';

const MARKUP = `<form>
    <div class="password-field" data-helse="password-toggle" data-show-label="Show password">
        <input type="password" id="pw" name="_password" value="secret">
    </div>
</form>`;

const setup = () => {
    const win = makeDom(MARKUP);

    init(win.document);

    return { win, input: win.document.getElementById('pw'), button: () => win.document.querySelector('.password-field button') };
};

test('without the script there is no button; init adds one, not pressed, labelled to show', () => {
    const win = makeDom(MARKUP);

    assert.equal(win.document.querySelector('button'), null);
    init(win.document);

    const button = win.document.querySelector('.password-field button');

    assert.equal(button.type, 'button');
    assert.equal(button.getAttribute('aria-pressed'), 'false');
    assert.equal(button.textContent, 'Show password');
    assert.equal(button.getAttribute('aria-controls'), 'pw');
});

test('a click shows the password and marks the button pressed; the label stays constant; a second click reverses', () => {
    const { input, button } = setup();

    // One state signal: `aria-pressed` says whether the password is shown, so the name never changes with it
    // (a label that flips as well would announce "Hide password, pressed": two contradictory states).
    button().click();
    assert.equal(input.type, 'text');
    assert.equal(button().getAttribute('aria-pressed'), 'true');
    assert.equal(button().textContent, 'Show password');

    button().click();
    assert.equal(input.type, 'password');
    assert.equal(button().getAttribute('aria-pressed'), 'false');
    assert.equal(button().textContent, 'Show password');
});

test('a hide label on the markup is ignored', () => {
    const win = makeDom(MARKUP.replace('data-show-label="Show password"', 'data-show-label="Show password" data-hide-label="Hide password"'));

    init(win.document);
    const button = win.document.querySelector('.password-field button');
    button.click();
    assert.equal(button.textContent, 'Show password');
});

test('the typed value survives the switch', () => {
    const { input, button } = setup();

    button().click();
    assert.equal(input.value, 'secret');
});

test('init twice adds one button and one click toggles once', () => {
    const { win, input, button } = setup();

    init(win.document);
    initAll(win.document);
    assert.equal(win.document.querySelectorAll('.password-field button').length, 1);

    button().click();
    assert.equal(input.type, 'text');
});

test('a field without an input is left alone', () => {
    const win = makeDom('<div data-helse="password-toggle"></div>');

    init(win.document);
    assert.equal(win.document.querySelector('button'), null);
});
