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

test('a FAQ item opens through its <summary>', async ({ page }) => {
    await page.goto(`${twigUrl}/en/_helse/styleguide`);
    const item = page.locator('details.faq__item').first();
    const answer = item.locator('.faq__answer');
    await expect(answer).toBeHidden();

    await item.locator('summary').click();
    await expect(item).toHaveAttribute('open', '');
    await expect(answer).toBeVisible();
});

// On v6d, Contact Us has no required field, so an empty Contact Us submission is valid and would be stored. "Apply to
// a job" has required fields: its empty submission fails Form Builder's server-side validation and stores nothing.
test('a Form Builder form posts natively and shows the server errors inline', async ({ page }) => {
    await page.goto(`${twigUrl}/en/forms/apply-to-a-job`);
    const form = page.locator('form[data-helse="form"]');
    await expect(form).toHaveAttribute('method', /post/i);

    const [response] = await Promise.all([
        page.waitForNavigation(),
        form.locator('button[type="submit"]').click(),
    ]);
    expect(response.request().method()).toBe('POST');
    const errors = page.locator('.helse-form__error[role="alert"]');
    expect(await errors.count()).toBeGreaterThan(0);
    await expect(errors.first()).toBeVisible();
    // Still the Helse page, not a bare form.
    await expect(page.getByRole('banner')).toHaveCount(1);
    await expect(page.getByRole('contentinfo')).toHaveCount(1);
});

test('the search trigger is a link to the search page and navigates away', async ({ page }) => {
    await page.goto(`${twigUrl}/en/news`);
    const trigger = page.locator('a[data-helse="search-open"]');
    await expect(trigger).toHaveCount(1);
    const href = await trigger.getAttribute('href');
    expect(new URL(href, twigUrl).pathname).toBe('/en/search');

    // Anonymous visitors end up on the login page until prototype-base's SearchController stops requiring a
    // logged-in user (docs/dev-environment.md); either way the link is followed without JavaScript.
    await Promise.all([page.waitForNavigation(), trigger.click()]);
    expect(new URL(page.url()).pathname).not.toBe('/en/news');
});

test('reveal content is visible without JavaScript', async ({ page }) => {
    await page.goto(`${twigUrl}/en/news`);
    const reveals = page.locator('.reveal');
    expect(await reveals.count()).toBeGreaterThan(0);
    const hidden = await reveals.evaluateAll((elements) =>
        elements.filter((el) => Number(getComputedStyle(el).opacity) < 1 || getComputedStyle(el).transform !== 'none').length,
    );
    expect(hidden).toBe(0);
    await expect(page.locator('.listing-grid .card').first()).toBeVisible();
});

// Phase 4: the storefront pages without JavaScript.
test('the catalog filters are a GET form: ticking a type and pressing Apply filters the list', async ({ page }) => {
    await page.goto(`${twigUrl}/en/product-catalog`);
    const before = (await page.locator('.catalog-toolbar__count').textContent()).trim();
    await page.locator('label.filter-pill', { has: page.locator('input[value="vitamins"]') }).click();
    await expect(page.locator('input[value="vitamins"]')).toBeChecked();

    await Promise.all([page.waitForNavigation(), page.locator('[data-helse-filter-submit]').click()]);
    const url = new URL(page.url());
    expect(url.searchParams.getAll('product_list[filters][product_type][]')).toEqual(['vitamins']);
    await expect(page.locator('input[value="vitamins"]')).toBeChecked();
    await expect(page.locator('.catalog-toolbar__count')).not.toHaveText(before);
});

test('a variant option is a link that reloads the page with its own price', async ({ page }) => {
    const base = `${twigUrl}/en/product-catalog/40-plus-multi-vitamins-for-men`;
    await page.goto(base);
    const price = page.locator('.price--page .price__amount').first();
    const options = page.locator('.variant-selector__option');
    expect(await options.count()).toBeGreaterThanOrEqual(2);

    const target = options.and(page.locator('[aria-checked="false"]')).first();
    const href = await target.getAttribute('href');
    const before = (await price.textContent()).trim();
    await Promise.all([page.waitForNavigation(), target.click()]);
    expect(page.url()).toBe(new URL(href, base).href);
    await expect(page.locator('.variant-selector__option[aria-current="true"]')).toHaveAttribute('href', href);
    await expect(price).not.toHaveText(before);
});

test('the product page shows its main image', async ({ page }) => {
    await page.goto(`${twigUrl}/en/product-catalog/luminous-face-cream`);
    const image = page.locator('.product-gallery__main img, .product-media img').first();
    await expect(image).toBeVisible();
    expect(await image.evaluate((img) => img.complete && img.naturalWidth > 0)).toBe(true);
});

test('the saved list page says it needs JavaScript', async ({ page }) => {
    await page.goto(`${twigUrl}/en/_helse/list`);
    await expect(page.locator('.saved-list__nojs')).toBeVisible();
});

// Phase 5: the sign-in pages and the Experience catalog filter without JavaScript.
test('the login form posts natively and shows the error with the username kept', async ({ page }) => {
    await page.goto(`${twigUrl}/en/login`);
    const form = page.locator('form.auth-form');
    await expect(form).toHaveAttribute('method', /post/i);
    await page.fill('#username', 'helse-e2e-nobody');
    await page.fill('#password', 'not-the-password');

    const [response] = await Promise.all([page.waitForNavigation(), form.locator('[type=submit]').click()]);
    expect(new URL(response.url()).pathname).toBe('/en/login');
    await expect(page.locator('.auth-card__error[role="alert"]')).toBeVisible();
    await expect(page.locator('#username')).toHaveValue('helse-e2e-nobody');
});

test('the password field is a plain password input', async ({ page }) => {
    await page.goto(`${twigUrl}/en/login`);
    const field = page.locator('[data-helse="password-toggle"]');
    await expect(field.locator('input#password')).toHaveAttribute('type', 'password');
    // The show/hide button is added by password-toggle.js only.
    await expect(field.locator('button')).toHaveCount(0);
    await page.fill('#password', 'typed');
    await expect(page.locator('#password')).toHaveValue('typed');
});

test('the Experience catalog filter (styleguide sample) submits with Apply', async ({ page }) => {
    await page.goto(`${twigUrl}/en/_helse/styleguide`);
    const section = page.locator('section[aria-labelledby="sg-catalog"]');
    await expect(section.locator('input[name="type[]"][value="vitamins"]')).toBeChecked();
    await section.locator('label.filter-pill', { has: page.locator('input[value="coaching"]') }).click();
    await expect(section.locator('input[value="coaching"]')).toBeChecked();

    await Promise.all([page.waitForNavigation(), section.locator('[data-helse-filter-submit]').click()]);
    const url = new URL(page.url());
    expect(url.pathname).toBe('/en/_helse/styleguide');
    expect(url.searchParams.getAll('type[]')).toEqual(['vitamins', 'coaching']);
});
