// Escape-to-close for the CSS-only mobile slide-over (layout/header.html.twig). The panel itself works without
// JavaScript through the sr-only checkbox `[data-helse="mobile-nav"]`; this only adds the keyboard exit.
// Focus goes back to the open label (`tabindex="-1"`, so it is focusable by script but not a second Tab stop),
// otherwise it would be lost on the now-hidden panel.

export const init = (root = document) => {
    const checkbox = root.querySelector('[data-helse="mobile-nav"]:not([data-helse-bound])');

    if (!checkbox) {
        return;
    }

    checkbox.setAttribute('data-helse-bound', '');

    const doc = root.ownerDocument ?? root;

    doc.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || !checkbox.checked) {
            return;
        }

        checkbox.checked = false;
        doc.querySelector(`label[data-helse="mobile-nav-open"][for="${checkbox.id}"]`)?.focus();
    });
};
