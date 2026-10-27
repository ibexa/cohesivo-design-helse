# design-helse — Phase 4 handoff (for writing the Phase 5 plan)

Date: 2026-10-27 · Branch: `phase-4-catalog-storefront` (from `main` d575bfe; 14 tasks plus a controller-added 12b, each reviewed; the final whole-branch review is done, verdict "with fixes", and its fixes are applied in the final fix wave)

## Read first
- Spec (binding): `docs/superpowers/specs/2026-10-23-design-helse-design.md`
- Phase 4 plan: `docs/superpowers/plans/2026-10-26-design-helse-phase-4-catalog-storefront.md`; inventory: `docs/dev/phase-4-inventory.md` (stock storefront templates and hooks, headless product components, v6d data, design-helse internals); per-template scan: `docs/dev/phase-4-storefront-scan.txt`; Phase 3 handoff: `docs/superpowers/handoff/2026-10-26-phase-3-handoff.md`
- Coverage checklist for Phase 5: `docs/coverage-matrix.md` (regenerated in Task 14 with `helse:check:templates --siteaccess=en --report=docs/coverage-matrix.md`)
- Partner docs: `README.md` (status, shipped configuration, known limits), `src/bundle/Resources/views/themes/README.md` (new "Storefront (`helse_commerce`)" section: theme placement, hook contract and its fixture, the JS ruling), `docs/dev-environment.md` (e2e logins, the commerce project, seeding a cart, `Cache-Control: private`)
- SDD ledger: `.superpowers/sdd/2026-10-26-design-helse-phase-4-catalog-storefront/progress.md` — **not committed** (git-ignored); every ruling it holds is repeated under "Rulings to carry forward" below
- Strings awaiting native review: `docs/translations-needing-review.md`

## What Phase 4 delivered
- **Plumbing (T1).** The storefront meta tags in the pagelayout `<head>` (`CSRF-Token` through the stock uncached ESI fragment, `SiteAccess`, `UserId`, `CartIdentifier`, `ActiveCurrencyCode`, `AnonymousUserId`); `helse_commerce/storefront/layout.html.twig`, a bridge of the stock block names onto the pagelayout; the storefront Encore entries in `layout/commerce_foot.html.twig`; the hook-contract fixture `tests/fixtures/storefront-hooks.json` (generator `tests/tools/storefront-hooks.php`) and `StorefrontHookContractTest`; `NoStorefrontReferencesTest` needles; the `--warning` token; gate rows `storefront.*` (23 controller-hardcoded templates).
- **Product data (T2).** `ProductExtension`: `helse_product`, `helse_product_summary` (`ProductSummary`: prices formatted in PHP in the active currency, the availability state in/low/out, the image), `helse_product_variants` (`VariantSet`; the selected variant is `?variant=` when it belongs to the product, else the lowest-priced), specification rows, related products, gallery images.
- **Product views and card (T3), product page (T4), gallery and lightbox (T5).** `{full,card,line,embed,widget}/product.html.twig`, `components/product_*`, the rich text product embeds; the product page after headless ProductView (hero, variant links, specifications, related products); the gallery with thumbnails, a `<dialog>` lightbox and a no-JS main image. Every storefront reference in `helse/` is guarded by `helse_has_storefront()` / `helse_has_wishlist()`.
- **Blocks (T6).** Product collection, catalog and product embed; the personalization blocks (bestsellers, last purchased, last viewed, recently added, dynamic targeting, personalized) with the `personalized` repoint in `design_helse.yaml`.
- **Header actions, mini cart, add to cart (T7).** Wish list, account and mini cart links (`[data-helse="header-actions"]`), the mini cart count printed as a literal `0` and filled by the cart script, the quantity stepper, the shared storefront components (status and discount badges, popup and tucked menus, notifications, modal, user menu, region and currency switchers).
- **Catalog (T8).** The catalog and category pages after headless /products: a GET filter form with a submit button (type and availability pills, two price inputs; `catalog-filters.js` folds the shell and submits on change), the toolbar (count, sort, currency), the Helse product grid, pagination.
- **Cart and quick order (T9), checkout (T10).** The cart page with its lines rendered server-side as a no-JS fallback (`CartExtension` / `helse_cart_summary`), the cart line item template the storefront script fills, coupons, quick order; every checkout step (address, shipping and payment, billing, payment method, summary, confirmation) with Helse step labels (`checkout.step.<transition>`).
- **Account and orders (T11), shopping lists (T12), customer chrome fix (T12b), saved list (T13).** The account layout, the order list (sign-in state for anonymous visitors) and order detail (with a shipment and payment panel); the native wish list and shopping lists; `helse_root_location()` / `helse_root_name()`, so users who cannot read the site root get the chrome instead of a 500; the localStorage saved list (`/<sa>/_helse/list`, share, CSV, print) for installs without the wish list bundle.
- **Task 14.** The styleguide's Commerce section (sample `ProductSummary` objects from `StyleguideController`); three product pages in parity; `commerce.spec.mjs` (new project `commerce`, one worker); storefront targets in a11y and nojs; smoke crawls the three catalogs with no fallback exemption left; `StorefrontHookContractTest::PENDING` asserted empty; coverage matrix regenerated; docs; this handoff.

