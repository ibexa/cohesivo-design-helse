/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
import { expect, test } from '@playwright/test';
import { twigUrl } from './pages.mjs';
import { customerEmail, signInThroughTheForm } from './support/accounts.mjs';
import { PRODUCT, customer, hasLogin, missingLogin } from './support/storefront.mjs';

// The sign-in and password pages on Helse markup (project `accounts`, one worker: the customer's session and the
// reset requests are written to the instance). Review Focus 1: a wrong password keeps the username and shows the
// error; a forgot-password request reaches the same success page for an unknown and a known address; an invalid reset
// link shows the invalid-link page. The known address is the customer's, read at runtime from the vendor migration;
// on v6d MAILER_DSN is `null://null`, so no mail leaves the instance (a reset token is stored, as for any visitor).

/** Fails on a script error or a 5xx answer anywhere in the flow. */
function watchForErrors(page) {
    const errors = [];
    page.on('pageerror', (error) => errors.push(`pageerror: ${error.message}`));
    page.on('response', (response) => {
        if (response.status() >= 500) {
            errors.push(`${response.status()} ${response.request().method()} ${response.url()}`);
        }
    });

    return errors;
}

test('a wrong password on /en/login shows the error and keeps the username', async ({ page }) => {
    const errors = watchForErrors(page);
    await page.goto(`${twigUrl}/en/login`);
    await page.fill('#username', 'helse-e2e-nobody');
    await page.fill('#password', 'not-the-password');
    await Promise.all([page.waitForNavigation(), page.locator('.auth-form [type=submit]').click()]);

    expect(new URL(page.url()).pathname).toBe('/en/login');
    const error = page.locator('.auth-card__error[role="alert"]');
    await expect(error).toBeVisible();
    await expect(error).not.toHaveText('');
    await expect(page.locator('#username')).toHaveValue('helse-e2e-nobody');
    await expect(page.locator('#username')).toHaveAttribute('aria-invalid', 'true');
    expect(errors).toEqual([]);
});

test('the customer signs in on /site/login and the header shows the account link', async ({ page }) => {
    test.skip(!hasLogin(customer), missingLogin('HELSE_E2E_CUSTOMER'));
    const errors = watchForErrors(page);
    await signInThroughTheForm(page, '/site', customer);
    // The site root is a 403 for the customer role on v6d (it cannot read root 136), which still has the chrome.
    await page.goto(`${twigUrl}/site/user/settings/list`);
    await expect(page.locator('a.header-actions__account')).toHaveAttribute('href', /\/site\/user\/order$/);
    expect(errors).toEqual([]);
});

for (const [label, email] of [
    ['an unknown e-mail', () => 'helse-e2e-unknown@helse.test'],
    ["the customer's e-mail", customerEmail],
]) {
    test(`forgot password for ${label} reaches the success page`, async ({ page }) => {
        const address = email();
        test.skip(!address, 'needs HELSE_E2E_CUSTOMER and HELSE_V6D_DIR (the customer migration holds the e-mail)');
        const errors = watchForErrors(page);
        await page.goto(`${twigUrl}/en/user/forgot-password`);
        await page.fill('input[name="user_password_forgot[email]"]', address);
        await Promise.all([page.waitForNavigation(), page.locator('.auth-form [type=submit]').click()]);

        await expect(page.locator('.auth-card__title')).toHaveText('Check your e-mail');
        await expect(page.locator('main')).not.toContainText(address);
        expect(errors).toEqual([]);
    });
}

test('an invalid reset link shows the invalid-link page', async ({ page }) => {
    const response = await page.goto(`${twigUrl}/en/user/reset-password/abc`);
    expect(response?.status()).toBe(200);
    await expect(page.locator('.auth-card__title')).toHaveText('This link has expired');
    await expect(page.locator('.auth-card a[href$="/en/user/forgot-password"]')).toBeVisible();
    await expect(page.locator('meta[name="robots"]')).toHaveAttribute('content', 'noindex');
});

