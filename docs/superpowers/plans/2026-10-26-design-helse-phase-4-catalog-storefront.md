# design-helse Phase 4 (Catalog and storefront) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Every product and storefront surface on the Helse site renders through a designed Helse template:
- product views and product cards;
- the product page (gallery, variants, availability, price);
- the catalog listing with filters;
- the commerce and personalization Page Builder blocks;
- header cart and wish list;
- the cart and quick order;
- checkout (every step);
- order history and order detail (with its shipment and payment panel);
- shopping lists;
- the localStorage saved list, used only when the wish list bundle is missing.

Surfaces that headless has match it. The rest are new designs from the same tokens.

**Architecture:**
- **Experience surfaces live in `helse`.** These are the surfaces that work without the storefront: product views, the product page, product card, commerce/personalization blocks, rich text product embeds and the saved-list fallback. Anything they show from the storefront (add to cart, wish list) is guarded by `helse_has_storefront()` / `helse_has_wishlist()`.
- **Storefront-only templates live in `helse_commerce`.** These are full rewrites of the stock storefront paths. They extend the Helse pagelayout and keep the stock **JS hook contract**: the hook classes, `data-*` templates and element ids that the storefront's own JavaScript boots from. That JavaScript is loaded from the storefront Encore build; the storefront CSS is not loaded.
- **Product data reaches templates through one small PHP layer**, `ProductExtension`. It resolves summaries, variants, images and related products, and formats prices in PHP. Templates therefore never do price arithmetic, and cards can be rendered with plain sample data in the styleguide and in tests.

**Tech Stack:** As Phase 3. PHP 8.3+, Symfony 7.4, Ibexa DXP 6.0.x-dev, Twig 3, Encore + Sass, vanilla ES modules, PHPUnit, `node:test` + jsdom, Playwright (`channel: 'chrome'`). New this phase:
- `ibexa/product-catalog` as a dev dependency (`require-dev`); it is already in `vendor/` through prototype-base;
- the storefront Encore build (`storefront`), which v6d already compiles.

**Spec:** `docs/superpowers/specs/2026-10-23-design-helse-design.md`. Read with:
- `docs/superpowers/handoff/2026-10-26-phase-3-handoff.md`: state after Phase 3, upstream findings, "What Phase 4 needs";
- **`docs/dev/phase-4-inventory.md`**, which every task cites:
  - Part A: stock storefront templates with their variables and JS hooks, config, the checkout workflow and the JS entries;
  - Part B: headless product components with their exact classes and states, the saved list and the i18n keys;
  - Part C: v6d data, routes and example product codes;
  - Part D: design-helse internals;
- `docs/dev/phase-4-storefront-scan.txt`: per-template refs and hooks;
- `docs/coverage-matrix.md`.

## Global Constraints

The Global Constraints of Phases 1–3 still apply in full:
- Ruling R1: no raw UI text. Every key is in all 10 catalogues, and headless key names are used verbatim.
- The v6d rules: no composer; copy dist config by hand; `cache:clear --env=prod`; `configName=ibexa yarn ibexa:dev`; block definitions also need `cache:pool:clear cache.tagaware.filesystem cache.app --env=prod`.
- `git -C <repo>`; no cross-bundle `extends`; templates are referenced only as `@ibexadesign/…`.
- The motion values; headless is the visual truth; the editor hooks and `helse_block_style()` for blocks.

Phase 4 adds the following.

- **Scope.** In scope: the Goal list. Out of scope:
  - Login, registration, password and user settings pages (Phase 5). The header links to login, but the page itself stays as it is.
  - The corporate portal (`portal` design) and the `orders` / `sales_rep` blocks (Phase 5).
  - Site Factory designs (Phase 5).
  - A catalog listing for Experience-only installs, because the listing controller is the storefront's (Phase 5, see the ruling below).
  - The `content_card` `resolved` mode; the language switcher upstream fix; R10.
- **Theme placement (ruling).**
  - `helse` holds: `full|card|line|embed|widget/product.html.twig`, `components/product_*.html.twig`, `product_catalog/page_builder/blocks/*`, `personalization/page_builder/blocks/*`, `product_catalog/richtext/embed/*` and the saved list.
  - `helse_commerce` holds: `storefront/**`, `cart/**`, `checkout/**`, `shopping_list/**`, `order_management/**`, `address/field_type/content_edit_form/address_country_form.html.twig`, and the `layout/header_actions.html.twig` override.
  - In `helse/`, every storefront route, storefront Twig function, `@ibexadesign/{storefront,cart,checkout,shopping_list}/…` include, or `ibexa-store-*` / `ibexa-crt-*` / `ibexa-sl-*` class sits inside `{% if helse_has_storefront() %}` or `{% if helse_has_wishlist() %}`. `NoStorefrontReferencesTest` enforces this.
  - Cost if wrong: an Experience-only install would get a container error or a 500 on every product page.
- **Storefront JS (ruling).**
  - Storefront pages use the storefront's own JS from the `storefront` Encore build:
    - on every page when the storefront is installed: `ibexa-storefront-js`, `ibexa-storefront-cart-js`, `ibexa-storefront-shopping-list-js`;
    - only on their own pages: `ibexa-storefront-checkout-js`, `ibexa-storefront-account-js`, `ibexa-storefront-notice-card-js`.
  - Never load `ibexa-storefront-css`, `ibexa-storefront-product-list-js` or `ibexa-storefront-product-details-js`. Helse replaces filters, gallery and variant selection with `helse-js` modules.
  - Load the entries with `encore_entry_script_tags('<entry>', null, 'storefront')`.
  - Cost if wrong: option (b), reimplementing the cart, shopping list and checkout JS against REST, is weeks of work.
- **Hook contract.**
  - Every Helse rewrite of a stock storefront template keeps every hook class (`ibexa-store-*`, `ibexa-crt-*`, `ibexa-sl-*`, `ibexa-checkout*`), every `data-*` attribute name and every element `id` that the stock template and its parent chain carry. The list is `tests/fixtures/storefront-hooks.json` (Task 1).
  - Helse SCSS styles every state class the JS toggles (`--hidden`, `--collapsed`, `--open`, `--highlight`, `--active`, `--disabled`, `--in/--out`), because the storefront CSS is not loaded.
  - `data-*` item templates (cart rows, notifications, shopping-list items) are rendered by Twig and so are translated through `helse` keys.
- **Storefront meta tags.** When the storefront is installed, the pagelayout `<head>` emits `CSRF-Token`, `SiteAccess`, `UserId`, `CartIdentifier`, `ActiveCurrencyCode` and `AnonymousUserId`. Each uses the same name and the same source as the stock `storefront/layout.html.twig` (read it in Task 1). CSRF is rendered through the same uncached `DisabledCacheController` ESI fragment.
- **Commerce page layout.**
  - Helse commerce pages extend `@ibexadesign/pagelayout.html.twig`, directly or through Helse's own `storefront/layout.html.twig`, `storefront/account_layout.html.twig` and `checkout/layout.html.twig`.
  - Helse's `storefront/layout.html.twig` bridges the stock block names (`content`, `stylesheets`, `javascripts`, `body_class`) onto the pagelayout's, so any stock storefront page Helse does not rewrite still renders in Helse chrome.
- **Products.**
  - Product URLs are the product content's URL alias (`ibexa_path(content)`, `/en/product-catalog/<slug>`). A variant links to its base product's page with `?variant=<code>`. Never build `/products/{code}`.
  - **Prices** are formatted in PHP by the service behind `ibexa_format_price`, in the active currency, exactly as product-catalog's `ibexa_get_product_price` resolves them. A missing price omits the price line: never `0`, `NaN` or an empty currency.
  - **Availability state** (headless `lib/availability.ts`):
    - no availability → none (no badge);
    - not available, or finite stock 0 → `out`;
    - finite stock ≤ **10** → `low`;
    - else `in`.
  - **Variants.** A base product whose type has a discriminator and which has ≥ 2 variants shows a selector.
    - The selected variant is `?variant=<code>` when that code belongs to the product, else the lowest-priced variant (ties: the first by code).
    - Its price and availability replace the base's.
- **Product grid.**
  - Listing, catalog, product collection and saved list: 1 column, 2 from 40rem, 3 from 64rem, gap 1.5rem (`listing-grid` with `columns: 3`).
  - Related products: 4 columns from 64rem.
  - Cards reveal with the Phase 2 stagger.
- **Tokens.** Add `--warning-500` (headless uses Tailwind `amber-500`, `#f59e0b`, in both themes) to `tokens/_raw.scss`, with a semantic `--warning` that is the same in dark. It is used only for the `low` stock dot. Radii are the Phase 1 tokens (`--radius-xl` is 1.75rem, as headless).
- **Order, shipment and payment status colours.** Status badges map each status identifier to a Helse tone class: `pending`/`processing` → accent, `completed`/`delivered`/`paid` → success, `cancelled`/`failed` → danger, anything else → neutral. Never print the `ibexa_*_status_primary_color()` hex values: token discipline wins over the stock look.
- **Translations.**
  - Commerce keys from headless are reused verbatim (inventory B §4: `product.*`, `products.*`, `filter.*`, `savedList.*`, `share.*`, `export.*`, `producttype.*`, `count.products`, `count.savedItems`). Plurals use the existing `%count% x|%count% xs` form.
  - New storefront keys go under `cart.*`, `checkout.*`, `order.*`, `shoppingList.*`, `account.*` and `currency.*`, in all 10 catalogues, and are listed in `docs/translations-needing-review.md`.
  - Checkout step labels come from `checkout.step.<transition>` keys, not from the workflow metadata (`ibexa_checkout` domain).
