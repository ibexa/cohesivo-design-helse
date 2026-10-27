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

const labelDialogs = (root) => {
    const dialogs = root.tagName === 'DIALOG' ? [root] : [...root.querySelectorAll('dialog')];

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
        const boxes = [...doc.querySelectorAll('.ibexa-ca-bulk-delete__checkbox')];
        const update = () => {
            button.disabled = !boxes.some((box) => box.checked);
        };

        boxes.forEach((box) => box.addEventListener('change', update));
        update();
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
    labelDialogs(root);
};
