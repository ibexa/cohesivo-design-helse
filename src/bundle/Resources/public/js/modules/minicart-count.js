// Keeps the mini cart badge's `data-count` in step with its text, so CSS can hide the badge while the count is 0.
// The header prints the count as a literal `0` (the page HTML is cached for everyone); the storefront cart script
// writes the visitor's count into `.ibexa-crt-minicart__counter` as text and knows nothing of the attribute, and CSS
// cannot select on text. Binds `[data-helse="minicart-count"]`.

const SELECTOR = '[data-helse="minicart-count"]';
const bound = new WeakSet();

const sync = (counter) => {
    counter.setAttribute('data-count', counter.textContent.trim() || '0');
};

const bind = (counter) => {
    if (bound.has(counter)) {
        return;
    }
    bound.add(counter);

    const { MutationObserver } = counter.ownerDocument.defaultView;

    new MutationObserver(() => sync(counter)).observe(counter, { childList: true, characterData: true, subtree: true });
    sync(counter);
};

export const init = (root = document) => {
    if (root.matches?.(SELECTOR)) {
        bind(root);
    }
    root.querySelectorAll(SELECTOR).forEach(bind);
};
