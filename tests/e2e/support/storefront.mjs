/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
import { expect } from '@playwright/test';
import { twigUrl } from '../pages.mjs';

// Shared steps of the storefront checks (commerce.spec.mjs, a11y.spec.mjs). They drive the storefront's own scripts
// on Helse markup, so their selectors are the stock hook classes Helse keeps.

/** A simple product with an image and stock on v6d (docs/dev/phase-4-inventory.md, Part C). */
export const PRODUCT = { code: 'SOAP287859', path: '/product-catalog/deep-cleansing-foaming-face-wash' };
export const MINICART = '.ibexa-crt-minicart__counter';

export const buyer = [process.env.HELSE_E2E_BUYER, process.env.HELSE_E2E_BUYER_PASSWORD];
export const customer = [process.env.HELSE_E2E_CUSTOMER, process.env.HELSE_E2E_CUSTOMER_PASSWORD];
export const hasLogin = ([login, password]) => Boolean(login && password);
export const missingLogin = (name) =>
    `${name} and ${name}_PASSWORD are not set; see docs/dev-environment.md for the demo logins (vendor migrations)`;

/** A guest adds the product from its page and waits for the mini cart to say 1. */
export async function guestAddsTheProduct(page) {
    await page.goto(`${twigUrl}/en${PRODUCT.path}`);
    const button = page.locator('.ibexa-store-add-to-cart__add-to-cart-btn').first();
    await expect(button).toBeEnabled();
    await expect(page.locator(MINICART)).toHaveText('0');
    await button.click();
    await expect(page.locator(MINICART)).toHaveText('1', { timeout: 15_000 });
}

/** From a cart with a line, to the first checkout step (the address form of a physical product). */
export async function guestStartsTheCheckout(page) {
    await page.goto(`${twigUrl}/en/cart`);
    await page.locator('.ibexa-store-maincart-summary__action--go-to-checkout').click();
    await page.waitForURL(/\/step\/select_address$/);
}

/** A corporate member who owns orders signs in on `en` through the login form. */
export async function signInBuyer(page) {
    await page.goto(`${twigUrl}/en/login`);
    await page.fill('#username', buyer[0]);
    await page.fill('#password', buyer[1]);
    await Promise.all([page.waitForNavigation(), page.click('form[action$="login_check"] [type=submit]')]);
}

/**
 * A storefront customer signs in on `site`, the only siteaccess their role may log in to (on `en` every page is a
 * 403 for them). `/site/login` renders the Helse "not designed yet" page (user/login is Phase 5), so the stock login
 * fields are posted directly; the CSRF check is the stateless same-origin one. A success redirects to the site root,
 * which the customer may not read either (a 403 on v6d), so the redirect itself is the answer.
 */
export async function signInCustomer(page) {
    const base = `${twigUrl}/site`;
    await page.goto(`${base}/login`);
    const response = await page.request.post(`${base}/login_check`, {
        form: { _username: customer[0], _password: customer[1], _csrf_token: 'csrf-token' },
        headers: { Origin: new URL(twigUrl).origin, Referer: `${base}/login` },
        maxRedirects: 0,
    });
    expect(response.status(), 'login_check redirects').toBe(302);
    expect(response.headers().location, 'not back to the login page').not.toMatch(/\/login$/);
}
