/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */

// Key pages of the Helse demo, one per content kind, by id: the a11y audit reads its targets from here.
// `status` is the HTTP status the page is expected to answer with (default: below 400).
// `skip` keeps a page in the list but skips its check, with the reason as the skip message.
export const pages = [
    { id: 'home', twigPath: '/en/' },
    { id: 'about-us', twigPath: '/en/about-us' },
    { id: 'news', twigPath: '/en/news' },
    { id: 'news-article', twigPath: '/en/news/what-you-need-to-know-about-helse-third-quarter-earnings' },
    { id: 'article', twigPath: '/en/about-us/our-mission' },
    { id: 'blog', twigPath: '/en/stories' },
    { id: 'blog-post', twigPath: '/en/stories/how-helse-is-supporting-leaders-in-mental-health' },
    { id: 'person', twigPath: '/en/about-us/our-teams/theodore-olson' },
    { id: 'job-post', twigPath: '/en/careers/data-scientist' },
    { id: 'careers', twigPath: '/en/careers' },
    { id: 'team', twigPath: '/en/about-us/our-teams' },
    { id: 'stores', twigPath: '/en/about-us/stores' },
    { id: 'store', twigPath: '/en/about-us/stores/helse-paris' },
    { id: 'form', twigPath: '/en/forms/contact-us' },
    {
        id: 'search',
        twigPath: '/en/search?search[query]=helse',
        skip:
            'upstream-blocked: prototype-base SearchController inherits the AdminUi performAccessCheck() ' +
            '(IS_AUTHENTICATED_REMEMBERED), so anonymous base.search redirects to /en/login (docs/dev-environment.md)',
    },
    { id: 'products', twigPath: '/en/product-catalog' },
    { id: 'product', twigPath: '/en/product-catalog/luminous-face-cream' },
    { id: 'product-variants', twigPath: '/en/product-catalog/40-plus-multi-vitamins-for-men' },
    { id: 'not-found', twigPath: '/en/does-not-exist', status: 404 },
];

// `data-fallback-template` markers inside <main> that the smoke crawl accepts. None since Phase 4 ships the product
// views: any marker is a content view, layout or block that fell through to the styled fallback.
export const fallbackExemptions = [];

// Pages no menu reaches: checked by smoke (fetched directly, as the crawl may not reach them) and a11y.
// - showcase: one block of every non-commerce Page Builder type (docs/dev/migrations/helse_block_showcase.yaml, dev
//   data). It lives under the Forms folder (location 55), outside the site root, so no menu lists it.
export const twigOnlyPages = [{ id: 'showcase', twigPath: '/en/forms/helse-block-showcase' }];

// The sign-in and password pages of Review Focus 2 (behind `security: false` or before a login) on each kind of
// siteaccess: smoke fetches them directly, as no menu links to all of them.
export const authPages = [
    '/en/login',
    '/en/register',
    '/en/user/forgot-password',
    '/en/user/reset-password/abc',
    '/site/login',
    '/site/user/reset-password/abc',
    '/corporate/login',
    '/corporate/user/forgot-password',
];

// The three Site Factory sites on v6d (docs/dev-environment.md, "Site Factory"): one per Helse design. Smoke starts a
// crawl at each home and a11y audits each home.
export const siteFactorySites = [
    { id: 'sf-light', path: '/sf-light/' },
    { id: 'sf-dark', path: '/sf-dark/' },
    { id: 'sf-color', path: '/sf-color/' },
];

export const twigUrl = (process.env.HELSE_TWIG_URL ?? 'http://127.0.0.1:8000').replace(/\/$/, '');
