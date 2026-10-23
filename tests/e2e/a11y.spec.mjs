/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { twigUrl } from './pages.mjs';
import { freeze, openThemedPage } from './support/browser.mjs';
import { restoreVariables, swapVariables } from './support/v6d-variables.mjs';

const TARGETS = [
    { id: 'home', path: '/en/' },
    { id: 'styleguide', path: '/en/_helse/styleguide' },
];
const VIEWPORT = { width: 1440, height: 900 };
const TEAL_FIXTURE = path.join(path.dirname(fileURLToPath(import.meta.url)), 'fixtures', 'teal-variables.scss');

async function audit(browser, target, theme) {
    const { context, page, response } = await openThemedPage(browser, {
        url: twigUrl + target.path,
        viewport: VIEWPORT,
        theme,
    });
    expect(response?.status()).toBeLessThan(400);
    // Scroll-reveal content starts transparent until IntersectionObserver fires; axe would measure contrast
    // against a half-faded element, so animations are frozen in their end state first.
    await freeze(page);
    await page.evaluate(() => document.querySelectorAll('.reveal').forEach((el) => el.classList.add('reveal-visible')));
    // The Seenthis video block is prototype-page's own template and its player is a third-party script that injects
    // unlabeled buttons; neither is Helse markup.
    const results = await new AxeBuilder({ page }).exclude('.seenthis__block-video').analyze();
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
                await audit(browser, target, theme);
            });
        }
    }
});
