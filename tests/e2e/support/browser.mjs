/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */

/**
 * Opens a page with a stored theme choice. `helse-theme` is the localStorage key both apps read in their
 * render-blocking theme script, so it has to exist before the first navigation; `colorScheme` matches it so
 * anything that follows prefers-color-scheme agrees.
 */
export async function openThemedPage(browser, { url, viewport, theme, javaScriptEnabled = true }) {
    const context = await browser.newContext({
        viewport: { width: viewport.width, height: viewport.height },
        colorScheme: theme,
        reducedMotion: 'reduce',
        javaScriptEnabled,
    });
    await context.addInitScript((value) => {
        try {
            window.localStorage.setItem('helse-theme', value);
        } catch {
            // Storage can be unavailable (opaque origins); the colorScheme fallback still applies.
        }
    }, theme);
    const page = await context.newPage();
    const response = await page.goto(url, { waitUntil: 'load' });
    await page.evaluate(() => document.fonts.ready);

    return { context, page, response };
}

/**
 * Freezes the page for pixel comparison: no transitions or animations, no text caret, and no Next.js dev-mode
 * indicator (a fixed overlay that only the headless dev server adds).
 */
export async function freeze(page) {
    await page.addStyleTag({
        content: `
            *, *::before, *::after { transition: none !important; animation: none !important; caret-color: transparent !important; }
            nextjs-portal { display: none !important; }
        `,
    });
}
