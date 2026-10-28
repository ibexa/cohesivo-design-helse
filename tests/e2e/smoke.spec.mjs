/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
import { expect, test } from '@playwright/test';
import { authPages, fallbackExemptions, siteFactorySites, twigOnlyPages, twigUrl } from './pages.mjs';

// Seven start points since Phase 5 (the switcher's homes, `/site/` and the three Site Factory sites), so the budget
// is larger than Phase 4's 200 to reach past each home's first level.
const MAX_URLS = 300;
const CONCURRENCY = 4;
const ERROR_MARKERS = ['Twig\\Error', 'An exception occurred'];
// Not part of the site: back office, auth endpoints, REST and Symfony internals. Checkout is skipped because
// `GET /checkout/init/...` creates a checkout for the visitor's cart on every request; a crawler must not write
// data, and commerce.spec.mjs walks the checkout instead.
const SKIP = [
    /^\/admin(\/|$)/,
    /\/logout$/,
    /^\/api\//,
    /^\/_(fragment|profiler|wdt)/,
    /^\/adminsearch/,
    /^\/([a-z]{2}\/)?checkout(\/|$)/,
    // Upstream: corporate-account's business registration answers 403 on v6d for every visitor (README known limits).
    /^\/corporate\/customer-portal\/register$/,
];

// Homes no language switcher lists: the storefront customers' siteaccess and the three Site Factory sites.
const EXTRA_HOMES = ['/site/', ...siteFactorySites.map((site) => site.path)];

// The storefront catalog of each siteaccess with a storefront: no menu on v6d links to it, and the product pages are
// reached from its cards.
const CATALOGS = ['/en/product-catalog', '/fr/product-catalog', '/de/product-catalog'];

const origin = new URL(twigUrl).origin;

// The first path segments the FallbackLoader serves with the `full`, `card`, `line` and `embed` fallbacks: generic
// but usable content (Ruling R10 keeps them for visitors). Any other fallback (page, block, layout, rich text, any) is
// a page or partial with no Helse template.
const CONTENT_FALLBACK = /^@ibexadesign\/(full|line|embed|embed_inline|card|card_tall|card_dark|postcard|teaser|carousel|collection|gallery|swiper)\//;