- **Caching.**
  - Nothing user-specific is printed into cacheable page HTML, except what the stock storefront layout prints the same way (the meta tags above). That excludes cart counts, wish list membership and user names.
  - The mini cart count renders `0` and is filled by the cart JS. Account links switch between `login` and the order list on `is_granted('IS_AUTHENTICATED_REMEMBERED')`, as the stock user menu does.
- **Credentials.** Never commit a password. e2e reads `HELSE_E2E_CUSTOMER`, `HELSE_E2E_CUSTOMER_PASSWORD` (a `users/customers/*` login) and `HELSE_E2E_BUYER`, `HELSE_E2E_BUYER_PASSWORD` (a corporate member who owns seeded orders). `docs/dev-environment.md` names the vendor migration files that hold the demo values (inventory C §3).
- **v6d data** (inventory C):
  - simple product `SOAP287859` / `CRM437615348` (`/en/product-catalog/luminous-face-cream`);
  - variants and a 4-image gallery `VIT13649130` (`/en/product-catalog/40-plus-multi-vitamins-for-men`);
  - variants with one image `VIT1273698`;
  - virtual product `COABEA12`;
  - variants with no price: `VIT1987612-2`, `VIT9298422-2`.

  No product lacks an image or stock: those states are covered by unit tests and the styleguide. Checkout state lives in the PHP session. A `GET /cart` creates an anonymous cart (stock behaviour).

## Review Focus

1. **Product data with holes.** Each of these renders without an error and without an empty element:
   - a variant with no price;
   - a product with no image or no availability;
   - a base product with exactly one variant;
   - a product in a `product_collection` that was deleted or unpublished;
   - `?variant=` set to a code from another product, or to garbage.

   The price line or badge is left out, the image placeholder shows, and the default variant is selected. Pinned in Task 2 (`ProductExtensionTest`), Task 3 (card tests), Task 4 (page tests) and Task 6 (block tests).
2. **The storefront JS still works on Helse markup.** The cart, mini cart, add to cart, coupon and shopping-list scripts find every element they need, and the state classes are styled. Pinned in Task 1 (`StorefrontHookContractTest` against the fixture, for every template Helse ships) and Task 14 (`commerce.spec.mjs`):
   - add to cart increments the mini cart;
   - changing a quantity updates the subtotal;
   - removing the last line shows the empty state;
   - a guest reaches the checkout summary.
3. **User-specific data in cached HTML.** An anonymous page never carries another visitor's cart count, wish list state or name. Account pages opened anonymously (stock answers 200 for `/user/order`) show an empty or login state, never someone's data. Pinned in Task 7 (a header test asserts the mini cart count is a literal `0` and that no user name is in the header) and Task 11 (order list with no orders).
4. **No storefront, or no wish list bundle.** With `helse_has_storefront()` false, every `helse/` product template renders with no cart button and no storefront reference, and the container still builds. With the wish list false, cards show the saved-list toggle. Pinned in Task 1 (`NoStorefrontReferencesTest` needles), Tasks 3–4 (card and page tests with both switch values) and Task 13.
5. **No JS.**
   - The catalog filters are a GET form with a submit button.
   - Variant options are links to `?variant=`.
   - The gallery shows the main image.
   - The cart page lists its lines.
   - The saved list page explains that it needs JS.

   Pinned in Task 8 (filter form test), Task 4 (variant links test) and Task 14 (`nojs.spec.mjs`: filter submit and variant link).

---

## File Structure

Paths under `src/bundle/Resources/` are shortened as in Phase 3 (`views/` = `views/themes/`, `scss/` = `public/scss/`, `js/` = `public/js/`).

```
composer.json                                         # require-dev ibexa/product-catalog (Task 2)
config/services.yaml                                  # ProductExtension, saved-list controllers (Tasks 2, 13)
config/dist/design_helse.yaml                         # personalized block repoint (Task 6)
config/dist/routes.yaml                               # helse.saved_list, helse.saved_list_products (Task 13)
src/lib/Commerce/{ProductSummary,VariantOption,VariantSet,SpecRow}.php      # Task 2
src/lib/Twig/ProductExtension.php                                            # Task 2
src/lib/Twig/FallbackLoader.php                       # PATH_ALIASES recommendation/product_from_catalog (Task 1)
src/lib/Coverage/TemplateReferenceCollector.php       # storefront.* rows (Task 1)
src/lib/Controller/{SavedListController,SavedListProductsController}.php    # Task 13
tests/tools/storefront-hooks.php                      # fixture generator, run against a v6d vendor dir (Task 1)
tests/fixtures/storefront-hooks.json                  # Task 1
views/helse/
  pagelayout.html.twig                                # guarded includes of commerce head/foot partials (Task 1)
  components/{product_card,product_price,availability_badge,product_save,variant_selector,
              product_gallery,spec_table,product_hero}.html.twig             # Tasks 3–5
  full/product.html.twig  card|line|embed|widget/product.html.twig           # Tasks 3–4
  product_catalog/richtext/embed/{product,product_inline,product_denied,product_inline_denied,
              product_not_found,product_inline_not_found}.html.twig          # Task 3
  product_catalog/page_builder/blocks/{product_collection,catalog,product_embed}.html.twig   # Task 6
  personalization/page_builder/blocks/{bestsellers,last_purchased,last_viewed,recently_added,
              dynamic_targeting,pim_block_preview,personalized}.html.twig    # Task 6
  layout/{header_actions,_saved_list_link}.html.twig  saved_list/index.html.twig            # Task 13
views/helse_commerce/
  layout/{commerce_head,commerce_foot,header_actions}.html.twig              # Tasks 1, 7
  storefront/{layout,account_layout,catalog,category,form_fields,quick_order}.html.twig
  storefront/component/**  storefront/knp_menu/**  storefront/order/**  storefront/macro/address.html.twig
  cart/**  checkout/**  shopping_list/**  order_management/component/status_badge.html.twig
  address/field_type/content_edit_form/address_country_form.html.twig
scss/tokens/_raw.scss (+ --warning-500)
scss/components/{_product-card,_product,_gallery,_filters,_price,_badge,_quantity,_cart,_checkout,
                 _account,_order,_shopping-list,_saved-list,_commerce-header,_notice,_modal,_table}.scss
js/modules/{product-gallery,quantity-stepper,catalog-filters,saved-list,saved-list-share}.js   js/helse.js
tests/php/Twig/ProductExtensionTest.php  tests/php/Twig/ProductFixtures.php
tests/php/Templates/{StorefrontHookContract,ProductCard,ProductPage,CommerceBlocks,CommerceChrome,Catalog,
                     Cart,Checkout,Orders,ShoppingList,SavedList}Test.php
tests/php/Controller/SavedListProductsControllerTest.php
tests/js/{product-gallery,quantity-stepper,catalog-filters,saved-list}.test.mjs
tests/e2e/{pages.mjs,parity.spec.mjs,smoke.spec.mjs,a11y.spec.mjs,nojs.spec.mjs,commerce.spec.mjs,playwright.config.mjs}
```

---

### Task 1: Commerce plumbing: facts, hook contract, layout bridge, meta tags, gate rows

**Files:**
- Create:
  - `tests/tools/storefront-hooks.php`, `tests/fixtures/storefront-hooks.json`;
  - `views/helse_commerce/layout/commerce_head.html.twig`, `views/helse_commerce/layout/commerce_foot.html.twig`;
  - `views/helse_commerce/storefront/layout.html.twig`;
  - `tests/php/Templates/StorefrontHookContractTest.php`.
- Modify:
  - `views/helse/pagelayout.html.twig`;
  - `src/lib/Twig/FallbackLoader.php`;
  - `src/lib/Coverage/TemplateReferenceCollector.php`, `src/lib/Command/CheckTemplatesCommand.php` (help text);
  - `tests/php/Templates/NoStorefrontReferencesTest.php`;
  - `scss/tokens/_raw.scss`, `scss/tokens/_semantic.scss`;
  - `docs/dev/phase-4-inventory.md` (a new §0 "Verified in Task 1").
- Test: `StorefrontHookContractTest`, `PagelayoutTest`, `FallbackLoaderTest`, `TemplateReferenceCollectorTest`, `CheckTemplatesCommandTest`, `NoStorefrontReferencesTest`, `tests/scss/tokens.test.mjs`

