/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
import { mkdirSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, test } from '@playwright/test';
import { defaultMaxRatio, headlessUrl, pages, themes, twigUrl, viewports } from './pages.mjs';
import { freeze, openThemedPage } from './support/browser.mjs';
import { diffPngs } from './support/image-diff.mjs';

const OUTPUT = path.join(path.dirname(fileURLToPath(import.meta.url)), 'output');
// Region elements by ARIA landmark: the page-level <header> is `banner` and <footer> is `contentinfo` in both
// apps (an article's own <header> is not a landmark), so the same locator finds the same element in each; <main>
// is `main` in both.
const REGIONS = {
    header: (page) => page.getByRole('banner'),
    footer: (page) => page.getByRole('contentinfo'),
    main: (page) => page.getByRole('main'),
};

/**
 * Known differences that are not design drift, applied to each app before the screenshot.
 * - `normalise`: the element gets the same text in both apps, so the layout around it lines up even though the
 *   strings differ in length. It is not masked: with identical text, its colour, weight, size and tracking are
 *   still compared. Each selector must match exactly one element in its app, or the test fails.
 * - `hide`: removed from the layout; for features the other app does not have at all, and for a part whose design
 *   belongs to a later phase (removed in both apps, so its height does not shift everything below it).
 */
// Long enough to wrap on every viewport, so the normalised tagline still exercises its line-height.
const TAGLINE = 'A digital presence is not enough. Unleash your potential and reveal your true self';
const BUILT_ON = 'Built on Ibexa DXP.';
const KNOWN_DIFFERENCES = {
    twig: {
        normalise: [
            // R9: the footer tagline is a `helse` translation on Twig and the CMS `info` field in headless.
            { selector: '.footer__tagline', text: TAGLINE },
            // R9: "Built on Ibexa DXP." vs "A headless demo built on Ibexa DXP.".
            { selector: '.footer__bottom > span:last-child', text: BUILT_ON },
        ],
        hide: [
            // Storefront cart and account have no headless counterpart (the wish list, account and mini cart links).
            '[data-helse="header-actions"]',
            // The product page price: v6d's `en` siteaccess shows GBP, headless EUR (Phase 4 Task 1), so the amount
            // and its width differ by currency, not design. Hidden in both apps.
            '.product-hero__price',
            // Add to cart: the storefront's; headless has no cart (its place shows "Available in our stores").
            '.product-hero__actions',
            // Sort and currency switcher: storefront form controls headless's catalog does not have.
            '.catalog-toolbar__controls',
            // Catalog product grid: different products per slot (stock sort and per-page limit vs headless's 12 by
            // name), so no card lines up. Hidden in both apps; the header band, filter shell, toolbar and pagination
            // are compared.
            '.catalog__products .listing-grid',
            // Related cards' prices: GBP on the `en` siteaccess vs EUR in headless. Hidden in both apps.
            '.product-related .price',
            // Catalog filter groups and search field: each app shows what its own filter configuration gives it. The
            // storefront's `product_list_filters` are type (no counts), availability and two price inputs (the stock
            // variables have no price bounds), plus the query field; headless's facets are type with counts, category
            // and a price slider with bounds. Hidden in both apps; the shell around them is compared.
            '.filter-shell .filter-groups',
            '.filter-shell .filter-search',
        ],
    },
    headless: {
        normalise: [
            { selector: 'footer .max-w-sm > p', text: TAGLINE },
            { selector: 'footer .mt-8 > span:last-child', text: BUILT_ON },
        ],
        hide: [
            // Storefront cart and account have no headless counterpart: the saved-products link sits where Twig's
            // header actions are, so both are hidden.
            'header a[href$="/list"]',
            // The saved-list toggles on product cards and the product page: headless's localStorage list is open to
            // anonymous visitors; on Twig with the wish list bundle the Save pill shows only to a signed-in customer.
            'main button[aria-pressed]',
            // See the Twig rules: the product page price (EUR here, GBP on Twig) and the line in place of add to cart,
            // both in the product hero's text column.
            'main [class*="lg:col-span-6"] p.text-h2.text-brand-600',
            'main [class*="lg:col-span-6"] p:has(> a[href$="/about-us/stores"])',
            // See the Twig rules: the catalog grid (the one after the product count) and the related cards' prices.
            'main p.mb-8 + [class*="lg:grid-cols-3"]',
            'main [class*="lg:grid-cols-4"] span.text-body.font-semibold',
            // See the Twig rules: the catalog filter groups (type, category, price slider).
            'main [class*="sm:gap-x-6 sm:gap-y-6"]',
            // A folder description band whose rich text renders nothing: headless keeps the padded, empty band
            // (News); Twig leaves an empty description out (Review Focus 1), so there is nothing to compare.
            'main div.reveal:has(> div > div.prose:empty)',
        ],
    },
};

// Third-party frames, kept in the layout but not painted in either app: the OpenStreetMap embed of a store loads its
// tiles and controls at the network's pace, so the same frame was captured blank in one app and half drawn in the
// other (store 390 dark: 0.032 against 0.018 light, Phase 4 Task 14).
const UNPAINTED = ['iframe[src*="openstreetmap.org"]'];

/**
 * Lazy images load as they scroll into view and push the footer down; a footer located before that happens is
 * screenshotted at its old position. Scrolling the whole page once and waiting for the images fixes the layout.
 */
