/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
import { expect, test } from '@playwright/test';
import { twigUrl } from './pages.mjs';
import {
    MINICART,
    PRODUCT,
    buyer,
    customer,
    guestAddsTheProduct,
    guestStartsTheCheckout,
    hasLogin,
    missingLogin,
    signInBuyer,
    signInCustomer,
} from './support/storefront.mjs';

// The storefront flows on Helse markup, driven by the storefront's own scripts (cart, mini cart, checkout, shopping
// list). They find their elements through the stock hook classes that Helse keeps (tests/fixtures/storefront-hooks.json),
// so the selectors below are those hooks: a hook that went missing fails here.
//
// Each test writes to the instance, as a visitor would: a guest test leaves an anonymous cart behind (stock
// behaviour, as `GET /cart` creates one), and the checkout test leaves a checkout in its closed session. Nothing pays:
// the checkout test stops on the summary. The customer test leaves the customer's default wish list (created by the
// first save, empty again at the end). See docs/dev-environment.md.

const LINE = '.ibexa-crt-maincart__item';
const LINE_SUBTOTAL = '.ibexa-store-maincart-item__subtotal-price-net';
const EMPTY_CART = '.ibexa-store-maincart__empty-cart-container';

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

test('a guest adds a product from its page and the mini cart shows 1', async ({ page }) => {
    const errors = watchForErrors(page);
    await guestAddsTheProduct(page);
    expect(errors).toEqual([]);
});

test('in the cart, +1 changes the subtotal and removing the last line shows the empty state', async ({ page }) => {
    const errors = watchForErrors(page);
    await guestAddsTheProduct(page);
    await page.goto(`${twigUrl}/en/cart`);

    const line = page.locator(LINE);
    await expect(line).toHaveCount(1);
    await expect(line).toContainText(PRODUCT.code);
    const subtotal = line.locator(LINE_SUBTOTAL);
    const before = (await subtotal.textContent()).trim();
    expect(before).not.toBe('');

    await line.locator('.quantity-stepper__button[data-step="1"]').click();
    await expect(line.locator('.ibexa-crt-maincart__quantity-input')).toHaveValue('2');
    // The cart script sends the change after its debounce and re-renders the line with the new subtotal.
    await expect(subtotal).not.toHaveText(before, { timeout: 15_000 });
    // The stock mini cart counts lines, not units.
    await expect(page.locator(MINICART)).toHaveText('1');

    await line.locator('.ibexa-crt-maincart__remove-item-btn').click();
    await expect(page.locator(LINE)).toHaveCount(0, { timeout: 15_000 });
    await expect(page.locator(EMPTY_CART)).toBeVisible();
    await expect(page.locator(EMPTY_CART)).not.toHaveClass(/--hidden/);
    await expect(page.locator(MINICART)).toHaveText('0');
    expect(errors).toEqual([]);
});

test('a guest goes through the checkout to the summary without paying', async ({ page }) => {
    const errors = watchForErrors(page);
    await guestAddsTheProduct(page);
    await guestStartsTheCheckout(page);
    await expect(page.locator('[aria-current="step"]')).toContainText(/./);

    // Every field the v6d address form requires (tax ID included); the e-mail is a reserved test domain.
    await page.selectOption('#form_select_address_billingAddress_country', 'GB');
    const fields = {
        first_name: 'Helse',
        last_name: 'E2E',
        tax_id: 'GB123456789',
        region: 'Greater London',
        locality: 'London',
        street: '1 Test Street',
        postal_code: 'SW1A 1AA',
        email: 'e2e@helse.test',
        phone_number: '02079460000',
    };
    for (const [name, value] of Object.entries(fields)) {
        const field = page.locator(`#form_select_address_billingAddress_fields_${name}`);
        if ((await field.count()) > 0) {
            await field.fill(value);
        }
    }
    const same = page.locator('#form_select_address_sameForShipping');
    if (!(await same.isChecked())) {
        await same.check();
    }
    await page.locator('#form_select_address_submit').click();
    await page.waitForURL(/\/step\/select_shipping$/);

    await page.locator('.checkout-method', { hasText: /standard/i }).first().click();
    await page.locator('.checkout-method', { hasText: /bank|transfer/i }).first().click();
    await page.locator('button[type=submit][id$="_submit"]').click();
    await page.waitForURL(/\/step\/summary$/);

    await expect(page.locator('.checkout-order__line')).toHaveCount(1);
    await expect(page.locator('.checkout-order__line')).toContainText(PRODUCT.code);
    // The pay button is there and enabled; the test stops here and places no order.
    await expect(page.locator('#form_summary_pay')).toBeEnabled();
    expect(errors).toEqual([]);
});

