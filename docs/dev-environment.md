# Dev environment

Development instance: `/Users/kamil/Work/PoC/v6d` (Ibexa Commerce 6.0.x-dev, Symfony 7.4). Never use `mcp_test` or `v600`.

## Installing the package on v6d

- `composer.json` has a path repository (`symlink: true`) and requires `ibexa/design-helse: @dev`, so `vendor/ibexa/design-helse` is a symlink to this repository.
- `composer.lock` is edited by hand (a full `composer require`/`update` takes too long on this instance). The `ibexa/design-helse` entry has `dist.type: path`, `transport-options.symlink: true`; the content-hash is left alone, so Composer prints a "lock file is not up to date" warning. That is accepted.
- Install with `composer install --no-scripts --ignore-platform-req=php`. The CLI PHP is 8.5, which some locked packages (phpspreadsheet) do not allow; the web server runs PHP 8.3. Run `php bin/console cache:clear --env=prod` afterwards.
- Flex does not register the bundle here, so `Ibexa\Bundle\DesignHelse\IbexaDesignHelseBundle` is added to `config/bundles.php` by hand.
- `config/packages/prototype_design_configuration.yaml` sets `site_group.design: helse`.
- `public/variables.scss` holds the Helse values (source: `docs/dev/helse-variables.scss`); the original is kept as `public/variables.scss.generator-default`.

## Local server

```bash
cd /Users/kamil/Work/PoC/v6d
symfony server:start -d --no-tls
```

- Site URL: http://127.0.0.1:8000 (PHP-FPM 8.3.36)
- Back office: http://127.0.0.1:8000/admin
- `.env.local` sets `APP_ENV=prod`, so clear the cache with `php bin/console cache:clear --env=prod`.

## Verifying the design list

```bash
php bin/console debug:config ibexa_design_engine design_list --env=dev
```

Expected: `helse: [helse_commerce, helse, storefront, standard]`. In the `prod` environment `debug:config` fails on this instance for every extension ("Adding definition to a compiled container"), so use `--env=dev` for it.

The front page returns 500 until the `helse` templates exist (`@helse/full/landing_page.html.twig` is not found); that is expected during the foundation phase.

## Styleguide route

`ibexa.json` copies `src/bundle/Resources/config/dist/routes.yaml` to `config/routes/prototype_design_helse.yaml` when the package is installed through Flex. Flex does not run on v6d, so copy it by hand after changing the route:

```bash
cp /Users/kamil/Work/Repositories/design-helse/src/bundle/Resources/config/dist/routes.yaml \
   /Users/kamil/Work/PoC/v6d/config/routes/prototype_design_helse.yaml
php bin/console cache:clear --env=prod
configName=ibexa yarn ibexa:dev   # also after any SCSS or JS change
```

The styleguide is at http://127.0.0.1:8000/en/_helse/styleguide (`/<siteaccess>/_helse/styleguide`). On v6d the unprefixed `/_helse/styleguide` also answers 200, because the default siteaccess matches it.

## End-to-end checks (Playwright)

`tests/e2e/` holds four specs, run against the live Twig site and the headless Next.js app:

| Spec | What it checks |
|------|----------------|
| `parity.spec.mjs` | Header (`banner`) and footer (`contentinfo`) of each page in `tests/e2e/pages.mjs`, at 390×844 and 1440×900, light and dark: Twig vs headless screenshots compared with pixelmatch; fails above a 0.02 diff ratio. Images go to `tests/e2e/output/` (git-ignored). |
| `smoke.spec.mjs` | Crawls up to 200 same-origin URLs from each siteaccess home in the language switcher; fails on HTTP ≥ 400 or a Twig/exception error page. Plus one intentional 404. |
| `nojs.spec.mjs` | With JavaScript off: the mobile menu opens and closes through its labels and its links navigate; `prefers-color-scheme: dark` gives a dark background. |
| `a11y.spec.mjs` | axe on home and the styleguide, light and dark, no serious/critical violations; then the same on the generator's default teal palette. |

Playwright uses the system Chrome (`channel: 'chrome'`); do not run `npx playwright install`.

### Environment variables

- `HELSE_TWIG_URL`: the Twig site, default `http://127.0.0.1:8000`.
- `HELSE_HEADLESS_URL`: the headless app, default `http://localhost:5173`.
- `HELSE_V6D_DIR`: the Ibexa install behind `HELSE_TWIG_URL` (`/Users/kamil/Work/PoC/v6d`). Required by the teal run, which copies `tests/e2e/fixtures/teal-variables.scss` (the generator default) over `public/variables.scss`, rebuilds with `configName=ibexa yarn ibexa:dev`, runs axe, and restores the Helse file and rebuilds in `afterAll`, also when a test fails. The original waits in `public/variables.scss.helse-e2e-backup` meanwhile; the next run's global setup restores it if a run was killed.

### Starting the headless app against v6d

The headless repo's committed `.env.local` points at another instance; override on the command line, do not edit it:

```bash
cd /Users/kamil/Work/Repositories/headless-demo/frontend
CMS_BASE_URL=http://127.0.0.1:8000 NEXT_PUBLIC_PB_ORIGIN=http://127.0.0.1:8000 npm run dev   # -> http://localhost:5173
```

It needs v6d's headless companion bundle (`/api/ibexa/v2/prototype/url-lookup`), already enabled in `config/bundles.php`. `CMS_SITEACCESS=site`, `CMS_SITE_ROOT_LOCATION_ID=136` and `CMS_LOCALES=en:eng-GB,fr:fre-FR,de:ger-DE` from its `.env.local` match v6d. Next warns that it picked `/Users/kamil/package-lock.json` as the workspace root; that is harmless for `next dev`. Do not run `npm run build` while `next dev` is running (it breaks `.next`).

### URL pairs compared

| id | Twig | Headless |
|----|------|----------|
| home | `/en/` | `/en` |
| about-us | `/en/about-us` | `/en/about-us` |
| news | `/en/news` | `/en/news` |
| news-article | `/en/news/what-you-need-to-know-about-helse-third-quarter-earnings` | same |

Not compared yet: products listing (Twig `/en/products` redirects to the storefront's `/en/product-catalog`, storefront layout until Phase 4) and search (prototype-base's search redirects anonymous visitors to `/en/login` on v6d; Phase 2 builds the Helse search).

Known differences handled in `parity.spec.mjs` (`KNOWN_DIFFERENCES`): the footer tagline and the "built on" line differ by design (R9), so both apps get the same text (each selector must match exactly one element) and the elements are still compared, not masked, so their styling is checked; the headless-only saved-products header link is hidden in headless.

### Running

```bash
HELSE_V6D_DIR=/Users/kamil/Work/PoC/v6d npm run test:e2e   # all projects; the teal a11y run goes last
npm run test:parity                                        # parity only
npx playwright test --project=a11y-teal --no-deps          # teal run alone
```

### Last run

2026-10-23: `npm run test:e2e` → 28 passed (16 parity, 2 smoke with 184 URLs crawled, 2 no-JS, 4 a11y, 4 a11y teal), 1.7 min. Largest diff ratio: header 0, footer 0.0086 (news-article 1440×900 dark). After fix round 1 (no masks on normalised text), `npm run test:parity` → 16 passed; largest footer ratio 0.0085 (news-article 1440×900 dark).
