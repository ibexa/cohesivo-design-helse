// Entry point for the Helse storefront scripts (Encore entry `helse-js`, loaded at the end of <body>).
// Each module binds to its own `data-helse="…"` hooks and exports an idempotent `init(root)`; a missing hook is
// a no-op and already-bound elements are skipped, so `initAll` can be called again for any inserted fragment.
import { init as initAccordion } from './modules/accordion.js';
import { init as initAddToCartButton } from './modules/add-to-cart-button.js';
import { init as initCarousel } from './modules/carousel.js';
import { init as initCartLines } from './modules/cart-lines.js';
import { init as initCatalogFilters } from './modules/catalog-filters.js';
import { init as initCopyButton } from './modules/copy-button.js';
import { init as initFacebookEmbed } from './modules/facebook-embed.js';
import { init as initFormRedirect } from './modules/form-redirect.js';
import { init as initFormValidation } from './modules/form-validation.js';
import { init as initMinicartCount } from './modules/minicart-count.js';
import { init as initMobileNav } from './modules/mobile-nav.js';
import { init as initNavProgress } from './modules/nav-progress.js';
import { init as initPasswordToggle } from './modules/password-toggle.js';
import { init as initPortalActions } from './modules/portal-actions.js';
import { init as initProductGallery } from './modules/product-gallery.js';
import { init as initQuantityStepper } from './modules/quantity-stepper.js';
import { init as initReveal } from './modules/reveal.js';
import { init as initSavedList } from './modules/saved-list.js';
import { init as initSavedListMove } from './modules/saved-list-move.js';
import { init as initSavedListShare } from './modules/saved-list-share.js';
import { init as initSearchOverlay } from './modules/search-overlay.js';
import { init as initShoppingListSave } from './modules/shopping-list-save.js';
import { init as initStyleguide } from './modules/styleguide.js';
import { init as initThemeToggle } from './modules/theme-toggle.js';
import { init as initTweetEmbed } from './modules/tweet-embed.js';

const modules = [initThemeToggle, initNavProgress, initMobileNav, initStyleguide, initReveal, initAccordion, initFormValidation, initFormRedirect, initSearchOverlay, initCopyButton, initCarousel, initProductGallery, initQuantityStepper, initMinicartCount, initCatalogFilters, initCartLines, initShoppingListSave, initSavedListMove, initSavedList, initSavedListShare, initAddToCartButton, initPasswordToggle, initPortalActions, initTweetEmbed, initFacebookEmbed];

// Later fragments (search overlay results, Page Builder preview refresh) call this with their new root.
export const initAll = (root = document) => modules.forEach((init) => init(root));

// Page Builder replaces a block's HTML in its preview iframe, then fires this event on the iframe's <body> (page.builder.js,
// `dispatchIframeBodyEvent`). The page script runs inside that iframe, so the new markup (reveal cards, carousel
// controls, copy buttons) is bound by re-running the idempotent `initAll`.
export const watchPreviewRefresh = (doc) => doc.body.addEventListener('ibexa-post-update-blocks-preview', () => initAll(doc));

// When the editor opens, Page Builder swaps every block in the preview iframe for a copy of its HTML and fires no event.
// The copy keeps the `data-helse-bound` markers but none of the listeners, so they are dropped before `initAll`. Only
// a swap adds nodes directly to this wrapper; a block that is moved keeps its nodes and its bindings.
const isBlockPreview = (element) => element.parentElement?.classList.contains('c-pb-block-preview__inner');

export const watchBlockReplacement = (doc) => {
    const win = doc.defaultView;

    if (win.parent === win) {
        return;
    }

    new win.MutationObserver((records) => {
        const replaced = records.filter(({ target, addedNodes }) => addedNodes.length > 0 && isBlockPreview(target));

        if (replaced.length === 0) {
            return;
        }

        replaced.forEach(({ target }) => {
            target.querySelectorAll('[data-helse-bound]').forEach((element) => element.removeAttribute('data-helse-bound'));
        });
        initAll(doc);
    }).observe(doc.body, { childList: true, subtree: true });
};

// Guarded so the module can be imported where there is no document (the unit tests build their own).
if (typeof document !== 'undefined') {
    // The script loads at the end of <body>, so the DOM may already be parsed by the time it runs.
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => initAll(document));
    } else {
        initAll(document);
    }
    watchPreviewRefresh(document);
    watchBlockReplacement(document);
}