async function settle(page) {
    const capped = await page.evaluate(async () => {
        const step = window.innerHeight;
        for (let y = 0; y < document.documentElement.scrollHeight; y += step) {
            window.scrollTo(0, y);
            await new Promise((resolve) => requestAnimationFrame(() => resolve()));
        }
        // A lazy image that is not rendered (display: none, e.g. the blog index's compact lead card on a wide
        // screen) never loads, so only rendered images are waited for.
        // A lazy image the fast scroll passed before it came near the viewport may not have started loading, so it
        // is switched to eager. Each wait is capped: on v6d an image variation sometimes stalls on the server under four
        // parallel workers (the home page timed out about one run in eight, Phase 5 Task 18); after 20 s the page is
        // captured as it is, and a missing image shows as a diff instead of a timeout.
        const pending = [...document.images].filter((img) => !img.complete && img.checkVisibility());
        const timedOut = [];
        await Promise.all(
            pending.map(
                (img) =>
                    new Promise((resolve) => {
                        img.addEventListener('load', resolve, { once: true });
                        img.addEventListener('error', resolve, { once: true });
                        setTimeout(() => {
                            timedOut.push(img.currentSrc || img.src);
                            resolve();
                        }, 20_000);
                        if (img.loading === 'lazy') {
                            img.loading = 'eager';
                        }
                    }),
            ),
        );
        window.scrollTo(0, 0);

        return [...new Set(timedOut)].filter((src) => pending.some((img) => (img.currentSrc || img.src) === src && !img.complete));
    });
    // A capped image is named on the test, so a diff it causes can be told from a design difference.
    for (const src of capped) {
        test.info().annotations.push({ type: 'image-wait-capped', description: `${page.url()}: ${src}` });
    }
    await page.waitForLoadState('networkidle');
}

async function capture(browser, { app, url, viewport, theme, regions, status }) {
    const { context, page, response } = await openThemedPage(browser, { url, viewport, theme });
    if (status) {
        expect(response?.status(), `${app} ${url}`).toBe(status);
    } else {
        expect(response?.status(), `${app} ${url}`).toBeLessThan(400);
    }
    await freeze(page);

    // After settle(): the headless app hydrates and mounts client components (the saved-list link among them)
    // after `load`, which would undo DOM edits made earlier. Hiding is a stylesheet rule for the same reason.
    await settle(page);
    await page.addStyleTag({ content: `${UNPAINTED.join(', ')} { visibility: hidden !important; }` });
    const known = KNOWN_DIFFERENCES[app];
    if (known.hide.length > 0) {
        await page.addStyleTag({ content: `${known.hide.join(', ')} { display: none !important; }` });
    }
    // A selector that stops matching (markup change) would silently skip normalisation and surface as an
    // unexplained diff; one that matches several elements would rewrite the wrong ones.
    for (const { selector } of known.normalise) {
        await expect(page.locator(selector), `${app} normalise selector ${selector}`).toHaveCount(1);
    }
    await page.evaluate((normalise) => {
        for (const { selector, text } of normalise) {
            document.querySelectorAll(selector).forEach((el) => {
                el.textContent = text;
            });
        }
    }, known.normalise);

    const shots = {};
    for (const region of regions) {
        if (region !== 'header') {
            // A region taller than the viewport is captured in several scroll positions; the sticky header
            // would be painted over it in each, so it is taken out of the flow for this capture only.
            await REGIONS.header(page).evaluate((el) => el.style.setProperty('position', 'relative', 'important'));
        }
        const locator = REGIONS[region](page);
        await expect(locator, `${app} ${region} landmark`).toHaveCount(1);
        shots[region] = await locator.screenshot({ animations: 'disabled' });
    }
    await context.close();

    return shots;
}

for (const entry of pages) {
    for (const viewport of viewports) {
        for (const theme of themes) {
            test(`${entry.id} ${viewport.name} ${theme}`, async ({ browser }, testInfo) => {
                test.skip(Boolean(entry.skip), entry.skip);
                const regions = entry.regions.filter((region) => region in REGIONS);
                const twig = await capture(browser, {
                    app: 'twig',
                    url: twigUrl + entry.twigPath,
                    viewport,
                    theme,
                    regions,
                    status: entry.status,
                });
                const headless = await capture(browser, {
                    app: 'headless',
                    url: headlessUrl + entry.headlessPath,
                    viewport,
                    theme,
                    regions,
                    status: entry.status,
                });

                mkdirSync(OUTPUT, { recursive: true });
                const results = {};
                for (const region of regions) {
                    const base = path.join(OUTPUT, `${entry.id}-${viewport.name}-${theme}-${region}`);
                    const result = diffPngs(twig[region], headless[region]);
                    writeFileSync(`${base}-twig.png`, twig[region]);
                    writeFileSync(`${base}-headless.png`, headless[region]);
                    writeFileSync(`${base}-diff.png`, result.diffBuffer);
                    results[region] = { ratio: Number(result.ratio.toFixed(5)), twig: result.sizes.a, headless: result.sizes.b };
                    testInfo.annotations.push({ type: `diff:${region}`, description: JSON.stringify(results[region]) });
                }
                writeFileSync(
                    path.join(OUTPUT, `${entry.id}-${viewport.name}-${theme}.json`),
                    JSON.stringify(results, null, 2),
                );

                for (const region of regions) {
                    const maxRatio = entry.maxRatio?.[region] ?? defaultMaxRatio[region];
                    expect.soft(results[region].ratio, `${region} diff ratio (${JSON.stringify(results[region])})`).toBeLessThanOrEqual(maxRatio);
                }
            });
        }
    }
}
