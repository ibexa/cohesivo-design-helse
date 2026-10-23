/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */

// Twig and headless URLs of the same CMS location. Headless paths are `/{locale}/{alias without the site-root
// segment}`; on the Twig side the `en` siteaccess is the default and also answers unprefixed paths, but the
// prefixed form is used so both apps render the same language switcher state.
//
// `regions` lists what parity compares. Phase 1 compares the chrome only; later phases add `main`.
//
// Not compared yet:
// - products listing (`/en/products`): on Twig the products folder redirects to the storefront's
//   `/en/product-catalog`, which uses the storefront layout, not the Helse pagelayout, until Phase 4.
// - search (`/en/search`): prototype-base's search controller redirects anonymous visitors to `/en/login` on
//   this install, so there is no Twig search page to compare until Phase 2 builds the Helse search.
export const pages = [
    { id: 'home', twigPath: '/en/', headlessPath: '/en', regions: ['header', 'footer'] },
    { id: 'about-us', twigPath: '/en/about-us', headlessPath: '/en/about-us', regions: ['header', 'footer'] },
    { id: 'news', twigPath: '/en/news', headlessPath: '/en/news', regions: ['header', 'footer'] },
    {
        id: 'news-article',
        twigPath: '/en/news/what-you-need-to-know-about-helse-third-quarter-earnings',
        headlessPath: '/en/news/what-you-need-to-know-about-helse-third-quarter-earnings',
        regions: ['header', 'footer'],
    },
];

export const viewports = [
    { name: '390x844', width: 390, height: 844 },
    { name: '1440x900', width: 1440, height: 900 },
];

export const themes = ['light', 'dark'];

export const twigUrl = (process.env.HELSE_TWIG_URL ?? 'http://127.0.0.1:8000').replace(/\/$/, '');
export const headlessUrl = (process.env.HELSE_HEADLESS_URL ?? 'http://localhost:5173').replace(/\/$/, '');
