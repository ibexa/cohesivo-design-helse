/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
import { expect, test } from '@playwright/test';
import { fallbackExemptions, twigOnlyPages, twigUrl } from './pages.mjs';

const MAX_URLS = 200;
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
];

// The storefront catalog of each siteaccess with a storefront: no menu on v6d links to it, and the product pages are
// reached from its cards.
const CATALOGS = ['/en/product-catalog', '/fr/product-catalog', '/de/product-catalog'];

const origin = new URL(twigUrl).origin;
const SWITCHER = /<nav[^>]*class="language-switcher"[^>]*>[\s\S]*?<\/nav>/g;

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

/**
 * Splits the crawl's 404s once the queue has drained, so the verdict does not depend on crawl order: a URL that some
 * page links to outside a language switcher fails, even if it was fetched before that page was crawled. The rest
 * (reached only through a switcher) are the upstream switcher bug (prototype-base LanguageSwitcherExtension).
 */
function partitionNotFound(notFound, linkedOutsideSwitcher) {
    const failures = [];
    const switcherOnly = [];
    for (const { url, referrer } of notFound) {
        if (linkedOutsideSwitcher.has(url)) {
            failures.push(`404 ${url} (linked from ${referrer})`);
        } else {
            switcherOnly.push(`${url} (language switcher of ${referrer})`);
        }
    }

    return { failures, switcherOnly };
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
    // Pages no menu links to (the block showcase sits outside the site root, the catalogs) are crawled from directly,
    // first.
    const direct = [...twigOnlyPages.map((entry) => entry.twigPath), ...CATALOGS].map((p) => new URL(p, `${twigUrl}/`).href);

    const queue = [...direct, ...seeds];
    const seen = new Set(queue);
    // First page that linked to each URL, so a failure names the template that produced the link.
    const referrer = new Map([
        ...direct.map((url) => [url, 'smoke.spec.mjs direct start (twigOnlyPages, CATALOGS)']),
        ...seeds.map((seed) => [seed, `${twigUrl}/ (language switcher)`]),
    ]);
    const failures = [];
    // Upstream (prototype-base LanguageSwitcherExtension): the switcher's links are the current path with the
    // siteaccess prefix swapped, not the item's alias in the other language, so a translated alias (/fr/…/nos-mission)
    // links to /en/…/nos-mission, which does not exist. A 404 on a URL that only a language switcher links to is
    // reported, not failed; the same URL linked from anywhere else still fails. 404s are judged after the crawl
    // (partitionNotFound), against every link seen outside a switcher.
    const linkedOutsideSwitcher = new Set(queue);
    const notFound = [];
    let crawled = 0;

    async function worker() {
        while (queue.length > 0 && crawled < MAX_URLS) {
            const url = queue.shift();
            crawled += 1;
            const response = await request.get(url, { maxRedirects: 5, failOnStatusCode: false });
            const type = response.headers()['content-type'] ?? '';
            const body = type.includes('html') ? await response.text() : '';
            if (response.status() === 404) {
                notFound.push({ url, referrer: referrer.get(url) });
            } else if (response.status() >= 400) {
                failures.push(`${response.status()} ${url} (linked from ${referrer.get(url)})`);
            }
            const marker = ERROR_MARKERS.find((m) => body.includes(m));
            if (marker) {
                failures.push(`"${marker}" in ${url} (linked from ${referrer.get(url)})`);
            }
            for (const name of unexpectedFallbacks(body)) {
                failures.push(`fallback ${name} in <main> of ${url} (linked from ${referrer.get(url)})`);
            }
            for (const link of sameOriginLinks(body.replace(SWITCHER, ''), response.url())) {
                linkedOutsideSwitcher.add(link);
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
    const { failures: notFoundFailures, switcherOnly: switcherOnly404s } = partitionNotFound(notFound, linkedOutsideSwitcher);
    failures.push(...notFoundFailures);

    test.info().annotations.push({ type: 'crawled', description: String(crawled) });
    if (switcherOnly404s.length > 0) {
        test.info().annotations.push({ type: 'upstream: language switcher 404', description: switcherOnly404s.join('\n') });
        console.log(`[smoke] upstream language switcher 404s (not failed):\n  ${switcherOnly404s.join('\n  ')}`);
    }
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

test('the fallback check flags content views, layouts and blocks, product views included', () => {
    const page = (name) => `<header data-fallback-template="@ibexadesign/x.html.twig"></header><main><div data-fallback-template="${name}"></div></main>`;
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
    // Markers in the chrome are not content views.
    expect(unexpectedFallbacks('<header data-fallback-template="@ibexadesign/x.html.twig"></header><main></main>')).toEqual([]);
});

test('a 404 linked outside a language switcher fails even when it was fetched before that link was seen', () => {
    // Crawl order: /en/x is queued by a switcher and 404s; the page linking /en/x from its body is crawled later.
    const notFound = [
        { url: 'http://t/en/x', referrer: 'http://t/fr/x' },
        { url: 'http://t/de/x', referrer: 'http://t/fr/x' },
    ];
    const linkedOutsideSwitcher = new Set();
    // The later body link is recorded after the 404 was fetched; the verdict is taken at the end.
    linkedOutsideSwitcher.add('http://t/en/x');

    const { failures, switcherOnly } = partitionNotFound(notFound, linkedOutsideSwitcher);
    expect(failures).toEqual(['404 http://t/en/x (linked from http://t/fr/x)']);
    expect(switcherOnly).toEqual(['http://t/de/x (language switcher of http://t/fr/x)']);
});
