// Entry point for the Helse storefront scripts (Encore entry `helse-js`, loaded at the end of <body>).
// Each module binds to its own `data-helse="…"` hooks and exports `init(root)`; a missing hook is a no-op.
import { init as initMobileNav } from './modules/mobile-nav.js';
import { init as initNavProgress } from './modules/nav-progress.js';
import { init as initStyleguide } from './modules/styleguide.js';
import { init as initThemeToggle } from './modules/theme-toggle.js';

const modules = [initThemeToggle, initNavProgress, initMobileNav, initStyleguide];

const boot = () => modules.forEach((init) => init(document));

// The script loads at the end of <body>, so the DOM may already be parsed by the time it runs.
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
} else {
    boot();
}