## Fixed along the way (Task 14, found by the e2e run)
- **Listing lead not styled on the catalog and the saved list.** `.prose-lead` sizes and mutes a lead only on `.prose` (`base/_prose.scss`); `storefront/component/product_grid.html.twig` and `saved_list/index.html.twig` printed `<p class="prose-lead …">` without it, so the lead was body-size foreground text where headless shows the larger muted serif lead. Both now render `<div class="prose prose-lead listing-header__lead"><p>…</p></div>` like `helpers.prose()`; the category description gets `prose-lead` too. Tests updated (CatalogTest, SavedListTest; RED then GREEN).
- **Colour contrast (axe, serious, light theme).** `.product-card__options` (muted text on `--surface-highlight`, 4.0:1) now uses `--foreground`, as the filter shell's badge on the same fill; `.product-specs__sub` (4.4:1 on `--surface-muted`) uses `--muted-foreground-on-muted`; `.pagination__total` (headless `ink-400`, 2.4:1, a Phase 2 component first audited on the catalog) uses `--muted-foreground`; the current account menu link at 64rem (`--primary-text` on `--surface-highlight`, 3.2:1) uses `--foreground`.
- **Parity: third-party map frames.** The store page's OpenStreetMap embed loads at the network's pace and was captured half drawn on one side (store 390 dark 0.032). `parity.spec.mjs` keeps `iframe[src*="openstreetmap.org"]` in the layout but unpainted in both apps (`UNPAINTED`); store is back to 0.010–0.020.
- **Checkout done-step connector.** The styleguide's static checkout steps carry no stock hook class, so `_checkout.scss` also colours `.checkout-step--done .checkout-step__separator` (same rule as the stock `…separator--done`).
- **Parity without loose limits (fix round 1).** The catalog's product grid (different products per slot: stock sort and per-page limit against headless) and its filter groups and search field (each app's filter configuration) are hidden in both apps, so the header band, filter shell, toolbar and pagination are compared at the default thresholds (0.0000–0.0003). The related cards' prices (GBP against EUR) are hidden in both apps. Product and product-variants share one limit, 0.08, for one cause (390 only: the headless specification table scrolls sideways, and its thumbnail items are 9px taller).
- **Final review fix wave.**
  - **Account on phones.** Below 40rem the header bar hides its account icon, and nothing replaced it (the old comment's "reachable from the cart and checkout pages" was false). A new extension point, `layout/mobile_nav_actions.html.twig` (empty in `helse`, the account link in `helse_commerce`), puts the same `IS_AUTHENTICATED_REMEMBERED`-switched link (login, or the order list once signed in) in the mobile slide-over's foot, above the language switcher. Template tests in CommerceChromeTest; checked at 390 and 1440 with Playwright.
  - **Catalog root guards.** The cart's empty state and summary built "Continue shopping" from `ibexa_url(ibexa_get_product_catalog_root())`, which fails on a null root; both now go home without one (CartTest).
  - **Recommendation previews resolve `code` only.** `pim_block_preview` also tried an item's `name` as a product code; a name is a display name, so a name-only item is now always the tile (CommerceBlocksTest).
- **Stale notes cleared.** The `pages.mjs` home comment (measured 0.106–0.144 since Task 6) and `docs/dev-environment.md` (the product collection is compared, no longer hidden).

## Live verification on v6d (things earlier tasks could only unit-test)
- **One real order** through the Helse checkout, as a guest, bank transfer: summary → "Place order" → confirmation. **Order `548bb802-2ce2-4d40-9e20-8c0c83b7eddb`** (`ibexa_order` id 9, status `pending`, 2026-10-27 07:46 UTC, 1 × `SOAP287859`, e-mail `phase4-order@helse.test`). The confirmation page said "Your order 548bb802-… has been placed and is being processed." and linked to the catalog; no console error, no 4xx/5xx. The address form requires a tax ID on v6d. Cancel it in the back office if it gets in the way.
- **Commerce flows** (`commerce.spec.mjs`, all 5 passing with the logins set): add to cart → mini cart 1; +1 → line subtotal changes (the stock mini cart counts lines, so it stays 1); remove → empty state; guest checkout to the summary; a corporate member's order list → detail 200 with lines; a storefront customer saves and unsaves on `site` (logins read at runtime from the vendor migrations named in `docs/dev-environment.md`).
- **Catalog filter oddity from Task 8** ("Vitamins + Skin care gave 4, Skin care alone 10"): not reproducible and not a Helse bug. The same GET query gives Vitamins 4, Skin care 10, both 14 (the union), whether submitted by `curl`, by two clicks waiting for each reload, or by two quick clicks (the second click lands in the same submission). The form is the stock `product_list` form and the counts come from the stock search, so stock templates return the same. The 4 seen in Task 8 is the Vitamins-only result: most likely the count was read after the first click's reload, or the second click came during a pending submission (the latch then drops it; deferred minor "pill click after price edit lost").
- **Specification order** differs from headless on purpose: Helse lists attributes in the product type's definition order, headless in the order the REST product returns them (Luminous Face Cream: Skin concern, Ingredient, Volume against Volume, Skin concern, Ingredient). Within the parity threshold.

## State on the dev instance (v6d)
- http://127.0.0.1:8000, `APP_ENV=prod` → `php bin/console cache:clear --env=prod`; assets rebuilt with `configName=ibexa yarn ibexa:dev` after the Task 14 SCSS changes; `public/variables.scss` is the Helse file again after the teal a11y run.
- **Orders:** one new order, `548bb802-2ce2-4d40-9e20-8c0c83b7eddb` (id 9, pending; see above). No other order was placed (the commerce checkout test stops on the summary).
- **Carts:** every guest flow leaves an anonymous cart (stock behaviour; `GET /cart` creates one too) and the checkout tests leave checkouts in closed sessions (session state, no table). After Task 14 `ibexa_cart` holds 6 rows and `ibexa_order` 9, the same carts as before the task plus the one order.
- **Wish list:** the customer test leaves the test customer's default wish list (`ibexa_shopping_list` id 5, owner 88, 0 entries): the first save creates it, and the storefront cannot delete a default list through REST. Earlier tasks removed such rows with SQL (Task 12, Task 12b); this one is left as normal user state.
- Headless app: started for the e2e run on :5173 (`CMS_BASE_URL=http://127.0.0.1:8000 NEXT_PUBLIC_PB_ORIGIN=http://127.0.0.1:8000 npm run dev`) and stopped afterwards.
- No v6d file was changed in Task 14 (no vendor patch, no config); the dist routes and `design_helse.yaml` on v6d match the package.

## Rulings to carry forward
The SDD ledger (`.superpowers/sdd/2026-10-26-design-helse-phase-4-catalog-storefront/progress.md`) is **not committed** (`.superpowers/` is git-ignored), so every Phase 4 ruling is repeated here, with the cost if it is wrong.

**Process**
- **Branch.** Phase 4 is on the new branch `phase-4-catalog-storefront` (from `main` d575bfe), not on `main` as Phases 1–3 were: the workflow does not implement on `main` without consent. Cost if wrong: trivial, fast-forward `main`.
- **P1.** Fixture entries no task named were assigned to the task owning their area (product → T4; layout, components, user menu, CSRF → T7; discount → T7) and shipped there as Helse rewrites keeping the hooks, because the spec's goal is that every product and storefront surface renders through Helse and T14 requires `PENDING` empty. Cost: a few extra thin templates.
- **P2.** "In Chrome" verification steps may be a scripted Playwright check (`channel: 'chrome'`) against v6d. Same evidence, scriptable.

**Plumbing, fixture and data layer**
- **`Cache-Control: private` without ESI (T1).** The pagelayout renders the stock `CSRF-Token` meta tag through the stock uncached `DisabledCacheController` ESI fragment, as the constraints require. v6d has no ESI surrogate, so the fragment renders inline, `csrf_token()` starts a session, and every Helse page answers `Cache-Control: private` with a session cookie (`/en/` was `public, s-maxage=86400` before Phase 4). Stock storefront pages behave the same; behind Varnish/Fastly or Symfony HttpCache with ESI the page stays public. Cost: Phase 4 pages are uncacheable without ESI; the alternative is a JS-fetched CSRF token. `commerce_foot` reads `app.flashes` only when there is a previous session, so flashes alone never make a page private.
- **`storefront/layout` is not in the hook fixture (T1).** Helse's copy is a bridge, not a rewrite; its JS-relevant hooks live in `layout/commerce_foot.html.twig` and are pinned by `PagelayoutTest` (also in the themes README). Cost: a stock layout hook missed; the commerce e2e flows would catch it.
- **The 12 unnamed fixture keys (T1).** T4 took `storefront/product`, `storefront/product_card`, `storefront/product_assets`, `storefront/component/{product_view,product_assets,product_attributes}` and `product_catalog/field_type/product`; T7 took `component/discount_badge`, `storefront/component/{region_switcher,user_avatar,user_menu}` and `storefront/csrf_token`. The placeholder's real logical name is `storefront/component/image_placeholder.svg.twig` (the plan said `….svg.html.twig`). Cost: extra thin templates.
- **`helse_product_variants` takes a mixed `$selectedCode` (T2):** an array (`?variant[]=x`) means the default variant instead of a type error, so a garbage `?variant=` never errors in Helse. Cost: signature drift from the plan, harmless.
- **`ibexa/product-catalog` in `require-dev` only (T2).** `composer update` fails on v6d's lock (doctrine/dbal ^4.4 required against 3.10 locked), so only `composer.json` `require-dev` changed; the package is already in `vendor/` through prototype-base. Cost: a fresh install resolves another product-catalog head.
- **Garbage `?variant=` on storefront installs (T4)** → 404 (`bogus`) or 400 (`variant[]`) from the stock `VariantResolver` before any template runs; accepted as upstream behaviour (upstream 5), the template fallback still covers non-storefront rendering. Cost: Review Focus 1's garbage-variant case is unmet on storefront installs without a view-config change.
- **`is_disabled: false` from `helse/` (T4).** Twig resolves functions at compile time, so `ibexa_can_be_added_to_cart()` cannot appear in `helse/` even behind a guard; the `helse_commerce` add-to-cart computes it, as stock does. Cost: none now (T7 landed).
- **`_product-gallery.scss` (T5)**, not the plan's `_gallery.scss`, which is the Phase 3 Page Builder gallery block. Cost: none.
- **`listing-grid--cols-3` (T6)**, the class `listing_grid` emits; the plan's `listing-grid--3` was shorthand. Cost: none.

**Storefront pages**
- **`helse.saved_list` referenced before it existed (T7).** `_saved_list_link` named the route from T7 on and T13 added it; transient within the branch, v6d unaffected. Cost: none now.
- **Price slider only with bounds (T8).** The two-thumb slider enhances the two inputs only when `price_bounds` is supplied; the stock variables have none, so on v6d the price filter is two inputs. Cost: no slider on v6d.
- **Price filter kept although it 500s on Legacy search (T8)** (upstream 6). Cost: a visible control errors on Legacy-search installs.
- **10 extra `filter.*` keys (T8)** in the headless namespace the constraints already reuse; listed in `translations-needing-review.md`. Cost: key churn.
- **Cart lines printed server-side (T9)**, since Review Focus 5 wants lines without JS; `/en/cart` is `Cache-Control: private` (session-backed) and stock already prints the cart identifier. Cost: a proxy misconfigured to cache session responses would leak a cart, the same exposure as stock.
- **`CartExtension` uses the cart bundle's internal `CartSummaryFactory` (T9):** no public API gives totals for a plain cart; it loads only when the cart bundle is there. Cost: breaks on a cart bundle refactor.
- **Two pay labels (T10):** stock `pay_button_label` maps to `checkout.placeOrder` (offline) and `checkout.orderAndPay` (online). Cost: one extra key.
- **Notice-card JS on checkout pages too (T10)**, for the dismissable checkout warnings (the themes README says so). Cost: one extra script.
- **Anonymous order list = sign-in state (T11)** (upstream 1). Cost: none.
- **Buyer order detail (T11).** The stock `DetailController` passes `shipment` and `payment` as null for corporate members (`findShipments` / `findPayments` filter by `shipment/view` and `payment/view`; the Member role has limited `shipment/view` and no `payment/view`), although every seeded order has one of each. The panel is covered by template tests only; the e2e asserts the detail answers 200 with its lines. Tracking numbers are read from the shipment context key `tracking_number` (a Helse choice; there is no stock field). Cost: a panel bug unseen live.
- **Customer chrome (T12 → T12b).** Every Helse page answered 500 for a `users/customers/*` login (`ibexa.rootLocation` throws when the user cannot read the root); fixed in the extra task 12b with `helse_root_location()` / `helse_root_name()` (root loaded with `sudo`, so the chrome is the same for every visitor). Cost: one extra commit touching Phase 1–3 chrome.
- **Bare Save pill on cards and the product page (T12)**, its state from the stock JS service in the browser; the list-chooser popup only on private account pages (caching constraint). Cost: no list chooser on cards.
- **Customer siteaccess limits (T12b).** On v6d the Storefront User role has `user/login` only for siteaccess `site`; a customer gets a (Helse) 403 on every `en` page and on `/site/` itself (the role cannot read root 136). The customer e2e checks run on `/site/…`. Cost: customer coverage limited to `site`.
- **`/site/login` (T12b).** `storefront_group.security.login_template` is `@ibexadesign/user/login.html.twig`, which exists only in prototype `base` (not in the Helse design list), so `/site/login` renders the Helse "Not designed yet" fallback; the e2e posts the stock fields to `/site/login_check`. Phase 5. Cost: none for Phase 4.
- **Saved-list empty CTA goes home (T13)**: without the storefront there is no catalog route. Cost: the CTA goes home, not to a catalog.

**Task 14**
- **Contrast fixes depart from headless colours** (four places, see "Fixed along the way"): the a11y gate wins over pixel parity. Cost: a small colour drift.
- **Catalog parity masks the product grid in both apps** (different products per slot: stock sort and per-page limit against headless's 12 by name) and the filter groups (each app's filter configuration), and compares the rest at the default thresholds; the brief's verbatim `twigPath` is kept. Card visuals stay covered by the home collection, the related cards and the styleguide. Cost: grid layout drift on the catalog is not caught by parity.
- **Demo user names are not in committed docs**: docs point at the vendor migration files (credentials constraint). Cost: slightly less convenient docs.

## Upstream findings (storefront, product catalog, prototype packages, instance data)
1. **Anonymous `GET /<sa>/user/order` answers 200** (storefront `ibexa.storefront.order.list`). The stock controller queries orders owned by the current user, which for a visitor is the shared anonymous user, so the stock template would list every guest checkout's orders. Security-relevant: the route should require a login. Helse prints a sign-in state and never asks for orders anonymously. (`/user/order/{id}` already redirects to login.) (T11)
2. **Missing stock templates referenced by configuration:** `storefront/quick_order_form_fields` (named by inventory A §2 form themes; exists nowhere, so it is not a gate row; Helse ships `cart/component/quick_order/quick_order_form_fields.html.twig`, T1/T9); `recommendation/product_from_catalog` (the `recommendation.product` view, prototype-design-base; no theme has it; `FallbackLoader::PATH_ALIASES` maps it to `card/product`, T1); the `user_settings_*` / `user_settings.templates.list` (`@IbexaUser`, `bundle` in the gate), `user_registration.templates.form` and `user_change_password.templates.form` (missing) templates (Phase 5).
3. **`personalized` block by bundle path.** ibexa/personalization defines the block's view as `@IbexaPersonalization/blocks/personalized.html.twig`, which the design engine cannot override; Helse repoints it in `design_helse.yaml` (T6).
4. **The stock storefront layout is extended by bundle path.** `checkout/layout` extends `@IbexaStorefront/…/storefront/layout.html.twig`, not `@ibexadesign/storefront/layout.html.twig`, so a design cannot slot its own layout under the stock checkout; Helse rewrites `checkout/layout` (the hook fixture generator does not merge a bundle-path parent that is another template, T1).
5. **`?variant=` garbage** → 404 (`?variant=bogus`) or 400 (`?variant[]=x`) from the storefront `ViewController`'s `VariantResolver` before any template runs (T4).
6. **Price filter with the Legacy search engine** → 500 for any `min_price`/`max_price`: product-catalog has no Legacy handler for the `BasePrice` criterion (Solr and Elasticsearch only); stock templates do the same (T8).
7. **Personalization** blocks are untested against a configured Personalization service (v6d has none); the `personalized` attribute list is passed through unverified (T6).
8. **v6d data:** no product without an image or stock, variants priced only through the base (no live no-price variant), seeded orders with `billing_address: []` (T11), `en` shows GBP while headless shows EUR (product page price hidden in parity).
9. **Shopping list "add all to cart" has no CSRF token.** The stock storefront posts `ibexa.storefront.shopping_list.add_to_cart` from a plain form with no token, and Helse keeps parity (`helse_commerce/shopping_list/view.html.twig`, the "Add all to cart" form): a cross-site form could add a signed-in customer's list to their cart. Fix upstream (a token on the form and a check in the controller); Helse can add the field once the controller checks it.
10. Still open from Phase 3: the language switcher links (prototype-base `LanguageSwitcherExtension`), `content_view.teaser.default` typo (prototype-design-creamy), banner block `loadContent()` throwing, the stock `user` profile block's public fragment, Qualifio without Engage, v6d `DATABASE_URL`, anonymous `base.search` redirect, and the Phase 1–2 items listed there.

## Rows still missing (coverage matrix, `--siteaccess=en`, Task 14)
Totals: helse 176 · stock 10 · bundle 2 · library 10 · alias 47 · missing 2. The full run exits 1 on these (expected); both scoped Phase 4 gates exit 0.
- **Phase 5 — security and user settings.** `security.login_template` (`bundle`; on macOS through a case-insensitive match of `@ibexadesign/security/login.html.twig`), `user_settings.templates.list` (`bundle`, `@IbexaUser`), `user_registration.templates.form` and `user_change_password.templates.form` (`missing`).
- **Phase 5 — portal.** The corporate portal (`portal` design) and the `orders` / `sales_rep` blocks are outside the `en` scoped gate (`--except='dashboard*,*orders*,*sales_rep*'`).
- **Kept.** `stock`: other bundles' field templates (address, matrix, taxonomy, customer group, measurement, SEO, DAM preview), `richtext.custom_tag.seenthis`; `library`: field template libraries, the kept defaults, the Form Builder content name, the upstream teaser typo.
- Every product row is `helse` (12) or `alias` (12).

## What Phase 5 needs
- **Security and user pages.** Login (`user/login.html.twig` for `security.login_template`, so `/site/login` and `/en/login` are designed), registration, forgot and change password, user settings (`user_settings_*`), the user profile edit. The header already links to `login`.
- **Corporate portal.** The `portal` design, the customer portal pages and the `orders` / `sales_rep` blocks.
- **Site Factory** designs.
- **Experience-only catalog listing.** Without the storefront there is no catalog page (the listing controller is the storefront's); a Helse listing for Experience installs.
- **`content_card` resolved mode** for block contexts (the remaining home `main` diff, Phase 3 handoff).
- **R10**, and the language switcher upstream fix.

Early in Phase 5 (small, decided by the final Phase 4 review):
- Make `helse_has_wishlist()` require the storefront (today it only checks the shopping list bundle; T3 deferral).
- Consolidate the duplicated product type label fallback (`components/product_card`, `components/product_hero`, `SavedListProductsController`) and the `DiscountStamp` original-price logic (`ProductExtension`, `CartExtension`).
- Decide ESI vs a JS-fetched CSRF token (the `Cache-Control: private` ruling above).
- Decide whether `/user/order` gets an upstream fix (upstream 1) and whether pages need to stay public without ESI (the CSRF ruling).

## Step 6 verification (Task 14)

Run on 2026-10-27 from the repository root and on v6d (`APP_ENV=prod`), after `cache:clear --env=prod` and `configName=ibexa yarn ibexa:dev`.

| Check | Result |
|---|---|
| `vendor/bin/phpunit` | `OK (1428 tests, 5989 assertions)` |
| `npm test` | `tests 240 · pass 240 · fail 0` |
| `npm run lint:scss` | exit 0, no problems |
| `php bin/console helse:check:translations` | `[OK] Every key exists in all locales.` |
| `php bin/console helse:lint:raw-text` | `[OK] No literal UI text in 327 templates.` |
| `helse:check:templates --siteaccess=en --only=storefront --strict` | exit 0 · `helse: 23, stock: 0, bundle: 0, library: 0, alias: 0, missing: 0` (every row `helse`) |
| `helse:check:templates --siteaccess=en --only=content_view,block,layout,field_templates,richtext --except='dashboard*,*orders*,*sales_rep*'` | exit 0 · `helse: 147, stock: 8, bundle: 0, library: 7, alias: 47, missing: 0`; product rows: 12 `helse`, 12 `alias` |
| `helse:check:templates --siteaccess=en --report=docs/coverage-matrix.md` (unscoped) | exit 1 as expected · `helse: 176, stock: 10, bundle: 2, library: 10, alias: 47, missing: 2` (the Phase 5 rows above) |
| `HELSE_V6D_DIR=/Users/kamil/Work/PoC/v6d npm run test:e2e` (logins exported for the run only) | **147 passed, 12 skipped, 0 failed** (4.8 min); smoke crawled 200 URLs (285 discovered) from 3 siteaccess homes and the three catalogs |

Per project (the skips: parity `form` and `search`, 4 runs each; a11y and teal `search-results`, light and dark — the documented upstream blocks):

| project | passed | skipped | failed |
|---|---:|---:|---:|
| parity | 68 | 8 | 0 |
| smoke | 4 | 0 | 0 |
| nojs | 10 | 0 | 0 |
| a11y | 30 | 2 | 0 |
| commerce | 5 | 0 | 0 |
| a11y-teal | 30 | 2 | 0 |

| page | header (max) | footer (max) | main (min–max) |
|---|---:|---:|---:|
| about-us | 0.0000 | 0.0140 | 0.1623–0.4221 |
| article | 0.0000 | 0.0000 | 0.0000–0.0011 |
| blog | 0.0000 | 0.0000 | 0.0020–0.0057 |
| blog-post | 0.0000 | 0.0092 | 0.0989–0.1943 |
| careers | 0.0000 | 0.0024 | 0.2270–0.2943 |
| home | 0.0000 | 0.0011 | 0.1058–0.1442 |
| job-post | 0.0000 | 0.0000 | 0.0047–0.0111 |
| news | 0.0000 | 0.0000 | 0.0015–0.0028 |
| news-article | 0.0000 | 0.0000 | 0.0042–0.0071 |
| not-found | 0.0000 | 0.0000 | 0.0000–0.0008 |
| person | 0.0000 | 0.0000 | 0.0005–0.0012 |
| product | 0.0000 | 0.0033 | 0.0135–0.0593 |
| product-variants | 0.0000 | 0.0072 | 0.0167–0.0763 |
| products | 0.0000 | 0.0000 | 0.0000–0.0003 |
| store | 0.0000 | 0.0000 | 0.0104–0.0196 |
| stores | 0.0000 | 0.0000 | 0.0003–0.0011 |
| team | 0.0000 | 0.0000 | 0.0006–0.0015 |

Per-page parity (worst of 390×844 and 1440×900, light and dark; limits and their measured causes are in `tests/e2e/pages.mjs`: chrome 0.02, `main` 0.03 unless raised — home 0.16, about-us 0.45, blog-post 0.21, careers 0.31, product 0.08, product-variants 0.08; products at the defaults). The product, product-variants and products rows were re-measured in fix round 1 after the catalog masks and the related-price hides (whole parity project: 68 passed, 8 skipped). Every header is 0.0000: the storefront header actions are hidden on Twig and the saved-products link in headless.

## Phase 4 backlog (every `minor (deferred)` from the SDD ledger, grouped)

### Plumbing, gate and tests
- `FallbackLoader::PATH_ALIASES` fall-through now applies to every alias (teaser, image, wide): an untested contract change. (T1)
- The `storefront/layout` body-class trick sits inside `header_styles_custom`. (T1)
- The fixture generator's `data-*` regex also scans comments and strings and may over-collect. (T1)
- `STOREFRONT_TEMPLATES` duplicates the generator's `IN_SCOPE`: add a drift test. (T1)
- ~~`docs/coverage-matrix.md` not regenerated~~ — regenerated in Task 14. (T1)
- `class_alias` of `DiscountStamp` in ProductExtensionTest and a second stub in CartExtensionTest leak process-wide. (T2, T10)
- Missing tests: a variant base with no priced variant, a one-variant base's summary price (T2); stock-left tests assert the key, not the `%count%` value (T3); ambiguous summed `substr_count` in the non-product fallback test (T4); no RED for the gallery JS, the Esc test exercises the polyfill (T5); no RED evidence for the blocks (T6); a JS test name over-promises (T8); weak `order.empty` substring checks, no test for a missing `tracking_number` (T11); `assert.ok(win)` no-op (T12); the zero-shipping branch (T10).
- `helse_root_location` guard regex misses `attribute(ibexa, 'rootLocation')`; the root-name memo is keyed by root id only, not languages (theoretical). (T12b)
- ~~`helse_root_location` not memoised~~ (memoised in the T12b fix round); ~~inventory doc line 1237 stale~~ (refreshed in the T12b fix round). ~~`bookmark-filled` icon unused~~ (used by the saved-list toggle since T13). (T3, T12b)
- Styleguide: the storefront parts are static copies of the `helse_commerce` markup and can drift from it; the `no_image` sample looks like every other card (no sample has an image); `_checkout.scss` carries a selector only the styleguide needs. (T14)
- e2e: the headless catalog grid selector (`main p.mb-8 + [class*="lg:grid-cols-3"]`) also matches the headless search page, whose parity is skipped today; scope it if search parity is turned on. (T14)
- `docs/dev/phase-4-inventory.md` still names the demo users: public vendor demo usernames with no passwords, kept on purpose as research data (committed docs elsewhere point at the migration files). (T14)
- e2e: the a11y wish-list target signs in and overlaps the commerce project's customer test; the product pages' 0.08 cause (the headless table's `min-w-[24rem]`) could be met halfway by a matching minimum width; this handoff summarises command outputs instead of pasting them whole. (T14)

### Product data
- Stacked discounts take the last `DiscountStamp` original (product-catalog uses the first); the original-price logic is duplicated in `CartExtension` and `ProductExtension`. (T2, T10)
- Variant prices are resolved twice (variants, summary, related): cache per call. The storefront card runs an extra `onlyVariant` query per card with `variantCount` 0. (T2, T4)
- Related products may come back short when the search returns variants; its `catch (\Exception)` swallows errors without a log. (T2)
- Discriminator names are recovered by splitting `' / '`: expose them on `VariantSet`. (T4)
- `CartExtension::lines` iterates outside its `try` (safe for today's array inputs); an `originalPrice` failure drops the whole line. (T10)

### Product views, page and gallery
- `product_inline` embed reads `product.content`, so a variant code renders unlinked: use `summary.content`. (T3)
- The card eyebrow falls back to the humanised type identifier (English) instead of `eyebrow.productDefault` (R1-adjacent). (T3)
- `helse_has_wishlist()` is independent of `helse_has_storefront()`. (T3)
- Dead hooks-map keys (thumbnails, control, colour preview) satisfy the contract test only textually; the discount-badge hook sits on the price row; the storefront card's "View details" reuses `fallback.read_more`. (T4)
- Gallery: a local `$_ease` redeclared (repo pattern), a raw white/black scrim, a per-gallery document `keydown` listener never removed. (T5)
- `personalized` passes an extra `name` attribute compared with stock. (T6)

### Header, chrome and shared components
- The account / sign-in link is hidden below 40rem with no mobile-nav alternative (the final review should decide). (T7)
- `tucked_menu` puts a `disabled` attribute on an `<a>`; the popup menu's current item span lacks the `__link` hook; the region switcher prints the machine identifier as its label (R1-adjacent). (T7)
- `image_placeholder.svg` has hard-coded hex colours (light in dark mode). (T7)
- The stock `storefront-before/after-*` twig component groups are not rendered on the mini cart and add to cart (extension points dropped). (T7)
- A global print rule hides every header and footer. (T13)

### Catalog
- The Helse price widget drops the currency child (`setRendered`): verify on Solr/Elasticsearch that a missing currency is fine. (T8)
- The collapse toggle is dead without JS; a saved-collapsed shell animates on load; a pill click after a price edit is lost; a dead `search` block comment. (T8)
- Phase 2 `choice_widget_collapsed` always adds an empty option (affects the cart and checkout forms). (T8)

### Cart and checkout
- Clear cart is shown when the cart JS failed; `services_cart.yaml` references an internal service id; the upload size is parsed in Twig; a "fades" comment without a transition. (T9)
- Confirm Helse renders the stock `are_discounts_valid` invalid-discount notice in the price summary; the summary step has no `quick_summary` (stock has); unused `*_method_form_options` include args. (T10)

### Orders and shopping lists
- The anonymous order list shows "No orders yet" and "Orders (0)" over the sign-in text: use a sign-in heading key. (T11)
- The VAT rate is glued with `%` (locale typography): use a translated key. (T11)
- The order filter pill row hides its scrollbar. (T11)
- `shopping-list-save.js` is silent on non-406 errors; the pill trusts the first page of lists; the no-price cell is only an `aria-hidden` dash; the default list row is pinned across pages (stock). (T12)

### Saved list
- CSV formula injection is not neutralised (headless does the same); a raw invisible BOM character in the source; unresolvable codes stay (header and page counts disagree, refetch); shared mode with nothing resolved shows a bare toolbar; the merge dedupe has a side effect in the filter. (T13)

## How Phase 4 was run (reuse for Phase 5)
As Phases 2–3: superpowers:writing-plans → superpowers:subagent-driven-development with the SDD ledger, a pre-flight scan of task pairs (rulings P1, P2), one implementer per task, a task review after each, fix rounds, controller rulings with a "cost if wrong", deferred minors collected per task (above). One extra task (12b) was added by the controller when Task 12 found that customer logins crashed every Helse page. Briefs carried the global constraints of Phases 1–3 plus the Phase 4 ones (theme placement, storefront JS, hook contract, meta tags, caching, credentials from the environment), and every live check used a scripted Playwright run with `channel: 'chrome'` (Ruling P2), with demo logins read at runtime from the vendor migrations and never written to a file.
