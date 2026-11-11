/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
import { expect, test } from '@playwright/test';
import { twigUrl } from './pages.mjs';
import { editor } from './support/accounts.mjs';
import { hasLogin, missingLogin } from './support/storefront.mjs';

// The unsupported-block label (`fallback.block.unsupported`, "Unsupported block") is for editors: the Page Builder
// preview shows it, the public page shows nothing. Needs the dev probe page (docs/dev/editorial-probe/README.md): a
// landing page with one block whose template Helse does not ship. Skipped without the editor login and the probe's
// variables; logins come from the environment only.
const probePath = process.env.HELSE_EDITORIAL_PROBE_PATH;
const contentId = process.env.HELSE_EDITORIAL_PROBE_CONTENT_ID;
const locationId = process.env.HELSE_EDITORIAL_PROBE_LOCATION_ID;
const versionNo = process.env.HELSE_EDITORIAL_PROBE_VERSION ?? '1';
const siteaccess = process.env.HELSE_EDITORIAL_PROBE_SITEACCESS ?? 'en';
const BLOCK_NAME = 'Helse unsupported probe block';
const skipReason = 'HELSE_EDITORIAL_PROBE_PATH is not set; see docs/dev/editorial-probe/README.md';

test('a visitor sees no placeholder on the probe page', async ({ page }) => {
    test.skip(!probePath, skipReason);
    const response = await page.goto(`${twigUrl}${probePath}`);
    expect(response.status()).toBeLessThan(400);
    await expect(page.locator('main')).toBeVisible();
    await expect(page.getByText('Unsupported block')).toHaveCount(0);
    await expect(page.getByText(BLOCK_NAME)).toHaveCount(0);
    await expect(page.locator('.helse-fallback, .fallback--block')).toHaveCount(0);
});

test('an editor sees the unsupported-block label in Page Builder preview', async ({ page }) => {
    test.skip(!hasLogin(editor), missingLogin('HELSE_E2E_EDITOR'));
    test.skip(!probePath, skipReason);
    test.skip(!contentId || !locationId, 'HELSE_EDITORIAL_PROBE_CONTENT_ID and _LOCATION_ID are not set');

    await page.goto(`${twigUrl}/admin/login`);
    // Typed key by key: the back-office login enables its submit button from keyboard events, which fill() does not send.
    await page.locator('#username').pressSequentially(editor[0]);
    await page.locator('#password').pressSequentially(editor[1]);
    await Promise.all([page.waitForNavigation(), page.locator('[type=submit]').first().click()]);
    expect(new URL(page.url()).pathname, 'signed in to the back office').not.toMatch(/\/login$/);

    await page.goto(
        `${twigUrl}/admin/content/preview/${contentId}/${versionNo}/eng-GB/site_access/${siteaccess}/${locationId}`,
    );
    // This route is the Page Builder iframe's source: it answers the rendered page itself, in editorial mode.
    await expect(page.locator('section.fallback--block')).toBeVisible({ timeout: 30_000 });
    await expect(page.getByText('Unsupported block')).toBeVisible();
    await expect(page.getByText(BLOCK_NAME)).toBeVisible();
});
