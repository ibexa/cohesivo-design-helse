// The customer portal's member and address actions, in place of corporate-account's `ibexa-corporate-account-common-js`
// (whose modules need admin-ui's globals: bootstrap's Modal, `ibexa.helpers`, Popper, the Bazinga Translator;
// docs/dev/phase-5-inventory.md, "Task 8 decision"). It binds to the same stock hook classes and `data-*` attributes
// (pinned by tests/fixtures/portal-hooks.json) and posts the same stock forms; the confirmations are native modal
// <dialog>s (showModal() makes the page behind inert; Esc closes them through `cancel`).
//
// - Status: `.ibexa-ca-user-status-change-btn` (`data-status-change-type` activate|deactivate, `data-username`,
//   `data-href` the stock activate/deactivate route) opens `dialog.ibexa-ca-user-status-change-confirmation-modal`.
//   The dialog carries the translated texts as `data-title-<type>`, `data-question-<type>`, `data-note-<type>`
//   (`%username%` is replaced); they fill `.portal-dialog__title`, `…__question` and `…__note`. Only the button of
//   that type (`…__activate-btn` / `…__deactivate-btn`, submit buttons of the dialog's form) is shown, and the form's
//   action becomes the button's `data-href`.
// - Role: `.ibexa-ca-user-change-role-btn` (`data-user-id`, `data-company-id`, `data-current-role-id`) fills the stock
//   role form (`#member_role_change_member_user`, `…_member_company`, `#member_role_change_new_role`) inside
//   `dialog.ibexa-ca-user-role-change-modal` and opens it.
// - Any `[data-helse="portal-dialog-open"][aria-controls="<dialog id>"]` opens that dialog (the invitation form);
//   `[data-helse="portal-dialog-close"]` inside a dialog closes it.
// - Invitations: `.ibexa-ca-invitation-table__copy-link-btn` (`data-link`, `data-copied-label`) copies the link (hidden
//   without the Clipboard API); `…__resend-btn` / `…__reinvite-btn` (`data-invite-hash`) post the stock resend and
//   reinvite forms.
// - Address book: `.ibexa-ca-bulk-delete__delete-btn` is enabled while a `.ibexa-ca-bulk-delete__checkbox` is checked.
//   The default shipping address needs no script: each address card has its own "Set as default" button posting the
//   stock `company_update_default_shipping_address` form (`#company_update_default_shipping_address_address` holds that
//   address), so the stock `updateDefaultShippingAddress` radios are not used.
// - Confirm before a post: a form with `data-helse="portal-confirm"` and `data-confirm-dialog="<dialog id>"` (the address
//   book's per-card Delete and "Delete selected") is held on submit; its `data-confirm-title` fills that dialog's
//   `.portal-dialog__title`, and the dialog's `[data-helse="portal-confirm-submit"]` posts the held form as it is
//   (form.submit(): the stock fields, no second submit event). Cancel and Esc drop it. Without the script, or without
//   the dialog, the form posts at once.
// - Dialogs: only `dialog[data-helse="portal-dialog"]` is the script's; other dialogs (the search overlay, the
//   product lightbox) are left to their own scripts.
// - A failed link copy is announced in `[data-helse="portal-status"]` (role="status"), whose `data-copy-failed` holds
//   the translated text.
// - Names: a dialog without `aria-labelledby` is labelled by its `.portal-dialog__title` (given an id when it has none).

const BOUND = 'data-helse-bound';
const FEEDBACK_MS = 2000;

// Elements under root matching the selector that are not bound yet; each is marked bound.
const fresh = (root, selector) => [...root.querySelectorAll(`${selector}:not([${BOUND}])`)].map((element) => {
    element.setAttribute(BOUND, '');

    return element;
});

const open = (dialog) => {
    if (dialog && !dialog.open && typeof dialog.showModal === 'function') {
        dialog.showModal();
    }
};

let titleCount = 0;

const DIALOG = 'dialog[data-helse="portal-dialog"]';

const labelDialogs = (root) => {
    const dialogs = root.matches?.(DIALOG) ? [root] : [...root.querySelectorAll(DIALOG)];

    dialogs.filter((dialog) => !dialog.hasAttribute('aria-labelledby')).forEach((dialog) => {
        const title = dialog.querySelector('.portal-dialog__title');

        if (!title) {
            return;
        }
        if (!title.id) {
            titleCount += 1;
            title.id = `portal-dialog-title-${titleCount}`;
        }
        dialog.setAttribute('aria-labelledby', title.id);
    });
};

const bindStatus = (root, doc) => {
    fresh(root, '.ibexa-ca-user-status-change-btn').forEach((button) => {
        button.addEventListener('click', () => {
            const dialog = doc.querySelector('dialog.ibexa-ca-user-status-change-confirmation-modal');

            if (!dialog) {
                return;
            }

            const { statusChangeType: type = 'deactivate', username = '', href = '' } = button.dataset;
            const text = (name) => (dialog.getAttribute(`data-${name}-${type}`) ?? '').replaceAll('%username%', username);
            const fill = (selector, value) => {
                const node = dialog.querySelector(selector);

                if (node) {
                    node.textContent = value;
                }
            };

            fill('.portal-dialog__title', text('title'));
            fill('.ibexa-ca-user-status-change-confirmation-modal__question', text('question'));
            fill('.ibexa-ca-user-status-change-confirmation-modal__note', text('note'));
            ['activate', 'deactivate'].forEach((each) => {
                const confirm = dialog.querySelector(`.ibexa-ca-user-status-change-confirmation-modal__${each}-btn`);

                if (confirm) {
                    confirm.hidden = each !== type;
                }
            });

            const form = dialog.querySelector('form');

            if (form) {
                form.action = href;
            }
            open(dialog);
        });
    });
};

