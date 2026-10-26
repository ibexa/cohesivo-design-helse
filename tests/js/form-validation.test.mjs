import { test } from 'node:test';
import assert from 'node:assert/strict';
import { init } from '../../src/bundle/Resources/public/js/modules/form-validation.js';
import { makeDom } from './helpers/dom.mjs';

// The markup form/form_theme.html.twig renders for a Form Builder form (trimmed to what the script reads).
const FORM = `<form name="f" method="post" novalidate="novalidate" data-helse="form" class="helse-form" data-msg-required="REQUIRED" data-msg-email="EMAIL">
    <div class="helse-form__field" data-helse="form-field">
        <label for="name" class="helse-form__label">Name</label>
        <input type="text" id="name" name="f[name]" required="required" class="helse-form__input">
    </div>
    <div class="helse-form__field" data-helse="form-field">
        <label for="email" class="helse-form__label">Email</label>
        <input type="email" id="email" name="f[email]" class="helse-form__input" aria-describedby="email_help">
        <p id="email_help" class="helse-form__help">Work address</p>
    </div>
    <div class="helse-form__field helse-form__field--check" data-helse="form-field">
        <input type="checkbox" id="consent" name="f[consent]" value="1" required="required" class="helse-form__checkbox">
        <label for="consent" class="helse-form__label">I agree</label>
    </div>
    <div class="helse-form__actions"><button type="submit" id="send" class="btn btn--primary helse-form__submit">Send</button></div>
</form>`;

const setup = (html = FORM) => {
    const win = makeDom(html);
    const timers = [];

    // Collected instead of run, so a test decides when the shake ends.
    win.setTimeout = (callback, delay) => timers.push({ callback, delay });
    init(win.document);

    const { document } = win;
    const field = (id) => document.getElementById(id);
    const row = (id) => field(id).closest('[data-helse="form-field"]');

    return {
        win,
        timers,
        form: document.querySelector('form'),
        field,
        row,
        error: (id) => row(id).querySelector('.helse-form__error'),
        submit: () => {
            const event = new win.Event('submit', { bubbles: true, cancelable: true });

            document.querySelector('form').dispatchEvent(event);

            return event;
        },
        blur: (id) => field(id).dispatchEvent(new win.FocusEvent('focusout', { bubbles: true })),
        type: (id, value) => {
            field(id).value = value;
            field(id).dispatchEvent(new win.Event('input', { bubbles: true }));
        },
    };
};

test('submitting with an empty required field is blocked, shows the error and shakes the field', () => {
    const { submit, field, row, error, timers } = setup();
    const event = submit();

    assert.ok(event.defaultPrevented);

    const message = error('name');

    assert.equal(message.textContent, 'REQUIRED');
    assert.equal(message.getAttribute('role'), 'alert');
    assert.equal(message.id, 'name_error1');
    assert.equal(field('name').getAttribute('aria-invalid'), 'true');
    assert.equal(field('name').getAttribute('aria-describedby'), 'name_error1');
    assert.ok(row('name').classList.contains('helse-form__field--invalid'));
    assert.ok(row('name').classList.contains('form-field-shake'));
    assert.ok(row('consent').classList.contains('form-field-shake'), 'an unchecked required checkbox is invalid too');
    assert.ok(!row('email').classList.contains('form-field-shake'), 'an optional empty field is valid');

    timers.filter(({ delay }) => delay === 400).forEach(({ callback }) => callback());

    assert.ok(!row('name').classList.contains('form-field-shake'), 'the shake lasts 400 ms');
    assert.ok(row('name').classList.contains('helse-form__field--invalid'), 'the error stays');
});

test('submitting moves focus to the first invalid field', () => {
    const { win, submit, field } = setup();

    submit();

    assert.equal(win.document.activeElement, field('name'));
});

test('a valid form submits', () => {
    const { submit, field, form } = setup();

    field('name').value = 'Jane';
    field('email').value = 'jane@example.com';
    field('consent').checked = true;

    assert.ok(!submit().defaultPrevented);
    assert.equal(form.querySelectorAll('.helse-form__error').length, 0);
});

test('an invalid e-mail shows the e-mail error on blur once the field was touched', () => {
    const { type, blur, error, field } = setup();

    type('email', 'jane@');

    assert.equal(error('email'), null, 'not while typing in an untouched field');

    blur('email');

    assert.equal(error('email').textContent, 'EMAIL');
    assert.equal(field('email').getAttribute('aria-describedby'), 'email_error1', 'the error replaces the help');
    assert.ok(field('email').closest('[data-helse="form-field"]').querySelector('.helse-form__help').hidden);

    type('email', 'jane@example.com');

    assert.equal(error('email'), null, 'cleared as soon as the touched field is valid');
    assert.equal(field('email').getAttribute('aria-describedby'), 'email_help');
    assert.ok(!field('email').hasAttribute('aria-invalid'));
    assert.ok(!field('email').closest('[data-helse="form-field"]').querySelector('.helse-form__help').hidden);
});

