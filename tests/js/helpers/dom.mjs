import { JSDOM } from 'jsdom';

// jsdom has HTMLDialogElement (and its `open` reflection) but no showModal()/close(). This adds the parts the
// modules use, with the browser's order of events: Escape on an open modal fires a cancelable `cancel` after the
// keydown has been dispatched (a window listener runs last), and close() fires `close`.
const polyfillDialog = (win) => {
    const proto = win.HTMLDialogElement.prototype;

    if (proto.showModal) {
        return;
    }

    proto.showModal = function showModal() {
        if (this.open) {
            throw new win.DOMException('The dialog is already open.', 'InvalidStateError');
        }
        this.setAttribute('open', '');
    };
    proto.close = function close() {
        if (!this.open) {
            return;
        }
        this.removeAttribute('open');
        this.dispatchEvent(new win.Event('close'));
    };

    win.addEventListener('keydown', (event) => {
        const dialog = win.document.querySelector('dialog[open]');

        if (event.key !== 'Escape' || event.defaultPrevented || !dialog) {
            return;
        }
        if (dialog.dispatchEvent(new win.Event('cancel', { cancelable: true }))) {
            dialog.close();
        }
    });
};

// Fresh document per test; matchMedia is not implemented by jsdom so it is stubbed.
export const makeDom = (html = '', { url = 'https://shop.test/a', prefersDark = false } = {}) => {
    const dom = new JSDOM(`<!doctype html><html><body>${html}</body></html>`, { url, pretendToBeVisual: true });

    dom.window.matchMedia = () => ({ matches: prefersDark });
    polyfillDialog(dom.window);

    return dom.window;
};
