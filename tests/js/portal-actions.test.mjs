import { test, mock } from 'node:test';
import assert from 'node:assert/strict';
import { init } from '../../src/bundle/Resources/public/js/modules/portal-actions.js';
import { makeDom } from './helpers/dom.mjs';

const STATUS_DIALOG = `<dialog id="status" class="portal-dialog ibexa-ca-user-status-change-confirmation-modal" data-helse="portal-dialog"
        data-title-activate="Activate user" data-title-deactivate="Deactivate user"
        data-question-activate="Activate %username%?" data-question-deactivate="Deactivate %username%?"
        data-note-activate="They get access." data-note-deactivate="They lose access.">
    <h2 class="portal-dialog__title"></h2>
    <p class="ibexa-ca-user-status-change-confirmation-modal__question"></p>
    <p class="ibexa-ca-user-status-change-confirmation-modal__note"></p>
    <form method="post" class="portal-dialog__form">
        <button type="submit" class="ibexa-ca-user-status-change-confirmation-modal__activate-btn">Activate</button>
        <button type="submit" class="ibexa-ca-user-status-change-confirmation-modal__deactivate-btn">Deactivate</button>
        <button type="button" data-helse="portal-dialog-close">Cancel</button>
    </form>
</dialog>`;

const STATUS_BUTTONS = `
<button type="button" class="ibexa-ca-user-status-change-btn" data-status-change-type="deactivate" data-username="Liam" data-href="/corporate/customer-portal/members/deactivate_member/12">Deactivate</button>
<button type="button" class="ibexa-ca-user-status-change-btn" data-status-change-type="activate" data-username="Emily" data-href="/corporate/customer-portal/members/activate/14">Activate</button>`;

const ROLE = `
<button type="button" class="ibexa-ca-user-change-role-btn" data-user-id="12" data-company-id="7" data-current-role-id="5">Change role</button>
<dialog id="role" class="portal-dialog ibexa-ca-user-role-change-modal" data-helse="portal-dialog">
    <form name="member_role_change" method="post" action="/corporate/customer-portal/members/change_role">
        <input type="hidden" id="member_role_change_member_user" name="member_role_change[member][user]">
        <input type="hidden" id="member_role_change_member_company" name="member_role_change[member][company]">
        <select id="member_role_change_new_role" name="member_role_change[new_role]"><option value="4">Admin</option><option value="5">Buyer</option></select>
        <button type="submit">Save</button>
    </form>
</dialog>`;

const INVITATIONS = `
<table class="ibexa-ca-invitation-table"><tr><td>
    <button type="button" class="ibexa-ca-invitation-table__copy-link-btn" data-link="https://x.test/from-invite/abc" data-copied-label="Copied"><span data-copy-label>Copy link</span></button>
    <button type="button" class="ibexa-ca-invitation-table__resend-btn" data-invite-hash="h1">Resend</button>
    <button type="button" class="ibexa-ca-invitation-table__reinvite-btn" data-invite-hash="h2">Reinvite</button>
</td></tr></table>
<form name="ibexa_user_invitation_resend-form" method="post"><input type="hidden" id="ibexa_user_invitation_resend-form" name="resend"></form>
<form name="ibexa_user_invitation_reinvite-form" method="post"><input type="hidden" id="ibexa_user_invitation_reinvite-form" name="reinvite"></form>`;

const STATUS = '<p role="status" data-helse="portal-status" data-copy-failed="Could not copy the link"></p>';

const flush = () => new Promise((resolve) => setImmediate(resolve));

test('a status button opens the confirmation dialog with that member and action', () => {
    const win = makeDom(STATUS_BUTTONS + STATUS_DIALOG);
    init(win.document);
    const doc = win.document;
    const dialog = doc.getElementById('status');

    doc.querySelector('[data-status-change-type="deactivate"]').click();

    assert.ok(dialog.open);
    assert.equal(dialog.querySelector('.portal-dialog__title').textContent, 'Deactivate user');
    assert.equal(dialog.querySelector('.ibexa-ca-user-status-change-confirmation-modal__question').textContent, 'Deactivate Liam?');
    assert.equal(dialog.querySelector('.ibexa-ca-user-status-change-confirmation-modal__note').textContent, 'They lose access.');
    assert.ok(dialog.querySelector('.ibexa-ca-user-status-change-confirmation-modal__activate-btn').hidden);
    assert.ok(!dialog.querySelector('.ibexa-ca-user-status-change-confirmation-modal__deactivate-btn').hidden);
});

