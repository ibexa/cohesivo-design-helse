// Animated open/close for the FAQ items (`<details data-helse="accordion-item">`).
// The markup already works with no script: <details> opens and closes natively. This only enhances it with the
// grid-rows slide (_faq.scss turns `data-state="closed"` into `grid-template-rows: 0fr`, `open` into `1fr`).
// A <details> hides its content the moment `open` goes away, which would cut the closing slide short, so the
// attribute is added when the opening starts and removed only after the closing transition has ended.

const SELECTOR = '[data-helse="accordion-item"]';
const ROWS = 'grid-template-rows';

const bind = (item, win) => {
    const summary = item.querySelector('summary');
    const panel = item.querySelector('.faq__panel');

    if (!summary || !panel) {
        return;
    }

    summary.addEventListener('click', (event) => {
        // Reduced motion: no slide, so the native toggle is already what we want.
        if (win.matchMedia?.('(prefers-reduced-motion: reduce)').matches) {
            return;
        }

        event.preventDefault();

        if (item.hasAttribute('open') && item.dataset.state !== 'closed') {
            item.dataset.state = 'closed';

            return;
        }

        if (!item.hasAttribute('open')) {
            // Start from the collapsed row so the slide has something to animate from.
            item.dataset.state = 'closed';
            item.setAttribute('open', '');
            void panel.offsetHeight;
        }
        item.dataset.state = 'open';
    });

    panel.addEventListener('transitionend', (event) => {
        // Only the panel's own row transition: links or images inside the answer have transitions of their own.
        if (event.target !== panel || event.propertyName !== ROWS) {
            return;
        }

        // Reopened while closing: the item stays open.
        if (item.dataset.state === 'closed') {
            item.removeAttribute('open');
        }
    });
};

export const init = (root = document) => {
    const win = (root.ownerDocument ?? root).defaultView;

    root.querySelectorAll(`${SELECTOR}:not([data-helse-bound])`).forEach((item) => {
        item.setAttribute('data-helse-bound', '');
        bind(item, win);
    });
};