test('an error shakes only when it appears, not again while it stays', () => {
    const { submit, row, timers } = setup();

    submit();
    timers.splice(0).forEach(({ callback }) => callback());
    submit();

    assert.ok(!row('name').classList.contains('form-field-shake'));
});

test('a server-side error is replaced by the client check once the field is valid', () => {
    const { submit, field, form } = setup(FORM.replace(
        '<input type="text" id="name" name="f[name]" required="required" class="helse-form__input">',
        '<input type="text" id="name" name="f[name]" required="required" class="helse-form__input" aria-invalid="true" aria-describedby="name_error1"><p id="name_error1" class="helse-form__error" role="alert">This value should not be blank.</p>',
    ));

    field('name').value = 'Jane';
    field('consent').checked = true;

    assert.ok(!submit().defaultPrevented);
    assert.equal(form.querySelectorAll('.helse-form__error').length, 0);
    assert.ok(!field('name').hasAttribute('aria-invalid'));
});

test('a field the server marked invalid is re-checked while typing, without a blur first', () => {
    const html = FORM
        .replace('<div class="helse-form__field" data-helse="form-field">', '<div class="helse-form__field helse-form__field--invalid" data-helse="form-field">')
        .replace('class="helse-form__input">', 'class="helse-form__input" aria-invalid="true"><p id="name_error1" class="helse-form__error" role="alert">Server says no.</p>');

    assert.notEqual(html, FORM);

    const { type, error } = setup(html);

    assert.equal(error('name').textContent, 'Server says no.');

    type('name', 'Jane');

    assert.equal(error('name'), null);
});

test('a second init binds once: one failed submit focuses the first invalid field once', () => {
    const { win, submit, field } = setup();
    let focused = 0;

    field('name').focus = () => { focused += 1; };
    init(win.document);
    submit();

    assert.equal(focused, 1);
});

test('a required radio group is checked as a whole and described on its fieldset', () => {
    const { submit, win } = setup(FORM.replace('<div class="helse-form__actions">', `<fieldset class="helse-form__field" data-helse="form-field">
        <legend class="helse-form__label">Contact me by</legend>
        <div id="contact" class="helse-form__options">
            <label class="helse-form__option" for="contact_0"><input type="radio" id="contact_0" name="f[contact]" value="phone" required="required"><span>Phone</span></label>
            <label class="helse-form__option" for="contact_1"><input type="radio" id="contact_1" name="f[contact]" value="letter" required="required"><span>Letter</span></label>
        </div>
    </fieldset>
    <div class="helse-form__actions">`));
    const fieldset = win.document.querySelector('fieldset');

    submit();

    assert.equal(fieldset.querySelectorAll('.helse-form__error').length, 1);
    assert.equal(fieldset.querySelector('.helse-form__error').id, 'contact_error1');
    assert.equal(fieldset.getAttribute('aria-describedby'), 'contact_error1');
    assert.ok(!win.document.getElementById('contact_0').hasAttribute('aria-invalid'));

    win.document.getElementById('contact_1').checked = true;
    win.document.getElementById('contact_1').dispatchEvent(new win.Event('change', { bubbles: true }));

    assert.equal(fieldset.querySelector('.helse-form__error'), null);
    assert.ok(!fieldset.hasAttribute('aria-invalid'));
});

// The name row as the server returns it after a rule the script cannot check failed (a length rule, say).
const SERVER_INVALID = FORM
    .replace('<div class="helse-form__field" data-helse="form-field">', '<div class="helse-form__field helse-form__field--invalid" data-helse="form-field">')
    .replace('class="helse-form__input">', 'class="helse-form__input" value="Jane Doe" aria-invalid="true" aria-describedby="name_error1"><p id="name_error1" class="helse-form__error" role="alert">Too long.</p>');

test('a server error stays when the visitor tabs past the field without changing it', () => {
    const { blur, error, field } = setup(SERVER_INVALID);

    field('name').focus();
    blur('name');

    assert.equal(error('name')?.textContent, 'Too long.');
    assert.equal(field('name').getAttribute('aria-invalid'), 'true');
    assert.equal(field('name').getAttribute('aria-describedby'), 'name_error1');
});

test('a submit with the server-invalid field unchanged goes to the server, which decides again', () => {
    const { submit, error, field } = setup(SERVER_INVALID);

    field('email').value = 'jane@example.com';
    field('consent').checked = true;

    assert.ok(!submit().defaultPrevented);
    assert.equal(error('name')?.textContent, 'Too long.');
});

test('once changed, the server-invalid field is checked by the script, also back at its old value', () => {
    const { type, blur, error } = setup(SERVER_INVALID);

    type('name', 'Jane');

    assert.equal(error('name'), null);

    type('name', 'Jane Doe');
    blur('name');

    assert.equal(error('name'), null, 'the script finds nothing wrong; the server will say again if it does');
});

