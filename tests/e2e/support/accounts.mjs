/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
import { readFileSync, readdirSync } from 'node:fs';
import path from 'node:path';
import { expect } from '@playwright/test';
import { twigUrl } from '../pages.mjs';
import { customer } from './storefront.mjs';

// Shared steps of the sign-in and portal checks (accounts.spec.mjs, portal.spec.mjs, a11y.spec.mjs). Logins come from
// the environment only (docs/dev-environment.md); nothing here is ever written to a file.

/** The company admin and a Company Buyer of the demo company (docs/dev/phase-5-inventory.md, B5). */
export const portalAdmin = [process.env.HELSE_E2E_PORTAL_ADMIN, process.env.HELSE_E2E_PORTAL_ADMIN_PASSWORD];
export const portalBuyer = [process.env.HELSE_E2E_PORTAL_BUYER, process.env.HELSE_E2E_PORTAL_BUYER_PASSWORD];

/** An editor who may open Page Builder in the back office (editorial.spec.mjs). */
export const editor = [process.env.HELSE_E2E_EDITOR, process.env.HELSE_E2E_EDITOR_PASSWORD];

/** The portal pages checked signed in (portal.spec.mjs). */
export const PORTAL_PAGES = [
    { id: 'customer-center', path: '/corporate/customer-portal/customer-center' },
    { id: 'members', path: '/corporate/customer-portal/members' },
    { id: 'address-book', path: '/corporate/customer-portal/address-book' },
    { id: 'my-profile', path: '/corporate/customer-portal/my-profile' },
    { id: 'past-orders', path: '/corporate/customer-portal/past-orders' },
];

/** Signs in through the Helse login form of a siteaccess (`/en`, `/site`, `/corporate`) and waits for the redirect. */
export async function signInThroughTheForm(page, base, [login, password]) {
    await page.goto(`${twigUrl}${base}/login`);
    await page.fill('#username', login);
    await page.fill('#password', password);
    await Promise.all([page.waitForNavigation(), page.locator('.auth-form [type=submit]').click()]);
    expect(new URL(page.url()).pathname, 'signed in, not back on the login page').not.toMatch(/\/login$/);
}

/**
 * The customer's e-mail, read at runtime from the vendor migration that creates the customer (the file whose
 * `metadata.login` is HELSE_E2E_CUSTOMER), so no address is written into the repository. Null without HELSE_V6D_DIR,
 * the login, or a matching file.
 */
export function customerEmail() {
    const [login] = customer;
    const dir = process.env.HELSE_V6D_DIR;
    if (!login || !dir) {
        return null;
    }
    const users = path.join(dir, 'vendor/ibexa/prototype-content-structure/src/bundle/Resources/migrations/user_management/users');
    let files;
    try {
        files = readdirSync(users).filter((name) => name.endsWith('.yaml'));
    } catch {
        return null;
    }
    for (const name of files) {
        const yaml = readFileSync(path.join(users, name), 'utf8');
        const loginLine = yaml.match(/^\s*login:\s*['"]?([^'"\s]+)/m);
        if (loginLine?.[1] === login) {
            return yaml.match(/^\s*email:\s*['"]?([^'"\s]+)/m)?.[1] ?? null;
        }
    }

    return null;
}
