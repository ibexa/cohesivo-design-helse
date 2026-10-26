/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
import { expect, test } from '@playwright/test';
import { fallbackExemptions, twigUrl } from './pages.mjs';

const MAX_URLS = 200;
const CONCURRENCY = 4;
const ERROR_MARKERS = ['Twig\\Error', 'An exception occurred'];
// Not part of the site: back office, auth endpoints, REST and Symfony internals. Checkout is skipped because
// `GET /checkout/init/...` creates a checkout for the visitor's cart on every request; a crawler must not write
// data, and the storefront flow gets its own checks with the commerce phase.
const SKIP = [
    /^\/admin(\/|$)/,
    /\/logout$/,
    /^\/api\//,
    /^\/_(fragment|profiler|wdt)/,
    /^\/adminsearch/,
    /^\/([a-z]{2}\/)?checkout(\/|$)/,
];

const origin = new URL(twigUrl).origin;

/**
 * The `data-fallback-template` markers inside <main> that are not exempt (pages.mjs): a Phase 2 content view that
 * fell through to the styled fallback. Markers in the chrome (header/footer) are not content views.
 */
function unexpectedFallbacks(html) {
    const main = html.match(/<main\b[\s\S]*<\/main>/i);
    if (!main) {
        return [];
    }
    const names = [...main[0].matchAll(/data-fallback-template="([^"]+)"/g)].map(([, name]) => name);

    return [...new Set(names)].filter((name) => !fallbackExemptions.some((re) => re.test(name)));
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

    // The language switcher on the default home lists every siteaccess home to start from.
    const home = await request.get(`${twigUrl}/`);
    expect(home.status()).toBeLessThan(400);
    const homeHtml = await home.text();
    const switcher = homeHtml.match(/<nav[^>]*class="language-switcher"[^>]*>([\s\S]*?)<\/nav>/);
    expect(switcher, 'language switcher on the home page').not.toBeNull();
    const seeds = sameOriginLinks(switcher[1], `${twigUrl}/`);
    expect(seeds.length).toBeGreaterThan(0);

    const queue = [...seeds];
    const seen = new Set(queue);
    // First page that linked to each URL, so a failure names the template that produced the link.
    const referrer = new Map(seeds.map((seed) => [seed, `${twigUrl}/ (language switcher)`]));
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
    console.log(`[smoke] crawled ${crawled} URLs (${seen.size} discovered) from ${seeds.length} siteaccess homes`);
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

test('the fallback check flags a Phase 2 view and accepts Phase 3/4 markers', () => {
    const page = (name) => `<header data-fallback-template="@ibexadesign/x.html.twig"></header><main><div data-fallback-template="${name}"></div></main>`;
    expect(unexpectedFallbacks(page('@ibexadesign/card/article.html.twig'))).toEqual(['@ibexadesign/card/article.html.twig']);
    expect(unexpectedFallbacks(page('@ibexadesign/blocks/collection/default.html.twig'))).toEqual([]);
    expect(unexpectedFallbacks(page('@ibexadesign/layouts/homepage.html.twig'))).toEqual([]);
    expect(unexpectedFallbacks(page('@ibexadesign/card/product.html.twig'))).toEqual([]);
    expect(unexpectedFallbacks(page('@ibexadesign/card_tall/article.html.twig'))).toEqual([]);
});