const bindRole = (root, doc) => {
    fresh(root, '.ibexa-ca-user-change-role-btn').forEach((button) => {
        button.addEventListener('click', () => {
            const dialog = doc.querySelector('dialog.ibexa-ca-user-role-change-modal');
            const set = (id, value) => {
                const field = doc.getElementById(id);

                if (field && value !== undefined) {
                    field.value = value;
                }
            };

            set('member_role_change_member_user', button.dataset.userId);
            set('member_role_change_member_company', button.dataset.companyId);
            set('member_role_change_new_role', button.dataset.currentRoleId);
            open(dialog);
        });
    });
};

const bindDialogs = (root, doc) => {
    fresh(root, '[data-helse="portal-dialog-open"]').forEach((button) => {
        button.addEventListener('click', () => open(doc.getElementById(button.getAttribute('aria-controls') ?? '')));
    });
    fresh(root, '[data-helse="portal-dialog-close"]').forEach((button) => {
        button.addEventListener('click', () => button.closest('dialog')?.close());
    });
};

// A message in the page's portal status region (`[data-helse="portal-status"]`, role="status"); the text is the
// region's `data-<name>` attribute, in kebab case.
const announce = (doc, name) => {
    const region = doc.querySelector('[data-helse="portal-status"]');

    if (region) {
        region.textContent = region.getAttribute(`data-${name.replace(/[A-Z]/g, (letter) => `-${letter.toLowerCase()}`)}`) ?? '';
    }
};

const bindInvitations = (root, doc, win) => {
    fresh(root, '.ibexa-ca-invitation-table__copy-link-btn').forEach((button) => {
        if (!win.navigator.clipboard?.writeText) {
            button.hidden = true;

            return;
        }

        const label = button.querySelector('[data-copy-label]') ?? button;
        const idle = label.textContent;
        let timer = null;

        button.addEventListener('click', async () => {
            try {
                await win.navigator.clipboard.writeText(button.dataset.link ?? '');
            } catch {
                announce(doc, 'copyFailed');

                return;
            }
            label.textContent = button.dataset.copiedLabel || idle;
            clearTimeout(timer);
            timer = setTimeout(() => {
                label.textContent = idle;
            }, FEEDBACK_MS);
        });
    });

    [['resend', 'ibexa_user_invitation_resend-form'], ['reinvite', 'ibexa_user_invitation_reinvite-form']].forEach(([action, name]) => {
        fresh(root, `.ibexa-ca-invitation-table__${action}-btn`).forEach((button) => {
            button.addEventListener('click', () => {
                const form = doc.querySelector(`form[name="${name}"]`);
                const hash = form?.querySelector(`#${name}`);

                if (!form || !hash) {
                    return;
                }
                hash.value = button.dataset.inviteHash ?? '';
                form.submit();
            });
        });
    });
};

const bindBulkDelete = (root, doc) => {
    fresh(root, '.ibexa-ca-bulk-delete__delete-btn').forEach((button) => {
        const update = () => {
            button.disabled = ![...doc.querySelectorAll('.ibexa-ca-bulk-delete__checkbox')].some((box) => box.checked);
        };

        // Delegated: the checkboxes may be added after init, and sit outside the form (`form="…"`).
        doc.addEventListener('change', (event) => {
            if (event.target.matches?.('.ibexa-ca-bulk-delete__checkbox')) {
                update();
            }
        });
        update();
    });
};

// The form each confirmation dialog holds until its confirm button is pressed.
const held = new WeakMap();

const bindConfirm = (root, doc) => {
    fresh(root, '[data-helse="portal-confirm"]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            const dialog = doc.getElementById(form.dataset.confirmDialog ?? '');

            if (!dialog || typeof dialog.showModal !== 'function') {
                return;
            }
            event.preventDefault();
            held.set(dialog, form);

            const title = dialog.querySelector('.portal-dialog__title');

            if (title) {
                title.textContent = form.dataset.confirmTitle ?? '';
            }
            open(dialog);
        });
    });
    fresh(root, '[data-helse="portal-confirm-submit"]').forEach((button) => {
        button.addEventListener('click', () => {
            const dialog = button.closest('dialog');
            const form = dialog ? held.get(dialog) : null;

            if (!dialog || !form) {
                return;
            }
            held.delete(dialog);
            dialog.close();
            form.submit();
        });
    });
    // Cancel, Esc or any other close drops the held form.
    fresh(root, DIALOG).forEach((dialog) => {
        dialog.addEventListener('close', () => held.delete(dialog));
    });
};

export const init = (root = document) => {
    const doc = root.ownerDocument ?? root;
    const win = doc.defaultView;

    bindStatus(root, doc);
    bindRole(root, doc);
    bindDialogs(root, doc);
    bindInvitations(root, doc, win);
    bindBulkDelete(root, doc);
    bindConfirm(root, doc);
    labelDialogs(root);
};
