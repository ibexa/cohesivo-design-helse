// Entry point for the Helse storefront scripts (Encore entry `helse-js`, loaded at the end of <body>).
// Each module binds to its own `data-helse="…"` hooks and exports an idempotent `init(root)`; a missing hook is
// a no-op and already-bound elements are skipped, so `initAll` can be called again for any inserted fragment.
import { init as initAccordion } from './modules/accordion.js';
import { init as initCarousel } from './modules/carousel.js';
import { init as initCopyButton } from './modules/copy-button.js';
import { init as initFormRedirect } from './modules/form-redirect.js';
import { init as initFormValidation } from './modules/form-validation.js';
import { init as initMobileNav } from './modules/mobile-nav.js';
import { init as initNavProgress } from './modules/nav-progress.js';
import { init as initReveal } from './modules/reveal.js';
import { init as initSearchOverlay } from './modules/search-overlay.js';
import { init as initStyleguide } from './modules/styleguide.js';
import { init as initThemeToggle } from './modules/theme-toggle.js';

const modules = [initThemeToggle, initNavProgress, initMobileNav, initStyleguide, initReveal, initAccordion, initFormValidation, initFormRedirect, initSearchOverlay, initCopyButton, initCarousel];

// Later fragments (search overlay results, Page Builder preview refresh) call this with their new root.
export const initAll = (root = document) => modules.forEach((init) => init(root));

// Guarded so the module can be imported where there is no document (the unit tests build their own).
if (typeof document !== 'undefined') {
    // The script loads at the end of <body>, so the DOM may already be parsed by the time it runs.
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => initAll(document));
    } else {
        initAll(document);
    }
}
