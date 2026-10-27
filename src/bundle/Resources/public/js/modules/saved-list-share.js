// The share and print actions of the saved list page (headless SavedListShare and SavedListExport's print button).
//
// - `[data-helse="saved-list-share"]`, the share group. The shared URL is `{origin}{path}?items=CODE1,CODE2`: this
//   page in shared mode, with the codes the list shows (saved-list.js writes them into the page's `data-codes` and
//   fires `helse:saved-list-change` after every change).
//   - `[data-share-copy]` copies the URL; its `[data-share-copy-label]` reads `data-copied-label` for 2 s and the button
//     carries `is-copied` meanwhile. A denied clipboard is a silent no-op.
//   - `[data-share-native]` opens the system share sheet; it is shown only when `navigator.share` exists.
//   - `[data-share-email]` (mailto with `data-email-subject` and `data-email-body`, whose `%url%` is the URL),
//     `[data-share-whatsapp]` and `[data-share-x]` get their hrefs here.
// - `[data-helse="saved-list-print"]` prints the page; the print stylesheet shows the list of rows instead of the grid.

const SHARE = '[data-helse="saved-list-share"]';
const PRINT = '[data-helse="saved-list-print"]';
const LIST = '[data-helse="saved-list"]';
const CHANGE_EVENT = 'helse:saved-list-change';
const FEEDBACK_MS = 2000;

const bound = new WeakSet();

const shareUrl = (group) => {
    const { location } = group.ownerDocument.defaultView;
    const codes = group.closest(LIST)?.dataset.codes ?? '';

    return `${location.origin}${location.pathname}?items=${encodeURIComponent(codes)}`;
};

const refresh = (group) => {
    const url = shareUrl(group);
    const encoded = encodeURIComponent(url);
    const email = group.querySelector('[data-share-email]');
    const whatsapp = group.querySelector('[data-share-whatsapp]');
    const x = group.querySelector('[data-share-x]');

    if (email) {
        const subject = email.dataset.emailSubject ?? '';
        const body = (email.dataset.emailBody ?? '%url%').replaceAll('%url%', url);

        email.setAttribute('href', `mailto:?subject=${encodeURIComponent(subject)}&body=${encodeURIComponent(body)}`);
    }
    whatsapp?.setAttribute('href', `https://wa.me/?text=${encoded}`);
    x?.setAttribute('href', `https://twitter.com/intent/tweet?url=${encoded}`);
};

const bindCopy = (group, win) => {
    const button = group.querySelector('[data-share-copy]');

    if (!button) {
        return;
    }
    const label = button.querySelector('[data-share-copy-label]') ?? button;
    const idle = label.textContent;
    let timer = null;

    button.addEventListener('click', async () => {
        try {
            await win.navigator.clipboard.writeText(shareUrl(group));
        } catch {
            return;
        }
        label.textContent = button.dataset.copiedLabel || idle;
        button.classList.add('is-copied');
        clearTimeout(timer);
        timer = setTimeout(() => {
            label.textContent = idle;
            button.classList.remove('is-copied');
        }, FEEDBACK_MS);
    });
};

const bindNative = (group, win) => {
    const button = group.querySelector('[data-share-native]');

    if (!button || typeof win.navigator.share !== 'function') {
        return;
    }
    button.hidden = false;
    button.addEventListener('click', async () => {
        try {
            await win.navigator.share({ url: shareUrl(group), title: group.ownerDocument.title });
        } catch {
            // Cancelled, or refused by the platform: nothing to report.
        }
    });
};

const bindShare = (group) => {
    const win = group.ownerDocument.defaultView;

    bindCopy(group, win);
    bindNative(group, win);
    refresh(group);
    group.closest(LIST)?.addEventListener(CHANGE_EVENT, () => refresh(group));
};

const bindPrint = (button) => {
    button.addEventListener('click', () => button.ownerDocument.defaultView.print());
};

const each = (root, selector, bind) => {
    const nodes = root.matches?.(selector) ? [root, ...root.querySelectorAll(selector)] : [...root.querySelectorAll(selector)];

    nodes.forEach((node) => {
        if (!bound.has(node)) {
            bound.add(node);
            bind(node);
        }
    });
};

export const init = (root = document) => {
    each(root, SHARE, bindShare);
    each(root, PRINT, bindPrint);
};
