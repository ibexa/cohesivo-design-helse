/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
import { expect, test } from '@playwright/test';
import { twigUrl } from './pages.mjs';
import { PORTAL_PAGES, portalAdmin, portalBuyer, signInThroughTheForm } from './support/accounts.mjs';
import { hasLogin, missingLogin } from './support/storefront.mjs';

// The customer portal on Helse markup, signed in (project `portal`, one worker). Read only: nothing is submitted.

test('the portal admin signs in on /corporate/login and reaches the customer center', async ({ page }) => {
    test.skip(!hasLogin(portalAdmin), missingLogin('HELSE_E2E_PORTAL_ADMIN'));
    // The login redirects to the portal's home page (the corporate site root); the header's account link is the
    // portal's, the customer center once signed in, and it is the way there (the menu lists the portal pages).
    await signInThroughTheForm(page, '/corporate', portalAdmin);
    const account = page.locator('a.header-actions__account');
    await expect(account).toHaveAttribute('href', /\/corporate\/customer-portal\/customer-center$/);
    await Promise.all([page.waitForNavigation(), account.click()]);
    expect(new URL(page.url()).pathname).toBe('/corporate/customer-portal/customer-center');
    await expect(page.locator('h1.portal__title')).toBeVisible();
    await expect(page.locator('nav.portal__menu')).toBeVisible();

    // A page the menu lists is marked as the current one.
    await page.goto(`${twigUrl}/corporate/customer-portal/members`);
    await expect(page.locator('nav.portal__menu [aria-current="page"]')).toHaveAttribute('href', '/corporate/customer-portal/members');
});

test("a signed-out portal visitor's heart opens Saved products", async ({ page }) => {
    // Corporate is a storefront siteaccess where nobody has an account wish list while signed out (spec 2E): the heart
    // is the saved list, not the shopping list. Only the heart is checked: the corporate siteaccess itself sends a
    // signed-out visitor to its login for every page but the login, the saved list included.
    const response = await page.goto(`${twigUrl}/corporate`);
    expect(response.status()).toBe(200);
    const heart = page.locator('a.saved-list-link');
    await expect(heart).toHaveAttribute('href', /\/corporate\/_helse\/list$/);
    await expect(page.locator('a.header-actions__wishlist')).toHaveCount(0);
});

test('every portal page answers 200 in the Helse chrome, with no fallback', async ({ page }) => {
    test.skip(!hasLogin(portalAdmin), missingLogin('HELSE_E2E_PORTAL_ADMIN'));
    await signInThroughTheForm(page, '/corporate', portalAdmin);
    for (const target of PORTAL_PAGES) {
        const response = await page.goto(`${twigUrl}${target.path}`);
        expect(response?.status(), target.id).toBe(200);
        const html = await page.content();
        expect(html, `${target.id}: Helse stylesheet`).toMatch(/helse-styles[^"]*\.css/);
        expect(html, `${target.id}: no fallback`).not.toContain('data-fallback-template');
        await expect(page.getByRole('banner'), target.id).toHaveCount(1);
        await expect(page.getByRole('contentinfo'), target.id).toHaveCount(1);
        await expect(page.locator('nav.portal__menu'), target.id).toHaveCount(1);
        await expect(page.getByRole('heading', { level: 1 }), target.id).toHaveCount(1);
    }
});

test('a company buyer sees no member actions', async ({ page }) => {
    test.skip(!hasLogin(portalBuyer), missingLogin('HELSE_E2E_PORTAL_BUYER'));
    await signInThroughTheForm(page, '/corporate', portalBuyer);
    // On v6d a Company Buyer may read the members page (200, the table of members), with no action of any kind.
    const response = await page.goto(`${twigUrl}/corporate/customer-portal/members`);
    expect(response?.status()).toBe(200);
    await expect(page.locator('table.members-table')).toBeVisible();
    expect(await page.locator('table.members-table tbody tr').count()).toBeGreaterThan(0);
    for (const hook of ['.ibexa-ca-user-change-role-btn', '.ibexa-ca-user-status-change-btn', 'a[href*="/customer-portal/members/edit/"]', '.ibexa-ca-invite-members', '#members-invitations']) {
        await expect(page.locator(hook), hook).toHaveCount(0);
    }
});