const markers = (html) => [...new Set([...html.matchAll(/data-fallback-template="([^"]+)"/g)].map(([, name]) => name))];

/**
 * The `data-fallback-template` markers a page must not have:
 * - inside <main>, any marker that is not exempt (pages.mjs): a content view, layout or block that fell through to the
 *   styled fallback;
 * - anywhere on the page, a marker whose fallback is not one of `_fallback/full|card|line|embed`: a whole page or a
 *   partial (the chrome included) with no Helse template.
 */
function unexpectedFallbacks(html) {
    const main = html.match(/<main\b[\s\S]*<\/main>/i);
    const inMain = main ? markers(main[0]).filter((name) => !fallbackExemptions.some((re) => re.test(name))) : [];
    const anywhere = markers(html).filter((name) => !CONTENT_FALLBACK.test(name));

    return [...new Set([...inMain, ...anywhere])];
}

function sameOriginLinks(html, base) {
    const links = new Set();
    for (const [, href] of html.matchAll(/<a\b[^>]*\bhref="([^"]+)"/gi)) {
        const decoded = href.replace(/&amp;/g, '&');
        if (/^(mailto|tel|javascript):/i.test(decoded) || decoded.startsWith('#')) {
            continue;
        }
        let url;
        try {
            url = new URL(decoded, base);
        } catch {
            continue;
        }
        if (url.origin !== origin || SKIP.some((re) => re.test(url.pathname))) {
            continue;
        }
        url.hash = '';
        links.add(url.href);
    }

    return [...links];
}

test('crawl from each siteaccess home finds no errors', async ({ request }) => {
    test.setTimeout(600_000);

    // The language switcher on the default home lists every siteaccess home to start from. Its links are each
    // translation's own URL (helse_language_links), so a 404 behind a switcher fails like any other.
    const home = await request.get(`${twigUrl}/`);
    expect(home.status()).toBeLessThan(400);
    const homeHtml = await home.text();
    const switcher = homeHtml.match(/<nav[^>]*class="language-switcher"[^>]*>([\s\S]*?)<\/nav>/);
    expect(switcher, 'language switcher on the home page').not.toBeNull();
    const seeds = sameOriginLinks(switcher[1], `${twigUrl}/`);
    expect(seeds.length).toBeGreaterThan(0);
    // Pages no menu links to (the block showcase sits outside the site root, the catalogs, the sign-in and password
    // pages of every kind of siteaccess) are crawled from directly, first; then the homes the switcher does not list.
    const direct = [...twigOnlyPages.map((entry) => entry.twigPath), ...CATALOGS, ...authPages].map((p) => new URL(p, `${twigUrl}/`).href);
    const homes = EXTRA_HOMES.map((p) => new URL(p, `${twigUrl}/`).href).filter((url) => !seeds.includes(url));

    const queue = [...direct, ...homes, ...seeds];
    const seen = new Set(queue);
    // First page that linked to each URL, so a failure names the template that produced the link.
    const referrer = new Map([
        ...direct.map((url) => [url, 'smoke.spec.mjs direct start (twigOnlyPages, CATALOGS, authPages)']),
        ...homes.map((url) => [url, 'smoke.spec.mjs direct start (EXTRA_HOMES)']),
        ...seeds.map((seed) => [seed, `${twigUrl}/ (language switcher)`]),
    ]);
    const failures = [];
    let crawled = 0;

    async function worker() {
        while (queue.length > 0 && crawled < MAX_URLS) {
            const url = queue.shift();
            crawled += 1;
            const response = await request.get(url, { maxRedirects: 5, failOnStatusCode: false });
            const type = response.headers()['content-type'] ?? '';
            const body = type.includes('html') ? await response.text() : '';
            if (response.status() >= 400) {
                failures.push(`${response.status()} ${url} (linked from ${referrer.get(url)})`);
            }
            const marker = ERROR_MARKERS.find((m) => body.includes(m));
            if (marker) {
                failures.push(`"${marker}" in ${url} (linked from ${referrer.get(url)})`);
            }
            for (const name of unexpectedFallbacks(body)) {
                failures.push(`fallback ${name} in <main> of ${url} (linked from ${referrer.get(url)})`);
            }
            for (const link of sameOriginLinks(body, response.url())) {
                if (!seen.has(link)) {
                    seen.add(link);
                    referrer.set(link, url);
                    queue.push(link);
                }
            }
        }
    }
    await Promise.all(Array.from({ length: CONCURRENCY }, worker));
    test.info().annotations.push({ type: 'crawled', description: String(crawled) });
    console.log(`[smoke] crawled ${crawled} URLs (${seen.size} discovered) from ${seeds.length + homes.length} siteaccess homes`);
    expect(failures, failures.join('\n')).toEqual([]);
});

test('an unknown path is an intentional 404 with the Helse layout', async ({ request }) => {
    const response = await request.get(`${twigUrl}/en/helse-e2e-this-page-does-not-exist`, { failOnStatusCode: false });
    expect(response.status()).toBe(404);
    const body = await response.text();
    for (const marker of ERROR_MARKERS) {
        expect(body).not.toContain(marker);
    }
    // The Helse error page (exceptions/404), not the page fallback, and the Encore styles survived the exception.
    expect(body).toContain('class="error-page');
    expect(body).not.toContain('data-fallback-template');
    expect(body).toMatch(/helse-styles[^"]*\.css/);
});

test('the fallback check flags content views, layouts and blocks, product views included', () => {
    const page = (name) => `<header data-fallback-template="@ibexadesign/line/x.html.twig"></header><main><div data-fallback-template="${name}"></div></main>`;
    for (const name of [
        '@ibexadesign/card/article.html.twig',
        '@ibexadesign/blocks/collection/default.html.twig',
        '@ibexadesign/layouts/homepage.html.twig',
        '@ibexadesign/card_tall/article.html.twig',
        // Phase 4 ships the product views, so a product marker is no longer exempt.
        '@ibexadesign/card/product.html.twig',
        '@ibexadesign/carousel/product_storefront.html.twig',
    ]) {
        expect(unexpectedFallbacks(page(name))).toEqual([name]);
    }
    // A content-view marker in the chrome is generic content, not a missing page.
    expect(unexpectedFallbacks('<header data-fallback-template="@ibexadesign/card/x.html.twig"></header><main></main>')).toEqual([]);
    // Anywhere on the page, a fallback other than full, card, line or embed fails: a whole page (login), a partial in
    // the chrome, a block outside <main>.
    for (const name of [
        '@ibexadesign/security/login.html.twig',
        '@ibexadesign/layout/header_extra.html.twig',
        '@ibexadesign/blocks/orders.html.twig',
        '@ibexadesign/customer_portal/members/members.html.twig',
    ]) {
        expect(unexpectedFallbacks(`<header data-fallback-template="${name}"></header><main></main>`)).toEqual([name]);
    }
});
