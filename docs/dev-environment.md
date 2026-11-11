# Dev environment

How to set up a local Cohesivo instance for working on this package and running its end-to-end checks. Paths are
placeholders: `<ibexa-dir>` is your Cohesivo 6.0 project (with or without the storefront), `<design-helse-dir>` this
repository and `<headless-dir>` the headless-demo repository.

## Installing the package from a local checkout

- Add a path repository with `symlink: true` and require the package, so `vendor/ibexa/design-helse` is a symlink
  to your checkout and template, SCSS and PHP changes are picked up without reinstalling:

  ```bash
  cd <ibexa-dir>
  composer config repositories.design-helse '{"type": "path", "url": "<design-helse-dir>", "options": {"symlink": true}}'
  composer require ibexa/design-helse:@dev
  ```

- Without Symfony Flex, add `Ibexa\Bundle\DesignHelse\IbexaDesignHelseBundle` to `config/bundles.php` and copy
  the routes (see below).
- Assign the design to the site siteaccesses, e.g. `site_group.design: helse` in
  `config/packages/prototype_design_configuration.yaml`.
- To work with the Helse brand colours, copy `docs/dev/helse-variables.scss` to `public/variables.scss` (keep the
  generator's original if you want to switch back).
- Build the assets and clear the cache:

  ```bash
  php bin/console assets:install
  configName=ibexa yarn ibexa:dev
  php bin/console cache:clear
  ```

## Local server

```bash
cd <ibexa-dir>
symfony server:start -d --no-tls
```

The site is then at http://127.0.0.1:8000 and the back office at http://127.0.0.1:8000/admin. If the project runs
with `APP_ENV=prod`, clear the cache with `php bin/console cache:clear --env=prod` after configuration or template
changes.

## Verifying the design list

```bash
php bin/console debug:container --parameter=ibexa.design.list --env=prod --format=json
```

Expected with the storefront installed: `helse: [helse_commerce, helse, storefront, standard]`, and the `portal` and
`site_factory_design_*` lists built from it (README, "The customer portal and Site Factory"). `debug:config
ibexa_design_engine design_list` crashes in the `prod` environment; it works with `--env=dev`.

## Styleguide and search suggestion routes

`src/bundle/Resources/config/dist/routes.yaml` holds `helse.styleguide` (`/<siteaccess>/_helse/styleguide`) and `helse.search_suggest` (`/<siteaccess>/_helse/search/suggest?q=…`, the JSON behind the ⌘K search overlay). `ibexa.json` copies it to `config/routes/prototype_design_helse.yaml` when the package is installed through Flex. Without Flex, copy it by hand (also after changing a route; on the v6d instance it was copied again when the suggest route was added):

```bash
cp <design-helse-dir>/src/bundle/Resources/config/dist/routes.yaml \
   <ibexa-dir>/config/routes/prototype_design_helse.yaml
php bin/console cache:clear --env=prod
configName=ibexa yarn ibexa:dev   # also after any SCSS or JS change
```

## Image variations and other shipped configuration

`ibexa.json` also copies `src/bundle/Resources/config/dist/design_helse.yaml` to
`config/packages/prototype_design_helse.yaml`: the `helse_card`, `helse_hero`, `helse_portrait` and `helse_thumb`
image variations and the `field_templates` entry for `fields/content_fields.html.twig` (priority 100: stock templates that extend the core field template sit at 40 and 50 and would otherwise win every core block), scoped to `site_group`.
It also sets two `parameters` for `site_group`: the whole `content_view_defaults` hash (core's, plus
`content_query_field` from ibexa/fieldtype-query, with `embed` and `embed-inline` pointing at Helse) and the four
`fieldtypes.ibexa_richtext.embed.*_denied` templates (no "You do not have permission" text in article bodies).
The `full` and `line` defaults are Helse's own, so a content type nothing matches never reaches `@IbexaCore`. Three
`content_view` entries (`helse_faq_topic`, `helse_store`, `helse_pdf`, keyed so they never replace a prototype entry)
cover views the prototype config leaves unmatched; check the merge with
`php bin/console debug:config ibexa system.site_group.content_view --env=dev | grep helse_`.
Rich text custom tags and styles need no siteaccess setting: Cohesivo renders them from their global definitions, and
the templates they name (`@ibexadesign/field_type/ibexa_richtext/…`, `@ibexadesign/ibexa_richtext/custom_tags/…`)
are Helse's. Without Flex, copy it by hand (also after changing it):

```bash
cp <design-helse-dir>/src/bundle/Resources/config/dist/design_helse.yaml \
   <ibexa-dir>/config/packages/prototype_design_helse.yaml
php bin/console cache:clear --env=prod
php bin/console debug:config ibexa --env=dev | grep helse_card   # the variation is listed
php bin/console ibexa:debug:config-resolver --env=dev --siteaccess=en content_view_defaults | grep embed
```

The v6d copy was last refreshed in Phase 2 Task 18 (the `helse_news` and `helse_person` card rules: prototype-design-base's match-all `card.default` merges before prototype-page's `card.news`/`card.person` and shadowed them); `cp` there may be aliased to `cp -i`, so use
`/bin/cp -f`.

**Page Builder repoints (Phase 3 Task 1, 2026-10-26).** `design_helse.yaml` also repoints the `default` view of the nine
bundle blocks (`banner contentlist embed gallery richtext rss tag video form`) and the `default` layout (top-level
`ibexa_fieldtype_page`). Checked on v6d with `php bin/console debug:config ibexa_fieldtype_page --env=dev`: those ten
keys are defined only by `vendor/ibexa/fieldtype-page/src/bundle/Resources/config/{blocks,layouts}.yaml` and
`vendor/ibexa/form-builder` (the `@Ibexa...` templates, view priority -255); no `config/packages/prototype_page_*.yaml`
sets them (`prototype_page_layouts.yaml` has `default_contained`, not `default`; `prototype_page_blocks.yaml` has none of
the nine). So the repoint stays in the dist file and nothing needed moving into `prepend()`. After the copy, the merged
config showed `@ibexadesign/blocks/<type>.html.twig` for all nine blocks, `@ibexadesign/layouts/default.html.twig` for the
layout, and the bundle's `name` and `priority` untouched. Block definitions are also cached in the persistence pool, so
`cache:clear` alone left `helse:check:templates --env=prod` on the old `@Ibexa...` paths; also run
`php bin/console cache:pool:clear cache.tagaware.filesystem cache.app --env=prod` after changing block definitions.

The styleguide is at http://127.0.0.1:8000/en/_helse/styleguide (`/<siteaccess>/_helse/styleguide`). The unprefixed `/_helse/styleguide` also answers when the default siteaccess matches it.

## Form Builder forms

Helse takes Form Builder over through template names, not configuration: Form Builder registers
`@ibexadesign/fields/ibexa_form_field.html.twig` as a field template and prepends `@ibexadesign/fields/captcha.html.twig`
to the form resources, and its submit actions switch the view to `@ibexadesign/form_builder/form_submit_message.html.twig`
or `…/form_submit_redirect.html.twig`. The design engine answers each name from the Helse theme before `standard`, so
`design_helse.yaml` has no entry for them. Check it on a form page: `curl -s <url> | grep 'data-helse="form"'`.

The forms post natively and Form Builder validates them server-side, so a submission with JavaScript off behaves like
one with it on (`curl -X POST` works; Form Builder forms carry no CSRF token).

On v6d (Phase 2 Task 14, 2026-10-26): Contact Us (`/en/forms/contact-us`, content 411) and Apply to a job
(`/en/forms/apply-to-a-job`, content 412) are the only forms. Their text fields carry `min_length 0` and `max_length 0`
validators, which Form Builder turns into "exactly 0 characters", so a submission with a Name (or a Last Name) always
fails server-side; a valid Contact Us submission leaves Name empty. The e-mail fields have no e-mail validator on the
server (only the Helse script checks the format). The six test submissions Task 14 created (ids 1-5, e-mails
`*@helse.test`, 09:17-09:19 UTC; id 6, `task14-embed@helse.test`, 09:32 UTC, from the embedded-form check) were deleted
from `ibexa_form_submission` and `ibexa_form_submission_data`; the tables were empty before.

Contact Us has no required field, so an empty Contact Us submission is valid and stored. Task 18 created two that way
while writing the no-JS form check (ids 7 and 8, 2026-10-26 ~11:11 UTC, all values null) and deleted them from both
tables; the check now submits "Apply to a job" empty, which fails validation and stores nothing (the table count was 0
before and after a run).

No rich text or landing page on v6d embeds a form. The embedded case (a rich text embed is rendered by
`ibexa_content::embedAction` in a sub-request with `layout: false`, and Form Builder handles the POST there) was
checked with a script on the dev kernel that pushes a POST main request and handles that sub-request: an invalid
POST renders the embed with inline errors, a valid one only the success panel (no second page layout).

Page Builder `form`, `user/profile`, `seenthis` and `qualifio` blocks (Phase 3 Task 10): `form` is repointed by the dist
config; the other three are stock template names (`@ibexadesign/blocks/user/profile`, `…/seenthis/default`,
`…/qualifio/default`) that the Helse theme answers first. `seenthis` keeps the connector's player script from
video.seenthis.se (the connector's runtime) and shows the placeholder until it has built the player. `user/profile`
prints the signed-in visitor's name and e-mail. fieldtype-page's `SetCacheHeadersResponseSubscriber` makes block
fragments public (`s-maxage = content.default_ttl`, `Vary: X-User-Context-Hash`), and that hash is per role set, not per
user, so `Ibexa\DesignHelse\Event\PrivateUserBlockSubscriber` (priority -10, after it) makes `user` block responses
private with no `s-maxage`. On v6d no page carries a `form`, `user/profile` or `qualifio` block yet; the home page's
`seenthis` block (id 27) is the only one checked live.

## Block showcase page (dev data)

`docs/dev/migrations/helse_block_showcase.yaml` is a Cohesivo migration that creates "Helse block showcase", a `split`
landing page with one block of every non-commerce Page Builder type in every view Helse ships, on the demo content.
It is development data only, never part of the package. It lives under the Forms folder (location 55): under the site
root (136) the main menu would list it (`base_menu.content_type_identifiers` includes `landing_page`) and change the
header that parity compares; location 55 is also outside the headless site root. Its children are a gallery folder
(three images and one hidden image, so the gallery block's visibility filter is visible) and a `video` item with a
file. Image and video files are read from the instance (`project_dir()`): images from `public/var/site/storage/images`,
the video from `vendor/ibexa/version-comparison/tests/integration/_fixtures/media/landscape.webm`, so adjust the paths
on another instance. Not placed: `user` (the landing_page content type does not allow it; the customer portal home,
content 406, has one) and `qualifio` (Qualifio is not configured on v6d).

```bash
/bin/cp -f <design-helse-dir>/docs/dev/migrations/helse_block_showcase.yaml <ibexa-dir>/src/Migrations/Ibexa/migrations/
php bin/console ibexa:migrations:migrate --file=helse_block_showcase.yaml
```

Undo: delete the "Helse block showcase" content item (its subtree holds the gallery and the video).

On v6d (Phase 3 Task 11, 2026-10-26): **content 480, location 481**, `/en/forms/helse-block-showcase` (gallery folder
481/loc 482, images 482-485 with 485 hidden, video 486/loc 487). The page answers 200 with 29 blocks and no
`data-fallback-template` marker. Two instance quirks: `DATABASE_URL` in `.env.local` says `serverVersion=8` (MySQL)
while the server is MariaDB 13, so `ibexa:migrations:migrate` stops with "Migrations metadata storage is not up to
date" (the DBAL schema comparison of `ibexa_migrations` differs per platform); the run overrode the variable for that
one command, without touching the instance's files:

```bash
DATABASE_URL="mysql://root:local@127.0.0.1:3306/v6d?serverVersion=mariadb-10.11.0&charset=utf8mb4" \
    php bin/console ibexa:migrations:migrate --file=helse_block_showcase.yaml --env=prod -n --disable-locking
```

`--disable-locking` because the first, failed run left the migration lock behind. A `--dry-run` first rolls back
(checked: no content created).

## End-to-end checks (Playwright)

`tests/e2e/` holds eight specs, run against the live Twig site and the headless Next.js app:

| Spec | What it checks |
|------|----------------|
| `parity.spec.mjs` | Header (`banner`), footer (`contentinfo`) and page body (`main`) of each page in `tests/e2e/pages.mjs`, at 390×844 and 1440×900, light and dark: Twig vs headless screenshots compared with pixelmatch; fails above 0.02 (chrome) or 0.03 (`main`), or a page's own `maxRatio`, whose cause is written next to it. Images go to `tests/e2e/output/` (git-ignored). |
| `smoke.spec.mjs` | Crawls up to 300 same-origin URLs, starting with the Twig-only pages of `pages.mjs` (the block showcase), the `en`, `fr` and `de` catalogs (`/<sa>/product-catalog`) and the sign-in and password pages of `authPages` (`/en/login`, `/en/register`, `/en/user/forgot-password`, `/en/user/reset-password/abc`, `/site/login`, `/site/user/reset-password/abc`, `/corporate/login`, `/corporate/user/forgot-password`), then `/site/` and the three Site Factory homes, then each siteaccess home in the language switcher; fails on HTTP ≥ 400, a Twig/exception error page, any `data-fallback-template` marker inside `<main>` (`fallbackExemptions` in `pages.mjs` is empty since Phase 4), or, anywhere on the page, a marker whose fallback is not `_fallback/full`, `card`, `line` or `embed` (a page or partial without a Helse template). Checkout URLs are not crawled (a `GET /checkout/init/…` writes a checkout), nor `/corporate/customer-portal/register` (403 upstream). Plus one intentional 404 that must be the Helse error page with its stylesheet. |
| `nojs.spec.mjs` | With JavaScript off: the mobile menu opens and closes through its labels and its links navigate; `prefers-color-scheme: dark` gives a dark background; a styleguide FAQ item opens through `<summary>`; an empty "Apply to a job" form posts natively and shows the server's inline errors; the search icon is a link to `/en/search` and following it leaves the page; `.reveal` content on `/en/news` is visible; a catalog type filter submits with the Apply button and the URL carries it; a variant option is a link that reloads the page with the variant's price; the product page shows its main image; `/en/_helse/list` shows its `<noscript>` notice; the `/en/login` form posts and shows the error with the username kept; the password field is a plain password input; the styleguide's no-storefront catalog filter submits with Apply. |
| `a11y.spec.mjs` | axe on home, the styleguide, an article, the contact form, the 404 page, the block showcase, the styleguide with the ⌘K overlay open on a query, the catalog, a product page, a product's gallery lightbox, the cart with one line, the checkout address step, the wish list (signed-in customer, `site`), the order list (signed-in buyer), the styleguide's Commerce section, `/en/login` with its error, `/en/register`, `/en/user/forgot-password`, the portal's customer center and members (signed-in portal admin) and the home of each Site Factory site, light and dark, no serious/critical violations; then the same on the generator's default teal palette. The search results page is skipped (anonymous visitors are redirected to the login page, see below); the signed-in targets are skipped without their logins. |
| `commerce.spec.mjs` | The storefront flows on Helse markup, one at a time (project `commerce`, 1 worker): a guest adds `SOAP287859` from its page and the mini cart shows 1; in the cart, +1 changes the line subtotal and removing the line shows the empty state; a guest goes through the checkout (address, standard shipping, bank transfer) to the summary without paying; `HELSE_E2E_BUYER` sees at least one order and opens it (HTTP 200, lines visible); `HELSE_E2E_CUSTOMER` saves the product to the wish list on `site` and removes it. The last two are skipped with a message when their logins are not set. |
| `accounts.spec.mjs` | The sign-in and password pages (project `accounts`, 1 worker): a wrong password on `/en/login` shows the error and keeps the username; `HELSE_E2E_CUSTOMER` signs in through the `/site/login` form and the header's account link is the order list; forgot password for an unknown e-mail and for the customer's e-mail (read at runtime from the customer's vendor migration, through `HELSE_V6D_DIR`) both reach the success page; `/en/user/reset-password/abc` is the invalid-link page; signed in, `/site/user/change-password` and `/site/user/settings/list` render (nothing is submitted). The account gate: signed out, `/en/user/order` and `/en/user/settings/list` redirect to `/en/login` (no `_target_path` in the form), and after the customer signs in the visitor is back on the same URL. |
| `portal.spec.mjs` | The customer portal, signed in (project `portal`, 1 worker): `HELSE_E2E_PORTAL_ADMIN` signs in on `/corporate/login` and reaches the customer center through the header; the customer center, members, address book, my profile and past orders answer 200 in the Helse chrome with the portal menu, one h1 and no `data-fallback-template`; `HELSE_E2E_PORTAL_BUYER` sees no member action (role, status, edit, invitations). Skipped with a message without the logins. |
| `editorial.spec.mjs` | The unsupported-block label (project `editorial`, 1 worker), on the dev probe page (`docs/dev/editorial-probe/`, not installed by the package): a visitor sees no `Unsupported block` text and no `.fallback--block` on the public page; `HELSE_E2E_EDITOR` signs into `/admin` and opens the Page Builder preview route (the iframe's source, rendered in editorial mode) and sees the label and the block name. Skipped without the editor login and `HELSE_EDITORIAL_PROBE_PATH` (plus `_CONTENT_ID`, `_LOCATION_ID`; optional `_VERSION`, `_SITEACCESS`). |

Playwright uses the system Chrome (`channel: 'chrome'`); do not run `npx playwright install`.

### Environment variables

- `HELSE_TWIG_URL`: the Twig site, default `http://127.0.0.1:8000`.
- `HELSE_HEADLESS_URL`: the headless app, default `http://localhost:5173`.
- `HELSE_E2E_BUYER`, `HELSE_E2E_BUYER_PASSWORD`: a corporate member who owns seeded orders (the members of the
  English demo company, see below; check in the back office that the one you pick has orders, as not every member
  does). Signs in on `en` through the login form.
- `HELSE_E2E_CUSTOMER`, `HELSE_E2E_CUSTOMER_PASSWORD`: a storefront customer (a `users/customers/*` login, see
  below). The customer role may log in only on the `site` siteaccess (every `en` page is a 403 for it, and
  `/site/` itself too, as the role cannot read the root), so the customer checks run on `/site/…`. `/site/login` is
  the Helse sign-in page (Phase 5): `accounts.spec.mjs` signs in through its form; the commerce and a11y checks still
  post the stock login fields to `/site/login_check` (the CSRF check is the stateless same-origin one).
- `HELSE_E2E_PORTAL_ADMIN`, `HELSE_E2E_PORTAL_ADMIN_PASSWORD`: the company admin of the English demo company (the
  member whose migration reference is `ref__user__admin__*`: Corporate Access and Company Admin roles).
  `HELSE_E2E_PORTAL_BUYER`, `HELSE_E2E_PORTAL_BUYER_PASSWORD`: one of its Company Buyers (`ref__user__buyer__*`). Both
  sign in on `/corporate/login`. Read them from the same `company.yaml` as the buyer (below; `docs/dev/phase-5-inventory.md`,
  B5).
- The demo logins and passwords are never written to this repository. They are set by the vendor migrations named in
  `docs/dev/phase-4-inventory.md` (Part C §3): customers in
  `vendor/ibexa/prototype-content-structure/src/bundle/Resources/migrations/user_management/users/*.yaml` (`metadata.login`
  and `metadata.password`), corporate members in
  `vendor/ibexa/prototype-language-english/src/bundle/Resources/migrations/corporate/company.yaml` (each member's `login`
  and `password`). Export them in your shell for the run only. `HELSE_E2E_BUYER` must own orders: in Phase 5 the
  second `ref__user__buyer__*` member did (`ibexa_order_buyer_user` lists the owners).
- `HELSE_E2E_EDITOR`, `HELSE_E2E_EDITOR_PASSWORD`: a back-office user who may open Page Builder (any editor role). Used only by `editorial.spec.mjs`, with the probe variables of `docs/dev/editorial-probe/README.md`.
- `HELSE_V6D_DIR`: the Cohesivo install behind `HELSE_TWIG_URL` (`<ibexa-dir>`). Required by the teal run, and so by any run that includes it (global setup fails when it is unset, unless `--project` names other projects only), which copies `tests/e2e/fixtures/teal-variables.scss` (the generator default) over `public/variables.scss`, rebuilds with `configName=ibexa yarn ibexa:dev`, runs axe, and restores the Helse file and rebuilds in `afterAll`, also when a test fails. The original waits in `public/variables.scss.helse-e2e-backup` meanwhile; the next run's global setup restores it if a run was killed.

### Starting the headless app against the local instance

Point the headless app at the local instance on the command line rather than editing its `.env.local`:

```bash
cd <headless-dir>/frontend
CMS_BASE_URL=http://127.0.0.1:8000 NEXT_PUBLIC_PB_ORIGIN=http://127.0.0.1:8000 npm run dev   # -> http://localhost:5173
```

It needs the headless companion bundle on the Cohesivo side (`/api/ibexa/v2/prototype/url-lookup`), and `CMS_SITEACCESS`, `CMS_SITE_ROOT_LOCATION_ID` and `CMS_LOCALES` must match the instance's content tree and languages. Do not run `npm run build` while `next dev` is running (it breaks `.next`).

### URL pairs compared

`tests/e2e/pages.mjs` is the list (Twig path, headless path, regions, per-page thresholds and their causes). Twig and
headless paths are the same except home (`/en/` and `/en`) and:

| id | Twig | Headless | Note |
|----|------|----------|------|
| home | `/en/` | `/en` | the body is a landing page, its Product collection block compared since Phase 4; `main` at the default |
| products | `/en/product-catalog` | `/en/products` | the storefront catalog; `/en/products` (the folder) redirects to it on Twig; its product grid and filter groups are hidden in both apps (below), the rest is compared at the default thresholds |
| product | `/en/product-catalog/luminous-face-cream` | `/en/products/CRM437615348` | headless keys product pages by code |
| product-variants | `/en/product-catalog/40-plus-multi-vitamins-for-men` | `/en/products/VIT13649130` | a base product with variants and a 4-image gallery |
| person | `/en/about-us/our-teams/theodore-olson` | same | headless also answers `/our-team/…`; Twig redirects that alias |
| form | `/en/forms/contact-us` | `/en/-/l/412` | skipped: the forms folder (location 55) is outside the headless site root, so headless answers 404 |
| search | `/en/search?search[query]=helse` | `/en/search?q=helse` | skipped: prototype-base redirects anonymous visitors to `/en/login` (below) |
| not-found | `/en/does-not-exist` | same | both answer 404 |

Not compared either: the block showcase (`/en/forms/helse-block-showcase`), which headless has no counterpart for;
smoke and a11y check it.

Known differences handled in `parity.spec.mjs` (`KNOWN_DIFFERENCES`): the storefront's header actions (wish list,
account, mini cart) on Twig and the saved-products link in headless are hidden, as the storefront cart and account
have no headless counterpart; on product pages the price is hidden in both apps (GBP on the Twig `en` siteaccess,
EUR in headless), so are the related cards' prices, the catalog's product grid (other products in each slot: the
stock sort and per-page limit against headless's 12 by name) and its filter groups and search field (each app shows
what its filter configuration gives it: type, availability, price inputs and a query field against type with counts,
category and a price slider), and so are Twig's add to cart, the catalog's sort and currency controls, headless's saved-list
toggles (open to anonymous visitors there; on Twig with the wish list bundle the Save pill shows only to a signed-in
customer) and its "Available in our stores" line; the footer tagline and the "built on" line differ by design (R9), so both apps get the same text (each selector must match exactly one element) and the elements are still compared, not masked, so their styling is checked; and a headless folder description band whose rich text renders nothing (News), which Twig leaves out.

### Commerce flows and seeding a cart

`commerce.spec.mjs` writes to the instance as a visitor would: each guest test leaves an anonymous cart behind (stock
behaviour: `GET /cart` creates one), the checkout test leaves a checkout in its closed session (checkout state lives in
the PHP session, there is no checkout table) and never pays, and the customer test creates the customer's default
wish list on the first save (empty again at the end; the storefront cannot delete a default list through REST). To
look at a filled cart by hand, open a product page as a guest and press Add to cart (or `POST
/api/ibexa/v2/cart/<identifier>/entry` with the cart identifier from the page's `CartIdentifier` meta tag); the cart
lives in that browser session. Clear old anonymous carts in the back office or leave them: they do not affect the checks.

Pages answer `Cache-Control: private` on v6d once the storefront is installed: the pagelayout renders the stock
`CSRF-Token` meta tag through the uncached ESI fragment, and without an ESI-capable cache in front Symfony renders it
inline, which starts a session (stock storefront pages behave the same; behind Varnish or HttpCache with ESI the
page stays public). The e2e checks do not depend on page caching.

### Running

```bash
HELSE_V6D_DIR=<ibexa-dir> npm run test:e2e   # all projects; the teal a11y run goes last
npx playwright test --project=commerce                     # the storefront flows only
npx playwright test --project=accounts --project=portal    # sign-in, password and portal pages
npm run test:parity                                        # parity only
npx playwright test --project=a11y-teal --no-deps          # teal run alone
```

## Known instance data issues (v6d)

- Image content 157 (`luke-chesser-rCOWMC8qf8A-unsplash.jpg`) has an image field without a file: `id`, `uri` and
  `width` are all null. Blog post 369 (location 370) uses it as its image asset, and before the editorial views
  rendered it, `prototype_image_field_value()` made core's variation path generator throw a `TypeError` (null path), so
  the page answered HTTP 500, and the Encore error on the error page hid the exception. `helse_image_value()` now
  treats such an asset as no image (the hero leaves the image out, a card shows its placeholder). The cause is the
  instance data (re-upload the file to fix the image itself). To see a hidden exception on a `prod` instance, run the
  request through a dev-env kernel in a script (`new Kernel('dev', true)`, `handle($request, 1, false)`), since the
  server logs to stderr and not to `var/log/prod.log`.

- Workers stalling after a cache clear (Phase 5 Task 18): twice, the first concurrent run after
  `cache:clear --env=prod` (smoke's four crawl workers) left every PHP worker of the local server waiting for about 16
  minutes, so the crawl hit its 10-minute timeout; the same crawl, run again with a warm cache, took a minute. The
  stalled requests were ordinary pages (`/de/product-catalog/<product>`, a store) that answer in under a second alone
  and in parallel. The cause was not found; it looks like the cache warming of several requests waiting on each other.
  Warm the cache with a few sequential requests (`curl` the homes and a catalog) before an e2e run.

## Site Factory (v6d)

Site Factory is already enabled on v6d by prototype-site-factory's dist config: `prototype_site_factory.yaml`
(`ibexa_site_factory.enabled: true`, the `light`, `dark` and `color` templates, `update_roles: [Anonymous]`; it
overrides `ibexa_site_factory.yaml`'s `enabled: false`) and `prototype_site_factory_ibexa.yaml` (the groups
`site_factory_group_{light,dark,color}`, `@Ibexa\SiteFactory\SiteAccessMatcher`, `design: site_factory_design_<x>`).
No YAML change is needed. Check it with
`php bin/console debug:container --parameters --env=prod | grep site_factory` (`ibexa.site_factory.enabled true`)
and the SF group defaults with
`debug:container --parameter=ibexa.site_access.config.site_factory_group_dark.content_view_defaults --env=prod`
(Helse's `@ibexadesign/full/default.html.twig`, from the front-group prepend).

Sites are created in the back office (Site management, `/admin/site/create`) with a public access per site: host
`127.0.0.1` and path `sf-dark` (see below: no port, no leading slash); deleting the site in the back office undoes it. A new SF siteaccess is only
reachable by anonymous visitors once Site Factory has added it to the `Anonymous` role's `user/login` limitation
(`update_roles`), which happens on site creation; a siteaccess added to an SF group by hand redirects to its login page.
The `admin` user's password is not set by the vendor migrations (`password: null` in `amy.yaml`), so a back-office
login for site creation has to come from whoever installed the instance.

Sites on v6d (created in the back office, 2026-10-27; `ibexa_site_public_access`, status 1):

| Site id | Name | Public access identifier | Group / design | Tree root |
|---|---|---|---|---|
| 1 | Site Light | `4a06c1a6487374434bebab572f86d38dd94db2a2` | `site_factory_group_light` / `site_factory_design_light` | 489 |
| 2 | Site Dark | `783ab5daaa1cd7ae723c1fb04838d96dcf6bee31` | `site_factory_group_dark` / `site_factory_design_dark` | 491 |
| 3 | Site Color | `e90ca87f9fa857626dd178a2787dc7f8b4376480` | `site_factory_group_color` / `site_factory_design_color` | 493 |

**Enter the public access as host `127.0.0.1` and path `sf-light`, not `127.0.0.1:8000` and `/sf-light`.**
`Ibexa\SiteFactory\SiteAccessMatcher` compares the stored host with `Request::getHost()`, which never has a port.
It also compares the stored path with the first path element, which has no slash. The form's validator
(`HostnameWithOptionalPort`) accepts a port all the same. A site saved with a port or a leading slash never matches:
`/sf-light/` falls through to the default siteaccess `en` and answers its 404 page (`<meta name="SiteAccess"
content="en">`). The three sites above were saved as `127.0.0.1:8000` and `/sf-light`, `/sf-dark`, `/sf-color`.
They were fixed in the back office (Site management, edit the site, public access) on 2026-10-27: host `127.0.0.1`,
paths `sf-light`, `sf-dark`, `sf-color`. Since then `/sf-light/`, `/sf-dark/` and `/sf-color/` answer 200 with
`<meta name="SiteAccess">` naming the public access identifier; the dark site's `<html>` carries
`data-helse-variant="dark" data-default-theme="dark"`, the color site's `data-helse-variant="color"`. The new
siteaccesses are in Anonymous's `user/login` limitation, and the tree roots are published and visible. The gate runs
on each public access as a siteaccess of its own (`helse:check:templates --siteaccesses=<id>,<id>,<id>`, README
"Finding gaps"); smoke starts a crawl at each home and a11y audits each home.

## Anonymous `/en/search` redirects to `/en/login` (cause found, not fixed on the instance)

Symptom: `curl -sI 'http://127.0.0.1:8000/en/search?search%5Bquery%5D=helse'` answers `302` with
`Location: http://127.0.0.1:8000/en/login`, with or without a query and on `/search` as well. `/en/adminsearch` (the
back-office search route) answers 200, so the site and the firewall are not at fault.

Cause: prototype-base. `Ibexa\Prototype\Bundle\Base\Controller\SearchController` (route `base.search`) extends
`Ibexa\Contracts\AdminUi\Controller\Controller`. That base class uses `AuthenticatedRememberedCheckTrait`, whose
`performAccessCheck()` calls `denyAccessUnlessGranted('IS_AUTHENTICATED_REMEMBERED')`. An anonymous visitor fails that
check and Cohesivo's access-denied handling sends them to the login page. The search controller never overrides it. It is
not instance configuration: `config/packages/security.yaml` has no active `access_control`, the controller needs no
policy, and the instance's anonymous role was not touched (nothing on v6d was changed for this investigation).

Proposed minimal fix, in prototype-base (not applied; vendor is never patched): give `SearchController` an override
that lets everyone in, as the other public prototype-base controllers do, e.g.

```php
public function performAccessCheck(): void
{
    // The search page is public; the AdminUi base class would require a logged-in user.
}
```

or extend `Symfony\Bundle\FrameworkBundle\Controller\AbstractController` instead of the AdminUi controller. Until
then the page can only be checked logged in. Anonymous check on v6d: pending the upstream fix.

## Error pages and the Encore reset (Task 17)

`exceptions/{404,403,general}.html.twig` are rendered by prototype-base's `ExceptionSubscriber`, which only acts when
the kernel environment is `prod`. Checked on v6d (`APP_ENV=prod`):

- It resets the TagRenderer and the `ezplatform` entrypoint lookup, not the `ibexa` one the Helse pagelayout uses. That
  is not a problem: `symfony/webpack-encore-bundle` registers its own `kernel.exception` listener
  (`webpack_encore.exception_listener`) that resets the lookup of every build, `ibexa` included, and it runs before
  prototype-base's. Reproduction: a temporary `full/article.html.twig`, `blog_post.html.twig` and `news.html.twig` in
  `templates/themes/helse_commerce/full/` extending the pagelayout with `{% set e = [] %}{{ max(e) }}` in the content
  block (a Twig `RuntimeError` after the head was rendered; `{{ undefined_function() }}` is a compile-time
  `SyntaxError`, which never reaches the head). `/en/stories/helping-kids-cope-with-anxiety` answered 500 with the
  Helse error page and `helse-styles.css`, so no `EncoreResetSubscriber` was added. The templates were removed after
  the check.
- `templates/themes/helse_commerce/` does not have to exist (rechecked in Phase 4 Task 1): the design engine's
  `TwigThemePass` adds an app-level theme directory only when it exists. Deleting it from an instance whose container
  was built with it does break the site: `cache:clear` boots that stale container, whose Twig loader still lists the
  directory, and fails, so every page answers 500. Delete `var/cache/<env>/` instead of running `cache:clear` after
  removing an app-level theme directory.
- 403: an anonymous visitor to a forbidden location is redirected to `/en/login` by the firewall, so the 403 page only
  shows for a logged-in user without the policy. It was checked by dispatching `kernel.exception` with an
  `AccessDeniedHttpException` on the prod kernel (status 403, Helse page, `helse-styles`, login link `/en/login`).
- The login route is `login` (`/login`, siteaccess-prefixed as `/en/login`); the search page is `base.search`.
