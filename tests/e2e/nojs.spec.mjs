/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
import { expect, test } from '@playwright/test';
import { twigUrl } from './pages.mjs';

// The chrome is built to work without JavaScript: the mobile menu is a checkbox driven by <label for> controls and
// the theme follows prefers-color-scheme until a choice is stored. These run with scripts disabled to keep it so.
test.use({ javaScriptEnabled: false, viewport: { width: 390, height: 844 } });

test('mobile menu opens and closes through its labels, and its links navigate', async ({ page }) => {
    await page.goto(`${twigUrl}/en/`);
    const panel = page.locator('.mobile-nav');
    await expect(panel).toBeHidden();

    await page.locator('label[data-helse="mobile-nav-open"]').click();
    await expect(panel).toBeVisible();

    await panel.locator('.mobile-nav__head label[for="mobile-nav-toggle"]').click();
    await expect(panel).toBeHidden();

    await page.locator('label[data-helse="mobile-nav-open"]').click();
    const link = panel.locator('.mobile-nav__body a[href]').first();
    const href = await link.getAttribute('href');
    expect(href).toBeTruthy();
    await link.click();
    await expect(page).toHaveURL(new URL(href, twigUrl).href);
});

test.describe('dark colour scheme', () => {
    test.use({ colorScheme: 'dark' });

    test('prefers-color-scheme: dark gives a dark page background', async ({ page }) => {
        await page.goto(`${twigUrl}/en/`);
        const background = await page.evaluate(() => getComputedStyle(document.body).backgroundColor);
        const [r, g, b] = background.match(/\d+(\.\d+)?/g).map(Number);
        // Relative luminance (WCAG) of the body background; the light theme is near 1.
        const lin = (c) => {
            const s = c / 255;

            return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
        };
        const luminance = 0.2126 * lin(r) + 0.7152 * lin(g) + 0.0722 * lin(b);
        expect(luminance, `body background ${background}`).toBeLessThan(0.1);
    });
});