test('the confirm submits the dialog form to the button\'s stock route', () => {
    const win = makeDom(STATUS_BUTTONS + STATUS_DIALOG);
    init(win.document);
    const doc = win.document;
    const form = doc.querySelector('.portal-dialog__form');
    const submitted = [];
    form.addEventListener('submit', (event) => {
        submitted.push(new URL(form.action).pathname);
        event.preventDefault();
    });

    doc.querySelector('[data-status-change-type="activate"]').click();
    doc.querySelector('.ibexa-ca-user-status-change-confirmation-modal__activate-btn').click();

    assert.deepEqual(submitted, ['/corporate/customer-portal/members/activate/14']);
});

test('Esc and the cancel button close the dialog without submitting', () => {
    const win = makeDom(STATUS_BUTTONS + STATUS_DIALOG);
    init(win.document);
    const doc = win.document;
    const dialog = doc.getElementById('status');
    const submit = mock.fn((event) => event.preventDefault());
    doc.querySelector('.portal-dialog__form').addEventListener('submit', submit);

    doc.querySelector('.ibexa-ca-user-status-change-btn').click();
    dialog.dispatchEvent(new win.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    assert.ok(!dialog.open);

    doc.querySelector('.ibexa-ca-user-status-change-btn').click();
    dialog.querySelector('[data-helse="portal-dialog-close"]').click();
    assert.ok(!dialog.open);
    assert.equal(submit.mock.callCount(), 0);
});

test('the role button fills the stock role form and opens its dialog', () => {
    const win = makeDom(ROLE);
    init(win.document);
    const doc = win.document;

    doc.querySelector('.ibexa-ca-user-change-role-btn').click();

    assert.ok(doc.getElementById('role').open);
    assert.equal(doc.getElementById('member_role_change_member_user').value, '12');
    assert.equal(doc.getElementById('member_role_change_member_company').value, '7');
    assert.equal(doc.getElementById('member_role_change_new_role').value, '5');
});

test('a generic opener shows the dialog it controls', () => {
    const win = makeDom('<button type="button" data-helse="portal-dialog-open" aria-controls="invite">Invite</button><dialog id="invite" class="ibexa-ca-invite-members"></dialog>');
    init(win.document);

    win.document.querySelector('[data-helse="portal-dialog-open"]').click();

    assert.ok(win.document.getElementById('invite').open);
});

test('copy link writes the invitation link and shows the copied label', async () => {
    const win = makeDom(INVITATIONS);
    const writeText = mock.fn(async () => {});
    Object.defineProperty(win.navigator, 'clipboard', { value: { writeText }, configurable: true });
    init(win.document);
    const button = win.document.querySelector('.ibexa-ca-invitation-table__copy-link-btn');

    button.click();
    await flush();

    assert.deepEqual(writeText.mock.calls.map((call) => call.arguments[0]), ['https://x.test/from-invite/abc']);
    assert.equal(button.querySelector('[data-copy-label]').textContent, 'Copied');
});

test('copy link is hidden without the Clipboard API', () => {
    const win = makeDom(INVITATIONS);
    init(win.document);

    assert.ok(win.document.querySelector('.ibexa-ca-invitation-table__copy-link-btn').hidden);
});

test('resend and reinvite post the stock forms with the invitation hash', () => {
    const win = makeDom(INVITATIONS);
    init(win.document);
    const doc = win.document;
    const resend = doc.querySelector('form[name="ibexa_user_invitation_resend-form"]');
    const reinvite = doc.querySelector('form[name="ibexa_user_invitation_reinvite-form"]');
    resend.submit = mock.fn();
    reinvite.submit = mock.fn();

    doc.querySelector('.ibexa-ca-invitation-table__resend-btn').click();
    doc.querySelector('.ibexa-ca-invitation-table__reinvite-btn').click();

    assert.equal(resend.submit.mock.callCount(), 1);
    assert.equal(doc.getElementById('ibexa_user_invitation_resend-form').value, 'h1');
    assert.equal(reinvite.submit.mock.callCount(), 1);
    assert.equal(doc.getElementById('ibexa_user_invitation_reinvite-form').value, 'h2');
});

test('bulk delete is enabled only while a row is checked', () => {
    const win = makeDom('<input type="checkbox" class="ibexa-ca-bulk-delete__checkbox"><input type="checkbox" class="ibexa-ca-bulk-delete__checkbox"><button class="ibexa-ca-bulk-delete__delete-btn">Delete</button>');
    init(win.document);
    const doc = win.document;
    const button = doc.querySelector('.ibexa-ca-bulk-delete__delete-btn');
    const [first] = doc.querySelectorAll('.ibexa-ca-bulk-delete__checkbox');

    assert.ok(button.disabled);
    first.checked = true;
    first.dispatchEvent(new win.Event('change', { bubbles: true }));
    assert.ok(!button.disabled);
    first.checked = false;
    first.dispatchEvent(new win.Event('change', { bubbles: true }));
    assert.ok(button.disabled);
});

const ADDRESS_DELETE = `
<button type="submit" form="address-bulk-delete" class="ibexa-ca-bulk-delete__delete-btn">Delete selected</button>
<form method="post" action="/corporate/customer-portal/address-book/delete" id="address-bulk-delete" class="ibexa-ca-bulk-delete"
    data-helse="portal-confirm" data-confirm-dialog="address-delete" data-confirm-title="Delete the selected addresses?">
    <input type="hidden" name="shipping_address_item_delete[_token]" value="t">
</form>
<input type="checkbox" form="address-bulk-delete" name="shipping_address_item_delete[address_book_items][0]" value="5" class="ibexa-ca-bulk-delete__checkbox" checked>
<form method="post" action="/corporate/customer-portal/address-book/delete" class="address-card__delete"
    data-helse="portal-confirm" data-confirm-dialog="address-delete" data-confirm-title="Delete Oslo?">
    <input type="hidden" name="shipping_address_item_delete[address_book_items][0]" value="5">
    <button type="submit" id="delete-5">Delete</button>
</form>
<dialog id="address-delete" class="portal-dialog" data-helse="portal-dialog">
    <h2 class="portal-dialog__title"></h2>
    <p class="portal-note">This cannot be undone.</p>
    <div class="portal-dialog__form">
        <button type="button" data-helse="portal-dialog-close">Cancel</button>
        <button type="button" data-helse="portal-confirm-submit">Delete</button>
    </div>
</dialog>`;

const addressDelete = () => {
    const win = makeDom(ADDRESS_DELETE);
    init(win.document);
    const doc = win.document;
    const card = doc.querySelector('.address-card__delete');
    const bulk = doc.getElementById('address-bulk-delete');
    card.submit = mock.fn();
    bulk.submit = mock.fn();

    return { win, doc, card, bulk, dialog: doc.getElementById('address-delete') };
};

test('a card\'s Delete asks first: the dialog names the address and nothing is posted yet', () => {
    const { doc, card, dialog } = addressDelete();

    doc.getElementById('delete-5').click();

    assert.ok(dialog.open);
    assert.equal(dialog.querySelector('.portal-dialog__title').textContent, 'Delete Oslo?');
    assert.equal(card.submit.mock.callCount(), 0);
});

test('confirming posts the stock delete form that asked, once', () => {
    const { doc, card, bulk, dialog } = addressDelete();

    doc.getElementById('delete-5').click();
    dialog.querySelector('[data-helse="portal-confirm-submit"]').click();

    assert.equal(card.submit.mock.callCount(), 1);
    assert.equal(bulk.submit.mock.callCount(), 0);
    assert.ok(!dialog.open);
});

test('"Delete selected" asks first with its own title and confirming posts the bulk form', () => {
    const { doc, card, bulk, dialog } = addressDelete();

    doc.querySelector('.ibexa-ca-bulk-delete__delete-btn').click();
    assert.ok(dialog.open);
    assert.equal(dialog.querySelector('.portal-dialog__title').textContent, 'Delete the selected addresses?');
    assert.equal(bulk.submit.mock.callCount(), 0);

    dialog.querySelector('[data-helse="portal-confirm-submit"]').click();
    assert.equal(bulk.submit.mock.callCount(), 1);
    assert.equal(card.submit.mock.callCount(), 0);
});

test('cancelling a delete posts nothing, and a later confirm posts only the form asked then', () => {
    const { doc, card, bulk, dialog } = addressDelete();

    doc.getElementById('delete-5').click();
    dialog.querySelector('[data-helse="portal-dialog-close"]').click();
    assert.ok(!dialog.open);
    assert.equal(card.submit.mock.callCount(), 0);

    doc.querySelector('.ibexa-ca-bulk-delete__delete-btn').click();
    dialog.querySelector('[data-helse="portal-confirm-submit"]').click();
    assert.equal(card.submit.mock.callCount(), 0);
    assert.equal(bulk.submit.mock.callCount(), 1);
});

test('without the dialog a delete form posts at once, as without the script', () => {
    const win = makeDom('<form method="post" data-helse="portal-confirm" data-confirm-dialog="missing"><button type="submit">Delete</button></form>');
    init(win.document);
    const form = win.document.querySelector('form');
    const held = [];
    // Runs after the module's listener: the post goes ahead when that listener did not hold it.
    form.addEventListener('submit', (event) => {
        held.push(event.defaultPrevented);
        event.preventDefault();
    });

    form.querySelector('button').click();

    assert.deepEqual(held, [false]);
});

test('the default address needs no script: a radio change posts nothing', () => {
    // The address book posts the stock default-address form from a per-card "Set as default" button, without JS.
    const win = makeDom(`<input type="radio" name="updateDefaultShippingAddress" value="31">
        <form name="company_update_default_shipping_address" method="post"><input type="hidden" id="company_update_default_shipping_address_address" value="31"><button type="submit">Set as default</button></form>`);
    init(win.document);
    const doc = win.document;
    const form = doc.querySelector('form[name="company_update_default_shipping_address"]');
    form.submit = mock.fn();
    const radio = doc.querySelector('input[name="updateDefaultShippingAddress"]');

    radio.checked = true;
    radio.dispatchEvent(new win.Event('change', { bubbles: true }));

    assert.equal(form.submit.mock.callCount(), 0);
});

test('a dialog without a name is labelled by its title', () => {
    const win = makeDom(STATUS_BUTTONS + STATUS_DIALOG + '<button type="button" data-helse="portal-dialog-open" aria-controls="named">Open</button><dialog id="named" data-helse="portal-dialog" aria-labelledby="own"><h2 id="own">Own</h2><h2 class="portal-dialog__title">Other</h2></dialog>');
    init(win.document);
    const doc = win.document;
    const dialog = doc.getElementById('status');
    const title = dialog.querySelector('.portal-dialog__title');

    assert.ok(title.id);
    assert.equal(dialog.getAttribute('aria-labelledby'), title.id);
    assert.equal(doc.getElementById('named').getAttribute('aria-labelledby'), 'own', 'an existing name is kept');
});

test('init is idempotent', () => {
    const win = makeDom(STATUS_BUTTONS + STATUS_DIALOG);
    init(win.document);
    init(win.document);
    const doc = win.document;
    const dialog = doc.getElementById('status');

    // A second binding would call showModal() on an open dialog, which throws.
    assert.doesNotThrow(() => doc.querySelector('.ibexa-ca-user-status-change-btn').click());
    assert.ok(dialog.open);
});

test('a page without portal controls is left alone', () => {
    const win = makeDom('<p>Nothing here</p>');

    assert.doesNotThrow(() => init(win.document));
});

test('initAll binds the portal actions (the module is part of helse-js)', async () => {
    const { initAll } = await import('../../src/bundle/Resources/public/js/helse.js');
    const win = makeDom(STATUS_BUTTONS + STATUS_DIALOG);

    initAll(win.document);
    win.document.querySelector('.ibexa-ca-user-status-change-btn').click();

    assert.ok(win.document.getElementById('status').open);
});

test('a failed copy is announced in the status region and the label stays', async () => {
    const win = makeDom(INVITATIONS + STATUS);
    Object.defineProperty(win.navigator, 'clipboard', { value: { writeText: async () => { throw new Error('denied'); } }, configurable: true });
    init(win.document);
    const button = win.document.querySelector('.ibexa-ca-invitation-table__copy-link-btn');

    button.click();
    await flush();

    assert.equal(win.document.querySelector('[data-helse="portal-status"]').textContent, 'Could not copy the link');
    assert.equal(button.querySelector('[data-copy-label]').textContent, 'Copy link');
});

test('bulk delete follows checkboxes added after init', () => {
    const win = makeDom('<form id="f"><button class="ibexa-ca-bulk-delete__delete-btn">Delete</button></form>');
    init(win.document);
    const doc = win.document;
    const button = doc.querySelector('.ibexa-ca-bulk-delete__delete-btn');

    assert.ok(button.disabled);
    doc.getElementById('f').insertAdjacentHTML('beforeend', '<input type="checkbox" class="ibexa-ca-bulk-delete__checkbox">');
    const box = doc.querySelector('.ibexa-ca-bulk-delete__checkbox');

    box.checked = true;
    box.dispatchEvent(new win.Event('change', { bubbles: true }));
    assert.ok(!button.disabled);
});

test('portal-actions leaves a dialog it does not own to its own script', () => {
    const win = makeDom('<dialog id="other" class="other"><h2 class="portal-dialog__title">T</h2></dialog>');
    init(win.document);
    const dialog = win.document.getElementById('other');

    assert.ok(!dialog.hasAttribute('data-helse-bound'));
    assert.ok(!dialog.hasAttribute('aria-labelledby'));
});
