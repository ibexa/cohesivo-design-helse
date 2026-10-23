/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
import { mkdirSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, test } from '@playwright/test';
import { headlessUrl, pages, themes, twigUrl, viewports } from './pages.mjs';
import { freeze, openThemedPage } from './support/browser.mjs';
import { diffPngs } from './support/image-diff.mjs';

const OUTPUT = path.join(path.dirname(fileURLToPath(import.meta.url)), 'output');
// Phase 1 starting threshold; tuned per region once `main` is compared.
const MAX_RATIO = 0.02;

// Region elements by ARIA landmark: the page-level <header> is `banner` and <footer> is `contentinfo` in both
// apps (an article's own <header> is not a landmark), so the same locator finds the same element in each.
const REGIONS = {
    header: (page) => page.getByRole('banner'),
    footer: (page) => page.getByRole('contentinfo'),
};

/**
 * Known differences that are not design drift, applied to each app before the screenshot.
 * - `normalise`: the element gets the same text in both apps, so the layout around it lines up even though the
 *   strings differ in length. It is not masked: with identical text, its colour, weight, size and tracking are
 *   still compared. Each selector must match exactly one element in its app, or the test fails.
 * - `hide`: removed from the layout; only for features the other app does not have at all.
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
        hide: [],
    },
    headless: {
        normalise: [
            { selector: 'footer .max-w-sm > p', text: TAGLINE },
            { selector: 'footer .mt-8 > span:last-child', text: BUILT_ON },
        ],
        // Saved-products link: a headless-only feature; Twig gets its header actions in the commerce phase.
        hide: ['header a[href$="/list"]'],
    },
};

/**
 * Lazy images load as they scroll into view and push the footer down; a footer located before that happens is
 * screenshotted at its old position. Scrolling the whole page once and waiting for the images fixes the layout.
 */
async function settle(page) {
    await page.evaluate(async () => {
        const step = window.innerHeight;
        for (let y = 0; y < document.documentElement.scrollHeight; y += step) {
            window.scrollTo(0, y);
            await new Promise((resolve) => requestAnimationFrame(() => resolve()));
        }
        const pending = [...document.images].filter((img) => !img.complete);
        await Promise.all(
            pending.map(
                (img) =>
                    new Promise((resolve) => {
                        img.addEventListener('load', resolve, { once: true });
                        img.addEventListener('error', resolve, { once: true });
                    }),
            ),
        );
        window.scrollTo(0, 0);
    });
    await page.waitForLoadState('networkidle');
}

async function capture(browser, { app, url, viewport, theme, regions }) {
    const { context, page, response } = await openThemedPage(browser, { url, viewport, theme });
    expect(response?.status(), `${app} ${url}`).toBeLessThan(400);
    await freeze(page);

    // After settle(): the headless app hydrates and mounts client components (the saved-list link among them)
    // after `load`, which would undo DOM edits made earlier. Hiding is a stylesheet rule for the same reason.
    await settle(page);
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
        if (region === 'footer') {
            // A footer taller than the viewport is captured in several scroll positions; the sticky header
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
                const regions = entry.regions.filter((region) => region in REGIONS);
                const twig = await capture(browser, {
                    app: 'twig',
                    url: twigUrl + entry.twigPath,
                    viewport,
                    theme,
                    regions,
                });
                const headless = await capture(browser, {
                    app: 'headless',
                    url: headlessUrl + entry.headlessPath,
                    viewport,
                    theme,
                    regions,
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
                    expect.soft(results[region].ratio, `${region} diff ratio (${JSON.stringify(results[region])})`).toBeLessThanOrEqual(MAX_RATIO);
                }
            });
        }
    }
}