**Interfaces:**
- Produces `tests/fixtures/storefront-hooks.json`: `{ "<@ibexadesign logical name>": { "classes": [string], "data": [string], "ids": [string] } }`, one entry per in-scope stock template from inventory A §7 (every row except "Out of scope").
  - The generator `php tests/tools/storefront-hooks.php <v6d-dir>` resolves each name the way the Helse design list does. It skips `helse*` themes: first the storefront theme, then the bundle standard themes.
  - It follows each template's `extends` chain into `@Ibexa*Bundle` paths, collecting from the template and every parent.
  - Collected: class tokens matching `^ibexa-(store|crt|sl|checkout)[\w-]*$` that appear in `class="…"` or `attr.class`/`'class':` strings; `data-*` attribute names; literal `id="…"` values.
  - A name that resolves to no stock file is left out of the fixture. For example, most `<viewtype>/product` views exist only in Creamy, which is not in the design list.
  - It writes the JSON sorted, plus a `"_source"` key with the v6d `ibexa/storefront` version taken from `vendor/composer/installed.json`.
- Produces `StorefrontHookContractTest`:
  - `testShippedRewriteKeepsStockHooks` (data provider: fixture entries). For each entry Helse ships in `helse_commerce/` or `helse/`, it concatenates the source of that template and of every `@ibexadesign/…` template it includes, embeds or imports that Helse also ships (recursively). It asserts that every class, data name and id appears in that text. Entries Helse does not ship yet are skipped.
  - `testPendingIsExactlyTheUnshippedSet`: a `PENDING` const lists the names still to ship; Tasks 3–12 shrink it, and Task 14 asserts it is empty.
- Produces `@ibexadesign/storefront/layout.html.twig` (helse_commerce). It extends the pagelayout and:
  - maps `content` → `content`;
  - prints `{% block stylesheets %}{% endblock %}` inside `header_styles_custom` and `{% block javascripts %}{% endblock %}` inside `footer_scripts_custom`;
  - prints `{% block body_class %}` on nothing (it is ignored, and the comment says why).
- Produces `layout/commerce_head.html.twig`, holding the six meta tags, and `layout/commerce_foot.html.twig`, holding:
  - the notifications container (`data-notifications`, `data-template`) and the modal wrapper (`.ibexa-store-modal-wrapper`), taken from the stock layout's `notifications_wrapper` and `modals_wrapper`;
  - the three always-on storefront entries.

  The pagelayout includes them inside `{% if helse_has_storefront() %}`.
- Produces gate rows `storefront.<logical name>` for every template that storefront controllers, runtimes and form themes render by name (inventory A §2, "Controller-hardcoded" and "Form themes"; not the out-of-scope ones).
  - They are collected only when `kernel.bundles` has `IbexaStorefrontBundle` (or `IbexaShoppingListBundle` for `shopping_list/*`).
  - A template from the `storefront` or `standard` theme is `stock`; `--strict` fails it.
- Produces `FallbackLoader::PATH_ALIASES['recommendation/product_from_catalog'] = 'card/product'` (the stock config names a template that does not exist anywhere).

- [ ] **Step 1: Verify facts on v6d.** Record each in inventory §0.
  1. Which content view rule renders `/en/product-catalog/luminous-face-cream`: `full.product` or `full.product_storefront` (with the Storefront `ViewController`)? Which variables reach the template? (Temporarily dump `_context|keys` in a scratch `templates/themes/helse_commerce/full/product.html.twig`, then remove it and clear the cache.)
  2. The default currency on `en`, and what a product price prints as.
  3. The exact Twig of the six meta tags in the stock `storefront/layout.html.twig`.
  4. Whether removing v6d's empty `templates/themes/helse_commerce/` and running `cache:clear --env=prod` still gives a 500 (Phase 2 upstream 6). If it does, have the bundle extension register the app-level path only when it exists, add a test, and delete the README and dev-environment paragraphs.
- [ ] **Step 2: Generate the fixture.** Write the generator. Run `php tests/tools/storefront-hooks.php /Users/kamil/Work/PoC/v6d`. Expect the JSON to list `cart/component/maincart/maincart.html.twig` with `ibexa-crt-maincart` and `data-item-template`.
- [ ] **Step 3: Write failing tests.**
  - `StorefrontHookContractTest`, with `PENDING` = every fixture key.
  - `PagelayoutTest`: with `helse_has_storefront` true, the head has `<meta name="CSRF-Token"` (through the stubbed `render_esi`) and `name="CartIdentifier"`, and the foot has `data-notifications`. With it false, neither.
  - `FallbackLoaderTest`: `@ibexadesign/recommendation/product_from_catalog.html.twig` resolves to `card/product` once that exists, else `card/default`.
  - `TemplateReferenceCollectorTest`: with the storefront bundle, the rows include `storefront.cart/view.html.twig` and `storefront.checkout/step/summary.html.twig`; without it, no `storefront.` row.
  - `NoStorefrontReferencesTest`: add the needles `ibexa_can_be_added_to_cart`, `ibexa_storefront_`, `ibexa_checkout_`, `ibexa-store-`, `ibexa-crt-`, `ibexa-sl-`, `ibexa.storefront.` and `encore_entry_script_tags('ibexa-storefront`.
  - `tokens.test.mjs`: `--warning-500` is defined, and `--warning` is the same in dark.
- [ ] **Step 4: Run, expect FAIL.** Run `vendor/bin/phpunit --filter 'StorefrontHookContract|Pagelayout|FallbackLoader|TemplateReferenceCollector|NoStorefrontReferences' && npm test`.
- [ ] **Step 5: Implement.** Comment the layout bridge and the JS ruling for partners: why the storefront JS is loaded and its CSS is not.
- [ ] **Step 6: Run, expect PASS.** Then on v6d:
  - `curl -s http://127.0.0.1:8000/en/ | grep -c 'name="CSRF-Token"'` prints 1, and the page loads `ibexa-storefront-cart-js` and not `ibexa-storefront-css`;
  - `/en/quick-order` (not yet rewritten) renders inside `class="site-header"`;
  - `helse:check:templates --siteaccess=en --only=storefront` lists the storefront rows as `stock`.
- [ ] **Step 7: Commit** with the message `feat: commerce plumbing (storefront hook contract, layout bridge, meta tags, gate rows)`.

---

### Task 2: Product data layer (`ProductExtension`)

**Files:**
- Create:
  - `src/lib/Commerce/ProductSummary.php`, `VariantOption.php`, `VariantSet.php`, `SpecRow.php`;
  - `src/lib/Twig/ProductExtension.php`;
  - `tests/php/Twig/ProductExtensionTest.php`, `tests/php/Twig/ProductFixtures.php`.
- Modify: `composer.json` (`require-dev` `ibexa/product-catalog: ~6.0.x-dev`), `config/services.yaml`
- Test: `ProductExtensionTest`