test('signed in, the change-password and settings pages render', async ({ page }) => {
    test.skip(!hasLogin(customer), missingLogin('HELSE_E2E_CUSTOMER'));
    const errors = watchForErrors(page);
    await signInThroughTheForm(page, '/site', customer);

    const password = await page.goto(`${twigUrl}/site/user/change-password`);
    expect(password?.status()).toBe(200);
    // On `site` both pages sit in the storefront account layout: its h1 is "My account", the page's own title an h2.
    await expect(page.getByRole('heading', { name: 'Change password' })).toBeVisible();
    await expect(page.locator('input[type="password"]')).toHaveCount(3);
    await expect(page.locator('main [data-fallback-template]')).toHaveCount(0);

    const settings = await page.goto(`${twigUrl}/site/user/settings/list`);
    expect(settings?.status()).toBe(200);
    await expect(page.getByRole('heading', { name: 'Settings', exact: true })).toBeVisible();
    expect(await page.locator('.settings-group').count()).toBeGreaterThan(0);
    await expect(page.locator('main [data-fallback-template]')).toHaveCount(0);
    expect(errors).toEqual([]);
});

// The account gate (Task 2): a signed-out visitor on a My account page is sent to sign in and, with no `_target_path`
// of Helse's own, back to the page they asked for. On `site`: the customer role may not read the `en` siteaccess (every
// page there is a 403 for it, see docs/dev-environment.md).
for (const [label, path, heading] of [
    ['a signed-out visitor opening My account is sent to sign in and back', '/site/user/order', 'My account'],
    ['a deep account URL survives the sign-in', '/site/user/settings/list', 'My account'],
]) {
    test(label, async ({ page }) => {
        test.skip(!hasLogin(customer), missingLogin('HELSE_E2E_CUSTOMER'));
        const errors = watchForErrors(page);
        await page.goto(`${twigUrl}${path}`);
        expect(new URL(page.url()).pathname).toBe('/site/login');
        await expect(page.locator('.auth-form input[name="_target_path"]')).toHaveCount(0);

        const [login, password] = customer;
        await page.fill('#username', login);
        await page.fill('#password', password);
        await Promise.all([page.waitForNavigation(), page.locator('.auth-form [type=submit]').click()]);

        expect(new URL(page.url()).pathname).toBe(path);
        await expect(page.getByRole('heading', { name: heading, exact: true }).first()).toBeVisible();
        expect(errors).toEqual([]);
    });
}

test('saved products move into the wish list on sign-in', async ({ page }) => {
    test.skip(!hasLogin(customer), missingLogin('HELSE_E2E_CUSTOMER'));
    const errors = watchForErrors(page);
    // Customers sign in on `site` only (support/storefront.mjs).
    const base = `${twigUrl}/site`;

    // Signed out: the product goes into the browser's Saved products (the Task 4 path).
    await page.goto(`${base}${PRODUCT.path}`);
    const toggle = page.locator(`[data-helse="saved-list-toggle"][data-code="${PRODUCT.code}"]`).first();
    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-pressed', 'true');

    try {
        await signInThroughTheForm(page, '/site', customer);
        // The move runs on the first page with the hook; the page the login lands on may not have the storefront foot.
        if ((await page.locator('[data-helse="saved-list-move"]').count()) === 0) {
            await page.goto(`${base}${PRODUCT.path}`);
        }
        const notice = page.locator('[data-helse="saved-list-move-status"]');
        await expect(notice).toBeVisible({ timeout: 15_000 });
        await expect(notice).toContainText('moved to your wish list');
        await expect(notice.locator('a')).toHaveAttribute('href', /\/site\/user\/shopping-list$/);
        expect(await page.evaluate(() => JSON.parse(window.localStorage.getItem('helse.savedList.v1') ?? '[]'))).toEqual([]);

        await notice.locator('a').click();
        await expect(page.locator('main')).toContainText(PRODUCT.code);
    } finally {
        // Clean-up: take the product off the wish list with the Save pill, and leave the browser list empty.
        await page.evaluate(() => window.localStorage.clear());
        await page.goto(`${base}${PRODUCT.path}`);
        const pill = page.locator(`[data-helse="shopping-list-pill"][data-product-code="${PRODUCT.code}"]`).first();
        if ((await pill.count()) > 0) {
            await expect(pill).toBeEnabled({ timeout: 15_000 });
            if ((await pill.getAttribute('aria-pressed')) === 'true') {
                await pill.click();
                await expect(pill).toHaveAttribute('aria-pressed', 'false', { timeout: 15_000 });
            }
        }
    }
    expect(errors).toEqual([]);
});
