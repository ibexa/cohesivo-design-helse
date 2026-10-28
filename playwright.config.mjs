/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
import { defineConfig } from '@playwright/test';

// The checks run against two live apps: the Twig site (an Ibexa DXP install with this package as the active design)
// and the headless Next.js app it is compared with. See docs/dev-environment.md for how to start both.
export default defineConfig({
    testDir: './tests/e2e',
    testMatch: '**/*.spec.mjs',
    outputDir: './tests/e2e/output/test-results',
    // Restores the install's public/variables.scss if an earlier teal run was killed before its own teardown.
    globalSetup: './tests/e2e/support/global-setup.mjs',
    timeout: 120_000,
    expect: { timeout: 10_000 },
    fullyParallel: true,
    workers: 4,
    reporter: [['list'], ['json', { outputFile: 'tests/e2e/output/results.json' }]],
    use: {
        // Bundled Chromium is not installed on the dev machine; the system Chrome is.
        channel: 'chrome',
        reducedMotion: 'reduce',
        trace: 'off',
    },
    projects: [
        { name: 'parity', testMatch: 'parity.spec.mjs' },
        { name: 'smoke', testMatch: 'smoke.spec.mjs' },
        { name: 'nojs', testMatch: 'nojs.spec.mjs' },
        // Storefront flows that write to the instance (carts, a checkout, the customer's wish list): one at a time,
        // so two flows never share a cart or a wish list. Logged-in tests read their logins from the environment.
        { name: 'commerce', testMatch: 'commerce.spec.mjs', workers: 1, fullyParallel: false },
        // Sign-in, password and portal pages: they sign in and send reset requests, so one at a time as well.
        { name: 'accounts', testMatch: 'accounts.spec.mjs', workers: 1, fullyParallel: false },
        { name: 'portal', testMatch: 'portal.spec.mjs', workers: 1, fullyParallel: false },
        // Needs the dev probe page (docs/dev/editorial-probe/README.md) and an editor login; skipped without them.
        { name: 'editorial', testMatch: 'editorial.spec.mjs', workers: 1, fullyParallel: false },
        { name: 'a11y', testMatch: 'a11y.spec.mjs', grepInvert: /@teal/ },
        // Rebuilds the Twig site's CSS with another palette, which would break the parity run if both overlapped, so
        // it waits for every other project. Run it alone with `--project=a11y-teal --no-deps`.
        {
            name: 'a11y-teal',
            testMatch: 'a11y.spec.mjs',
            grep: /@teal/,
            dependencies: ['parity', 'smoke', 'nojs', 'a11y', 'commerce', 'accounts', 'portal'],
        },
    ],
});
