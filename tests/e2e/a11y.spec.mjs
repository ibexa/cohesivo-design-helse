/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { pages, twigOnlyPages, twigUrl } from './pages.mjs';
import { freeze, openThemedPage } from './support/browser.mjs';
import { restoreVariables, swapVariables } from './support/v6d-variables.mjs';

const byId = (id) => pages.find((page) => page.id === id);
const TARGETS = [
    { id: 'home', path: '/en/' },
    { id: 'styleguide', path: '/en/_helse/styleguide' },
    { id: 'article', path: byId('article').twigPath },
    // Same upstream block as its parity entry: anonymous visitors are redirected to the login page.
    { id: 'search-results', path: byId('search').twigPath, skip: byId('search').skip },
    { id: 'contact-form', path: byId('form').twigPath },
    { id: 'not-found', path: byId('not-found').twigPath, status: 404 },
    // Every non-commerce Page Builder block on one page (dev data, see pages.mjs).
    ...twigOnlyPages.map((entry) => ({ id: entry.id, path: entry.twigPath })),
    // The ⌘K overlay is Helse's own endpoint and works anonymously; opened over the styleguide with a query, so the
    // dialog, its input and the result list are all audited.
    { id: 'styleguide-overlay', path: '/en/_helse/styleguide', overlay: 'helse' },
];
const VIEWPORT = { width: 1440, height: 900 };
const TEAL_FIXTURE = path.join(path.dirname(fileURLToPath(import.meta.url)), 'fixtures', 'teal-variables.scss');

async function audit(browser, target, theme) {
    const { context, page, response } = await openThemedPage(browser, {
        url: twigUrl + target.path,
        viewport: VIEWPORT,
        theme,
    });
    if (target.status) {
        expect(response?.status()).toBe(target.status);
    } else {
        expect(response?.status()).toBeLessThan(400);
    }
    // Scroll-reveal content starts transparent until IntersectionObserver fires; axe would measure contrast
    // against a half-faded element, so animations are frozen in their end state first.
    await freeze(page);
    await page.evaluate(() => document.querySelectorAll('.reveal').forEach((el) => el.classList.add('reveal-visible')));
    if (target.overlay) {
        await page.locator('a[data-helse="search-open"]').click();
        const dialog = page.locator('dialog[data-helse="search-overlay"]');
        await expect(dialog).toHaveAttribute('open', '');
        await dialog.locator('input').fill(target.overlay);
        // Each target's query has results: waiting for an option (not just any answer) means axe scans the filled
        // listbox, and an empty result set fails here rather than passing with nothing to check.
        await expect(dialog.locator('[role="option"]').first()).toBeVisible();
    }
    // The Seenthis player is a third-party script (video.seenthis.se) that builds its own unlabeled controls inside
    // the frame Helse gives it; the Helse placeholder around it is still audited.
    const results = await new AxeBuilder({ page }).exclude('.seenthis__frame').analyze();
    await context.close();

    const blocking = results.violations.filter((v) => v.impact === 'serious' || v.impact === 'critical');
    const summary = blocking.map(
        (v) => `${v.impact} ${v.id}: ${v.help}\n  ${v.nodes.slice(0, 5).map((n) => n.target.join(' ')).join('\n  ')}`,
    );
    expect(summary, 'serious or critical axe violations').toEqual([]);
}

for (const target of TARGETS) {
    for (const theme of ['light', 'dark']) {
        test(`${target.id} ${theme} has no serious or critical violations`, async ({ browser }) => {
            test.skip(Boolean(target.skip), target.skip);
            await audit(browser, target, theme);
        });
    }
}

// Second pass on a generator palette that is not Helse's (the generator default: teal primary, orange accent), to
// show the derived foregrounds keep contrast for whatever colours a partner generates.
test.describe('teal palette @teal', () => {
    test.describe.configure({ mode: 'serial', timeout: 600_000 });

    test.beforeAll(() => {
        swapVariables(TEAL_FIXTURE);
    });

    // Runs even when a test fails; global-setup covers a run that was killed before getting here.
    test.afterAll(() => {
        restoreVariables();
    });

    for (const target of TARGETS) {
        for (const theme of ['light', 'dark']) {
            test(`${target.id} ${theme} (teal) has no serious or critical violations @teal`, async ({ browser }) => {
                test.skip(Boolean(target.skip), target.skip);
                await audit(browser, target, theme);
            });
        }
    }
});
