/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */

// Twig and headless URLs of the same CMS location. Headless paths are `/{locale}/{alias without the site-root
// segment}`; on the Twig side the `en` siteaccess is the default and also answers unprefixed paths, but the
// prefixed form is used so both apps render the same language switcher state.
//
// `regions` lists what parity compares: the chrome (`header`, `footer`) and, from Phase 2, the page body (`main`).
// `maxRatio` raises a region's diff threshold for one page only; every raise names its cause next to it.
// `status` is the HTTP status both apps are expected to answer with (default: below 400).
// `skip` keeps a page in the list but skips its parity (and a11y) check, with the reason as the skip message.
export const pages = [
    {
        id: 'home',
        twigPath: '/en/',
        headlessPath: '/en',
        regions: ['header', 'footer', 'main'],
        // The block cards (hero rail, two-column collection) use Helse's content-type card mapping (short name, byline
        // or store address in the meta line), where headless ResolvedContentCard shows the full name, the date and an
        // "Explore" button, so the cards differ in text and height and the bands below shift by a few lines. The
        // Product collection block is compared since Phase 4 Task 6. Measured 0.106-0.144 (Task 6).
        maxRatio: { main: 0.16 },
    },
    {
        id: 'about-us',
        twigPath: '/en/about-us',
        headlessPath: '/en/about-us',
        regions: ['header', 'footer', 'main'],
        // The folder's children come from the prototype `folder` query (article, product, faq, person, news,
        // job_post), which leaves out the Our Teams and Stores sub-folders that headless lists: 7 cards and
        // "7 items" against 9. Measured 0.16 (1440) and 0.42 (390, one card per row).
        maxRatio: { main: 0.45 },
    },
    { id: 'news', twigPath: '/en/news', headlessPath: '/en/news', regions: ['header', 'footer', 'main'] },
    {
        id: 'news-article',
        twigPath: '/en/news/what-you-need-to-know-about-helse-third-quarter-earnings',
        headlessPath: '/en/news/what-you-need-to-know-about-helse-third-quarter-earnings',
        regions: ['header', 'footer', 'main'],
    },
    {
        id: 'article',
        twigPath: '/en/about-us/our-mission',
        headlessPath: '/en/about-us/our-mission',
        regions: ['header', 'footer', 'main'],
    },
    { id: 'blog', twigPath: '/en/stories', headlessPath: '/en/stories', regions: ['header', 'footer', 'main'] },
    {
        id: 'blog-post',
        twigPath: '/en/stories/how-helse-is-supporting-leaders-in-mental-health',
        headlessPath: '/en/stories/how-helse-is-supporting-leaders-in-mental-health',
        regions: ['header', 'footer', 'main'],
        // The body has a `factbox` custom tag: Twig renders it as the styled aside with its title, headless has
        // no factbox renderer and prints the bare paragraph, so everything below it shifts. Measured 0.10 (1440)
        // and 0.19 (390).
        maxRatio: { main: 0.21 },
    },
    {
        id: 'person',
        twigPath: '/en/about-us/our-teams/theodore-olson',
        headlessPath: '/en/about-us/our-teams/theodore-olson',
        regions: ['header', 'footer', 'main'],
    },
    {
        id: 'job-post',
        twigPath: '/en/careers/data-scientist',
        headlessPath: '/en/careers/data-scientist',
        regions: ['header', 'footer', 'main'],
    },
    {
        id: 'careers',
        twigPath: '/en/careers',
        headlessPath: '/en/careers',
        regions: ['header', 'footer', 'main'],
        // Twig renders the careers folder (remote id) with the careers view: CAREERS kicker, job cards only, no
        // section heading. Headless does not register its CareersView for this folder and shows the generic
        // FolderView (SECTION kicker, "In this section", the "Working at Helse" article as a fourth card). Its
        // rich text also drops the centred alignment of the description headings. Measured 0.23-0.29.
        maxRatio: { main: 0.31 },
    },
    {
        id: 'team',
        twigPath: '/en/about-us/our-teams',
        headlessPath: '/en/about-us/our-teams',
        regions: ['header', 'footer', 'main'],
    },
    {
        id: 'stores',
        twigPath: '/en/about-us/stores',
        headlessPath: '/en/about-us/stores',
        regions: ['header', 'footer', 'main'],
    },
    {
        id: 'store',
        twigPath: '/en/about-us/stores/helse-paris',
        headlessPath: '/en/about-us/stores/helse-paris',
        regions: ['header', 'footer', 'main'],
    },
    {
        id: 'form',
        twigPath: '/en/forms/contact-us',
        headlessPath: '/en/-/l/412',
        regions: ['header', 'footer', 'main'],
        skip:
            'headless cannot reach the form: Contact Us (location 412) lives under /1/55/, outside the headless site ' +
            'root, so /en/-/l/412 answers 404 and no other headless path shows a form',
    },
    {
        id: 'search',
        twigPath: '/en/search?search[query]=helse',
        headlessPath: '/en/search?q=helse',
        regions: ['header', 'footer', 'main'],
        skip:
            'upstream-blocked: prototype-base SearchController inherits the AdminUi performAccessCheck() ' +
            '(IS_AUTHENTICATED_REMEMBERED), so anonymous base.search redirects to /en/login (docs/dev-environment.md)',
    },
    // Phase 4: the catalog and two product pages. On Twig the products folder (`/en/products`) redirects to the
    // storefront catalog, `/en/product-catalog`; headless product pages are keyed by product code.
    // The price, add to cart, the sort and currency controls and the saved-list toggles are hidden in parity.spec.mjs.
    {
        id: 'products',
        twigPath: '/en/product-catalog',
        headlessPath: '/en/products',
        regions: ['header', 'footer', 'main'],
        // Not the same cards: the storefront lists 10 per page in its default search order (stock
        // `product_list_limit`, no name sort), headless 12 by name, so from the first card on, each slot shows another
        // product. The headless filter shell also has a Category group and a price slider with bounds, which the stock
        // filter config and the stock variables do not give Twig (Task 8). Measured 0.147-0.224 (1440) and 0.465-0.672
        // (390, one card per row: 10 against 12 cards).
        maxRatio: { main: 0.7 },
    },
    {
        id: 'product',
        twigPath: '/en/product-catalog/luminous-face-cream',
        headlessPath: '/en/products/CRM437615348',
        regions: ['header', 'footer', 'main'],
        // At 390 only: the headless specification table has `min-w-[24rem]` and scrolls sideways, so its rows wrap
        // less than the Twig table, which fits the column (rows taller on Twig), and everything below shifts. The
        // headless thumbnail items are also 9px taller (an inline button's line box). Measured 0.040-0.058 (390),
        // 0.014-0.017 (1440).
        maxRatio: { main: 0.07 },
    },
    {
        id: 'product-variants',
        twigPath: '/en/product-catalog/40-plus-multi-vitamins-for-men',
        headlessPath: '/en/products/VIT13649130',
        regions: ['header', 'footer', 'main'],
        // As `product` (the specification table is 19px taller on Twig at 390, the thumbnails 9px shorter), plus the
        // related cards' "From" prices: headless takes the variants' EUR price, Twig the GBP one of the `en`
        // siteaccess. Measured 0.058-0.076 (390), 0.017-0.021 (1440).
        maxRatio: { main: 0.09 },
    },
    {
        id: 'not-found',
        twigPath: '/en/does-not-exist',
        headlessPath: '/en/does-not-exist',
        regions: ['header', 'footer', 'main'],
        status: 404,
    },
];

