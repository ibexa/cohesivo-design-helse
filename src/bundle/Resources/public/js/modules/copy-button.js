// Copy button of the Code block (`<button data-helse="copy-button" data-copy-target="<code id>" data-copied-label="…" hidden>`).
// The markup ships `hidden`: with no script, or a browser without the Clipboard API (an insecure origin has none),
// there is nothing the button could do, so it is shown only once `navigator.clipboard.writeText` exists.
// Copying is a convenience, so a denied write is a silent no-op rather than an error message.

const SELECTOR = '[data-helse="copy-button"]';
const FEEDBACK_MS = 2000;

const bind = (button, win) => {
    const label = button.querySelector('[data-copy-label]') ?? button;
    const idle = label.textContent;
    let timer = null;

    button.hidden = false;
    button.addEventListener('click', async () => {
        const target = button.ownerDocument.getElementById(button.dataset.copyTarget ?? '');

        if (!target) {
            return;
        }

        try {
            await win.navigator.clipboard.writeText(target.textContent);
        } catch {
            return;
        }

        label.textContent = button.dataset.copiedLabel || idle;
        clearTimeout(timer);
        timer = setTimeout(() => {
            label.textContent = idle;
        }, FEEDBACK_MS);
    });
};

export const init = (root = document) => {
    const win = (root.ownerDocument ?? root).defaultView;

    root.querySelectorAll(`${SELECTOR}:not([data-helse-bound])`).forEach((button) => {
        button.setAttribute('data-helse-bound', '');

        if (win.navigator.clipboard?.writeText) {
            bind(button, win);
        }
    });
};