**Interfaces:**
- `final readonly class ProductSummary`:
  - `string $code`, `string $name`, `string $typeIdentifier`;
  - `?Content $content` (the base product's content, for `ibexa_path`);
  - `?Content $image` (the image content behind the `image` asset field);
  - `?string $price` (formatted), `?string $originalPrice` (formatted, set only when a discount stamp lowers the price);
  - `bool $isFromPrice`, `int $variantCount`;
  - `?string $availability` (`in`|`low`|`out`|null), `?int $stock` (finite stock, else null).
- `final readonly class VariantOption`: `string $code`, `string $label` (the formatted discriminator value), `?string $price`, `?string $originalPrice`, `?string $availability`, `?int $stock`.
- `final readonly class VariantSet`: `string $name` (the discriminator attribute name), `list<VariantOption> $options`, `VariantOption $selected`.
- `final readonly class SpecRow`: `string $name`, `string $kind` (`bool`|`number`|`text`|`empty`), `?string $value` (formatted; for `bool`, `'1'` or `'0'`).
- `ProductExtension` Twig functions:
  - `helse_product(Content|ProductInterface|string|null $subject): ?ProductInterface`: from content, product or code. Returns null on not found, unauthorized or null.
  - `helse_product_summary(ProductInterface $product): ProductSummary`. For a variant base it uses the lowest variant price (`isFromPrice` true), the variant count and the best availability across the variants (`in` > `low` > `out`).
  - `helse_product_variants(ProductInterface $product, ?string $selectedCode = null): ?VariantSet`. Null unless the type has a discriminator and there are ≥ 2 variants. Selection follows Global Constraints.
  - `helse_product_images(ProductInterface $product): list<Content>`. Asset images (`AssetServiceInterface`, `ezcontent://<id>` URIs) that are loadable and visible, in asset order. Falls back to the `image` field's target. Empty when neither exists.
  - `helse_product_spec_rows(ProductInterface $product): list<SpecRow>`. Every attribute in definition order, formatted by the formatter behind `ibexa_format_product_attribute`.
  - `helse_related_products(ProductInterface $product, int $limit = 4): list<ProductSummary>`. Same product type, excluding this code, sorted by name ascending.
- Prices are resolved and formatted as in Global Constraints. Read product-catalog's Twig runtime for `ibexa_get_product_price` and `ibexa_format_price` and inject the same services. `originalPrice` reads the `Ibexa\Discounts\Value\Price\Stamp\DiscountStamp` only when that class exists.
- `ProductFixtures` (test helper) builds doubles of `ProductInterface`, availability, price and `ProductSummary`, so template tests in Tasks 3–13 can use `ProductFixtures::summary(['price' => '€66.00', 'availability' => 'low', 'stock' => 4])` and the like.

- [ ] **Step 1: Write failing tests** in `ProductExtensionTest`:
  - Availability:
    - infinite → `in`;
    - finite 10 → `low`, 11 → `in`;
    - 0 → `out`;
    - not available → `out`;
    - none → null.
  - A variant base with prices 31/16/59 → `isFromPrice`, price formatted from 16, `variantCount` 3.
  - The variant set:
    - `selectedCode` of another product's variant → the lowest-priced is selected;
    - `'x<script>'` → the same;
    - one variant only → null.
  - A variant with no price → `price` null, and the summary's from-price ignores it.
  - Images:
    - an asset pointing at a deleted content is dropped;
    - no assets and no image field → `[]`.
  - `helse_product('NOPE')` with a service throwing `NotFoundException` → null.
  - Spec rows: a checkbox attribute → `kind` `bool`, `value` `'1'`; an unset attribute → `empty`.
  - Related products exclude the product itself and cap at `limit`.
- [ ] **Step 2: Run, expect FAIL.** Run `vendor/bin/phpunit --filter ProductExtensionTest`.
- [ ] **Step 3: Implement.** `composer update ibexa/product-catalog` in the repo only, never on v6d. Register the services. Comment why prices are formatted in PHP: the styleguide and tests can then render cards without Money objects.
- [ ] **Step 4: Run, expect PASS.** On v6d, a scratch template (removed afterwards) printing `helse_product_summary(helse_product('VIT13649130')).price` shows the "from" price in the active currency.
- [ ] **Step 5: Commit** with the message `feat: product data layer for helse templates`.

---

### Task 3: Product card, price, availability badge, save toggle, product views and rich text embeds

**Files:**
- Create:
  - in `views/helse/`: `components/product_card.html.twig`, `components/product_price.html.twig`, `components/availability_badge.html.twig`, `components/product_save.html.twig`;
  - in `views/helse/`: `card/product.html.twig`, `line/product.html.twig`, `embed/product.html.twig`, `widget/product.html.twig`, and the six `product_catalog/richtext/embed/*.html.twig`;
  - `scss/components/_product-card.scss`, `scss/components/_price.scss`, `scss/components/_badge.scss`.
- Modify: `components/icon.html.twig` and `TokenCatalogue::ICONS` (`cart`, `user`, `plus`, `minus`, `trash`, `check`, `bookmark-filled`), the translation catalogues
- Test: `tests/php/Templates/ProductCardTest.php`, `StyleguideTest` (icons)

**Interfaces:**
- `components/product_card.html.twig` with `{summary (ProductSummary), href (optional; defaults to ibexa_path(summary.content)), variant: default|wide|rail}`. It ports headless `ProductCard.tsx` (inventory B §2a) onto the Phase 2 card shell classes:
  - the image is 4:3, or the placeholder icon;
  - the eyebrow is a `product` icon chip plus the `producttype.<id>` label;
  - the `h3` is a serif title clamped to 2 lines;
  - the meta holds the price, the "N options" pill and the availability badge.

  The save toggle is a sibling of the card link, at the top right.
- `components/product_price.html.twig` with `{price, original_price, is_from, size: card|page}`:
  - renders nothing when `price` is null;
  - `is_from` prints `product.fromPrice`;
  - `original_price` prints a `<s>` with the visually hidden `product.originalPrice` key.
- `components/availability_badge.html.twig` with `{state, stock}`: a dot plus a label (`product.inStock` / `product.stockLeft` / `product.outOfStock`). The `low` dot uses `--warning`. A null state renders nothing.
- `components/product_save.html.twig` with `{summary, size}`:
  - with `helse_has_wishlist()`, includes `@ibexadesign/shopping_list/component/add_to_shopping_list/add_to_shopping_list.html.twig` with `product_code: summary.code`, `is_simple: true`;
  - else renders the saved-list toggle `button[data-helse="saved-list-toggle"][data-code][aria-pressed=false]` with the `savedList.*` labels (Task 13 adds the behaviour).
- The views read `content` and use `helse_product(content)`. When it is null (not a product, or unauthorized) they render the Phase 2 `card/default` / `line/default` equivalent.
  - `card` → `product_card` default.
  - `embed` → `product_card` wide from 64rem and default below, after headless `ProductEmbedBlock`.
  - `line` → a list row (thumbnail, name, price, badge).
  - `widget` → `rail`.
- The rich text product embeds: `product` / `product_inline` → card / an inline name link. `*_denied` and `*_not_found` render nothing, as the Phase 2 denied embeds do.

- [ ] **Step 1: Write failing tests** in `ProductCardTest`, using `ProductFixtures`:
  - The full summary → name `h3`, `€66.00`, `.availability-badge--in`, an `href` of the content path.
  - `price: null`, `availability: null` → no `.product-card__meta`.
  - `isFromPrice` with 3 variants → `product.fromPrice` and `product.variantOptions`.
  - `low` with stock 4 → `product.stockLeft`.
  - No image → `.product-card__placeholder`.
  - With the wish list false → `data-helse="saved-list-toggle"`; with it true → the add-to-shopping-list include (stub template); with the storefront false → no `ibexa-` class at all.
  - `embed/product` with a non-product `content` → the default card.
  - `product_not_found` → empty.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.** Remove the four product views from `StorefrontHookContractTest::PENDING` if they are there; they have no stock hooks. Update `pages.mjs` `fallbackExemptions`: drop the card, line, embed and widget product entries.
- [ ] **Step 4: Run, expect PASS**, including `npm run lint:scss`. On v6d, `/en/` shows no `data-fallback-template` for product views, and the aliased block-only product views (`carousel/product`, …) resolve to `card/product` in `helse:check:templates`.
- [ ] **Step 5: Commit** with the message `feat: product card, price, availability badge and product views`.

---

### Task 4: Product page

**Files:**
- Create:
  - in `views/helse/`: `full/product.html.twig`, `components/product_hero.html.twig`, `components/variant_selector.html.twig`, `components/spec_table.html.twig`;
  - `scss/components/_product.scss`.
- Test: `tests/php/Templates/ProductPageTest.php`

**Interfaces:**
- `full/product.html.twig` reads only `content` and `location`. Per Task 1 Step 1, the storefront controller may not run on `en`, so it does not rely on `product` or `cart_form`. It calls:
  - `helse_product(content)`;
  - `helse_product_variants(product, app.request.query.get('variant'))`;
  - `helse_product_images(product)`;
  - `helse_product_spec_rows(product)`;
  - `helse_related_products(product)`.

  The bands follow headless `ProductView.tsx` (inventory B §2c): hero, specifications, detail prose, warnings, related.
- Breadcrumbs: override the pagelayout's `breadcrumbs` block with Home › Products (link to `ibexa_path(ibexa_get_product_catalog_root())`, label `products.breadcrumb`) › name, after headless.
- `components/variant_selector.html.twig` with `{set (VariantSet), base_href}`.
  - A `fieldset` with legend `set.name`, and a `role=radiogroup` of **links** `?variant=<code>`. The selected link has `aria-checked=true` and `aria-current="true"`, the label is `product.selectOption`, and the pill styles come from headless.
  - Following a link reloads the page. Ruling: links work without JS, and the server-side price is then correct for the cart.
- Add to cart, guarded by `helse_has_storefront()`:
  - include `@ibexadesign/cart/component/add_to_cart/add_to_cart.html.twig` with:
    - `product`: `helse_product(set.selected.code)` for a variant product, else the base product;
    - `product_code`: that product's code;
    - `is_product_with_variants: false`;
    - `is_disabled: not ibexa_can_be_added_to_cart(product)`;
  - next to it, `components/product_save` at size `page`;
  - Task 7 restyles the include.
- `components/spec_table.html.twig` with `{rows}`: the headless table (Yes/No chips, `—` with `product.notSpecified`). It renders nothing when `rows` is empty.
- `<title>` and the meta description come from the Phase 2 `helse_seo_meta`.

- [ ] **Step 1: Write failing tests** in `ProductPageTest`:
  - Simple product → `h1`, price, badge, the spec table, no `fieldset`.
  - Variant product with `?variant=VIT13649130-3` → that option has `aria-checked="true"`, and the price shown is that option's.
  - `?variant=bogus` → the lowest-priced option is checked.
  - The variant links carry `href="…?variant=VIT13649130-1"`.
  - No images → the 4:3 placeholder.
  - No spec rows → no specifications section.
  - Storefront off → no `add_to_cart` include.
  - Storefront on → the include is called with the selected variant's code.
  - `helse_product` null → the page renders the Phase 2 default full view, not an exception.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.** The related products use `listing_grid` with 4 columns from 64rem.
- [ ] **Step 4: Run, expect PASS.** On v6d:
  - `/en/product-catalog/luminous-face-cream` and `/en/product-catalog/40-plus-multi-vitamins-for-men?variant=VIT13649130-2` answer 200 with `class="product-hero"` and no `data-fallback-template`;
  - the fr and de equivalents also answer 200.
- [ ] **Step 5: Commit** with the message `feat: helse product page`.

---

### Task 5: Product gallery and lightbox

**Files:**
- Create: `views/helse/components/product_gallery.html.twig`, `js/modules/product-gallery.js`, `scss/components/_gallery.scss`
- Modify: `components/product_hero.html.twig` (use the gallery when there are ≥ 2 images), `js/helse.js`, the catalogues
- Test: `tests/js/product-gallery.test.mjs`, `ProductPageTest`

**Interfaces:**
- `components/product_gallery.html.twig` with `{images (list<Content>), name}`. It follows headless `ProductGallery.tsx` (inventory B §2e):
  - a main `button[data-helse="product-gallery"]` with `product.viewLargerImage`;
  - thumbnails, `aria-current` on the active one, alt fallback `product.galleryThumbnailAlt`;
  - a `<dialog class="lightbox">` template. Use the native `<dialog>`; the Phase 2 search overlay already relies on the jsdom dialog polyfill.
  - Without JS: the main image shows, and the thumbnails are plain images.
- `product-gallery.js` exports `init(root)`, idempotent:
  - a thumbnail click swaps the main image and `aria-current`;
  - the main button opens the dialog at the current index, moving focus to close;
  - Esc closes; ←/→ cycle with wrap; Tab is trapped; `document.documentElement` gets `overflow: hidden` while open; focus is restored on close; a backdrop click closes;
  - under `prefers-reduced-motion` no transition class is added.

- [ ] **Step 1: Write failing tests** in `product-gallery.test.mjs`:
  - a thumbnail click sets `aria-current` and the main `src`;
  - opening focuses close;
  - ArrowRight on the last image wraps to the first;
  - Esc closes and refocuses the main button;
  - the scroll lock is set and then cleared;
  - `init` twice binds once.

  `ProductPageTest`: 4 images → the gallery; 1 image → a plain figure and no `data-helse="product-gallery"`.
- [ ] **Step 2: Run, expect FAIL.** Run `npm test && vendor/bin/phpunit --filter ProductPageTest`.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run, expect PASS.** In Chrome on v6d `/en/product-catalog/40-plus-multi-vitamins-for-men`: the lightbox opens, the arrows cycle, Esc closes, and there are no console errors.
- [ ] **Step 5: Commit** with the message `feat: product gallery and lightbox`.

---

### Task 6: Commerce and personalization blocks

**Files:**
- Create: in `views/helse/`: `product_catalog/page_builder/blocks/{product_collection,catalog,product_embed}.html.twig` and `personalization/page_builder/blocks/{bestsellers,last_purchased,last_viewed,recently_added,dynamic_targeting,pim_block_preview,personalized}.html.twig`
- Modify:
  - `config/dist/design_helse.yaml` (`ibexa_fieldtype_page.blocks.personalized.views.default.template: '@ibexadesign/personalization/page_builder/blocks/personalized.html.twig'`);
  - `tests/php/Bundle/DistConfigTest.php` (`BLOCK_REPOINTS`);
  - `tests/e2e/parity.spec.mjs` (un-hide the product collection on both sides).
- Test: `tests/php/Templates/CommerceBlocksTest.php`, `DistConfigTest`

**Interfaces:**
- Every block extends `blocks/_block.html.twig` (Phase 3).
- Variables (inventory C §5):
  - `product_collection` and `catalog` read `products` (a Pagerfanta, or a list). Each item → `helse_product_summary` → `product_card` in the 3-column grid. Unreadable items are skipped.
  - `product_embed` reads `product` (nullable) → `product_card` wide from 64rem.
  - Each block renders only its wrapper when it ends up with no product.
- Cache tags: tag each product content id with `ibexa_http_cache_tag_relation_ids`, as the stock block does.
- `bestsellers`, `last_purchased`, `last_viewed` and `recently_added` keep the stock `render(controller('ibexa_personalization::showRecommendationsAction', {…, template: '@ibexadesign/personalization/page_builder/blocks/pim_block_preview.html.twig'}))` call. Copy its arguments from the stock template.
- `pim_block_preview` renders `recommendations` as product cards when an item resolves through `helse_product(item.code ?? item.name)`. Otherwise it renders a `content_card`-shaped tile with the item name. It renders nothing when empty.
- `dynamic_targeting` and `personalized` likewise: Helse markup around the stock data calls.
- With personalization unconfigured (v6d), all of them render the wrapper only. Ruling: no "Unsupported block" placeholder. Headless shows one only because it lacks renderers.

- [ ] **Step 1: Write failing tests** in `CommerceBlocksTest`:
  - `product_collection` with 3 products, one throwing `UnauthorizedException` from the summary → 2 cards.
  - An empty `products` → the wrapper only.
  - `product_embed` with null → the wrapper only.
  - `catalog` → `listing-grid--3`.
  - `pim_block_preview` with `recommendations: []` → empty.
  - `DistConfigTest`: the `personalized` repoint exists and its template is shipped.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.** Copy the dist config to v6d and clear the cache and the cache pools.
- [ ] **Step 4: Run, expect PASS.** On v6d:
  - `/en/` shows three product cards in `.block_product_collection` (SOAP1938793, SER23984729, SER927429);
  - in `parity.spec.mjs`, remove `.block_product_collection` from `twig.hide` and `.landing-page__block:has(a[href*="/products/"])` from `headless.hide`, then run home parity and record the measured `main` ratio for Task 14.
- [ ] **Step 5: Commit** with the message `feat: commerce and personalization blocks`.

---

### Task 7: Storefront chrome: header actions, mini cart, add to cart, shared components

**Files:**
- Create: in `views/helse_commerce/`:
  - `layout/header_actions.html.twig`;
  - `cart/component/minicart/minicart.html.twig`;
  - `cart/component/add_to_cart/add_to_cart.html.twig`;
  - `storefront/component/{price/price,product_availability/product_availability,product_status/product_status,discount/discount_badge,discount/discount_info,discount/discount_price,notice_card/notice_card,modal/modal,notifications/notification,info_box,counter_title/counter_title,tucked_menu/tucked_menu,popup_menu,currency_switcher,image_placeholder.svg}.html.twig`;
  - `storefront/knp_menu/popup_menu.html.twig`;
  - `views/helse/layout/_saved_list_link.html.twig` (the markup only; Task 13 adds the behaviour).
- Create: `scss/components/_commerce-header.scss`, `_quantity.scss`, `_notice.scss`, `_modal.scss`, `js/modules/quantity-stepper.js`
- Modify: `js/helse.js`, the catalogues
- Test: `tests/php/Templates/CommerceChromeTest.php`, `tests/js/quantity-stepper.test.mjs`, `StorefrontHookContractTest`

**Interfaces:**
- `layout/header_actions.html.twig` (helse_commerce), in this order:
  1. the wish list link (`path('ibexa.storefront.shopping_list.default')`, bookmark icon, `account.wishlist`) when `helse_has_wishlist()`, else `@ibexadesign/layout/_saved_list_link.html.twig`;
  2. the account link: anonymous → `path('login')` with `account.signIn`; else → `path('ibexa.storefront.order.list')` with `account.myAccount`;
  3. the mini cart.

  Each is an `.icon-button`, styled like the headless `SavedListIndicator`. The cluster carries `data-helse="header-actions"`.
- `minicart.html.twig`:
  - `<a href="{{ path('ibexa.cart.view') }}" class="icon-button ibexa-store-minicart ibexa-crt-minicart">`;
  - the cart icon;
  - a counter `.ibexa-crt-minicart__counter` printing the literal `0`, hidden by CSS while it is `0`;
  - the label `cart.title`.
- `add_to_cart.html.twig` keeps the stock variables (`product`, `product_code`, `is_disabled`, `is_product_with_variants`, `attr`, `quantity_input_attr`, `add_to_cart_btn_attr`) and every fixture hook. It renders:
  - a quantity stepper: the minus button, a `type=number` input with `min=1`, the plus button. Its behaviour is `js/modules/quantity-stepper.js` (`init(root)`, binds `[data-helse="quantity-stepper"]`). It changes the input value and dispatches `input` and `change`, so the cart JS sees the change. The cart page (Task 9) reuses it.
  - a primary `.btn` with `cart.addToCart`.
- Shared components keep the stock variables and hooks. Tones use Helse tokens: the notice card in success and warning, the modal on the Phase 2 search overlay surface.
- `currency_switcher.html.twig`: the stock knp menu `ibexa_storefront.menu.currency` rendered as a compact `popup_menu`. It renders nothing with fewer than 2 currencies. Task 8 places it in the catalog toolbar.

- [ ] **Step 1: Write failing tests** in `CommerceChromeTest`:
  - anonymous → the account link goes to `login`;
  - authenticated (stub `is_granted`) → the order list;
  - the mini cart counter text is exactly `0`;
  - the header contains no user name (`ibexa_current_user` is stubbed to a named user, and the name is absent);
  - wish list off → the saved-list link;
  - `add_to_cart` with `is_disabled` → the button is `disabled`;
  - `quantity-stepper.test.mjs`: minus is disabled at 1; plus raises the value and fires `change`; `init` twice binds once;
  - the notice card `warning` → `.notice--warning`.

  `StorefrontHookContractTest` now covers these templates. Remove them from `PENDING`.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run, expect PASS.** In Chrome on v6d, the product page "Add to cart" increments the header counter to 1 (cart REST through the storefront JS), and the console shows no errors.
- [ ] **Step 5: Commit** with the message `feat: storefront header actions, mini cart, add to cart and shared components`.

---

### Task 8: Catalog listing, filters and the storefront form theme

**Files:**
- Create: in `views/helse_commerce/storefront/`:
  - `catalog.html.twig`, `category.html.twig`;
  - `component/{product_grid,product_search_filters,product_search_sort,product_search_query}.html.twig`;
  - `form_fields.html.twig`.
- Create: `js/modules/catalog-filters.js`, `scss/components/_filters.scss`
- Test: `tests/php/Templates/CatalogTest.php`, `tests/js/catalog-filters.test.mjs`

**Interfaces:**
- `catalog.html.twig` reads the stock variables (`products` Pagerfanta, `search_form`, `content`, `location`):
  - a header band after headless `/products`: `products.eyebrow`, `h1` `products.h1`, `products.lead`, the accent rule;
  - the filter shell;
  - the toolbar: the `count.products` count, the sort select, the currency switcher;
  - the grid of `product_card` (direct includes, no ESI sub-requests);
  - the Phase 2 `pagination` with the stock page parameter;
  - empty states `products.emptyFiltered` (any filter is set) or `products.emptyAll`.
- `category.html.twig` is the same, with the category name, its description and its `products`.
- The filters render the stock `search_form` fields inside the headless `FilterShell` look (inventory B §2f):
  - the product type checkboxes as pill-styled labels;
  - availability as pill radios;
  - price as two number inputs;
  - the query input in the shell header;
  - the sort `select`;
  - a submit button (`filter.apply`, a new key).

  The form stays a GET form. Ruling: no-JS users submit it; JS submits on change.
- `form_fields.html.twig` extends `@ibexadesign/form/form_theme.html.twig` (Phase 2). It adds the stock storefront form theme's blocks, with their data attributes from the fixture: the price range widget and the address field attributes `data-content-type-identifier` and `data-field-identifier`. It is used by the catalog, checkout and shopping-list forms.
- `catalog-filters.js` exports `init(root)` and binds `[data-helse="catalog-filters"]`:
  - the collapse toggle (`aria-expanded`, `inert`), persisted in localStorage `helse.filtersCollapsed.v1` (`"1"`/`"0"`, default expanded; storage errors are ignored);
  - auto-submit on checkbox, radio or select change;
  - price inputs submit on blur or Enter;
  - an enhanced two-thumb range slider bound to the two inputs (400 ms debounce);
  - the "Updating…" `aria-live` status after 150 ms;
  - the submit button gets `hidden` once JS is active.

- [ ] **Step 1: Write failing tests.**
  - `CatalogTest`:
    - 3 products → 3 cards and `count.products`;
    - 0 products with a type filter set → `products.emptyFiltered`;
    - 0 with no filter → `products.emptyAll`;
    - the form `method="get"` with a submit button;
    - the type options render as `.filter-pill` labels wrapping their checkboxes;
    - the form theme keeps `data-field-identifier`.
  - `catalog-filters.test.mjs`:
    - collapse persists `"1"`;
    - a stored `"1"` starts collapsed;
    - a radio change calls `form.requestSubmit`;
    - a throwing `localStorage` does not break init;
    - `init` twice binds once.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.** Remove the catalog templates from `PENDING`.
- [ ] **Step 4: Run, expect PASS.** On v6d:
  - `/en/product-catalog`, `?page=2`, `?product_list[filters][product_type][]=skin_care_product` (the exact field name is in the rendered form) and the fr and de catalogs answer 200 in Helse chrome, with no `ibexa-storefront-css`;
  - in Chrome, a type pill filters to 10 products.
- [ ] **Step 5: Commit** with the message `feat: helse catalog listing and filters`.

---

### Task 9: Cart and quick order

**Files:**
- Create: in `views/helse_commerce/`:
  - `cart/view.html.twig`;
  - `cart/component/maincart/{maincart,maincart_item,maincart_empty_cart,maincart_entry_violation_status}.html.twig`;
  - `cart/component/summary/{summary,summary_item}.html.twig`;
  - `cart/component/quick_order/{quick_order,quick_order_form_fields}.html.twig`;
  - `storefront/quick_order.html.twig`.
- Create: `scss/components/_cart.scss`
- Test: `tests/php/Templates/CartTest.php`, `StorefrontHookContractTest`

**Interfaces:**
- `cart/view.html.twig` extends `@ibexadesign/pagelayout.html.twig`, not the stock storefront layout. It renders:
  - the stock flash notices (`checkout_errors`, `quick_order_*`, `reorder_errors*`, `shopping_list_to_cart_warnings`, `cart_products_with_errors_codes`) through `notice_card`;
  - an `h1` `cart.title` with the item counter;
  - from 64rem, two columns: the line items (2/3) and the sticky summary (1/3); below 64rem, stacked.
  - It loads `ibexa-storefront-notice-card-js` in `footer_scripts_custom`.
- `maincart_item.html.twig` is the JS item template (`data-item-template`). It holds:
  - the thumbnail;
  - the name linked to the product;
  - the code;
  - the availability;
  - the unit price;
  - the quantity stepper (the stock quantity input class);
  - the subtotal;
  - the remove button (trash icon, `cart.removeItem` aria-label with the product name placeholder the JS fills);
  - the wish list button when `helse_has_wishlist()`.

  Every placeholder token the stock item template prints for the JS to replace is kept verbatim. Read the stock template and the cart JS, and list the tokens in the test file header.
- `summary.html.twig` holds the subtotal, the tax lines (`data-tax-item-template`), the total, the coupon UI (stock hook classes) and the primary "Go to checkout" button. Its `href` follows the stock rule: `ibexa.checkout.step` when resuming, else `ibexa.checkout.init`.
- `maincart_empty_cart` holds the empty state with a `cart.continueShopping` link to the catalog root.
- `storefront/quick_order.html.twig` applies `form_theme` to `@ibexadesign/cart/component/quick_order/quick_order_form_fields.html.twig`. That is the file that exists; the stock page names a missing `storefront/quick_order_form_fields` (inventory A §0.5).

- [ ] **Step 1: Write failing tests** in `CartTest`, with a cart double (entries, the summary money stubbed through `ibexa_format_price`):
  - 2 entries → the `data-item-template` attribute is present, and the summary has a subtotal and a total;
  - an empty cart → the empty container is visible and the summary wrapper has its `--hidden` class;
  - resuming a checkout (`checkout_identifier` set) → the button `href` is `ibexa.checkout.step`;
  - a `checkout_errors` flash → `.notice--warning`;
  - the quick order form theme path resolves.

  The hook contract covers the rest.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.** Remove the cart templates from `PENDING`.
- [ ] **Step 4: Run, expect PASS.** In Chrome on v6d with one product in the cart:
  - the quantity +1 updates the subtotal;
  - remove → the empty state;
  - the coupon field shows the stock error for code `NOPE`;
  - `/en/quick-order` renders in Helse chrome.
- [ ] **Step 5: Commit** with the message `feat: helse cart and quick order`.

---

### Task 10: Checkout

**Files:**
- Create: in `views/helse_commerce/checkout/`:
  - `layout.html.twig`;
  - `step/{select_address,select_shipping,select_billing_address,select_payment_method,summary,complete}.html.twig`;
  - `component/{actions,block,block_header,confirmation_block,quick_summary,step,steps,billing_address,shipping_address,shipping_method,payment_method,order_summary,price_summary}.html.twig`.
- Create: `views/helse_commerce/address/field_type/content_edit_form/address_country_form.html.twig`, `scss/components/_checkout.scss`
- Test: `tests/php/Templates/CheckoutTest.php`, `StorefrontHookContractTest`

**Interfaces:**
- The step variables are in inventory A §1.5 (`current_step`, `checkout`, `form`, `summary`, `shipping_summary`, `total_price`, `is_cart_valid`, …), and the workflow is in A §3.
- `checkout/layout.html.twig` extends the pagelayout. Ruling: it keeps the Helse header and footer, and hides breadcrumbs and the header actions cluster (`data-helse="header-actions"` gets `hidden` through a `body` class `is-checkout`). It renders:
  - a "back to cart" link (`checkout.backToCart`), unless `hide_continue_shopping_link`;
  - the steps indicator (`steps`);
  - from 64rem, two columns: the step form (2/3) and the quick summary (1/3).
  - It loads `ibexa-storefront-checkout-js`.
- `steps.html.twig` uses `ibexa_checkout_steps(checkout)` and `ibexa_checkout_step_path`. Each step's label is `('checkout.step.' ~ step)|trans`. It is an ordered list: the current step has `aria-current="step"`, completed steps are links. Below 40rem it shows the current step only, with "Step n of m" (`checkout.stepOf`).
- Shipping and payment methods render as radio cards: the method name; the cost through `ibexa_format_shipping_method_cost`; the description.
- Address blocks use the Helse form theme (`storefront/form_fields`). They keep `data-ibexa-address-selector` and the `.ibexa-store-checkout__addresses-form` / `.ibexa-checkout__addresses-form` hooks.
- `summary.html.twig`:
  - the order lines (`ibexa_checkout_summary_entries`), the VAT summaries, the coupon, the total;
  - the billing and shipping address and the chosen methods, each with an "Edit" link to its step;
  - the pay button with label `pay_button_label` mapped to `checkout.placeOrder`;
  - when `is_cart_valid` is false, the button is disabled and a warning notice shows.
- `complete.html.twig`: a success panel (check icon), `checkout.thankYou`, the order identifier, a link to the order detail when `can_view_order`, and a "continue shopping" link.

- [ ] **Step 1: Write failing tests** in `CheckoutTest`:
  - `steps` with 4 steps and the current one `select_shipping` → the first is a link, the second has `aria-current="step"`, the last two are plain;
  - `summary` with `is_cart_valid` false → the disabled button and a notice;
  - the shipping method radios carry the formatted cost;
  - `complete` with `can_view_order` false → no order link;
  - the address form keeps `data-ibexa-address-selector`.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.** Remove the checkout templates from `PENDING`.
- [ ] **Step 4: Run, expect PASS.** In Chrome on v6d, as a guest with `SOAP287859` in the cart: fill the address step (a UK address), choose standard delivery and bank transfer, and reach the summary with the right total. **Do not place the order** in this task. Also walk the virtual flow with `COABEA12` up to the summary.
- [ ] **Step 5: Commit** with the message `feat: helse checkout`.

---

### Task 11: Account layout, order history and order detail

**Files:**
- Create: in `views/helse_commerce/`:
  - `storefront/account_layout.html.twig`;
  - `storefront/knp_menu/account_menu.html.twig`;
  - `storefront/order/{list,detail,detail_item,search_form_fields}.html.twig`;
  - `storefront/macro/address.html.twig`;
  - `order_management/component/status_badge.html.twig`.
- Create: `scss/components/_account.scss`, `_order.scss`, `_table.scss`
- Test: `tests/php/Templates/OrdersTest.php`

**Interfaces:**
- `account_layout.html.twig` extends the pagelayout and:
  - renders `h1` `account.myAccount`;
  - from 64rem, puts the knp account menu (`ibexa_storefront.menu.user`, rendered with `storefront/knp_menu/account_menu`) in a left column; below 64rem, as a horizontally scrollable pill row;
  - provides blocks `account_menu` and `account_content`, as stock;
  - loads `ibexa-storefront-account-js`.
- `order/list.html.twig` reads `orders` (Pagerfanta), `search_form` and `can_be_reordered_map`. It renders:
  - the status filter (Helse pills, the stock filter hooks);
  - a table of identifier, date (`ibexa_full_datetime`), status badge, total and actions (view, reorder). Below 48rem the table becomes stacked cards (CSS only).
  - the empty state `order.empty`;
  - the Phase 2 `pagination`.
- `order/detail.html.twig` reads `order`, `product_map`, `can_be_cancelled`, `cancel_form`, `shipment`, `payment` and `can_be_reordered`. It renders:
  - a header with the identifier, the date and the status badge;
  - the line items (`detail_item`);
  - totals with VAT;
  - billing and shipping addresses (the `format_address` macro);
  - a **shipment and payment panel**: method, status badge (tone mapping per Global Constraints, using `ibexa_shipment_status_label` and `ibexa_payment_status_label`), tracking if present;
  - the cancel form (a danger `.btn`, native POST) and reorder (`ibexa.checkout.reorder`).
- `status_badge.html.twig` with `{status}` (the stock runtime passes the order): a tone pill.

- [ ] **Step 1: Write failing tests** in `OrdersTest`:
  - 2 orders → 2 rows, each with a status badge whose tone class matches (`processing` → `.status-badge--accent`, `cancelled` → `--danger`);
  - 0 orders → `order.empty`, and no table;
  - the detail with `shipment` null → no shipment panel row, but the payment row still shows;
  - `can_be_cancelled` false → no cancel form;
  - no hex colour is printed (assert no `#[0-9a-f]{6}` in the output).
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.** Remove the order templates from `PENDING`.
- [ ] **Step 4: Run, expect PASS.** On v6d:
  - logged in as `$HELSE_E2E_BUYER`, `/en/user/order` lists the seeded orders and an order detail answers 200 with the shipment panel;
  - anonymous, `/en/user/order` shows the empty state, with no order rows.
- [ ] **Step 5: Commit** with the message `feat: helse account layout and order history`.

---

### Task 12: Shopping lists (native wish list)

**Files:**
- Create: in `views/helse_commerce/shopping_list/`:
  - `{list,view,update,create,add,no_default_list,list_products_table}.html.twig`;
  - `component/modals/delete_shopping_list_confirmation_modal.html.twig`;
  - `component/add_to_shopping_list/add_to_shopping_list.html.twig`;
  - `component/shopping_lists_list/{shopping_lists_list,shopping_lists_list_item}.html.twig`.
- Create: `scss/components/_shopping-list.scss`
- Test: `tests/php/Templates/ShoppingListTest.php`, `StorefrontHookContractTest`

**Interfaces:**
- Variables come from inventory A §1.7 (the subscribers' parameters). The pages extend Helse's `storefront/account_layout`.
- `add_to_shopping_list.html.twig` looks like the headless `AddToListButton` (the Save/Saved pill, `aria-pressed`), with the stock popup of lists (`__popup`, `__toggler-btn`, the `data-shopping-lists-related-entry-map`). The `is_simple` variant is the bare pill.
- `list_products_table` renders as a table from 48rem and as cards below. It has:
  - bulk checkboxes;
  - "add selected to cart" (`ibexa.storefront.shopping_list.add_selected_to_cart`);
  - per-row remove through `tucked_menu`.
- `no_default_list` and the empty lists reuse the headless saved-list empty state (bookmark chip, `savedList.empty`, `savedList.emptyCta` → the catalog root).
- `add.html.twig` is the no-JS fallback page: a native POST form listing the user's lists as radios.

- [ ] **Step 1: Write failing tests** in `ShoppingListTest`:
  - a list with 2 entries → 2 rows and the bulk actions;
  - an empty default list → the saved-list empty state with the CTA to the catalog root;
  - `can_edit_shopping_list` false → no remove actions;
  - `add.html.twig` → `method="post"` with a CSRF field;
  - the pill has `aria-pressed`.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.** Remove the shopping list templates from `PENDING`.
- [ ] **Step 4: Run, expect PASS.** In Chrome on v6d as `$HELSE_E2E_CUSTOMER`:
  - Save on a product card adds it to the default list, and `/en/user/shopping-list` lists it;
  - remove it again;
  - create a second list, then delete it through the modal.
- [ ] **Step 5: Commit** with the message `feat: helse shopping lists`.

---

### Task 13: Saved list fallback (installs without the wish list bundle)

**Files:**
- Create:
  - `src/lib/Controller/SavedListController.php`, `src/lib/Controller/SavedListProductsController.php`;
  - `views/helse/saved_list/index.html.twig`;
  - `js/modules/saved-list.js`, `js/modules/saved-list-share.js`;
  - `scss/components/_saved-list.scss` (including the `@media print` rules from headless `globals.css:1055-1097`).
- Modify:
  - `config/dist/routes.yaml` (`helse.saved_list` `GET /_helse/list`; `helse.saved_list_products` `GET /_helse/saved-list/products`);
  - `config/services.yaml`;
  - `views/helse/layout/header_actions.html.twig` (include `_saved_list_link` when `not helse_has_wishlist()`);
  - `views/helse/layout/_saved_list_link.html.twig`;
  - `js/helse.js`.
- Test: `tests/php/Controller/SavedListProductsControllerTest.php`, `tests/php/Templates/SavedListTest.php`, `tests/js/saved-list.test.mjs`

**Interfaces:**
- The storage is headless's (inventory B §3): localStorage `helse.savedList.v1`, holding `[{code, addedAt}]`, sorted by `addedAt`. Invalid entries are dropped, storage errors are swallowed, and tabs sync through the `storage` event.
- `SavedListProductsController::__invoke(Request): JsonResponse`, `GET ?codes=A,B`:
  - at most 100 codes, deduplicated, each matching `^[A-Za-z0-9_-]{1,64}$`; anything else is ignored;
  - returns `{cards: {code: html}, rows: [{code, name, type, price}], missing: [code]}`;
  - `cards` are `product_card` renders;
  - `missing` holds only definite not-found codes;
  - `Cache-Control: private, max-age=0`, because prices depend on the price context, not only on the query.
- `SavedListController` renders `saved_list/index.html.twig`:
  - the header band (`savedList.eyebrow`, `savedList.h1`, `savedList.lead`);
  - a `<noscript>` notice (`savedList.needsJs`, a new key);
  - a `role=status` loading region;
  - the toolbar (count, clear all, share group, export group);
  - an empty grid container.

  `?items=` switches it to shared mode (`savedList.sharedTitle`, "Save these to my list").
- `saved-list.js`:
  - `init(root)` binds every `[data-helse="saved-list-toggle"]` (`aria-pressed`, labels swapped) and the header count badge (`[data-helse="saved-list-count"]`);
  - on the list page, it fetches cards, renders them, prunes `missing`, and handles clear, merge (shared mode) and CSV export: `saved-products.csv`, UTF-8 BOM, CRLF, every field quoted, the `export.csv*` headers, as headless.
- `saved-list-share.js`:
  - copy link (`share.copied` for 2 s);
  - `navigator.share` when present;
  - mailto, WhatsApp and X links built from `{origin}{path}?items=`;
  - print → `window.print()`.

- [ ] **Step 1: Write failing tests.**
  - The controller:
    - `codes=A,A,<b>,B` → it looks up A and B only;
    - `NOPE` (not found) → in `missing`;
    - an unauthorized code → neither in `cards` nor in `missing`.
  - `SavedListTest`: the page has the `<noscript>` notice and `data-helse="saved-list"`; `?items=X` → shared mode.
  - `saved-list.test.mjs`:
    - a toggle adds and removes and persists;
    - corrupt storage `"{"` → an empty list, no throw;
    - the CSV starts with `﻿"Name","Code","Type","Price"\r\n`;
    - shared mode merge adds only resolved codes;
    - a `storage` event from another tab updates the count;
    - `init` twice binds once.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.** The routes are in the dist routes file. Add the note "copied by Flex; on v6d copy by hand" to the README's shipped configuration list.
- [ ] **Step 4: Run, expect PASS.** v6d has the wish list bundle, so check in Chrome through the styleguide's saved-list sample (Task 14) and by opening `/en/_helse/list` directly: the empty state, then cards after setting `localStorage['helse.savedList.v1']` to two codes by hand.
- [ ] **Step 5: Commit** with the message `feat: saved list fallback for installs without the wish list`.

---

### Task 14: Styleguide, e2e, gate, docs and handoff

**Files:**
- Modify:
  - `views/helse/styleguide/index.html.twig` (a "Commerce" section), `src/lib/Controller/StyleguideController.php` (sample `ProductSummary` objects);
  - `tests/e2e/pages.mjs`, `parity.spec.mjs`, `smoke.spec.mjs`, `a11y.spec.mjs`, `nojs.spec.mjs`, `playwright.config.mjs`;
  - `StorefrontHookContractTest` (`PENDING` empty);
  - `docs/coverage-matrix.md`, `docs/dev-environment.md`, `README.md`, `src/bundle/Resources/views/themes/README.md`, `docs/translations-needing-review.md`.
- Create: `tests/e2e/commerce.spec.mjs`, `docs/superpowers/handoff/<date>-phase-4-handoff.md`

**Interfaces:**
- The styleguide's Commerce section renders without the storefront. `StyleguideController` passes `product_samples`: `ProductSummary` objects with string prices and null content, one per state:
  - in stock; low (4); out; no image; no price; a variant base with "From"; discounted.

  The section shows those as cards (default, wide, rail), the availability badges, the price sizes, a static variant selector, the filter shell (expanded and collapsed), a quantity stepper, a cart line, the checkout steps indicator, the order status badges and the saved-list empty state. The page uses `href: '#'`. `StyleguideTest` checks the section ids.
- `pages.mjs`:
  - `{id:'products', twigPath:'/en/product-catalog', headlessPath:'/en/products'}`;
  - `{id:'product', twigPath:'/en/product-catalog/luminous-face-cream', headlessPath:'/en/products/CRM437615348'}`;
  - `{id:'product-variants', twigPath:'/en/product-catalog/40-plus-multi-vitamins-for-men', headlessPath:'/en/products/VIT13649130'}`.

  Each has regions header, footer and main, at the default thresholds. Raise one only with a measured, named cause. The known candidates:
  - 10 vs 12 items per page (stock `product_list_limit`);
  - no category filter group (not in the stock filter config);
  - the sort and currency controls;
  - GBP vs EUR on `en` (Task 1 Step 1). If that is the cause, hide `.product-price` in both apps with the reason, rather than raising the limit.
- `parity.spec.mjs` `KNOWN_DIFFERENCES`:
  - hide `[data-helse="header-actions"]` (Twig) and `header a[href$="/list"]` (headless) on every page, with the reason "storefront cart and account have no headless counterpart";
  - drop the product collection rules (Task 6).
- `smoke.spec.mjs`:
  - `fallbackExemptions` becomes `[]`;
  - the crawl also starts at `/en/product-catalog`, `/fr/product-catalog` and `/de/product-catalog`;
  - `/checkout` stays in `SKIP` for crawling.
- `commerce.spec.mjs` (a new project `commerce`, workers 1, depends on nothing):
  1. a guest adds `SOAP287859` from its product page → the mini cart shows 1;
  2. the cart quantity +1 → the subtotal changes; remove → the empty state;
  3. a guest adds again, goes to checkout, fills the address, picks shipping and payment, and reaches the summary (it does not pay);
  4. `$HELSE_E2E_BUYER` sees ≥ 1 order and opens a detail;
  5. `$HELSE_E2E_CUSTOMER` saves a product to the wish list and removes it.

  Tests 4 and 5 are skipped with a message when the env vars are missing.
- `a11y.spec.mjs` adds: products, product (lightbox open too), cart with one item, checkout address step, wish list page (logged in), order list (logged in) and the styleguide Commerce section, in light, dark and teal.
- `nojs.spec.mjs` adds:
  - a catalog filter submit (choose a type, press the submit button, URL has the filter);
  - a variant link changes the price;
  - the product page shows its main image;
  - `/en/_helse/list` shows the `<noscript>` notice.

- [ ] **Step 1: Styleguide.** Implement the section and its test.
- [ ] **Step 2: Place one real order** on v6d through the Helse checkout, as a guest with bank transfer, to check the summary → complete path end to end. Record the order id in the handoff. It writes one order to the dev DB; that is intended, and it can be cancelled in the back office.
- [ ] **Step 3: e2e.** Implement the changes above, and start the headless app as `docs/dev-environment.md` says (`CMS_BASE_URL=http://127.0.0.1:8000`). Run `HELSE_V6D_DIR=/Users/kamil/Work/PoC/v6d npm run test:e2e` and fix what fails in the owning templates.
- [ ] **Step 4: Gate.**
  - Assert `StorefrontHookContractTest::PENDING` is empty.
  - Regenerate `docs/coverage-matrix.md`.
  - Run, on v6d:
    - `helse:check:templates --siteaccess=en --only=storefront --strict` → exit 0 (every row `helse`);
    - `helse:check:templates --siteaccess=en --only=content_view,block,layout,field_templates,richtext --except='dashboard*,*orders*,*sales_rep*'` → exit 0, with every product row `helse` or `alias`.
  - Rows still `missing` or `bundle` are the Phase 5 ones (security, user settings, portal): list them.
- [ ] **Step 5: Docs.**
  - README: status row 4 done; known limits (the Experience-only catalog listing, anonymous `/user/order` answering 200 upstream, no-JS add to cart); the shipped configuration (personalized repoint, saved-list routes).
  - Themes README: a "Storefront (`helse_commerce`)" section on the theme placement, the hook contract and how to regenerate its fixture, and the JS ruling.
  - `dev-environment.md`: the e2e env vars and where the demo logins are documented; the commerce project; seeding a cart.
  - `translations-needing-review.md`: every new non-headless key.
- [ ] **Step 6: Full verification.** Run, and paste the outputs into the handoff:
  - `vendor/bin/phpunit`, `npm test`, `npm run lint:scss`;
  - on v6d, `helse:check:translations`, `helse:lint:raw-text`, and both gate runs;
  - the e2e run, with per-project counts and the per-page diff table.
- [ ] **Step 7: Handoff** for Phase 5, in the Phase 3 handoff's shape:
  - what was delivered and what was fixed along the way;
  - the v6d state (the order id, the carts created);
  - upstream findings (anonymous `/user/order` 200; the missing `quick_order_form_fields`, `recommendation/product_from_catalog` and `user_settings_*` templates; the `personalized` bundle path; the storefront layout's `extends` by bundle path);
  - the rows still missing;
  - the Phase 4 backlog from the SDD ledger's deferred minors;
  - "What Phase 5 needs": security, user pages, portal, Site Factory, the Experience-only listing, `content_card` resolved, R10.
- [ ] **Step 8: Commit** with the message `test: phase 4 parity, smoke, commerce flows and a11y; styleguide commerce section, docs and handoff`.