// Diff ratio above which a region fails, unless a page sets its own `maxRatio`.
export const defaultMaxRatio = { header: 0.02, footer: 0.02, main: 0.03 };

// `data-fallback-template` markers inside <main> that the smoke crawl accepts. None since Phase 4 ships the product
// views: any marker is a content view, layout or block that fell through to the styled fallback.
export const fallbackExemptions = [];

// Pages Helse renders that headless has no counterpart for: checked by smoke (fetched directly, as the crawl may not
// reach them) and a11y, never by parity.
// - showcase: one block of every non-commerce Page Builder type (docs/dev/migrations/helse_block_showcase.yaml, dev
//   data). It lives under the Forms folder (location 55), outside the site root, so no menu lists it.
export const twigOnlyPages = [{ id: 'showcase', twigPath: '/en/forms/helse-block-showcase' }];

export const viewports = [
    { name: '390x844', width: 390, height: 844 },
    { name: '1440x900', width: 1440, height: 900 },
];

export const themes = ['light', 'dark'];

export const twigUrl = (process.env.HELSE_TWIG_URL ?? 'http://127.0.0.1:8000').replace(/\/$/, '');
export const headlessUrl = (process.env.HELSE_HEADLESS_URL ?? 'http://localhost:5173').replace(/\/$/, '');