test('a buyer sees their orders and opens one', async ({ page }) => {
    test.skip(!hasLogin(buyer), missingLogin('HELSE_E2E_BUYER'));
    const errors = watchForErrors(page);
    await signInBuyer(page);

    await page.goto(`${twigUrl}/en/user/order`);
    const orders = page.locator('.order-table__identifier');
    expect(await orders.count()).toBeGreaterThanOrEqual(1);

    const href = await orders.first().getAttribute('href');
    const response = await page.goto(new URL(href, twigUrl).href);
    expect(response?.status()).toBe(200);
    await expect(page.locator('.order-detail__title')).toBeVisible();
    await expect(page.locator('table.order-items tbody tr').first()).toBeVisible();
    // Not asserted: the shipment and payment panel. On v6d the stock DetailController passes `shipment` and `payment`
    // as null to corporate members (ShipmentService/PaymentService filter by shipment/view and payment/view, which
    // the Member role does not fully have), so Helse leaves the panel out. Its template tests cover it.
    expect(errors).toEqual([]);
});

test("a guest's cart line saves to Saved products, with no wish list buttons", async ({ page }) => {
    const errors = watchForErrors(page);
    await guestAddsTheProduct(page);
    await page.goto(`${twigUrl}/en/cart`);

    const line = page.locator(LINE);
    await expect(line).toHaveCount(1);
    await expect(page.locator('.ibexa-store-maincart-item__wishlist-btn, .ibexa-store-maincart__wishlist-btn')).toHaveCount(0);
    const toggle = line.locator(`[data-helse="saved-list-toggle"][data-code="${PRODUCT.code}"]`);
    try {
        await toggle.click();
        await expect(toggle).toHaveAttribute('aria-pressed', 'true');
        await expect(page.locator('[data-helse="saved-list-count"]').first()).toHaveText('1');
    } finally {
        await page.evaluate(() => window.localStorage.clear());
    }
    expect(errors).toEqual([]);
});

test('a signed-out visitor saves a product to Saved products', async ({ page }) => {
    const errors = watchForErrors(page);
    await page.goto(`${twigUrl}/en${PRODUCT.path}`);
    const heart = page.locator('a.header-actions__wishlist, a.saved-list-link').first();
    const badge = page.locator('[data-helse="saved-list-count"]').first();
    const toggle = page.locator(`[data-helse="saved-list-toggle"][data-code="${PRODUCT.code}"].save-toggle--page`);

    // No account wish list for a visitor who is signed out: the heart is Saved products and no shopping-list pill shows.
    await expect(heart).toHaveAttribute('href', /\/en\/_helse\/list$/);
    await expect(page.locator('[data-helse="shopping-list-pill"]')).toHaveCount(0);
    await expect(badge).toBeHidden();
    try {
        await toggle.click();
        await expect(toggle).toHaveAttribute('aria-pressed', 'true');
        await expect(badge).toHaveText('1');

        await page.goto(`${twigUrl}/en${PRODUCT.path}`);
        await expect(heart).toHaveAttribute('href', /\/en\/_helse\/list$/);
        await expect(badge).toHaveText('1');
        await heart.click();
        await page.waitForURL(/\/en\/_helse\/list$/);
        await expect(page.locator('main')).toContainText(PRODUCT.code);
    } finally {
        // The list lives in the browser; leave it empty.
        await page.evaluate(() => window.localStorage.clear());
    }
    expect(errors).toEqual([]);
});

test('a customer saves a product to the wish list and removes it', async ({ page }) => {
    test.skip(!hasLogin(customer), missingLogin('HELSE_E2E_CUSTOMER'));
    const errors = watchForErrors(page);
    // Customers sign in on `site` only (support/storefront.mjs), so the wish list is checked there.
    await signInCustomer(page);
    const base = `${twigUrl}/site`;

    await page.goto(`${base}${PRODUCT.path}`);
    const pill = page.locator(`[data-helse="shopping-list-pill"][data-product-code="${PRODUCT.code}"]`).first();
    await expect(pill, 'the Save pill renders for a signed-in customer').toHaveCount(1);
    await expect(pill).toBeEnabled({ timeout: 15_000 });
    // A run that failed half way may have left it saved.
    if ((await pill.getAttribute('aria-pressed')) === 'true') {
        await pill.click();
        await expect(pill).toHaveAttribute('aria-pressed', 'false', { timeout: 15_000 });
    }

    await pill.click();
    await expect(pill).toHaveAttribute('aria-pressed', 'true', { timeout: 15_000 });
    await page.goto(`${base}/user/shopping-list`);
    await expect(page.locator('main')).toContainText(PRODUCT.code);

    await page.goto(`${base}${PRODUCT.path}`);
    await expect(pill).toHaveAttribute('aria-pressed', 'true', { timeout: 15_000 });
    await pill.click();
    await expect(pill).toHaveAttribute('aria-pressed', 'false', { timeout: 15_000 });
    await page.goto(`${base}/user/shopping-list`);
    await expect(page.locator('main')).not.toContainText(PRODUCT.code);
    expect(errors).toEqual([]);
});
