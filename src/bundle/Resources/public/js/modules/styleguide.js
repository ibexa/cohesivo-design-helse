// Fills the token values on the styleguide page (`[data-helse="styleguide-token"]`, views/…/styleguide/index.html.twig).
// Values are read from the browser rather than written in the markup, so the page can never disagree with the
// stylesheet: it shows the palette as painted, follows the light/dark scheme and any recolouring of the site.

const SELECTOR = '[data-helse="styleguide-token"]';

// getPropertyValue() keeps a hex as written, but a colour defined with color-mix() or var() comes back as
// source text; what the visitor needs is the painted colour, so colours are read from the swatch's own
// computed background instead.
const paintedColour = (win, element) => win.getComputedStyle(element).backgroundColor;

const valueOf = (win, element) => {
    const token = element.dataset.token;
    const declared = win.getComputedStyle(win.document.documentElement).getPropertyValue(token).trim();

    if (element.dataset.kind !== 'color') {
        return declared;
    }

    // A literal hex needs no conversion; anything else is replaced by the painted colour.
    if (declared.startsWith('#')) {
        return declared;
    }

    const sample = element.querySelector('.styleguide-token__sample');

    return sample ? paintedColour(win, sample) : declared;
};

export const render = (root) => {
    const win = (root.ownerDocument ?? root).defaultView;

    root.querySelectorAll(SELECTOR).forEach((element) => {
        const target = element.querySelector('[data-helse-value]');

        if (target) {
            target.textContent = valueOf(win, element);
        }
    });
};

// Rendering is idempotent and runs on every init (new tokens may have arrived); the observers are per document.
const bound = new WeakSet();

export const init = (root = document) => {
    if (!root.querySelector(SELECTOR)) {
        return;
    }

    const doc = root.ownerDocument ?? root;
    const win = doc.defaultView;
    const refresh = () => render(doc);

    render(root);
    if (bound.has(doc)) {
        return;
    }
    bound.add(doc);

    // The theme toggle flips data-theme on <html>; the OS preference can change underneath an unset attribute.
    if (win.MutationObserver) {
        new win.MutationObserver(refresh).observe(doc.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    }
    win.matchMedia?.('(prefers-color-scheme: dark)').addEventListener?.('change', refresh);
};
