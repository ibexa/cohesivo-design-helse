<!-- Phase 4 research input, 2026-10-26: read-only inventory of v6d commerce config, data and stock storefront templates, the headless commerce surfaces, and design-helse internals. -->
# Phase 4 (catalog and storefront) inventory for design-helse

Read-only research, 2026-10-26, in four parts:
- **A**: stock storefront and commerce templates on v6d.
- **B**: the headless commerce surfaces.
- **C**: v6d data, routes and config.
- **D**: the design-helse internals that Phase 4 builds on.

The plan is `docs/superpowers/plans/2026-10-26-design-helse-phase-4-catalog-storefront.md`. Where this inventory and the plan's Global Constraints disagree, the plan wins.

`docs/dev/phase-4-storefront-scan.txt` lists, for every stock template in Part A, the templates it references, the Twig functions it calls and the `data-*` attributes and hook classes it uses.

Demo logins: the passwords are not repeated here. They are set by the vendor migrations named in C §3, and e2e reads them from environment variables (see `docs/dev-environment.md`).

Research side effects on v6d (2026-10-26):
- a few empty anonymous carts, created by `GET /cart`, which is stock behaviour;
- one anonymous session holding a cart and a checkout;
- no other database writes.


---

## §0 Verified in Task 1 (2026-10-26)

Checked on v6d (`APP_ENV=prod`, `ibexa/storefront 6.0.x-dev f6a907db1dfc`). Scratch template used for 1 and 2:
`templates/themes/helse_commerce/full/product.html.twig` (removed afterwards, cache cleared).

1. **Product page rule.** `/en/product-catalog/luminous-face-cream` is rendered by **`full.product_storefront`**
   (site_group, `config/packages/prototype_design_views.yaml`): `_controller` is
   `\Ibexa\Bundle\Storefront\Controller\Product\ViewController::viewAction`, template `@ibexadesign/full/product.html.twig`.
   `IsStorefrontEnabled` matches on `en` (A §0.1: `storefront.name` is null there, but the matcher only asks
   `hasParameter`). The template receives (`_context|keys`, in order): `content`, `location`, `no_layout`,
   `locationId`, `contentId`, `view_base_layout`, `page_layout`, `product`, `assets`, `cart_form`, `csrf_token`,
   `shopping_list_collection`, `shopping_list.limit_per_list`, `shopping_list.list_limit`, `shopping_list_total_count`,
   `can_create_shopping_list`, `can_view_shopping_list`, `can_delete_shopping_list`, `can_edit_shopping_list`, then the
   globals `ibexa`, `ibexa_richtext_config`, `ibexa_admin_ui_config`, `ibexa_user_settings`, `app`,
   `ibexaContentQueryViews`, `show_cart_menu`, `show_currency_menu`, `show_language_switcher_menu`. `product.code` is
   `CRM437615348`. The other `<viewtype>.product_storefront` rules use the same controller, so they get the same
   variables.
2. **Currency and price.** The active currency on `en` is **GBP**
   (`ibexa_storefront_get_active_currency().code`); on `fr` and `de` it is EUR. For the product above,
   `ibexa_get_product_price(product).money|ibexa_format_price` and `product.price.getNewestMoney()|ibexa_format_price`
   both print **`£66.00`** on `en` and `76,00 €` on `fr`/`de`. `ibexa_format_price` is a **filter** and takes a
   `Money\Money` (`price.money`), not the `Price` value object (that is a `TypeError`).
3. **The six meta tags**, verbatim from `SF/.../storefront/layout.html.twig` (block `head`); Helse copies them into
   `helse_commerce/layout/commerce_head.html.twig`:

   ```twig
   {{
       render_esi(controller('Ibexa\\Bundle\\Storefront\\Controller\\Utility\\DisabledCacheController::renderAction', {
           template: '@ibexadesign/storefront/csrf_token.html.twig',
           parameters: {
               csrf_token: csrf_token|default(null)
           }
       }))
   }}
   <meta name="SiteAccess" content="{{ app.request.get('siteaccess').name }}" />
   <meta name="UserId" content="{{ ibexa_current_user().userId|default('') }}" />
   <meta name="CartIdentifier" content="{{ cart.getIdentifier()|default('') }}" />
   <meta name="ActiveCurrencyCode" content="{{ ibexa_storefront_get_active_currency().code|default('') }}" />
   <meta name="AnonymousUserId" content="{{ ibexa_get_anonymous_user_id() }}" />
   ```

   `storefront/csrf_token.html.twig` prints `<meta name="CSRF-Token" content="{{ token }}" />`, with
   `token = csrf_token ?? csrf_token(ibexa_get_rest_csrf_token_intention())`. On `/en/` anonymous: `SiteAccess` `en`,
   `UserId` `10`, `CartIdentifier` empty, `ActiveCurrencyCode` `GBP`, `AnonymousUserId` `10`.
4. **`templates/themes/helse_commerce/` (Phase 2 upstream 6).** Moving the empty directory away and running
   `cache:clear --env=prod` still failed (`Twig\Error\LoaderError: The ".../templates/themes/helse_commerce" directory
   does not exist`) and `/en/` answered 500. The cause is not the design list: `cache:clear` boots the **existing**
   container, which was compiled while the directory existed. After `rm -rf var/cache/prod` and `cache:warmup`, `/en/`
   answered 200 without the directory, and later `cache:clear` runs succeeded. The design engine's `TwigThemePass`
   already adds an app-level theme directory only when it exists, and Helse registers no path of its own, so there is
   nothing for the bundle extension to change: the README and dev-environment paragraphs were corrected (the directory
   is not required; delete `var/cache/<env>/` after removing an app-level theme directory). The directory was put back
   on v6d afterwards.
5. **Caching side effect of the meta tags** (found while checking Task 1). v6d runs no ESI surrogate, so `render_esi`
   renders the CSRF fragment inline; generating the token starts the session, and every Helse page answers
   `Cache-Control: private` with a session cookie once the storefront meta tags are in the pagelayout (`/en/` was
   `public, s-maxage=86400` before). Stock storefront pages (`/en/product-catalog`, `/en/quick-order`) already behaved
   that way. Behind Varnish or Symfony's HttpCache with ESI on, the fragment is a separate uncached request and the page
   stays public. Reading `app.flashes` has the same effect (it touches the session), so `commerce_foot` reads it only
   when the request has a previous session; without the CSRF fragment the page stayed public with the guarded read.

---

# Part A — stock storefront and commerce templates


Read-only investigation of V6D=`/Users/kamil/Work/PoC/v6d` (Cohesivo Commerce 6.0.x-dev, prod, `http://127.0.0.1:8000`).
All paths are relative to V6D unless they start with `design-helse/`. Bundle shorthand: `SF` = `vendor/ibexa/storefront/src/bundle`,
`CART`, `CHK`, `SL` (shopping-list), `PC` (product-catalog), `OM` (order-management), `PERS` (personalization) = `vendor/ibexa/<bundle>/src/bundle`.
Theme roots: `SF/Resources/views/themes/storefront/`, `<bundle>/Resources/views/themes/standard/`.

Supporting raw data: `docs/dev/phase-4-storefront-scan.txt` (per-file refs, Twig functions and data attributes); the other raw dumps were not kept.
`vars.txt` (heuristic free-variable list per file), `params.json` (all container parameters dumped from the compiled prod container, read-only).

> **Side effect to report:** three `GET /cart` requests (`/cart`, `/site/cart`, `/en/cart`) made while checking the script tags each
> created an empty anonymous cart. `Cart\ViewController` calls `CartResolver::resolveCart()`, which creates a cart when none exists.
> Nothing else was written and the carts were not deleted. The live checkout was **not** exercised, because seeding a cart writes to the DB.

---

## 0. Things that change how Phase 4 has to be planned

1. **There are two siteaccess behaviours in v6d, and the default one is not the storefront one.**
   - `siteaccess.groups`: `site_group: [import, site, fr, de, en]` (design `helse`), `storefront_group: [site]` (design `storefront`), `default_siteaccess: en` (URIElement).
   - For scalars, `site` resolves `site_group` first, so its design is `helse` and its `page_layout` is `@ibexadesign/pagelayout.html.twig`. For `content_view`, though, `storefront_group` is merged last, so on **`/site/`** the content views are `full.product → @ibexadesign/storefront/product.html.twig` (with `params.page_layout: '@ibexadesign/storefront/layout.html.twig'`), `full.category → storefront/category.html.twig` and `card.product → storefront/product_card.html.twig`.
   - On **`/en/`, `/fr/`, `/de/`** (the default siteaccess is `en`) only the site_group config applies: `full.product → @ibexadesign/full/product.html.twig` (prototype_design_views.yaml) and `card.product → @ibexadesign/card/product.html.twig`. The catalog view `full.catalog → storefront/catalog.html.twig` is set in **both** (`prototype_design_storefront_views.yaml` from `ibexa/prototype-commerce`). There is no `category` view on en/fr/de.
   - `storefront.*` settings (name, logo, product_list_filters) are only in `storefront_group`. On en/fr/de `storefront.name` is null.
2. **Live check:**
   - `/en/product-catalog/<slug>` renders `PC/.../standard/full/product.html.twig` (a bare `<h2>` plus field dump, with a dead legacy `ses_basket` form gated by `is_basket_available`) inside the Helse pagelayout, with Helse CSS/JS only.
   - `/site/product-catalog/<slug>` renders the full storefront product page with storefront CSS/JS.
   - `/en/product-catalog` and `/en/cart` and `/en/quick-order` render the stock **storefront** layout (`ibexa-storefront-css`, `-js`, `-cart-js`, `-shopping-list-js`, plus a page entry).
   - `/en/user/order` and `/en/shopping-list` render storefront account markup inside the **Helse** pagelayout with **no** storefront CSS/JS. `account_layout` extends `page_layout`, and Helse's pagelayout has no `javascripts` block, so the account JS block is silently dropped.
   - `/en/checkout/init/x/default` gives a 500 (Helse error page, expected for a bogus cart id).
3. **Helse product content views are unresolved today.** `card/line/embed/widget/targeting/carousel/card_tall/card_dark/postcard/teaser/side_by_side/portal_widget/product` and `recommendation/product_from_catalog` resolve in the helse list only via design-helse's `FallbackLoader`. Only Creamy ships `card/line/embed/targeting/teaser/full/product`, and Creamy is not in the helse list. `full/product` resolves to the bare PC standard template.
4. **Storefront overrides extend by bundle path.** For example `@IbexaCart/themes/standard/cart/component/maincart/maincart.html.twig` and `@IbexaStorefront/themes/storefront/storefront/layout.html.twig`. Spec §7 forbids cross-bundle `extends`, so Helse overrides must **fully reimplement** each template while keeping the JS hook classes, data attributes and meta tags (§5).
5. **Broken or dangling references in the stock setup:**
   - `SF/.../storefront/quick_order.html.twig` uses `form_theme form '@ibexadesign/storefront/quick_order_form_fields.html.twig'`, which does not exist anywhere. The real file is `cart/component/quick_order/quick_order_form_fields.html.twig`.
   - `storefront/user_settings_list.html.twig` and `storefront/user_settings_update.html.twig` are configured but missing (out of scope).
   - `recommendation/product_from_catalog.html.twig` (site_group view `recommendation.product`) does not exist.
   - The `personalized` block's view is a bundle path, `@IbexaPersonalization/blocks/personalized.html.twig`, so it is **not** overridable by theme.
6. Unreferenced (dead) templates: `PC standard/product_catalog/product/index.html.twig`, `SF storefront/ibexa/recommendations/_product_list.html.twig`, `SF storefront/storefront/component/sort_order_select/sort_order_select.html.twig` (only its CSS class is used by JS).

---

## 1. Template inventory

**Counts (non-admin themes):**

| Bundle | Theme | Files |
|---|---|---|
| storefront | storefront | 89 |
| cart | standard | 10 |
| checkout | standard | 20 |
| order-management | standard | 1 |
| shopping-list | standard | 9 |
| product-catalog | standard | 14 |
| personalization | standard | 6 |
| discounts | standard | 1 |
| shipping, payment, discounts-codes, corporate-account-commerce-bridge | standard | **0** |

Total: **150 files, 120 unique `@ibexadesign` names**. 30 names exist in both the storefront theme and a standard theme; with `helse: [helse_commerce, helse, storefront, standard]` the storefront copy wins.

Admin themes are not storefront-relevant (cart 1, OM 18, shipping 24, payment 18, SL 1, PC 168, PERS 71, discounts 48, discounts-codes 5). `fieldtype-address` standard has only `address/field_type/content_fields.html.twig` (field view); its `address_country_form` lives in admin and in the storefront theme.

**Legend:**

| Column | Values |
|---|---|
| **R** (resolves to) | `SF` = storefront theme; `std:<bundle>` = standard theme of that bundle. `(shadows std)` means a standard copy also exists. |
| **Kind** | P = page (top-level render or view); Pt = partial or component; L = layout; FT = form theme |
| **Scope** | IN = reachable in Phase 4 flows; OUT = out of scope; DEAD = unreferenced |

Twig `ref` notation: `ext` = extends, `inc` = include, `emb` = embed, `imp` = import. A reference to the cart macros is `imp macros` (`@ibexadesign/cart/universals/macros.html.twig`, an `html.attributes(attr)` macro). Almost every cart, checkout and storefront component imports it.

### 1.1 Layouts and chrome (storefront)

| Name | R | Kind | Rendered by | Refs | Variables / notes | Scope |
|---|---|---|---|---|---|---|
| `storefront/layout.html.twig` | SF | L | `storefront_group.page_layout`; content-view `params.page_layout` for catalog/category/product; explicitly extended by `cart/view`, `storefront/quick_order`, `checkout/layout` (via `@IbexaStorefront/...` path) | inc `storefront/component/seo`, `quick_order_menu`, `user_menu`, `logo`, `cart/component/minicart/minicart`; include() `component/notifications/notification`; `render_esi(controller(DisabledCacheController::renderAction, {template: storefront/csrf_token / language_switcher / region_switcher / currency_switcher}))` | Emits meta `SiteAccess`, `UserId`, `CartIdentifier` (`cart.getIdentifier()`, only set on the cart page), `ActiveCurrencyCode`, `AnonymousUserId`, plus CSRF meta. Blocks: head, seo, stylesheets, body_class, body, top_menu*, language, region, currency, quick_order_menu, user_menu, header, logo, **search**, main_menu, **wishlist**, **minicart**, breadcrumbs, **content**, footer, copyright, notifications_wrapper (`data-notifications`, `data-template`), modals_wrapper (`.ibexa-store-modal-wrapper`), **javascripts**. Encore (build `storefront`): `ibexa-storefront-css`, `ibexa-storefront-js`, `-cart-js`, `-shopping-list-js`. Uses `can_view_shopping_list`. | IN (to be replaced by Helse pagelayout) |
| `storefront/account_layout.html.twig` | SF | L | Extended by order list/detail (detail via `view_base_layout`), shopping list pages | `knp_menu_render(knp_menu_get('ibexa_storefront.menu.user'), {template: storefront/knp_menu/account_menu})`; extends `view_base_layout ?? page_layout` | Blocks `account_menu`, `account_content`. Adds `ibexa-storefront-account-js` and `ibexa-storefront-shopping-list-js` in `javascripts`. | IN |
| `storefront/csrf_token.html.twig` | SF | Pt | ESI from layout | — | `csrf_token`; `ibexa_get_rest_csrf_token_intention()` → `<meta name="CSRF-Token">` (REST JS needs it) | IN |
| `storefront/component/seo.html.twig` | SF | Pt | layout | — | `ibexa_seo`, `ibexa_content_name` | IN (Helse has its own meta) |
| `storefront/component/logo.html.twig` | SF | Pt | layout, security layout | — | `ibexa_storefront_get_logo/get_name` | IN-ish (Helse chrome replaces it) |
| `storefront/component/user_menu.html.twig` | SF | Pt | layout | emb `popup_menu`, inc `user_avatar` | knp `ibexa_storefront.menu.user`; `ibexa_storefront_has_login_access/has_register_access` | IN (header account entry) |
| `storefront/component/user_avatar.html.twig` | SF | Pt | user_menu | — | — | IN |
| `storefront/component/popup_menu.html.twig` | SF | Pt | currency, language and region switchers, user_menu | `knp_menu_render` with `storefront/knp_menu/popup_menu` | `menu`, `active_item_label` | IN |
| `storefront/component/currency_switcher.html.twig` | SF | Pt | ESI from layout | inc popup_menu | knp `ibexa_storefront.menu.currency`; `ibexa_storefront_get_active_currency()` | IN (currency affects prices) |
| `storefront/component/region_switcher.html.twig` | SF | Pt | ESI | inc popup_menu | knp `ibexa_storefront.menu.region`; `ibexa_storefront_get_active_region()` | IN (optional) |
| `storefront/component/language_switcher.html.twig` | SF | Pt | ESI | inc popup_menu | knp `ibexa_storefront.menu.language` | OUT (Helse has its own switcher) |
| `storefront/component/quick_order_menu.html.twig` | SF | Pt | layout | — | `path('ibexa.quickorder.view')` | optional |
| `storefront/component/notifications/notification.html.twig` | SF | Pt | layout (JS template) | — | `label`, `message`; flash messages rendered by `store.notifications.ts` | IN |
| `storefront/component/modal/modal.html.twig` | SF | Pt | SL delete modal, list_products_table | — | `title`, `attr`, `id`, `is_closable`, `modal_dialog_footer_attr`; JS `.ibexa-store-modal--open` | IN |
| `storefront/component/notice_card/notice_card.html.twig` | SF | Pt | cart/view, checkout select_shipping, SL update | — | `type` (warning/success), `content`, `attr`; JS `ibexa-storefront-notice-card-js` | IN |
| `storefront/component/info_box.html.twig` | SF | Pt | product_view | — | `product`, `content`, `is_wide` | IN |
| `storefront/component/counter_title/counter_title.html.twig` | SF | Pt | order list/detail, SL pages | — | `header_tag_size`, `title`, `count` | IN |
| `storefront/component/tucked_menu/tucked_menu.html.twig` | SF | Pt | order list, SL list and table | — | `items` (action list); JS `store.tucked.menu.js` | IN |
| `storefront/component/image_placeholder.svg.twig` | SF | P | `PlaceholderController::imageAction` (route `ibexa.storefront.placeholder.image` `/placeholder/{w}/{h}`) | — | `width`, `height` | IN (product without image) |
| `storefront/knp_menu/account_menu.html.twig` | SF | Pt | account_layout | ext `knp_menu.html.twig` | knp menu template | IN |
| `storefront/knp_menu/popup_menu.html.twig` | SF | Pt | popup_menu | ext `knp_menu.html.twig` | knp menu template | IN |
| `storefront/form_fields.html.twig` | SF | FT | `form_theme` in catalog, category, product, checkout steps, SL create/update/view/list, register, change_password, address_country_form | ext `form_div_layout.html.twig` | Storefront form theme: `ibexa-store-input/select/choice` classes, price-range widgets, address field data attributes (`data-content-type-identifier`, `data-field-identifier`, …) used by the address-country JS. **A Helse equivalent is required.** | IN |
| `storefront/macro/address.html.twig` | SF | Pt | `from … import` in order/detail | — | `format_address` macro | IN |
| `storefront/security/layout.html.twig`, `security/login`, `security/register`, `storefront/user/change_password` | SF | P/L | `security.login_template` (overridden in v6d to `@ibexadesign/user/login.html.twig` for storefront_group), registration, password change | — | — | **OUT** |

### 1.2 Catalog (listing, category, search, filters)

| Name | R | Kind | Rendered by | Refs | Variables | Scope |
|---|---|---|---|---|---|---|
| `storefront/catalog.html.twig` | SF | P | content view `full.catalog` (`ListController::catalogAction`, match `RootLocation` of the product catalog), on both site and en/fr/de; `params.page_layout = storefront/layout` | ext `no_layout ? view_base_layout : page_layout`; inc `component/product_grid` (`title`), `component/product_search_query`; `form_theme search_form storefront/form_fields` | `products` (Pagerfanta of products), `search_form`, content view vars; entry `ibexa-storefront-product-list-js`; block `search` | IN |
| `storefront/category.html.twig` | SF | P | `full.category` (match `product_category_tag`), **site only** (`categoryAction`) | emb product_grid; `ibexa_render_field`, `ibexa_field_is_empty` | `category`, `products`, `search_form` | IN |
| `storefront/component/product_grid.html.twig` | SF | Pt | catalog, category | inc `product_search_filters` (`filters: search_form.filters`), `product_search_sort` (`form`) | `title`, `description`, `products`, `search_form`. Each product is rendered as `ibexa_render(product, {method: 'esi', viewType: 'card'})` when PIM is local, otherwise `render(controller(ibexa_storefront_get_product_render_action(), {product}))` (`ProductRenderController` → `storefront/product_card`). Pagination; `products.getNbResults()`. | IN |
| `storefront/component/product_search_filters.html.twig` | SF | Pt | product_grid | — | `filters` (form). JS `store.product.list.filters.js`: `.ibexa-store-filter`, `--collapsed`, `__more-btn`, `.ibexa-store-choice--more`. Filters configured by `storefront.product_list_filters` (site_group: `product_type`, `product_availability`, `product_price`; storefront_group: `…product_custom_price`). | IN |
| `storefront/component/product_search_sort.html.twig` | SF | Pt | product_grid | — | `form` (sort select, `.ibexa-store-sort-order-select`) | IN |
| `storefront/component/product_search_query.html.twig` | SF | Pt | catalog, product (header search) | — | `form` | IN |
| `storefront/component/sort_order_select/sort_order_select.html.twig` | SF | Pt | none | — | — | DEAD |

### 1.3 Product page and product cards

| Name | R | Kind | Rendered by | Refs | Variables | Scope |
|---|---|---|---|---|---|---|
| `storefront/product.html.twig` | SF | P | `full.product` on **site** (`Storefront\Controller\Product\ViewController::viewAction`), `page_layout` param = storefront/layout | inc `component/product_view`, `product_search_query`; `ibexa_storefront_create_inline_product_search_form()`, `ibexa_get_product_catalog_root()` | `product` (resolved variant, `?variant=<code>`), `assets`, `cart_form` (add-to-cart FormView, `cart_form.variant` choice), `csrf_token`, `content`, `location`; entry `ibexa-storefront-product-details-js` (slider and variant select) | IN |
| `storefront/component/product_view.html.twig` | SF | Pt | product.html.twig | inc `product_assets`, `discount/discount_info`, `product_availability`, `price/price`, `discount/discount_price`, `product_attributes`, `shopping_list/component/add_to_shopping_list`; emb `discount/discount_badge`, `cart/component/add_to_cart/add_to_cart` (`product_code`, `is_product_with_variants`, `is_disabled`, `attr`), `info_box` ×2 | `product.price` → `getNewestMoney()`, DiscountStamp (`price.last('Ibexa\\Discounts\\Value\\Price\\Stamp\\DiscountStamp')`); `ibexa_is_product_available`, `ibexa_discounts_render_discount_badge`, `ibexa_storefront_are_discounts_enabled/are_shopping_lists_enabled`; the variant form has `data-product-variant-view-link-template` = `ibexa_path(content, {variant: '__variant_code__'})`; selector `#add_to_cart_variant`, class `ibexa-store-add-to-cart__variant-selector` | IN |
| `storefront/component/product_assets.html.twig` | SF | Pt | product_view | — | `assets` collection; `ibexa_render_product_asset`; JS slider `.ibexa-store-product-slider`, `__thumbnail(--active)`, `__thumbnails`, `__image-preview img` | IN (gallery) |
| `storefront/product_assets.html.twig` | SF | Pt | `product_catalog.asset_templates` (storefront_group) → PC asset preview | `render(controller(...))` | `asset` | IN-ish (site only) |
| `storefront/component/product_attributes.html.twig` | SF | Pt | product_view | — | `ibexa_product_catalog_group_attributes(product)`, `ibexa_format_product_attribute` | IN |
| `storefront/component/product_availability/product_availability.html.twig` | SF | Pt | product_view, product_card, maincart_item | ext `component/product_status/product_status` | `is_available` (+`attr`) | IN |
| `storefront/component/product_status/product_status.html.twig` | SF | Pt | base for availability and entry-violation | — | block `content` | IN |
| `storefront/component/price/price.html.twig` | SF | Pt | product_view, product_card, order list | — | `price` (Money), `type`; `ibexa_format_price` | IN |
| `storefront/component/discount/discount_badge.html.twig` | SF | Pt | product_view, product_card, discount_info | — | `size`, `attr`, `badge_content` | IN |
| `storefront/component/discount/discount_info.html.twig` | SF | Pt | product_view, cart summary | emb discount_badge | `attr`, `badge_content`, `label_content`, `description_content`, `size`, `type` | IN |
| `storefront/component/discount/discount_price.html.twig` | SF | Pt | product_view, product_card | — | `price`, `original_price` | IN |
| `component/discount_badge.html.twig` | std:discounts | Pt | `ibexa_discounts_render_discount_badge()` (`DiscountsRuntime`) | — | discount | IN |
| `storefront/product_card.html.twig` | SF | P (sub-request) | content view `card.product` on **site** (storefront_group); `ProductRenderController::renderAction` (remote PIM); via `ibexa_render(viewType card)` from product_grid | emb discount_badge; inc availability, price, discount_price, `cart/component/add_to_cart` (`product_code`, `is_disabled`, `attr`), `shopping_list/component/add_to_shopping_list` | `content` (product content or product), `route`/`parameters` (remote PIM); computes product, price, discount; `ibexa_get_product_price`, `ibexa_is_product_variant` test | IN |
| `storefront/ibexa/recommendations/_product_list.html.twig` | SF | Pt | none | inc product_card | — | DEAD |
| `full/product.html.twig` | std:product-catalog | P | **en/fr/de** `full.product` and `full.product_storefront` (site_group, `prototype_design_views.yaml`); PC default matcher fallback | ext `no_layout ? view_base_layout : page_layout` | `content`, `is_basket_available` (legacy `ibexa.commerce.basket.add` form, dead) | IN: **Helse must ship `full/product.html.twig`** |
| `card/product`, `line/product`, `embed/product`, `widget/product`, `targeting/product`, `carousel/product`, `carousel/product_folder`, `card_tall/product`, `card_dark/product`, `postcard/product`, `teaser/product`, `side_by_side/product`, `portal_widget/product` (ContentType match), `recommendation/product_from_catalog` | none in helse list (Creamy-only for card/line/embed/targeting/teaser) | Pt | site_group content views (`prototype_design_views.yaml`). `*_storefront` variants use controller `Storefront\Controller\Product\ViewController::viewAction`, so they get `product`, `assets`, `cart_form`, `csrf_token`, and are matched only when `IsStorefrontEnabled` (= `config.hasParameter('storefront.name')`) | — | `content`, `location`; with storefront also `product`, `cart_form` | IN (the task's `content_view.{card,line,embed,widget}.product` / `product_storefront`) |
| `product_catalog/field_type/product.html.twig` | std:PC | Pt | `field_templates` (block `ibexa_product_specification_field`) | — | `content` → `ibexa_get_product`; attribute table | IN (spec field) |
| `product_catalog/field_type/customer_group.html.twig` | std:PC | Pt | `field_templates` | — | — | OUT |
| `product_catalog/product/attributes/attribute_blocks.html.twig` | std:PC | Pt | `ibexa_product_catalog.templates.attributes` (always appended) | — | block `generic_attribute` (`value`); used by `ibexa_format_product_attribute` | IN (keep or extend via config) |
| `product_catalog/richtext/embed/product{,_inline,_denied,_inline_denied,_not_found,_inline_not_found}.html.twig` (6) | std:PC | Pt | `fieldtypes.ibexa_richtext.embed.product*` | — | `product`, `embedParams` | IN (rich text product embeds) |
| `product_catalog/product/index.html.twig` | std:PC | P | none | ext pagelayout | — | DEAD |
| `address/field_type/content_edit_form/address_country_form.html.twig` | SF | Pt (AJAX) | `fieldtype-address` `AddressController` (routes `ibexa.address.country.form.create/update`): re-renders the address form when the country changes | `form_theme form storefront/form_fields` | `form` | IN (checkout and registration address) |

### 1.4 Cart and mini cart

| Name | R | Kind | Rendered by | Refs | Variables / JS hooks | Scope |
|---|---|---|---|---|---|---|
| `cart/view.html.twig` | SF (shadows std:cart) | P | route `ibexa.cart.view` `/cart/{identifier?}` → `Cart\ViewController::renderAction` → `CartView` | ext **`@ibexadesign/storefront/layout.html.twig`** (std version extends pagelayout); inc notice_card ×5, `cart/component/maincart/maincart` (`checkout_identifier`, `checkout_step`) | `cart`; flashes `checkout_errors`, `quick_order_errors/successes`, `cart_products_with_errors_codes`, `reorder_errors*`, `shopping_list_to_cart_warnings`; entry `ibexa-storefront-notice-card-js` | IN |
| `cart/component/maincart/maincart.html.twig` | SF (ext `@IbexaCart/.../maincart`) | Pt | cart/view | inc `cart/component/summary/summary` (`cart`, `cart_identifier`, `attr`), `maincart_empty_cart`; include() `maincart_entry_violation_status` (JS template); groups `storefront-before/after-maincart` | `cart`, `checkout_identifier`, `checkout_step`; `data-item-template`, `data-net-price-template`, `data-entry-violation-status-template`, `data-max-number-of-entries-message`, `data-products-to-highlight-codes`; classes `.ibexa-crt-maincart`, `__items-container`, `__item`, `__quantity-input`, `__remove-item-btn`, `.ibexa-store-maincart`, `__items-counter-value`, `__clear-cart-btn`, `__empty-cart-container(--hidden)`, `__summary-wrapper(--hidden)`, `__wishlist-btn` | IN |
| `cart/component/maincart/maincart_item.html.twig` | SF (ext std) | Pt (JS item template) | maincart `data-item-template` | inc product_availability ×2 | `data-cart-entry-identifier`, `data-product-code`; `.ibexa-store-maincart-item__price-net`, `__subtotal-price-net`, `__price-original-net`, `__subtotal-original-price-net`, `__availability(--in/--out/--hidden)`, `__statuses`, `__entry-violation-status`, `__discount-badge`, `__wishlist-btn` | IN |
| `cart/component/maincart/maincart_empty_cart.html.twig` | SF | Pt | maincart | — | `ibexa_url(ibexa_get_product_catalog_root())` | IN |
| `cart/component/maincart/maincart_entry_violation_status.html.twig` | SF | Pt | maincart (JS template) | ext product_status | `content` | IN |
| `cart/component/summary/summary.html.twig` | SF (ext std) | Pt | maincart | imp macros; emb/inc `discount/discount_info`; groups `storefront-before/after-summary` | `cart`, `cart_identifier`, `checkout_identifier`, `checkout_step`. **Checkout button href**: `path('ibexa.checkout.step', {identifier, step})` when resuming, else `path('ibexa.checkout.init', {cartIdentifier})` (`.ibexa-store-maincart-summary__action--go-to-checkout`). Coupon UI `.ibexa-store-maincart-summary-coupon__input/apply-btn/remove-btn/error/coupon`; `data-net-price-template`, `data-tax-item-template`, `data-tax-item-label-template`, `data-coupon-badge-template`, `data-discount-info-template`, `data-error-info-*`; `.ibexa-crt-summary`, `__item--subtotal/--tax/--total`, `__item-value` | IN |
| `cart/component/summary/summary_item.html.twig` | SF (ext std) | Pt | summary | — | label and value row | IN |
| `cart/component/minicart/minicart.html.twig` | SF (ext std) | Pt | layout `minicart` block (wrapped in `<a href=path('ibexa.cart.view')>`) | groups `storefront-before/after-minicart` | `count` (default 0, JS fills it); `.ibexa-crt-minicart`, `__counter`, `.ibexa-store-minicart` | IN |
| `cart/component/add_to_cart/add_to_cart.html.twig` | SF (ext std) | Pt | product_view, product_card (Creamy: card/embed/full) | groups `storefront-before/after-add-to-cart` | `product`, `product_code`, `is_disabled`, `is_product_with_variants`, `attr`, `quantity_input_attr`, `add_to_cart_btn_attr`; `ibexa_can_be_added_to_cart(product)`; `.ibexa-crt-add-to-cart[data-product-code]`, `__quantity-input`, `__add-to-cart-btn`, `.ibexa-store-add-to-cart`, `__quantity-input--highlight`. Blocks `component/content/quantity/add_to_cart_btn/add_to_cart_btn_label`. | IN |
| `cart/component/quick_order/quick_order.html.twig` + `quick_order_form_fields.html.twig` | SF (ext std) | Pt | `storefront/quick_order.html.twig` | form | `.ibexa-crt-quick-order__entries/__entry/__add-entry-btn/__delete-entry-btn/__file`, `.ibexa-store-quick-order__file-*` | optional |
| `storefront/quick_order.html.twig` | SF | P | route `ibexa.quickorder.view` `/quick-order` (`QuickOrder\ViewController`, `QuickOrderView`) | ext storefront/layout; inc quick_order; **form_theme points at a missing template** | `form` | optional |
| `cart/universals/macros.html.twig` | std:cart | Pt | imported by ~35 templates | — | `html.attributes(attr)` | IN (Helse can keep using it, or ship its own) |

### 1.5 Checkout

Steps are rendered by `CheckoutController::stepAction` (route `ibexa.checkout.step` `/checkout/{identifier}/step/{step}`) via each transition's `metadata.controller`.

`checkout/layout.html.twig` (SF) extends `@IbexaStorefront/themes/storefront/storefront/layout.html.twig` (bundle path), overrides `top_menu` (continue-shopping link to `ibexa.cart.view` unless `hide_continue_shopping_link`) and `header` (inc `checkout/component/steps`), clears main_menu/breadcrumbs/footer, and adds `ibexa-storefront-checkout-js`. The std version extends `pagelayout` and loads the `ibexa` build entry `ibexa-checkout-billing-and-shipping-js`.

| Name | R | Kind | Controller | Variables | Includes |
|---|---|---|---|---|---|
| `checkout/step/select_address.html.twig` | SF | P | `AddressStepController::renderStepView` | `current_step`, `checkout`, `form` (billing_address, shipping_address, …), `entries_count` | quick_summary, **billing_address (std only)**, **shipping_address (std only)**, actions (`label`, `href`, `identifier`); `form_theme form storefront/form_fields`; `.ibexa-store-checkout__addresses-form`, `[data-ibexa-address-selector]` |
| `checkout/step/select_shipping.html.twig` | SF | P | `ShippingStepController` | `current_step`, `checkout`, `form`, `shipping_and_payment_errors`, `previous_step` | quick_summary, notice_card, **shipping_method (std)**, **payment_method (std)**, actions |
| `checkout/step/select_billing_address.html.twig` | SF | P | `BillingStepController` (virtual-only carts) | `current_step`, `checkout`, `form`, `entries_count` | quick_summary, billing_address, actions |
| `checkout/step/select_payment_method.html.twig` | SF | P | `PaymentStepController` (virtual) | `current_step`, `checkout`, `form`, `previous_step` | quick_summary, payment_method, actions |
| `checkout/step/summary.html.twig` | SF | P | `SummaryStepController` | `current_step`, `checkout`, `form`, `summary` (cart summary), `shipping_summary`, `total_price`, `is_cart_valid`, `are_discounts_valid`, `pay_button_label`, `billing_address`, `shipping_address`, `shipping_method`, `payment_method` (merged from `Summary\DefaultStep/VirtualProductsStep::getViewOptions()`) | quick_summary; emb **order_summary (std)**, **price_summary (std)**; `ibexa_format_price`, `ibexa_storefront_are_discounts_enabled` |
| (process_order) | — | — | `ProcessOrderStepController` (hidden, redirects) | — | — |
| `checkout/step/complete.html.twig` | SF | P | `CompleteStepController::renderCompleteView` | `current_step`, `checkout`, `order_identifier`, `payment`, `can_view_order` | emb `checkout/component/confirmation_block` |

**Checkout components:**

| Name | Source | Notes |
|---|---|---|
| `actions` | SF ext std | `form_row` submit; `ibexa_checkout_step_path` |
| `block` | SF ext std | inc `block_header` |
| `block_header` | SF | — |
| `confirmation_block` | SF | links to catalog root and `ibexa.storefront.order.detail` |
| `quick_summary` | SF ext std | `label`; cart link |
| `step` | SF ext std | One step chip; variables come from `steps` |
| `steps` | SF ext std | `ibexa_checkout_steps(checkout)`, `ibexa_checkout_step_label/number/path` |
| `billing_address`, `shipping_address`, `shipping_method`, `payment_method` | std:checkout only | Ext `checkout/component/block`. `billing_address` uses `ibexa_field_value` and `data-ibexa-address-selector` with `billing_address_form`/`select_address_form`; the rest render `*_form` with `*_form_options`. |
| `order_summary` | std:checkout only | `ibexa_checkout_summary_entries(checkout)`, `ibexa_format_price` |
| `price_summary` | std:checkout only | `ibexa_checkout_summary_vat_summaries`, coupon `form_widget` |

All checkout templates are IN scope: 15 SF names plus 6 std-only components (the std step and layout copies are shadowed).

### 1.6 Orders, order detail and shipments

| Name | R | Kind | Rendered by | Variables | Scope |
|---|---|---|---|---|---|
| `storefront/order/list.html.twig` | SF | P | route `ibexa.storefront.order.list` `/user/order` → `Order\ListController::listAction` → `ListView` (page_layout injected by `ViewTemplatesSubscriber`) | `orders` (Pagerfanta), `search_form` (form_theme `storefront/order/search_form_fields`), `can_be_reordered_map`; `ibexa_order_render_status_badge`, `ibexa_full_datetime`; reorder → `ibexa.checkout.reorder`; JS `ibexa-storefront-account-js` (`store.order.list.filters.js`: `.ibexa-store-order-list__filters-*`) | IN |
| `storefront/order/search_form_fields.html.twig` | SF | FT | list | ext `storefront/form_fields` | IN |
| `storefront/order/detail.html.twig` | SF | P | `ibexa.storefront.order.detail` `/user/order/{orderIdentifier}` → `DetailController::viewAction` → `DetailView` | `order`, `product_map`, `can_be_cancelled`, `cancel_form` (POST `ibexa.storefront.order.cancel`), `shipment` (last shipment), `payment` (last payment), `can_be_reordered`. **Shipments shown here**: `ibexa_shipment_status_label/primary_color/secondary_color(shipment)`; payment `ibexa_payment_status_*`; `ibexa_order_are_discounts_enabled`; address macro | IN |
| `storefront/order/detail_item.html.twig` | SF | Pt | include() from detail | `item`, `product_map`; `ibexa_format_price`, `ibexa_is_pim_local`, `ibexa_path` | IN |
| `order_management/component/status_badge.html.twig` | SF | Pt | `ibexa_order_render_status_badge()` (`OrderManagementRuntime`) | order status | IN |
| `page_builder/blocks/orders.html.twig` | std:OM | Pt | PB block `orders` (category Commerce, visible) | `orders`, `columns`, …; `ibexa_order_status_label`, `ibexa_format_price` | borderline (portal-oriented; decide) |

There are no storefront shipment pages: shipping routes `/shipment`, `/shipment/{id}` are `siteaccess_group_whitelist: admin_group`, and shipping/payment ship only admin templates. "Shipments" in the storefront means the shipment block on the order detail page.

### 1.7 Shopping lists / wish list

Routes (shopping-list attribute routes, not SA-restricted): `ibexa.shopping_list.list` `/shopping-list`, `.view` `/shopping-list/{identifier}`, `.create`, `.update` `/{id}/update`, `.add` `/shopping-list/add`, `.delete`, `.bulk_delete`, `.clear`, `.remove_entries`. Storefront adds `ibexa.storefront.shopping_list.default` `/user/shopping-list`, `.add_to_cart`, `.add_selected_to_cart`.

Storefront subscribers (`SF/Resources/config/shopping_list_integration.yaml`, loaded only when IbexaShoppingListBundle is registered) inject these view parameters:

| Parameter | Subscriber |
|---|---|
| `can_create/view/edit/delete_shopping_list` | PermissionsViewSubscriber |
| `shopping_list_total_count` and limits | LimitsViewSubscriber |
| `selected_entries_form`, `shopping_list_collection` | DetailsViewSubscriber |
| `selected_entries_form`, `remove_entries_form`, `shopping_list_collection` | UpdateViewSubscriber |
| `bulk_remove_entries_form` | BulkRemoveFormSubscriber |
| `default_shopping_list` | DefaultShoppingListViewSubscriber |
| `shopping_list_collection` on product views | ProductCatalogViewsSubscriber |
| `page_layout` | ViewTemplatesSubscriber |
| account menu item | UserMenuSubscriber |

| Name | R | Kind | Rendered by | Variables | Scope |
|---|---|---|---|---|---|
| `shopping_list/list.html.twig` | SF (shadows std) | P | `ShoppingListListController` → `ShoppingListListView` | `shopping_lists` (pager), filter_form (form_theme), create form, permissions; inc counter_title, delete modal, tucked_menu ×2; ext account_layout | IN |
| `shopping_list/view.html.twig` | SF (shadows std) | P | `ShoppingListViewController` → `ShoppingListDetailsView` | `shopping_list`, `delete_form`, `selected_entries_form`, `shopping_list_collection`; inc counter_title, delete modal, `list_products_table` | IN |
| `shopping_list/update.html.twig` | SF (shadows std) | P | `ShoppingListUpdateController` | `shopping_list`, `form`, `selected_entries_form`, `remove_entries_form`; inc notice_card, list_products_table; entry notice-card-js | IN |
| `shopping_list/create.html.twig` | SF (shadows std) | P | `ShoppingListCreateController` | `form` | IN |
| `shopping_list/no_default_list.html.twig` | SF | P | `DefaultViewController` (`/user/shopping-list`) when there is no default list; otherwise redirects to `.view` | — | IN |
| `shopping_list/list_products_table.html.twig` | SF | Pt | view, update | `entries`, `shopping_list`, `shopping_lists`, `can_edit/delete_shopping_list`, `wrapper_class`, `table_container_class`, `show_bulk_checkboxes/actions`, `show_pagination`; `ibexa_get_products_that_can_be_added_to_cart`, `ibexa_format_price`; modal, add_to_shopping_list, tucked_menu | IN |
| `shopping_list/component/modals/delete_shopping_list_confirmation_modal.html.twig` | SF | Pt | list, view | emb modal | IN |
| `shopping_list/component/add_to_shopping_list/add_to_shopping_list.html.twig` | SF (ext std) | Pt | product_view, product_card, list_products_table | `product_code`, `is_simple`, `is_disabled`, `attr`; `data-product-code`, `data-product-id`, `data-shopping-lists-related-entry-map`, `data-max-number-of-entries-message`; `.ibexa-store-add-to-shopping-list(--collapsed/--simple)`, `__popup(--top)`, `__toggler-btn` | IN |
| `shopping_list/component/shopping_lists_list/shopping_lists_list.html.twig` + `_item` | SF (ext std) | Pt | add_to_shopping_list | `data-initial-items`, `data-initial-selection`, `data-list-item-template`, `data-wishlist-name`, `data-can-create-shopping-list(-error-message)`, `data-shopping-list-limit(-error-message)`, `data-default-badge-text`; `.ibexa-sl-shopping-lists-list__*`, `.ibexa-sl-shopping-lists-list-item__checkbox` | IN |
| `shopping_list/add.html.twig` | std:SL only | P | `AddProductToShoppingListController` (`/shopping-list/add`, non-JS fallback) | `products`, `forms`; ext pagelayout | IN (no-JS path) |
| `shopping_list/universals/macros.html.twig` | std:SL | Pt | SL components | — | IN |

### 1.8 Page Builder blocks (commerce and personalization)

Block config was read from the compiled `ibexa.field_type.page.block.config`. v6d's `prototype_page_blocks.yaml` and `prototype_page_views.yaml` do **not** touch any of these.

| Block | View template (default) | Overridable by theme path? | Variables |
|---|---|---|---|
| `product_collection` (PIM) | `@ibexadesign/product_catalog/page_builder/blocks/product_collection.html.twig` (std:PC) | yes | `products` (list of ProductInterface), `block_class`, block context; `ibexa_is_pim_local`, `ibexa_http_cache_tag_relation_ids`, `ibexa_render_field(product.content,'name')` |
| `catalog` (PIM) | `…/blocks/catalog.html.twig` | yes | `products` (from `default_catalog` / `catalog_map` by customer group, `limit`) |
| `product_embed` (PIM) | `…/blocks/product_embed.html.twig` | yes | `products` (single) |
| `bestsellers`, `last_purchased`, `last_viewed`, `recently_added` (Commerce) | `@ibexadesign/personalization/page_builder/blocks/<name>.html.twig` (std:PERS) | yes | `scenario`, `product_types`, `limit`, `block_class`, `block_name`; body = `render(controller('ibexa_personalization::showRecommendationsAction', {scenario, outputType, limit, template: '@ibexadesign/personalization/page_builder/blocks/pim_block_preview.html.twig', attributes: ['name']}))` → `pim_block_preview` gets `recommendations` (items with `.name`), `templateId` |
| `dynamic_targeting` | `…/blocks/dynamic_targeting.html.twig` | yes | `ibexa_personalization_dynamic_targeting_block_recommendations(content, default_scenario, default_output, scenario_map, ['name','title','image'], limit)`; links `ibexa-personalization-css` (`ibexa` build) |
| `personalized` | **`@IbexaPersonalization/blocks/personalized.html.twig`** (bundle path) | **no**: needs a block view entry in `ibexa_fieldtype_page.blocks.personalized.views` (prepend) | `scenario`, `output`, `number`; sub-template `@IbexaPersonalization/preview/personalized.html.twig` (attrs title, intro, image, uri), also passed as a bundle path |
| `orders` (Commerce) | `@ibexadesign/page_builder/blocks/orders.html.twig` (std:OM, priority -255) | yes | see §1.6 |

PB block config templates (`page_builder/block/config/*`) are admin-side and out of scope.

---

## 2. Template names set in semantic config

The **Override** column says how Helse can replace each template. "Theme path" means dropping `helse_commerce/<same logical path>` in place; "config" means a config entry is needed.

| Setting | Value | Source | Override |
|---|---|---|---|
| `ibexa_design_engine.design_list.storefront` | `[storefront, standard]` | `SF/Resources/config/prepend.yaml` | n/a |
| `webpack_encore.builds.storefront` | `public/assets/storefront/build` | SF prepend | n/a; Helse must keep it if it uses storefront entries |
| `storefront_group.content_view.full.catalog/category/product`, `card.product` | `storefront/catalog`, `category`, `product`, `product_card` (+ `params.page_layout: '@ibexadesign/storefront/layout.html.twig'`) | SF prepend | theme path (all `@ibexadesign`); `page_layout` param → Helse can ship `helse_commerce/storefront/layout.html.twig`, or prepend views with its own params |
| `site_group.content_view.full.catalog`, `full.product` | `storefront/catalog` + `page_layout` param; `full/product_from_catalog` (overridden) | v6d `prototype_design_storefront_views.yaml` (from prototype-commerce; must stay per §7) | theme path |
| `site_group.content_view.*.product(_storefront)` (14 view types) | `@ibexadesign/<viewtype>/product.html.twig`, `recommendation/product_from_catalog` | v6d `prototype_design_views.yaml` | theme path |
| `storefront_group.page_layout` | `@ibexadesign/storefront/layout.html.twig` | SF `defaults.yaml` | theme path (`storefront/layout.html.twig`); only used on `site`, where scalar `page_layout` actually resolves to the site_group `pagelayout.html.twig` |
| `storefront_group.product_catalog.asset_templates` | `[{template: '@ibexadesign/storefront/product_assets.html.twig'}]` | SF prepend | theme path |
| `default.product_catalog.asset_templates` | `@ibexadesign/product_catalog/assets_preview.html.twig` | PC defaults | theme path |
| `storefront_group.user_change_password.templates.form`, `user_settings.templates.list`, `security.login_template`, `user_registration.templates.form`, `user_settings_update_view` | storefront/user/…, security/… (login overridden to `@ibexadesign/user/login.html.twig` in v6d) | SF defaults/prepend | OUT of scope |
| `storefront.product_render_action` | `Ibexa\Bundle\Storefront\Controller\Product\ProductRenderController::renderAction` | SF | config (remote-PIM card rendering) |
| `storefront.main_menu` / options | `ibexa_storefront.menu.taxonomy` / `taxonomy_name: product_categories` | SF defaults | knp menu alias, config |
| `storefront.product_list_filters`, `product_list_limit`, `catalog` | see §0 | v6d `prototype_storefront_catalog.yaml`, `ibexa_storefront.yaml` | config |
| `field_templates` | `product_catalog/field_type/product`, `customer_group` (priority 1); `address/field_type/content_fields` | PC prepend, fieldtype-address | theme path, or add a Helse field_templates entry at higher priority |
| `fieldtypes.ibexa_richtext.embed.product*` (6) | `product_catalog/richtext/embed/*` | PC prepend | theme path |
| `ibexa_product_catalog.templates.attributes` | `[product_catalog/product/attributes/attribute_blocks]` (always appended last) | PC Configuration | config to add Helse attribute blocks; theme path to replace |
| `ibexa_fieldtype_page.blocks.<block>.views` | §1.8 | PC `page_builder/blocks.yaml`, PERS `blocks.yaml`, OM prepend | theme path, except `personalized` (bundle path → config) |
| Controller-hardcoded `@ibexadesign/...` | `cart/view`, `checkout/step/*` ×6, `storefront/order/list`, `detail`, `quick_order`, `product_card`, `component/image_placeholder.svg`, `shopping_list/{list,view,create,update,add,no_default_list}`, `address/field_type/content_edit_form/address_country_form`, `order_management/component/status_badge` (runtime), `component/discount_badge` (runtime) | PHP | theme path only |
| Form themes (`form_theme` tags in templates) | `@ibexadesign/storefront/form_fields.html.twig`, `@ibexadesign/storefront/order/search_form_fields.html.twig`, `@ibexadesign/storefront/quick_order_form_fields.html.twig` (missing) | Twig | theme path |
| `twig.form_themes` (global) | `@ibexadesign/fields/captcha.html.twig`, `form_div_layout`, … (no storefront theme) | — | — |
| `twig.globals.show_cart_menu` | `%env(bool:DEMO_SHOW_CART_MENU)%` (default true) | v6d `prototype_creamy_commerce_twig.yaml` (Creamy commerce) | global var a Helse header could honour |
| Checkout workflow | §3 | CHK `workflow.yaml` | config |
| Shopping list limits | `max_lists_per_user: 10`, `max_entries_per_list: 100`, `list_per_page_limit: 25` | v6d `prototype_shopping_list.yaml` | config |
| Shipping and payment methods | courier, parcel_machine, self_pickup, express_delivery; credit_card, paypal, money_transfer (payum gateway `online: offline`) | v6d `prototype_shipping_payment.yaml`, `prototype_payum.yaml` | config |

Twig-component extension points (`ibexa_twig_component_group('storefront-before|after-add-to-cart|minicart|maincart|summary')`) exist, but **no component is registered to them** in v6d (grep of vendor and config).

---

## 3. Checkout workflow(s)

- One Symfony workflow, **`ibexa_checkout`** (state_machine, `CHK/Resources/config/workflow.yaml`), supports `CheckoutInterface`, marking `status`, initial `initialized`.
- **Places:** initialized, address_selected, shipping_selected, billing_address_selected, payment_method_selected, summarized, processed, completed (final).
- **Transitions** (metadata `controller`, `label`, `next_step`, `previous_step`):

| Transition | Label | Controller | Template | Next |
|---|---|---|---|---|
| `select_address` (physical) | "Billing & shipping address" | AddressStepController | `checkout/step/select_address` | select_shipping |
| `select_shipping` (physical) | "Shipping & payment method" | ShippingStepController | `select_shipping` (shipping and payment method in one form) | summary |
| `select_billing_address` (virtual) | "Billing address" | BillingStepController | `select_billing_address` | select_payment_method |
| `select_payment_method` (virtual) | "Payment method" | PaymentStepController | `select_payment_method` | summary |
| `summary` | "Payment & summary" | SummaryStepController | `summary` | process_order |
| `process_order` (hidden) | — | ProcessOrderStepController | no template | complete |
| `complete` | "Order confirmation" | CompleteStepController::renderCompleteView | `complete` | — |
| `to_initialize` (hidden) | — | — | — | — |

- **Strategy selection** (`ibexa.checkout.workflow.strategy`):
  - `DefaultConfiguredWorkflow` (priority 100) applies only if `ibexa.repositories.<repo>.checkout.workflow` is set. It is **not set in v6d**.
  - `VirtualProductsWorkflow` (-80): all cart items virtual → `ibexa_checkout` starting at `select_billing_address`.
  - `DefaultWorkflow` (-100): `ibexa_checkout` starting at `select_address`.
  - **v6d therefore uses `ibexa_checkout`**: physical path address → shipping → summary → (process) → complete; virtual path billing → payment → summary → complete.
- **Entry:** cart summary button → `ibexa.checkout.init` `/checkout/init/{cartIdentifier}/{checkoutName}` (checkoutName optional) → redirect to `ibexa.checkout.step`. Reorder: `ibexa.checkout.reorder` `/checkout/reorder/{orderIdentifier}`.
- No other checkout workflow exists in vendor. Corporate and portal use the same one.

---

## 4. What `prototype-design-creamy-commerce` covers (paths only)

**Config:**

- **No** design list, views or workflows of its own; its extension's `prepend()` is empty.
- `ibexa.json` copies two files: `prototype_creamy_commerce_framework.yaml` (`env(DEMO_SHOW_CART_MENU): 'true'`) and `prototype_creamy_commerce_twig.yaml` (twig global `show_cart_menu`).
- Encore: `creamy-commerce-styles` entry (`public/scss/storefront.scss`) in the `ibexa` build.
- The `creamy_commerce` design list is defined by `prototype-design-creamy` (v6d `prototype_creamy_design.yaml`): `[creamy_commerce, creamy, storefront, base_theme, base, standard]`.

**Templates** (33, theme `creamy_commerce`):

| Path | Purpose |
|---|---|
| `pagelayout.html.twig` | Extends Creamy pagelayout and adds `creamy-commerce-styles` |
| `layout/meta.html.twig` | **Adds the storefront meta tags** (CSRF via ESI, SiteAccess, UserId, CartIdentifier, ActiveCurrencyCode, AnonymousUserId) |
| `layout/header_styles.html.twig` | `ibexa-storefront-css` |
| `layout/header_scripts.html.twig` | `ibexa-storefront-js`, `-cart-js`, `-shopping-list-js` |
| `layout/navigation.html.twig`, `navigation/top.html.twig`, `navigation/mobile_top.html.twig` | Account and cart menu items; top includes `cart/component/inline_cart` |
| `cart/component/inline_cart.html.twig` | Header mini cart |
| `cart/component/add_to_cart/add_to_cart.html.twig` | Button label override |
| `cart/view.html.twig` | Cart page on the site pagelayout (not storefront/layout) |
| `card/product.html.twig`, `embed/product.html.twig`, `full/product.html.twig` | Creamy product views plus add_to_cart embed; full also adds sale countdown and add_to_shopping_list |
| `ui/sale_countdown.html.twig` | Sale countdown widget |
| `checkout/layout.html.twig` | Checkout on the site pagelayout: steps in `content_header`, hides chrome, `ibexa-storefront-checkout-js` |
| `checkout/step/{select_address,select_billing_address,select_payment_method,select_shipping,summary,complete}.html.twig` | Wrap the `@IbexaStorefront` versions |
| `checkout/component/order_summary.html.twig` | Order summary |
| `storefront/account_layout.html.twig` | Container wrapper |
| `storefront/catalog.html.twig` | Extends pagelayout; product-list JS |
| `storefront/component/product_grid.html.twig`, `product_search_filters.html.twig`, `product_search_sort.html.twig`, `price/price.html.twig`, `product_availability/product_availability.html.twig`, `quick_order_menu.html.twig` | Catalog and product components |
| `storefront/form_fields.html.twig` | Price min/max widgets |
| `storefront/order/detail.html.twig` | Order detail |
| `storefront/quick_order.html.twig` | Quick order page |

Creamy (non-commerce) also ships `full/card/line/embed/teaser/targeting/product.html.twig`, `product_catalog/page_builder/blocks/product_collection.html.twig` and `ui/product_attributes.html.twig`. All are part of the §10 coverage list.

**Creamy's approach** (useful pattern): put commerce pages on the site pagelayout, and make the pagelayout emit the storefront meta tags and storefront Encore entries. It does **not** reimplement cart, summary, checkout components, the shopping list or orders. Those fall through to `storefront`.

**Coverage checklist from Creamy:** pagelayout meta and scripts, header mini cart and account entries, cart page, checkout layout and 6 steps and order_summary, catalog page and grid, filters, sort, price, availability, product card/embed/full, form_fields, order detail, account layout, quick order.

---

## 5. Front-end JS

**Build.** `storefront` Encore build (`SF/Resources/encore/ibexa.webpack.internal.config.js`) outputs to `public/assets/storefront/build`. It uses TypeScript and Sass, with aliases `@ibexa-cart`, `@ibexa-checkout`, `@ibexa-shopping-list`, `@ibexa-admin-ui`.

| Entry | Contents |
|---|---|
| `ibexa-storefront-css` | storefront.scss (58 KB) |
| `ibexa-storefront-js` | modals, notifications, btn.trigger, popup.menu, tucked.menu, sort.order.select |
| `ibexa-storefront-cart-js` | `cart.components.js` (77 KB) |
| `ibexa-storefront-shopping-list-js` | `shopping.list.components.ts` and `store.add.to.shopping.list.ts` when SL is installed, else a dummy (57 KB) |
| `ibexa-storefront-account-js` | `store.order.list.filters.js` plus (with SL) `store.shopping.list.{list,view,update}.ts` |
| `ibexa-storefront-checkout-js` | billing.and.shipping.address.step |
| `ibexa-storefront-product-details-js` | product.slider, variant.select |
| `ibexa-storefront-product-list-js` | product.list.filters |
| `ibexa-storefront-notice-card-js` | notice card |
| `ibexa-storefront-security-css/js` | address field; out of scope |

- The `ibexa` build adds `ibexa-checkout-billing-and-shipping-js` (CHK, used by the std checkout layout) and `ibexa-personalization-css` (dynamic_targeting block). Helse uses `helse-styles` and `helse-js` in the `ibexa` build.
- **No jQuery** anywhere (checked storefront, cart, checkout and shopping-list JS). No `Translator` or `Routing` globals either: strings come from `data-*` templates rendered by Twig, and endpoints are hardcoded REST paths (`/api/ibexa/v2/cart`, `/cart/view`, `/cart/authorize`, `/shopping-list`, `/discounts_codes/`, `/product/catalog/products/`).
- **Globals:** `window.ibexaCart`, `window.ibexaShoppingList`.
- **Meta tags the JS reads:** `CSRF-Token`, `SiteAccess`, `UserId`, `CartIdentifier`, `ActiveCurrencyCode`, `AnonymousUserId`. A Helse pagelayout must emit them, as Creamy's `layout/meta` does. Without them the cart and shopping-list JS cannot authenticate or create a cart.
- **`cart.components.js`** boots on:
  - `.ibexa-store-minicart` → Minicart; the counter is `.ibexa-crt-minicart__counter`
  - `.ibexa-store-maincart` → Maincart
  - each `.ibexa-store-add-to-cart` → AddToCart (`[data-product-code]`, `.ibexa-crt-add-to-cart__quantity-input`, `__add-to-cart-btn`)
  - each `.ibexa-store-quick-order` → QuickOrder
  - plus `new StorefrontCart()`
  - The full hook list (selectors and state classes) is in `scan.txt` and in §1 above.
- **Checkout:** `.ibexa-store-checkout__addresses-form`, `.ibexa-checkout__addresses-form`, `[data-ibexa-address-selector]`, and the address country AJAX through the fieldtype-address routes.
- **Variant select:** `#add_to_cart_variant` (form field id) plus the form's `data-product-variant-view-link-template`.
- **Live script and link tags:**

| Page | Tags |
|---|---|
| `/en/cart`, `/site/cart`, `/cart` | `<link href=/assets/storefront/build/ibexa-storefront-css.css>`; scripts `ibexa-storefront-js.js`, `-cart-js.js`, `-shopping-list-js.js`, `-notice-card-js.js` (all `defer`) |
| `/en/product-catalog`, `/site/product-catalog` | storefront css plus storefront, cart, shopping-list and `-product-list-js` |
| `/site/product-catalog/daily-multi-vitamins-for-men-and-women` | storefront css plus storefront, cart, shopping-list and `-product-details-js` |
| `/en/product-catalog/daily-multi-vitamins-for-men-and-women` | `/assets/ibexa/build/helse-styles.css`, `runtime.js`, `helse-js.js` only (bare PC full/product) |
| `/en/user/order`, `/en/shopping-list` | Helse assets only (account JS dropped) |
| `/en/quick-order` | storefront layout assets |

- **Options for Helse** (spec §9 wants vanilla `helse-js`):
  - (a) keep the storefront entries for cart, shopping list and checkout behaviour, and preserve the `ibexa-store-*`, `ibexa-crt-*` and `ibexa-sl-*` hook classes and `data-*` templates in Helse markup; or
  - (b) reimplement against the same REST endpoints.

  Option (a) is much cheaper. `ibexa-storefront-css` would then need to be dropped or neutralised so it does not fight the Helse tokens.

---

## 6. Twig functions, filters, components and tests that Helse templates must keep calling

**Twig components and the design system:**

- No `<twig:…>` (Symfony UX / `design-system-twig`) usage in any storefront, cart, checkout, shopping-list, PC or PERS storefront template.
- The only `ibexa/twig-components` usage is the 8 `ibexa_twig_component_group('storefront-before|after-{add-to-cart,minicart,maincart,summary}')` hooks. They are empty in v6d; keeping them is optional but cheap.
- v6d `twig_component.yaml` points anonymous components at `templates/components/` (none commerce-related).

**Functions and filters by area:**

| Area | Names |
|---|---|
| Storefront (`SF/Twig/StorefrontExtension.php`) | `ibexa_storefront_get_logo`, `_get_name`, `_get_main_menu_alias`, `_get_main_menu_options`, `_create_inline_product_search_form`, `_get_main_category`, `_get_active_currency`, `_get_active_region`, `_has_login_access`, `_has_register_access`, `_get_language_name_by_code`, `_get_product_render_action`, `ibexa_get_anonymous_user_id`, `ibexa_storefront_are_discounts_enabled`, `ibexa_storefront_are_shopping_lists_enabled`; test `ibexa_storefront_user_settings_group`. Discount functions fall back to an empty string when discounts are not installed (`registerUndefinedFunctionCallback`). |
| Cart | `ibexa_can_be_added_to_cart(product)`, `ibexa_get_products_that_can_be_added_to_cart(products)` |
| Checkout | `ibexa_checkout_steps(checkout)`, `ibexa_checkout_step_label`, `_step_number`, `_step_path`, `_step_url`, `ibexa_checkout_summary_entries`, `ibexa_checkout_summary_vat_summaries` |
| Product catalog | `ibexa_get_product` (fn and filter, `content\|ibexa_get_product`), `ibexa_product`, `ibexa_product_catalog_group_attributes`, `ibexa_format_product_attribute` (filter), `ibexa_get_product_price`, `ibexa_has_product_price`, `ibexa_format_price` (Money → localized string), `ibexa_is_product_available`, `ibexa_get_product_availability`, `ibexa_has_product_availability`, `ibexa_get_product_stock`, `ibexa_render_product_asset`, `ibexa_get_product_catalog_root`, `ibexa_is_pim_local`; test `ibexa_is_product_variant` (product_card). Price access pattern: `price.getNewestMoney()`, `price.last('Ibexa\\Discounts\\Value\\Price\\Stamp\\DiscountStamp')` → `getOriginalPrice()`, `getDiscount()`. |
| Discounts | `ibexa_discounts_render_discount_badge`, `ibexa_get_original_price`, `ibexa_format_discount_value` |
| Orders, shipments, payments | `ibexa_order_render_status_badge`, `ibexa_order_status_label`, `ibexa_order_are_discounts_enabled`, `ibexa_order_can_be_cancelled`; `ibexa_shipment_status_label`, `_primary_color`, `_secondary_color`; `ibexa_payment_status_label`, `_primary_color`, `_secondary_color`; `ibexa_format_shipping_method_cost`, `ibexa_shipping_method_vat_info` (available for shipping-method options) |
| Personalization | `ibexa_personalization_dynamic_targeting_block_recommendations`, `ibexa_recommendation_enabled`, `ibexa_recommendation_track_user`; controller `ibexa_personalization::showRecommendationsAction` |
| Core and misc used | `ibexa_render`, `ibexa_render_field`, `ibexa_field_is_empty`, `ibexa_field_value`, `ibexa_content_name`, `ibexa_path`, `ibexa_url`, `ibexa_seo`, `ibexa_current_user`, `ibexa_full_datetime`, `ibexa_http_cache_tag_relation_ids`, `ibexa_get_rest_csrf_token_intention`, `knp_menu_get` and `knp_menu_render` (menus `ibexa_storefront.menu.user`, `.currency`, `.region`, `.language`, `.taxonomy`, `.breadcrumbs.*`), `render_esi(controller('Ibexa\\Bundle\\Storefront\\Controller\\Utility\\DisabledCacheController::renderAction', {template, parameters}))` (uncached fragments for CSRF and switchers), `encore_entry_*` with build `'storefront'`. |

**Translation domains** used by stock templates: `ibexa_storefront`, `ibexa_cart`, `ibexa_checkout`, `ibexa_shopping_list`, `ibexa_product_catalog`, `ibexa_order_management`, `ibexa_page_builder`, `checkout` (Creamy), `change_password`. Helse will move UI strings to `helse` (§11), but labels for checkout steps come from workflow metadata (`translation_domain: ibexa_checkout`) via `ibexa_checkout_step_label`.

---

## 7. Suggested in-scope target list for `helse_commerce` / `helse` (derived)

| Area | Templates |
|---|---|
| Layout and components | Helse pagelayout gains storefront meta tags (and storefront entries, if option 5a). `storefront/layout.html.twig` mapped to Helse chrome. `storefront/account_layout`, `storefront/form_fields`, `order/search_form_fields`, `knp_menu/account_menu`, `knp_menu/popup_menu`, popup_menu, `currency_switcher` (and region), `user_menu`/`user_avatar`, modal, `notice_card`, notification, `info_box`, `counter_title`, `tucked_menu`, `csrf_token` (keep), `image_placeholder.svg` (optional) |
| Catalog | `storefront/catalog`, `storefront/category`, `component/product_grid`, `product_search_filters`, `product_search_sort`, `product_search_query` |
| Product | `storefront/product`, `component/product_view`, `component/product_assets`, `product_attributes`, `product_availability`, `product_status`, `price/price`, `discount/{badge,info,price}`, `component/discount_badge`, `storefront/product_card`, `storefront/product_assets`, **`full/product`** and the 13 other `<viewtype>/product` views, `product_catalog/field_type/product`, 6 rich-text product embeds, `address/.../address_country_form` |
| Cart | `cart/view`, `maincart`, `maincart_item`, `maincart_empty_cart`, `maincart_entry_violation_status`, `summary`, `summary_item`, `minicart`, `add_to_cart` (+ optionally quick_order ×2, `storefront/quick_order`) |
| Checkout | `checkout/layout`, 6 steps, components `actions`, `block`, `block_header`, `confirmation_block`, `quick_summary`, `step`, `steps`, `billing_address`, `shipping_address`, `shipping_method`, `payment_method`, `order_summary`, `price_summary` |
| Orders | `storefront/order/list`, `detail`, `detail_item`, `macro/address`, `order_management/component/status_badge` |
| Shopping lists | `shopping_list/list`, `view`, `update`, `create`, `add`, `no_default_list`, `list_products_table`, `modals/delete_shopping_list_confirmation_modal`, `add_to_shopping_list`, `shopping_lists_list`, `shopping_lists_list_item` |
| Page Builder blocks | `product_catalog/page_builder/blocks/{product_collection,catalog,product_embed}`, `personalization/page_builder/blocks/{bestsellers,last_purchased,last_viewed,recently_added,dynamic_targeting,pim_block_preview}`, `personalized` (needs a config view), optionally `page_builder/blocks/orders` |
| Out of scope | `storefront/security/*`, `storefront/user/change_password`, `language_switcher`, `seo`, `logo`, user settings |

---

# Part B — headless commerce surfaces


HL = `/Users/kamil/Work/Repositories/headless-demo/frontend`. Paths below are relative to HL unless absolute.
Read-only; nothing modified. Live checks were run 2026-10-26 against `http://127.0.0.1:8000`.

> Headline: headless has **no cart, checkout, orders, prices-with-tax, customer accounts or native shopping list**.
> Its commerce is read-only: catalog listing with filters, product detail (gallery, variants, availability), 3 product PB blocks,
> and a **client-side localStorage "Saved products" list**. Everything else is a "new design from the same tokens" (spec §10).

---

## 1. Routes that show products, and the data they fetch

| Route (HL) | Kind | Data source | Fields used |
|---|---|---|---|
| `app/[locale]/products/page.tsx` → `/{locale}/products` | Server, static route (not the CMS tree). Menu item injected by `lib/cms/menu.ts#withStaticProductsItem` | `queryProducts()` + `queryProductFacets()` in `lib/cms/products.ts` | name, code, productType.identifier, price {amount,currency}, availability, thumbnail, variantSummary |
| `app/[locale]/products/[code]/page.tsx` → `/{locale}/products/{code}` | Server. 404 on unknown code | `loadProduct(code)` + `loadProductWithVariants(code)`; then `ProductView` adds `loadContent(contentId)`, `loadProductAssets(code)`, `queryRelatedProducts(type, code)` | all of the above + attributes, rich text `short_description`, `description`, `usage`, `uses`, `directions`, `warnings`, hero `image` |
| `app/[locale]/products/loading.tsx` | Suspense skeleton | none | `HeroSkeleton lines=1` + `CardGridSkeleton count=12` |
| `app/[locale]/list/page.tsx` → `/{locale}/list` | Server wrapper + client `SavedListView` | browser localStorage or `?items=` → `GET /api/list-products` | as card |
| `app/api/list-products/route.ts` | `GET ?codes=A,B&locale=en` → `{products, missing}` | `loadProductWithSummary` per code (max 100 codes, deduped). `missing` = definitive 404 only | Product objects |
| `app/[locale]/search/page.tsx` | Search results; product group listed first, rendered with `ProductCard` | `lib/cms/search.ts#productCodeFromContent` (reads `product_specification.value.code`) then `loadProduct` (no variant summary, so no "From" price/pill/badge for variant bases) | card fields |
| `app/api/search/route.ts` | ⌘K overlay JSON | product hits get `typeLabel = eyebrow.productDefault` ("Product") and link to `/{locale}/products/{code}` | name, code |
| `app/[locale]/[[...path]]/page.tsx` | CMS tree. Products have **no** navigable location in headless (product content items 404 via alias). Products appear here only through PB blocks and rich text product embeds (`ibexaembedproduct[inline]` → `ProductCard`) | via `lib/blocks/resolve.ts` / `lib/richtext/resolve.ts` | card fields |

### REST calls (lib/cms/products.ts, lib/cms/catalogs.ts)

| Call | Purpose / notes |
|---|---|
| `POST /product/catalog/products/view` (`ViewInput{identifier, languageCode, ProductQuery{limit:"500", offset:"0", Filter?, SortClauses:{ProductName:"ascending"}}}`) | Listing. **No total count in REST**, so it fetches everything (cap 500) and paginates/filters client-side. Filters: `ProductTypeCriterion` (`?type=`), `ProductCategoryCriterion:[id]` (`?category=`). The price filter is applied in-app on the "effective price" (variant fromPrice or price). |
| `GET /product/catalog/products/{code}` | Detail/variant load. Embeds full Content (fields) inline. |
| `GET /product/catalog/product_types/{id}` | Discriminator detection (`AttributeAssignmentList[].is_discriminator`). Only `vitamins` has one (`count`, label "Count"). |
| `POST /product/catalog/product_variants/view/{baseCode}` | Variant codes (limit 100; PB blocks cap fan-out at 10). |
| `GET /prototype/products/{code}/assets?languageCode=` (companion bundle) | Gallery asset list `ezcontent://{id}` → image content. |
| `POST /views` (ContentQuery on the 5 product content types, limit 200) | Facets: counts per content type and per `product_category` taxonomy entry; names via `GET /taxonomy/product_categories/entry/{id}`. |
| `GET /prototype/catalogs` + `POST /product/catalog/catalogs/{identifier}/products/view` | `catalog` block: catalog id → identifier → codes. |

**Product model** (`Product`): `code, name, productTypeIdentifier, thumbnailUri, price{amount,currency}|null, attributes[{identifier,name,value}]` (selection values resolved to labels), `contentId, availability{isAvailable, stock, isInfinite}|null, variantSummary?{count, fromPrice, availability, discriminatorName}` (only when the type has a discriminator and ≥2 variants).
**Availability state** (`lib/availability.ts`): null → no badge; `!isAvailable` or finite stock 0 → `out`; finite stock ≤ **10** → `low`; else `in`.
**Pagination/sorting**: 12 per page (`LISTING_PAGE_SIZE`), `?page=` (garbage → 1, out of range → 1, page 1 canonical w/o param). Sort fixed: name ascending. No user sort control.
**Filter URL params**: `?type=<identifier>&category=<entryId>&minPrice=<int>&maxPrice=<int>` (only set when narrower than bounds). Filter links drop `page`. Pager keeps the filter params.
**Price formatting**: `Intl.NumberFormat(locale, {style:'currency', currency})`; unparsable → line omitted (never "NaN"/€0).

---

## 2. Product components

### 2a. ProductCard — `components/cards/ProductCard.tsx` (on `CardShell`)

Markup:
```
div.group.relative.h-full.rounded-xl.transition.duration-200.hover:shadow-md      ← hover owner (no lift/translate)
  a[href=/{locale}/products/{code}].block.h-full
    CardShell(accent="accent", hoverLift=false, variant default|wide|rail)
      div.group.flex.flex-col.overflow-hidden.rounded-xl.border.border-border.bg-surface.shadow-sm.h-full
        div.relative.aspect-[4/3].w-full.rounded-t-xl.bg-surface-muted   (img object-cover, group-hover:scale-105 300ms)
           └ no image: centered ImagePlaceholderIcon text-ink-300
        div.flex.flex-col.gap-2.p-5
          span eyebrow: text-eyebrow font-semibold uppercase text-accent-on-tint
             + icon chip size-4 rounded-full bg-accent-500/12 (ProductIcon, cube)  → type label (producttype.*)
          h3.font-serif.font-semibold.leading-snug.text-h3.line-clamp-2.text-balance
          div.mt-auto.pt-2 (meta)
            span.flex.flex-col.gap-1.5
              span.flex.flex-wrap.gap-x-2.gap-y-1
                span.text-body.font-semibold.text-foreground  → "€66.00" or "From €16.00"
                span (variants only) rounded-full bg-surface-highlight px-2 py-0.5 text-eyebrow font-semibold uppercase tracking-wide text-muted-foreground → "3 options"
              AvailabilityBadge
  AddToListButton.absolute.right-3.top-3.z-10   ← sibling of <a> (button can't nest in a)
```
- `wide` variant: row, image `w-[38%] min-h-40 rounded-l-xl`, body `p-6 justify-center`. `rail`: image 30%, body `p-4`, no snippet, `text-body` title.
- No price → price row omitted. No availability (variant base without summary) → badge omitted. Whole meta omitted if neither.
- Grids: listing/catalog/product_collection/saved list `grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3`; related products `lg:grid-cols-4`.
- Listing wraps each card in `Reveal` with stagger `min(i,6)*60ms`.
- **Radius note:** headless `--radius-xl` = **1.75rem**, `--radius-2xl` = 2.5rem, `--radius-lg` 1.125rem, `--radius-md` .75rem (`app/globals.css:195-201`); Tailwind classes map to these, not to Tailwind defaults.

### 2b. AvailabilityBadge — `components/products/AvailabilityBadge.tsx`
`span.inline-flex.items-center.gap-1.5.text-small.font-medium` + `span.size-2.rounded-full` dot + label.

| State | Dot | Text colour | Label |
|---|---|---|---|
| in | `bg-success-500` (#2f8f5b light / #5fce93 dark) | foreground | "In stock" |
| low | `bg-amber-500` (un-tokenised exception, Tailwind amber) | foreground | "Only {count} left" |
| out | hollow `border border-muted-foreground/60` | muted-foreground | "Out of stock" |
| null | nothing rendered | | |

Note: `docs/design-system/helse-design-system.html` shows a different, older badge (`.status.status-ok/.status-bad`, tinted pill). **The app (dot + label) is the source of truth.**

### 2c. ProductView (detail) — `components/views/ProductView.tsx`

| Band | Classes / structure | States |
|---|---|---|
| Hero | `bg-background pt-12 pb-14 sm:pt-16 sm:pb-20` › Container › `grid items-center gap-10 lg:grid-cols-12 lg:gap-14` | |
| Media (`figure.lg:col-span-6`) | gallery ≥2 assets → `ProductGallery`; else hero image `rounded-2xl bg-surface-muted shadow-sm aspect-[4/3] object-cover`; else placeholder `aspect-[4/3] rounded-2xl bg-surface-muted text-ink-300` + 44px ImagePlaceholderIcon | no image |
| Identity (`lg:col-span-6`) | eyebrow `p.text-eyebrow.font-semibold.uppercase.tracking-[0.16em].text-accent-700`: type label · dot `size-1 rounded-full bg-accent-500` · code (`normal-case tracking-normal text-muted-foreground`) | |
| | `div.mt-4.flex.items-start.justify-between.gap-4`: `h1.font-serif.text-h1.font-semibold.text-balance` + AddToListButton `mt-1 shrink-0` | |
| | Non-variant: price `p.mt-6.font-serif.text-h2.font-semibold.text-brand-600`; badge `mt-3`; rule `mt-7 h-px w-24 bg-accent-500` | no price → omitted |
| | Variant (≥2 variants & discriminator): `VariantSelector` (renders price, badge, rule, then fieldset) | |
| | Lead: rich text `short_description`, `.prose-lead mt-7 max-w-none font-serif` | |
| | `p.mt-8.text-small.font-medium.text-muted-foreground`: "Available in " + link "our stores" (`/{locale}/about-us/stores`, `font-semibold text-primary underline decoration-accent-500/60 underline-offset-4 hover:text-primary-hover`) + "." | |
| Specifications | `Reveal section.border-t.border-border.bg-surface-muted.py-14.sm:py-16`; grid lg:12, heading col-span-4 (eyebrow "Specifications", h2 "At a glance", sub `mt-4 max-w-sm text-body text-muted-foreground`), table col-span-8 | omitted when no attributes |
| | Table wrapper `overflow-x-auto rounded-xl border border-border bg-surface shadow-sm`; `table.min-w-[24rem].text-small`; sr-only thead; rows `odd:bg-surface even:bg-surface-muted/40`; `th[scope=row].w-2/5.px-5.py-3.font-semibold.uppercase.tracking-wide.text-muted-foreground`; `td.px-5.py-3` | |
| | Values: bool → Yes/No chip (yes: `rounded-full bg-brand-500/10 px-3 py-0.5 text-small font-semibold text-brand-600` + `size-1.5` brand dot; no: `bg-ink-700/8 text-muted-foreground` + ink-400 dot); number → `Intl.NumberFormat`; empty → "—" `text-ink-400` with aria-label "Not specified" | |
| Detail prose | `Reveal section.bg-background.py-14.sm:py-16` › `max-w-3xl space-y-12`; per field h2 ("About this product", "How to use", "Uses", "Directions") + RichText `mt-5` | omitted when none |
| Warnings | `rounded-xl border-l-4 border-accent-500 bg-accent-100/60 px-6 py-5 dark:bg-accent-500/10`; h3 eyebrow "Please read" / "Warnings" | |
| Related | `Reveal section.border-t.border-border.bg-surface-muted.py-14.sm:py-20`; Heading eyebrow "You may also like" / "Related products" `mb-8`; 4-col grid of ProductCard (same type, name asc, max 4) | omitted when none |
| Breadcrumbs | Home › Products (`/{locale}/products`) › product name | |

### 2d. VariantSelector — `components/products/VariantSelector.tsx` (client)
- Initial selection = **lowest-priced variant**; on mount reads `?variant=<code>` and selects it if found.
- Click → `history.replaceState` sets `?variant=<code>` (no navigation, no history entry). Price + badge update to the variant.
- Markup: price `p.mt-6.font-serif.text-h2.font-semibold.text-brand-600`, badge `mt-3`, rule, then
  `fieldset.mt-7 > legend.text-eyebrow.font-semibold.uppercase.tracking-[0.16em].text-muted-foreground` ("Count") `> div.mt-3.flex.flex-wrap.gap-2[role=radiogroup][aria-label]` of `button[role=radio][aria-checked]`, `aria-label="Select {value}"`.
  - active: `min-w-[3.5rem] rounded-full border border-primary bg-primary px-4 py-2 text-small font-semibold text-primary-foreground`
  - inactive: same sizes, `border-border bg-surface text-foreground hover:border-primary/60`
- Keyboard: only Tab/Enter/Space per button (no arrow-key roving; a Twig port may add native radios). No-JS: server renders the lowest-priced variant; buttons inert. Saving is base-code keyed (variant saving out of scope).

### 2e. ProductGallery + lightbox — `components/products/ProductGallery.tsx` (client; only when ≥2 assets)
- Main: `button.group.relative.block.aspect-[4/3].w-full.overflow-hidden.rounded-2xl.bg-surface-muted.shadow-sm` (aria-label "View larger image"), img `object-cover group-hover:scale-[1.02]`.
- Thumbs: `ul.mt-4.flex.flex-wrap.gap-3` › `button.relative.size-16.sm:size-20.overflow-hidden.rounded-lg.bg-surface-muted.ring-2` (`ring-primary` active, `ring-transparent hover:ring-border`), `aria-current="true"` on active; alt fallback "{name} — image {n}".
- Lightbox (portaled to body): `div[role=dialog][aria-modal=true][aria-label=productName].fixed.inset-0.z-[100].flex.items-center.justify-center.bg-black/80.p-4.backdrop-blur-sm`; close `absolute right-4 top-4 rounded-full bg-white/10 p-3 text-white hover:bg-white/20` "×"; prev/next `absolute left-4|right-4` "‹"/"›" (only if >1); image `max-h-[85vh] max-w-[90vw] rounded-lg object-contain`.
- Behaviour: focus moves to close; Esc closes; ←/→ cycle (wrap); Tab trapped among dialog buttons; **body overflow hidden** (scroll lock); backdrop click closes; focus restored on close. No explicit reduced-motion handling (only CSS transitions). No-JS: main image shows, nothing opens.

### 2f. Filters — `ProductFilters.tsx` (server) + `FilterShell.tsx` + `PriceRangeFilter.tsx` (client)
- Renders nothing if no types, no categories and no price bounds.
- **FilterShell**: `section[aria-label=Filters].mb-8.rounded-2xl.border.border-border.bg-surface.p-5.sm:p-6.shadow-sm`. Header row: toggle button (chevron 14px, `-rotate-90` when collapsed; `text-small font-medium uppercase tracking-wider text-muted-foreground`, `aria-expanded`, `aria-controls`, aria-label "Show filters"/"Hide filters") + active badge `rounded-full bg-surface-highlight px-2.5 py-0.5 text-[0.7rem] font-semibold` ("{count} active") + `aria-live=polite` "Updating…" with spinner (`.filter-spinner`, shown after 150 ms, 8 s safety; reduced motion: no spin).
  - Collapse: grid rows `0fr ↔ 1fr` 300 ms (`motion-reduce:transition-none`), content `inert` when collapsed. **Persisted**: localStorage `helse.filtersCollapsed.v1` = "1"/"0". Default expanded.
  - Pending: content `pointer-events-none opacity-50` + `aria-busy` while a filter link navigation is in flight.
- **Groups**: `flex flex-col gap-5 sm:flex-row sm:flex-wrap sm:gap-x-6 sm:gap-y-6`; group label `mb-2.5 text-small font-semibold uppercase tracking-wider text-muted-foreground`; Type group `sm:flex-[1.6] sm:min-w-[16rem]`, Category `sm:flex-[2] sm:min-w-[22rem]`, Price `sm:flex-[1.2]`.
- **Pills are links** (work without JS): base `inline-flex items-center gap-1.5 rounded-full px-3.5 py-1.5 text-small font-medium`; active `bg-primary text-primary-foreground shadow-sm` + `aria-current="true"`; inactive `bg-surface-muted text-muted-foreground hover:bg-surface-highlight hover:text-foreground`; count `text-[0.7rem]` (`text-primary-foreground/75` on active). Each group starts with an "All" pill. Single-select per group.
- Footer when any active: `mt-5 flex items-center gap-3 border-t border-border pt-4`: "Active filters applied" + link "Clear filters" (`text-small font-semibold text-primary underline decoration-2 underline-offset-4`) → basePath.
- **Price range**: two overlaid `input[type=range]` (step 1, thumbs 18px circle `background var(--surface)`, `border 2px var(--primary)`), track `h-1.5 rounded-full bg-surface-muted`, fill `bg-primary`; two number inputs (`rounded-lg border border-border bg-surface px-3 py-1.5 text-small`, sr-only labels "Minimum price"/"Maximum price") commit on blur/Enter; slider commits after 400 ms debounce via `router.push(..., {scroll:false})`; live text `"€9 – €1,088"` (`aria-live=polite`). Bounds are floor/ceil of effective prices across the (type/category-filtered) set. **Requires JS** (no form submit fallback).
- Above grid: count `p.mb-8.text-small.font-medium.text-muted-foreground` "30 products". Empty: `ListingEmptyState` (dashed card) with "No products match these filters…" or "No products are available right now…".

### 2g. Page Builder product blocks (registry `components/blocks/BlockView.tsx`)

| Block type | Component | Data | Render | Empty |
|---|---|---|---|---|
| `product_collection` | `ProductCollectionBlock.tsx` | attr `products` (comma-separated codes, deduped, authored order) via `resolved.products` (`loadProductWithSummary`, variant fan-out cap 10) | 1/2/3-col grid of ProductCard, `gap-6` | renders nothing |
| `catalog` | `CatalogBlock.tsx` | attr `default_catalog` (catalog id) + `limit` (default 10, max 24); `catalog_map` (customer-group targeting) ignored → anonymous default | same grid | nothing |
| `product_embed` | `ProductEmbedBlock.tsx` | attr `product` (single code) | `< lg`: `mx-auto max-w-sm` default card; `≥ lg`: `variant="wide"` horizontal card | nothing |
| `targeting` (personalization/segmentation) | `TargetingBlock.tsx` | `content_map` `[{segmentId, locationId}]` in authored priority order, else `default_content_id`, else first map entry; visitor segments from `lib/segments/current.ts` | `FeaturedRefPanel` (content spotlight, not products) | nothing |
| Cohesivo personalization/recommendation blocks (`personalized`, `last_viewed`, `last_purchased`, `recently_added`, `bestsellers`, …) | **none** → `FallbackBlock` | n/a | dashed card `rounded-lg border-dashed border-border-strong bg-surface-muted p-6`: eyebrow "Unsupported block", h3 name, code chip `type · view`, lead "This block type does not have a renderer in this frontend yet." | |

Block wrapper (all): unconditional `div` carrying authored `class` + allowlisted `style`. Live data: the homepage `catalog` block (id 2906) points at catalog 1 "sunscreens", which is **empty**, so it renders nothing. Catalogs: 1 sunscreens, 2 cleansers_and_mosturizers, 3 all_products.

### 2h. Loading / empty / skeletons
- `/products` loading: `HeroSkeleton` + `CardGridSkeleton count=12` in `LoadingRegion` (label "Loading content…").
- Saved list loading: `role=status aria-live=polite` "Loading your saved products…" + CardGridSkeleton (3 to 6).

---

## 3. Saved list (headless "wish list" fallback)

| Aspect | Detail |
|---|---|
| Storage | localStorage key **`helse.savedList.v1`**, JSON array `[{code: string, addedAt: number(ms)}]`, sorted by addedAt asc; invalid entries dropped; storage errors swallowed. Cross-tab sync via `storage` event. Base product codes only (no variant codes). |
| API (`lib/savedList/context.tsx`, `ShoppingListProvider` at `app/[locale]/layout.tsx`) | `codes, count, hydrated, has, add, remove, clear, merge(codes), prune(codes)` |
| Hydration | Server + first client render = unsaved state; real state after mount (no mismatch). |
| Header link | `components/chrome/SavedListIndicator.tsx`: after ThemeToggle and Search, before LanguageSwitcher. `a[href=/{locale}/list][aria-label="Saved products"].relative.flex.size-10.items-center.justify-center.rounded-full.text-foreground/80.hover:bg-surface-muted.hover:text-primary` + outline BookmarkIcon (20px, stroke 1.8). Badge only when hydrated and count>0: `absolute -top-0.5 -right-0.5 h-4 min-w-4 rounded-full bg-primary px-1 text-[0.65rem] font-semibold leading-none text-primary-foreground ring-2 ring-surface`, `title="{n} saved products"`. |
| AddToListButton (`components/products/AddToListButton.tsx`) | `button[type=button][aria-pressed]`, aria-label "Save {name} to your list" / "Remove {name} from your list"; visible "Save"/"Saved". preventDefault+stopPropagation. Base `inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-small font-semibold shadow-sm backdrop-blur-sm transition-all duration-200 focus-visible:outline-2 outline-offset-2 outline-ring`. Unsaved: `border-border bg-surface/90 text-foreground hover:border-accent-300 hover:bg-surface hover:text-accent-on-tint`; saved: `border-accent-300 bg-surface-highlight text-accent-on-tint hover:text-accent-on-tint-hover`. Bookmark icon 16px, filled when saved. |
| `/list` page | `app/[locale]/list/page.tsx` + `SavedListView.tsx`. Breadcrumb (wrapped `.no-print`) Home › Saved products. Header band: eyebrow "Your list", h1 "Saved products", lead, accent rule (same pattern as /products). |
| Personal mode | toolbar `no-print mb-8 flex flex-wrap justify-between gap-4`: count "{n} saved products" + "Clear all" (text link button, no confirmation) · right: `[data-slot=saved-list-actions]` share group + export group. Grid of ProductCard (unsave via card toggle; there's no separate remove button). After load, prunes codes the API reports `missing` (404). |
| Empty (personal) | dashed card `rounded-2xl border-dashed border-border-strong bg-surface px-8 py-16 text-center`, bookmark chip `size-12 rounded-full bg-accent-500/12 text-accent-700`, `font-serif text-h3` "You haven't saved any products yet.", primary Button "Browse the catalog" → `/{locale}/products`. |
| Shared mode | `/{locale}/list?items=CODE1,CODE2` (comma list, URL-encoded). No eyebrow; h1 "Shared products", lead "Someone shared these products with you." Toolbar card `rounded-2xl border bg-surface p-5 shadow-sm`: count + primary "Save these to my list" → merge (only resolved codes) → replaced by check icon + "Saved to your list" (`text-accent-700`). Read-only (does not touch personal list otherwise). |
| Share (`SavedListShare.tsx`) | `div[role=group][aria-label="Share this list"]`: "Copy link" pill (clipboard; shows "Link copied" + check 2 s, `border-accent-300 bg-surface-highlight text-accent-700`); native share icon button only if `navigator.share`; icon links (size-9 round, border): mailto (subject "Products I wanted to share", body "Take a look at these products: {url}"), WhatsApp `https://wa.me/?text=`, X `https://twitter.com/intent/tweet?url=` (both `target=_blank rel=noopener noreferrer`). URL = `{origin}/{locale}/list?items={encoded codes}`. |
| Export (`SavedListExport.tsx`) | `div[role=group][aria-label=Export]`: "Print / Save as PDF" → `window.print()`; "Download CSV" → `saved-products.csv`, UTF-8 BOM, CRLF, every field double-quoted, columns Name, Code, Type, Price (localised headers; price formatted, base price only). |
| Print | `@media print` in `app/globals.css:1055-1097`: hides `.no-print, header, footer, [data-slot="saved-list-actions"], .nav-progress-bar`; white page; grid hidden (`print:hidden`), print-only `ul` of `.saved-list-print-row` (name 600 + meta "Code: … · Type: … · Price: …", `#444` .85em, 1px #ccc divider, break-inside avoid). |
| No-JS | Whole list is client-rendered: no list without JS. The header link still works. |

Spec §9 says: when Cohesivo commerce wish list exists use it, styled; only otherwise fall back to this. On the Twig site, `/en/shopping-list` returns 200 (storefront shopping list bundle present), so on this instance the **native shopping list** route is the one to style; the localStorage fallback is for non-commerce installs.

---

## 4. Commerce i18n (lib/i18n/en.ts)

Locales with dictionaries: **en, de, fr, es, da, nl, no, sv, pl, it** (10; `lib/i18n/index.ts`). Configured CMS locales in `.env.local`: `en:eng-GB, fr:fre-FR, de:ger-DE`. Plurals via `tn()` (CLDR; Polish one/few/many/other).

| Key | English |
|---|---|
| `products.h1` | Products |
| `products.eyebrow` | Catalog |
| `products.lead` | Diagnostic systems, self-care medicine, vitamins and skin care — the full Helse range, from the lab to your home. |
| `products.emptyFiltered` | No products match these filters. Try clearing a filter to see more of the catalog. |
| `products.emptyAll` | No products are available right now. Check back soon. |
| `products.breadcrumb` / `products.metaTitle` | Products |
| `count.products` | {count} product / {count} products |
| `eyebrow.productDefault` | Product |
| `producttype.blood_gas_system` / `self_care_medicine` / `skin_care_product` / `vitamins` / `coaching` | Blood gas system / Self care medicine / Skin care product / Vitamins / Coaching (fallback: humanised identifier) |
| `product.fromPrice` | From {price} |
| `product.variantOptions` | {count} option / {count} options |
| `product.inStock` / `product.outOfStock` | In stock / Out of stock |
| `product.stockLeft` | Only {count} left (plural) |
| `product.selectOption` | Select {name} |
| `product.yes` / `product.no` / `product.notSpecified` | Yes / No / Not specified |
| `product.specHeader` / `product.valueHeader` | Specification / Value |
| `product.aboutHeading` / `howToUse` / `uses` / `directions` | About this product / How to use / Uses / Directions |
| `product.availableInPrefix` / `product.availableInStores` | "Available in " / our stores |
| `product.atAGlanceSub` | Key characteristics from the product catalog. |
| `eyebrow.specifications` / `heading.atAGlance` | Specifications / At a glance |
| `eyebrow.pleaseRead` / `heading.warnings` | Please read / Warnings |
| `eyebrow.youMayAlsoLike` / `heading.relatedProducts` | You may also like / Related products |
| `product.galleryThumbnailAlt` | {name} — image {n} |
| `product.viewLargerImage` / `closeGallery` / `previousImage` / `nextImage` | View larger image / Close / Previous image / Next image |
| `filter.heading` / `toggleShow` / `toggleHide` | Filters / Show filters / Hide filters |
| `filter.all` / `typeLabel` / `categoryLabel` / `priceLabel` | All / Type / Category / Price |
| `filter.priceMinLabel` / `priceMaxLabel` | Minimum price / Maximum price |
| `filter.active` / `filter.clear` / `filter.activeBadge` / `filter.updating` | Active filters applied / Clear filters / {count} active / Updating… |
| `savedList.add` / `added` | Save / Saved |
| `savedList.addAria` / `removeAria` | Save {name} to your list / Remove {name} from your list |
| `savedList.indicatorAria` / `h1` / `metaTitle` | Saved products |
| `savedList.eyebrow` / `lead` | Your list / Products you've saved to revisit, export, or share. |
| `savedList.empty` / `emptyCta` | You haven't saved any products yet. / Browse the catalog |
| `savedList.loading` / `clearAll` / `remove` | Loading your saved products… / Clear all / Remove (unused) |
| `savedList.sharedTitle` / `sharedLead` | Shared products / Someone shared these products with you. |
| `savedList.saveToMyList` / `saved` | Save these to my list / Saved to your list |
| `count.savedItems` | {count} saved product / {count} saved products |
| `share.heading` / `copyLink` / `copied` / `share` / `email` / `whatsapp` / `x` | Share this list / Copy link / Link copied / Share / Email / WhatsApp / Share on X |
| `share.emailSubject` / `emailBody` | Products I wanted to share / Take a look at these products: {url} |
| `export.heading` / `print` / `csv` | Export / Print / Save as PDF / Download CSV |
| `export.csvName` / `csvCode` / `csvType` / `csvPrice` | Name / Code / Type / Price |
| shared: `listing.emptyHeading`, `pagination.label/previous/next/page/ofTotal`, `loading.label`, `nav.home`, `block.unsupported`, `block.unsupportedLead` | Nothing here yet / Pagination, Previous, Next, Page {page}, of {total} / Loading content… / Home / Unsupported block / This block type does not have a renderer in this frontend yet. |

---

## 5. Styleguide and design-system HTML

- `app/styleguide/page.tsx`: **no dedicated product section.** Products appear only as block demos: "Media, product & composite blocks (Task 8b)" → `product_embed` (real code `CRM437615348`, €76 fixture, in stock) plus a bogus-code variant that renders nothing; "Form, content list, scheduler & catalog blocks" → `catalog` populated (3 products from catalog 3) and the empty live homepage catalog block. The page is wrapped in `ShoppingListProvider`. No gallery, variant selector, filters, badge states or saved list demo.
- `docs/design-system/helse-design-system.html`: only generic primitives. Relevant: `.card` (radius-xl, padding clamp(1.5rem,3vw,2rem), shadow-sm), `.pill` + `.dot` (tag), `.status-ok/.status-bad` ("In stock"/"Out of stock" tinted pills: success-100/500, danger-100/500), `.btn-*`, inputs. **No product card, filter, gallery or variant patterns.** Its stock badge differs from the app's (see 2b), so follow the app.
- Phase-4 Twig styleguide will need to add these itself: product card (default/wide, with/without image, variant pill, 3 badge states), detail hero, gallery and lightbox, variant selector, filter box (expanded/collapsed/active), saved list states.

---

## 6. Parity URLs

Headless (`http://localhost:5173`) was **not running** at check time (connection refused); its `.env.local` points `CMS_BASE_URL` at `:8001` (also down), so restart it with `CMS_BASE_URL=http://127.0.0.1:8000`. The Twig site at `:8000` currently renders the **stock Cohesivo storefront theme** for catalog pages (`/assets/storefront/build/ibexa-storefront-css.css`, `.ibexa-store-*` classes).

Live catalog: 30 products, 5 types, all EUR-priced, **all have an image**, none low/out of stock (base non-variant products are infinite stock; variants 21–127). Only `VIT13649130` has gallery assets (4).

| Purpose | Headless URL | Twig URL (status) |
|---|---|---|
| List page | `/en/products` | `/en/products` → **302** → `/en/product-catalog` (**200**; storefront paginates 10/page vs headless 12/page) |
| List page 2 | `/en/products?page=2` | `/en/product-catalog?page=2` (200) |
| List filtered by type | `/en/products?type=skin_care_product` (10) | storefront filter widgets (`.ibexa-store-filter`) |
| List filtered by category | `/en/products?category=116` (Moisturizers) · 122 Blood Gas Analyzers, 119 OTC Medications, 121 Vitamins and Supplements, 115 Cleansers, 124 Coaching Service, 118 Treatments | — |
| List price filter | `/en/products?minPrice=20&maxPrice=100` | — |
| Detail, variants + gallery + lightbox | `/en/products/VIT13649130` (40 Plus Multi-Vitamins for Men; Count 50/100/200 → €16/€31/€59; 4 assets) and `?variant=VIT13649130-3` | `/en/product-catalog/40-plus-multi-vitamins-for-men` (200) |
| Detail, variants, single image | `/en/products/VIT1273698` (Daily Multi-Vitamins; 3 variants) | `/en/product-catalog/daily-multi-vitamins-for-men-and-women` (200) |
| Detail, simple (no variants) | `/en/products/CRM437615348` (Luminous Face Cream, €66) or `/en/products/SER927429` | `/en/product-catalog/luminous-face-cream` (200), `/en/product-catalog/anti-aging-retinol-face-serum` (200) |
| Detail without image | **none in data**: needs a fixture or a product with the image removed | — |
| Low / out of stock | **none in data**: needs fixtures (stock ≤10 / 0) | — |
| Saved list | `/en/list`, shared `/en/list?items=CRM437615348,VIT13649130` | `/en/list` 404; `/en/shopping-list` **200** (native storefront shopping list) |
| Storefront-only (no headless counterpart) | — | `/en/cart` 200, `/en/quick-order` 200, `/en/checkout` 404 (flow is under cart), `/en/login` 200, `/en/register` 200 |
| Search with products | `/en/search?q=serum` | `/en/search?q=serum` → **302 → /en/login** (anonymous search is blocked on this siteaccess; worth checking separately) |
| Product URL by code | `/en/products/{code}` | `/en/products/{code}` and `/product/{code}` 404: Twig uses **slug** URLs `/en/product-catalog/{slug}` (from the product content's URL alias) |

Headless deliberately routes products by **code** (`/products/{code}`), Twig by **slug under `/product-catalog`**. Parity screenshots should pair by product, not by path.

---

## 7. What headless deliberately does NOT do (so Twig designs these new, spec §10)

| Surface | Headless | Twig implication |
|---|---|---|
| Cart, mini cart, add to cart, quick order | None (no `cart` code anywhere) | New design (helse_commerce), gated by `helse_has_storefront()` |
| Checkout, payment, shipping, order confirmation | None | New design |
| Orders, shipments, customer portal, addresses, invoices | None | New design |
| Login/register/customer account for commerce | None (anonymous demo) | New design (user pages) |
| Native shopping list / wish list (`ibexa/shopping-list`) | Deliberately not used (needs authenticated user + CSRF); replaced by localStorage list | Native list styled in Helse when installed (it is on :8000); localStorage fallback otherwise |
| Variant-level saving | Out of scope (base code only) | Free to decide |
| Per-variant gallery filtering (asset tags) | Out of scope | — |
| Sorting control on listing | None (fixed name asc) | Storefront offers sort; new design from pill/select tokens |
| Multi-currency / currency switch, region switch | None (one currency per locale, `Intl`) | Storefront has `/user/change-currency`, `/user/change-region`: new design |
| VAT/net-gross, discounts, strike-through prices | None | New design |
| Search result badges/From price for variant bases | Omitted (uses plain `loadProduct`) | Can be improved |
| Personalization/recommendation blocks (`last_viewed`, `bestsellers`, …) | `FallbackBlock` "Unsupported block" | New design (product card grid) or styled fallback |
| `catalog_map` (customer-group catalog targeting) | Ignored (anonymous → `default_catalog`) | Storefront resolves it server-side |
| Product detail without JS | Works (lowest-priced variant, first image); gallery/lightbox, variant switch, price slider, saved list need JS | Twig: variant selector can be links/radios that work without JS; price filter could be a GET form |
| "Low stock" colour token | Raw `amber-500` (no `--warning-*` token) | Consider adding a warning token |

---

# Part C — v6d data, routes and config


Sources: MariaDB `v6d` (SELECT-only PDO script, every query wrapped in a rolled-back transaction), `bin/console debug:router|debug:container|ibexa:debug:config-resolver --env=prod`, config/packages, vendor/ibexa/*, HTTP against http://127.0.0.1:8000.
Helse-layout marker used: `class="site-header"` + `encore_entry_link_tags('helse-styles')` (design-helse `themes/helse/pagelayout.html.twig`). Storefront layout marker: `/assets/storefront/build/ibexa-storefront-css.css`, `<title>` "Home" or empty.

Side effects I caused (no DB writes):
- An anonymous session cart (session file only; anonymous carts live in the PHP session, not in `ibexa_cart`). I added 1 x `SOAP287859` through REST `POST /api/ibexa/v2/cart/{id}/entry` (needs `X-CSRF-Token` from `<meta name="CSRF-Token">`). I also opened `GET /en/checkout/init/...`, which created a checkout object in that session. Session file: `a v6d prod session file`. `ibexa_cart` and `ibexa_cart_entry` are unchanged (1 row and 0 rows).
- curl calls created about 40 new anonymous session files in `var/sessions/prod`.

## 1. Products

Product catalog engine: `local`, root remote id `ibexa_product_catalog_root` = location 60 (content 59, `/product-catalog`). This is **outside** the Helse tree (136). It is reachable through `excluded_uri_prefixes: [/product-catalog, /forms, /media]` (config/packages/prototype_ibexa_roots.yaml).

### Product types (content types with `ibexa_product_specification`; `ibexa_product_type_setting`)
| ct id | identifier | spec field def | virtual | attributes (field_definition assignments) | base products | variants |
|---|---|---|---|---|---|---|
| 55 | blood_gas_system | 254 | no | length, width, height, weight, time_to_result, sample_type, sample_size, power_frequency, power_rating, barcode_scanner, operating_system, communication, security, qc | 8 | 0 |
| 56 | self_care_medicine | 260 | no | purpose, form_type, count, active_ingredient, active_ingredient_quantity, inactive_ingredient, flavor | 6 | 0 |
| 57 | skin_care_product | 269 | no | volume, skin_concern, ingredient | 10 | 0 |
| 58 | vitamins | 276 | no | purpose, form_type, **count (required, discriminator → variants)**, active_ingredient, active_ingredient_quantity, inactive_ingredient, flavor | 4 | 10 |
| 59 | coaching | 288 | **yes** | duration_hours, individual_coaching, online | 2 | 0 |

Totals: `ibexa_product` has 40 rows = 30 base products + 10 variants. The catalog listing says "30 products found".
Fields per type: `name`, `product_specification`, `product_category` (taxonomy), `image` (ibexa_image_asset), `short_description`, `description` (richtext), plus `uses`/`warnings`/`directions` (self_care), `usage` (skin_care), `warnings`/`directions`/`field_65f863a735845` (ibexa_seo, vitamins), `field_seo` (coaching).

Attribute groups (`ibexa_attribute_group`): skin_care(1: skin_concern, form, ingredient), self_care_medicine(2: purpose, form_type, count, active_ingredient, active_ingredient_quantity, inactive_ingredient, flavor), sample_analysis(3: sample_size, sample_type, time_to_result), device_hw_sw(4: operating_system, barcode_scanner, power_rating, power_frequency, power_voltage, external_interfaces), quality_control(5: qc), data_security(6: security, communication), physical_dimensions(7: length, width, height, volume, area, weight), coaching(8: duration_hours, individual_coaching, online). Types used: selection, integer, float, checkbox.

### Variants (base → variants; `ibexa_product.base_product_id`; the variants' `is_published` is 0)
- VIT1273698 (Daily Multi-Vitamins, content 337) → VIT1273698-1/-2/-3
- VIT1987612 (Prenatal, 340) → -1, -2 (**-2 has no price row**)
- VIT13649130 (40 Plus, 341) → -1/-2/-3
- VIT9298422 (Postnatal, 343) → -1, -2 (**-2 has no price row**)
`ibexa_product_specification_asset` holds 4 rows (ezcontent://174–177) for spec id 1710, which no longer exists, so they are orphans. No variant has its own assets.

### Images
All 30 base products have an `image` asset relation to a published image content (ids 140–145, 165–189, 199, 200). **No product without an image exists.** Variants have no image field; they would use the base product's image.

### Prices (`ibexa_product_specification_price`, all `main`; 76 rows; enabled currencies: EUR (id 2) and GBP (id 66) only, out of 179)
Every base product has GBP and EUR prices, e.g. SOAP287859 £9.50/€11.00; BGS120001 £1088/€1253; COABEA12 £135/€160. Variants have their own prices, apart from the two noted above. `ibexa_product_specification_price_customer_group` is empty (no customer-group prices).
Customer groups (`ibexa_customer_group`): reseller_uk (-5%), reseller_france (-6%), reseller_germany (-7%).

### Availability (`ibexa_product_specification_availability`)
All 40 products are `availability=1`. Non-vitamin products are `is_infinite=1`. Vitamins and their variants have finite stock (lowest: VIT1987612-1 = 21). **No out-of-stock or unavailable product exists.**

### Catalogs (`ibexa_catalog`, all published)
1 `sunscreens` (taxonomy entry 117), 2 `cleansers_and_mosturizers` (taxonomy 115), 3 `all_products` (MatchAll; the storefront default `storefront.catalog.default: all_products`).

### Regions / VAT (config, not DB)
- united_kingdom: standard 20, reduced 5, zero 0, none 0
- france: standard 20, intermediate 10, reduced 5.5, particular 2.1, none 0
- germany: standard 19, reduced 7, zero 0, none 0
- `default` (only in storefront_group)

Per siteaccess: en = GBP+EUR / united_kingdom; fr = EUR / france; de = EUR / germany. All 5 product types map to VAT `standard` in all 3 regions (`ibexa_product_type_specification_region_vat_category`).

### Example codes
- Simple product with image: **SOAP287859** Deep Cleansing Foaming Face Wash → `/en/product-catalog/deep-cleansing-foaming-face-wash`. Also CRM437615348 → `/en/product-catalog/luminous-face-cream`.
- With variants: **VIT1273698** → `/en/product-catalog/daily-multi-vitamins-for-men-and-women` (variants VIT1273698-1..3)
- Virtual product: **COABEA12** → `/en/product-catalog/beauty-coaching`
- Translated (eng/fre/ger): BGS139799 (content 329; its eng-GB name is French), BGS10000, BGS11000. MASK238462 is eng+ger.
- Without image: none. Out of stock: none. A product with no price: only variants VIT1987612-2 and VIT9298422-2.

## 2. Storefront routes and HTTP (en, anonymous)

Routes (`debug:router`, no SA prefix):
- cart: `ibexa.cart.view` GET `/cart/{identifier}` (identifier is optional)
- checkout: `ibexa.checkout.init` `/checkout/init/{cartIdentifier}/{checkoutName}`, `ibexa.checkout.step` `/checkout/{identifier}/step/{step}`, `ibexa.checkout.reorder` `/checkout/reorder/{orderIdentifier}/{checkoutName}`
- orders (front): `ibexa.storefront.order.list` `/user/order`, `.order.detail` `/user/order/{orderIdentifier}`, `.order.cancel` POST
- orders (back-office): `ibexa.order_management.*` `/order/list|details|cancel|complete|confirm`. These return 404 on `en`.
- shipments: `ibexa.shipping.shipment.list` `/shipment`, `.view` `/shipment/{identifier}`, `.transition`. These return 404 on `en`.
- shopping lists: `ibexa.shopping_list.{list,view,create,update,delete,clear,add,bulk_delete,remove_entries}` `/shopping-list...`; storefront `ibexa.storefront.shopping_list.default` `/user/shopping-list` (the "My Wishlist" page), `.add_to_cart`, `.add_selected_to_cart` (POST)
- other: `ibexa.storefront.currency.change` `/user/change-currency/{code}`, `ibexa.storefront.region.change` `/user/change-region/{identifier}`, `ibexa.quickorder.view` `/quick-order`, `ibexa.storefront.placeholder.image`, `login`, `logout`, `ibexa.user.register` `/register`, `ibexa.user.user_register` `/user/register`, `ibexa.user.forgot_password`, `ibexa.user_profile.change_password` `/user/change-password`, `ibexa.user_settings.list|update`, `ibexa.user.profile.edit` (404 on en), customer portal `/customer-portal/*` (corporate SA only; 404 on en)
- REST: `ibexa.cart.rest.cart.entry.add` POST `/api/ibexa/v2/cart/{cartIdentifier}/entry`

There are no dedicated product or catalog routes. The catalog and product pages are content views: location 60 (`full.catalog`, RootLocation matcher) and products (`full.product`, IsProduct matcher).

| URL | status | title | layout |
|---|---|---|---|
| /en/product-catalog | 200 | (empty) | **storefront layout** (ibexa-storefront-css, no Helse). Product cards inside are Helse fallback cards (`data-fallback-template="@ibexadesign/card/product.html.twig"`, no price, "Read more"). Filters, sort and paging work (`?page=2`). |
| /en/products | 302 → /en/product-catalog | | |
| /fr/product-catalog, /de/product-catalog | 200 | (empty) | storefront layout |
| /en/product-catalog/luminous-face-cream (also daily-multi-vitamins…, beauty-coaching) | 200 | "<Name> · Cohesivo" | **Helse layout**, but the body is product-catalog's stock `standard/full/product.html.twig` ("Product code: …" plus a raw `<h3>field_identifier</h3>` dump). No price, no add-to-cart, no variant selector. |
| /en/cart (fr, de the same) | 200 | "Home" | storefront layout. Header has Quick order, Login, Register, wishlist and mini-cart. The empty cart links to `/en/checkout/init/<cartId>`. |
| checkout, empty cart: GET /en/checkout/init/{cart} | 302 → /en/checkout/{chk}/step/select_billing_address | | |
| …/step/select_billing_address | 200 | "Home" | storefront layout; steps "Billing address · Payment method · Payment & summary · Order confirmation" (virtual flow) |
| checkout, cart with SOAP287859: init | 302 → …/step/select_address | | |
| …/step/select_address | 200 | "Home" | storefront layout; steps "Billing & shipping address · Shipping & payment method · Payment & summary · Order confirmation". Address form: country, first/last name, tax id, region, city, street, postal code, email, phone, "use the same address". |
| /en/checkout/init/<unknown uuid> | **500** | "This page hit a snag" | Helse error page |
| /en/quick-order | 200 | "Home" | storefront layout |
| /en/user/order | 200 (anonymous!) | "Cohesivo" | Helse layout plus unstyled storefront markup (My account / Orders / Change password / Logout nav, status filters). No storefront CSS loaded. |
| /en/user/order/{orderId} | 302 → /en/login | | |
| /en/shopping-list | 200 (anonymous) | "Cohesivo" | Helse layout plus unstyled storefront markup, "Shopping lists (1)" |
| /en/shopping-list/create | 200 | "Cohesivo" | Helse layout |
| /en/user/shopping-list | 200 (anonymous) | "Cohesivo" | Helse layout, "My Wishlist", empty |
| /en/login | 200 | "Cohesivo" | Helse layout, storefront `user/login.html.twig` (via `security.login_template`) |
| /en/register, /en/user/register, /en/register-confirm, /en/user/forgot-password | 200 | "Cohesivo" | Helse layout; /en/register shows the Helse "Not designed yet" stub |
| /en/user/settings/list/1, /en/user/change-password, /en/search | 302 → /en/login | | |
| /en/shipment, /en/order/list, /en/customer-portal/customer-center, /en/user/profile/edit | 404 | | Helse 404 |

Anonymous visitors are sent to `/en/login` (form login, `ibexa_front` firewall stores `_security.ibexa_front.target_path`).
Storefront layout pages carry `<meta name="CSRF-Token">`, `CartIdentifier`, `UserId`, `AnonymousUserId`, `SiteAccess` and `ActiveCurrencyCode`. The storefront JS needs these for REST (cart add/update). **The Helse pagelayout does not output them.**

## 3. Shipping, payment, checkout, users

Shipping methods (`ibexa_shipping_method`, all enabled, region-scoped, VAT `standard`):
- UK (GBP): express_delivery_uk flat £11, standard_delivery_uk flat £8, pickup_uk free (threshold 0.01)
- FR (EUR): express_delivery_fr €11, standard_delivery_fr €8, pickup_fr free
- DE (EUR): express_delivery_de €11, standard_delivery_de €8, pickup_de free
- Names are in eng-GB, plus fre-FR for FR and ger-DE for DE.
- config/packages/prototype_shipping_payment.yaml also has legacy `checkout.shipping_methods/payment_methods` YAML (courier, parcel_machine…), which the DB-based v6 services do not use.

Payment methods (`ibexa_payment_method`): credit_card (online), paypal (online), bank_transfer (offline); all enabled, names in eng-GB only. Payum is installed (connector-payum, payum.yaml).

Checkout workflow: the single `ibexa_checkout` state machine from vendor/ibexa/checkout/src/bundle/Resources/config/workflow.yaml. No project override.
- Physical flow: select_address → select_shipping → summary → process_order → complete.
- Virtual flow: select_billing_address → select_payment_method → summary → …
- **Checkout state is stored in the PHP session** (`CheckoutService::SESSION_KEY = 'ibexa_checkout'` + uuid). There is no checkout DB table.

**Guest checkout: yes.** An anonymous visitor reaches the address step with an email field. I did not submit anything.

Existing orders: `ibexa_order` has 8 rows (seeded 2026-07-13, source `local_store`; statuses pending 1, processing 4, completed 2, cancelled 1). `ibexa_shipment` has 8 and `ibexa_payment` has 8. Buyers (`ibexa_order_buyer_user`): tom.wells (426), robin.burrows (428), emily.yates (429), plus Tom Jones with no user.

Logins (`ibexa_user`, all enabled). Passwords come from the vendor migrations:
- Customers `users/customers/*` (contents 80–131, e.g. `brandon.smith`, `clare.flynn`, `kate.nolan`, `jennifer.ditschlerin`, `charles.joly`): (password in the migration) (prototype-content-structure/src/bundle/Resources/migrations/user_management/users/*.yaml)
- Editors `john` (en), `pierre` (fr), `stefan` (de): (password in the migration) (prototype-language-*/…/users/editor_*.yaml). Also `hugo` and `joshua`; I found no password for these two.
- Corporate members `tom.wells`, `liam.bradley`, `robin.burrows`, `emily.yates` (Willbur Smith Ltd; they own orders): (password in the migration). FR members antoine.moreau, elise.lefevre, julie.lefevre, hugo.martin and DE members artur.oppert, anna.fischer, helen.dassler, elena.wirz likely use the same; see prototype-language-{french,german}/…/corporate/company.yaml.
- Sales reps bobby.estrada, jacob.wright, sophie.hughes (and FR/DE reps): (password in the migration) (company.yaml)
- `admin` (Amy Williams, 14): the migration sets `password: null`; no password is documented.
Customers are probably the right accounts for storefront order-history testing, but they have no orders. Only the corporate members own orders, and their orders surface in the corporate portal.

## 4. Content views matching products (effective on `en`, via ibexa:debug:config-resolver content_view)

| view.rule | template | controller | shipped by |
|---|---|---|---|
| full.product / full.product_storefront (+IsStorefrontEnabled) | @ibexadesign/full/product.html.twig | Storefront `Product\ViewController::viewAction` | prototype-design-base dist `views.yaml` → config/packages/prototype_design_views.yaml |
| full.catalog (RootLocation=true) | @ibexadesign/storefront/catalog.html.twig, param `page_layout: @ibexadesign/storefront/layout.html.twig` | Storefront `Product\ListController::catalogAction` | prototype-commerce dist `prototype_design_storefront_views.yaml` (also storefront bundle prepend) |
| card.product / card.product_storefront | @ibexadesign/card/product.html.twig | – / ViewController | prototype-design-base |
| line.product / line.product_storefront | @ibexadesign/line/product.html.twig | – / ViewController | prototype-design-base |
| embed.product / embed.product_storefront | @ibexadesign/embed/product.html.twig | – / ViewController | prototype-design-base |
| widget.product / widget.product_storefront | @ibexadesign/widget/product.html.twig | – / ViewController | prototype-design-base |
| recommendation.product | @ibexadesign/recommendation/product_from_catalog.html.twig | ViewController | prototype-design-base |
| teaser.product, targeting.product(_storefront), carousel.product(_storefront), postcard.product, card_tall.product, card_dark.product, side_by_side.product | @ibexadesign/<view>/product.html.twig | | prototype-page dist views.yaml (prototype_page_views.yaml) and prototype-design-creamy views (prototype_creamy_views.yaml) |
| carousel.product_folder | @ibexadesign/carousel/product_folder.html.twig | | prototype-page |
| portal_widget.product (ContentType product) | @ibexadesign/portal_widget/product.html.twig | | prototype-corporate-portal |

Notes:
- The storefront bundle prepend (vendor/ibexa/storefront/src/bundle/Resources/config/prepend.yaml) defines, for its own `storefront` design: full.catalog, full.category (`product_category_tag`, `ListController::categoryAction`), full.product (`storefront/product.html.twig` + `page_layout`), card.product (`storefront/product_card.html.twig`), `product_catalog.assets.templates` (`storefront/product_assets.html.twig`) and `user_settings_update_view`.
- prototype-commerce sets `full.product` → `full/product_from_catalog.html.twig` (site_group). This is overridden in the merged result by prototype-design-base's `full/product.html.twig`.
- Helse design_list is [helse_commerce, helse, storefront, standard]. `full/product.html.twig` currently resolves to product-catalog's `themes/standard/full/product.html.twig`, which is the raw dump.
- v6d `templates/themes/` contains `helse_commerce/` (empty) and `v6_dev/`.

## 5. Page Builder commerce and personalization blocks
(effective `ibexa.field_type.page.block.config`; no Helse or prototype overrides for these)

| block | attributes | view template | pre-render params |
|---|---|---|---|
| product_collection (PIM) | products (product_list, required) | @ibexadesign/product_catalog/page_builder/blocks/product_collection.html.twig | `products` = Pagerfanta of products (ProductQuery by codes, sorted in the editor's order, page param `page_<blockId>`) — ProductCollectionBlockSubscriber |
| catalog (PIM) | default_catalog (catalog_list, required), catalog_map (customer group→catalog), limit (int, default `%ibexa.product_catalog.page_block.default.item.limit%`) | …/blocks/catalog.html.twig | `products` = Pagerfanta (catalog query; the mapped catalog for the current customer group, else the default; maxPerPage = limit; page `page_<blockId>`). `default_catalog` and `catalog_map` are unset. — CatalogBlockSubscriber |
| product_embed (PIM) | product (product_embed, required) | …/blocks/product_embed.html.twig | `product` = ProductInterface or null (load failures are logged) — ProductEmbedBlockSubscriber |
| bestsellers (Commerce), last_viewed, last_purchased, recently_added (PIM) | scenario (personalization_scenario_list, scenario_type …), product_types (personalization_output_type_list), limit | @ibexadesign/personalization/page_builder/blocks/<id>.html.twig (priority -255) | no listener; the template calls `render(controller('ibexa_personalization::showRecommendationsAction', {scenario, outputType, limit, template: pim_block_preview, attributes:['name']}))` |
| dynamic_targeting | default_scenario, default_output, limit, scenario_map | …/dynamic_targeting.html.twig | twig `ibexa_personalization_dynamic_targeting_block_recommendations(content, …)`; renders placeholder tiles only |
| personalized | scenario, output, number | @IbexaPersonalization/blocks/personalized.html.twig | `showRecommendationsAction` with attributes [title, intro, image, uri] |
| (also) orders | columns, statuses, limit, sorting | @ibexadesign/page_builder/blocks/orders.html.twig | |
| (also) sales_rep | – | @ibexadesign/customer_portal/page_builder/blocks/sales_rep.html.twig | |

- Stock templates live in vendor/ibexa/product-catalog/…/themes/standard/product_catalog/page_builder/blocks/ and vendor/ibexa/personalization/…/themes/standard/personalization/page_builder/blocks/.
- prototype-design-creamy ships creamy versions of product_collection and catalog; these are not in Helse's design list.
- The stock product_collection renders only `<div class="block-product-collection"><h3>name</h3>…`.

Usage on v6d (all published current versions, all trees): **only one commerce block exists.** It is `product_collection` block id 25 on content 135 "Helse Corp." (home, location 136, `/en/`, eng-GB page only), attribute products=`SOAP1938793,SER23984729,SER927429`. The rendered output is three `<h3>` names. No catalog, product_embed or personalization blocks are placed anywhere.

Personalization: **not configured.** `PERSONALIZATION_CUSTOMER_ID=0`, the license key and host URI are empty, and there is no ibexa_personalization config. `showRecommendationsAction` returns an empty Response when `!hasCredentials()`. The personalization blocks would therefore render only their wrapper div (and the block name header); they would not error. The editor's scenario pickers need the API, so the blocks probably cannot be configured in the editor either.

## 6. Wish list
- Provided by **ibexa/shopping-list**, bundle class `Ibexa\Bundle\ShoppingList\IbexaShoppingListBundle` (registered in config/bundles.php).
- Detect it at build time with `isset($container->getParameter('kernel.bundles')['IbexaShoppingListBundle'])`. The storefront does exactly this in `IbexaStorefrontExtension` and sets parameter `ibexa_storefront.shopping_list_enabled`. In Twig: `ibexa_storefront_are_shopping_lists_enabled()`.
- The storefront "Wishlist" is the user's default shopping list: `/user/shopping-list` (`ibexa.storefront.shopping_list.default`, Storefront `ShoppingList\DefaultViewController`).
- Lists are under `/shopping-list` (`ibexa.shopping_list.*`) and `ibexa.storefront.shopping_list.add_to_cart|add_selected_to_cart`. The REST endpoint `/cart/{id}/move-entries-to-shopping-list/{listId}` also exists.
- Limits (prototype_shopping_list.yaml): 10 lists per user, 100 entries per list.
- DB: `ibexa_shopping_list` and `ibexa_shopping_list_entry` have 0 rows.
- The storefront header uses the icon `bundles/ibexastorefront/img/icons/icons.svg#wishlist`.

## 7. Search and filters
- `SEARCH_ENGINE=legacy` (.env; .env.local does not override it). Solr and Elasticsearch bundles are installed but unused. ES at :9200 is not running.
- The catalog listing is the Storefront `ListController::catalogAction` over the `all_products` catalog (ProductQuery against the local PIM).
- Filters come from `storefront.product_list_filters`, configured as product_type, product_availability, product_price (site_group, prototype_storefront_catalog.yaml; storefront_group lists product_custom_price instead). They render as form fields:
  - `product_list[filters][product_type][]` (5 types)
  - `product_list[filters][product_availability]` (All / Available / Unavailable)
  - `product_list[filters][product_price][min_price|max_price]` (£)
  - plus `product_list[query]` and `product_list[sort]` (name_asc, name_desc, created_at_asc, created_at_desc)
- `product_list_limit: 10`. There are no search facets (legacy engine).
- Category pages: `full.category` for `product_category_tag` (taxonomy) exists in the storefront prepend.

## 8. Stray checkout sessions
- No checkout table exists in v6d. Checkouts live only in PHP sessions.
- Counts: `ibexa_cart` 1 row (id 1, owner 14 admin, GBP, created 2026-07-14, 0 entries); `ibexa_cart_entry` 0; `ibexa_order` 8 (seed); `ibexa_shipment` 8; `ibexa_payment` 8; `ibexa_shopping_list` 0.
- Session files with an `ibexa_checkout…` key: prod 1 (mine, see the top), dev 0.
- The earlier "~6 stray checkout sessions in the DB" no longer exist anywhere.

---

# Part D — design-helse internals


Repo: `/Users/kamil/Work/Repositories/design-helse` (main @ d575bfe). All paths are relative to it. Read-only; nothing was modified.

## 0. Binding constraints carried into Phase 4 (from the Phase 1–3 Global Constraints)
- Namespaces: `Ibexa\Bundle\DesignHelse\` → `src/bundle/`, `Ibexa\DesignHelse\` → `src/lib/`, `Ibexa\Tests\DesignHelse\` → `tests/php/`. PHP header `@copyright Copyright (C) Ibexa AS` / `@license MIT, see LICENSE`.
- Themes `helse`, `helse_commerce`, in `src/bundle/Resources/views/themes/<theme>/`. Templates are referenced only as `@ibexadesign/…`. `base`, `creamy` and `creamy_commerce` are never in a design list. Nothing copied from Creamy, Agon, Flaticon or `ids-assets`. No photos, no CDN, no jQuery.
- Ruling R1: no raw UI text. Every string is a `helse`-domain key present in all 10 catalogues. Reuse headless key names verbatim from `frontend/lib/i18n/en.ts`. Keys with no headless source go into `docs/translations-needing-review.md`.
- Tokens are used only through CSS custom properties from `scss/tokens/`. Headless is the visual truth. Class names are BEM-ish (`.card__title`, `.card--wide`).
- Keep the pagelayout block names (list in §2).
- v6d (`/Users/kamil/Work/PoC/v6d`): never run `composer require/update` there. Copy dist config by hand (`/bin/cp -f`), then `cache:clear --env=prod`, then `configName=ibexa yarn ibexa:dev`. Block definitions also need `cache:pool:clear cache.tagaware.filesystem cache.app --env=prod`. Always use `git -C <repo>`. Playwright uses `channel: 'chrome'`.
- Content views use only the variables the configured controller passes. Motion values come from Phase 2 (reveal 0.12 / -8%, stagger `min(i,6)*60ms`).
- Phase 2 named product content (`IsProduct` matches, `card|line|embed|widget|…/product.html.twig`) as Phase 4. Phase 3 named as Phase 4: the commerce blocks (`product_collection`, `catalog`, `product_embed`, personalization, dashboard), the product view types in block-only views, and the `corporate` / Site Factory designs. R10 (placeholders shown to anonymous visitors) is Phase 5.

## 1. Bundle extension, prepend, config
- `src/bundle/IbexaDesignHelseBundle.php`: `IbexaDesignHelseBundle::build()` adds `FallbackLoaderPass` (TYPE_BEFORE_OPTIMIZATION, priority -100). `getContainerExtension()` returns `new IbexaDesignHelseExtension()`.
- `src/bundle/DependencyInjection/IbexaDesignHelseExtension.php`, which `extends Extension implements PrependExtensionInterface`:
  - `prepend(ContainerBuilder $container): void`:
    - `$bundles = kernel.bundles`. `$hasStorefront = isset($bundles['IbexaStorefrontBundle'])`.
    - Loads `Resources/config/prepend/design_storefront.yaml` (`helse: [helse_commerce, helse, storefront, standard]`) or `prepend/design.yaml` (`helse: [helse, standard]`). Adds the file as a `FileResource`.
    - For the `ibexa_design_engine` key, prepends `%ibexa.design_helse.prospect_themes%` in front of the list, then calls `prependExtensionConfig()` for each top-level key of the YAML. So **any extra key a Phase 4 author puts in `design_storefront.yaml` (for example storefront view config, a `portal` design list or `site_factory_*`) is prepended automatically** and stays conditional on the storefront.
    - Sets these parameters:
      - `ibexa.design_helse.has_storefront`
      - `ibexa.design_helse.has_wishlist` (`isset($bundles['IbexaShoppingListBundle'])`)
      - `ibexa.design_helse.has_seo` (`IbexaSeoBundle`)
      - defaults: `ibexa.design_helse.logo_source` = `svg`, `ibexa.design_helse.fallback_enabled` = true, `ibexa.design_helse.prospect_themes` = []
  - `load(array $configs, ContainerBuilder $container)`: loads `Resources/config/services.yaml`.
- `src/bundle/DependencyInjection/Compiler/FallbackLoaderPass.php` (`final class FallbackLoaderPass`): appends `FallbackLoader` as the last loader of `twig.loader.chain`.
- **The Twig switches already exist:** `Ibexa\DesignHelse\Twig\HelseExtension` (`src/lib/Twig/HelseExtension.php`) provides `helse_has_storefront(): bool` and `helse_has_wishlist(): bool`. Its constructor arguments are `bool $hasStorefront, bool $hasWishlist, string $logoSource = 'svg', ?RequestStack $requestStack = null`.
- **How `helse_commerce` is registered:** there is no explicit registration. The design engine's `TwigThemePass` (`vendor/ibexa/design-engine/src/bundle/DependencyInjection/Compiler/TwigThemePass.php`) scans every bundle's `Resources/views/themes/*` and `templates/themes/*` (app level, which is put first). It adds a path only for directories that exist (`is_dir`, Finder). The bundle ships `src/bundle/Resources/views/themes/helse_commerce/.gitkeep`, which is the only file there. `.gitattributes` does not export-ignore it, so the directory survives a dist archive.
- **The "empty `templates/themes/helse_commerce/` must exist" issue** is documented in:
  - `README.md` "Install" (l.55)
  - `docs/dev-environment.md` (l.290)
  - Phase 2 handoff upstream item 6, which suggests: "consider having the bundle register the path only when it exists"
  - Phase 3 handoff item 8 (still open)

  No code handles it. My reading, not verified: `TwigThemePass` never adds a missing directory, and it registers no resource for app-level theme directories. The 500 is therefore most likely a **stale compiled container**: the v6d Task 17 repro created `templates/themes/helse_commerce/full/` and removed it again, and `FilesystemLoader::addPath()` throws at runtime for a path that is gone. The bundle-level `helse_commerce/` already guarantees the theme exists. If Phase 4 wants to close the issue:
  1. Verify on v6d: remove the app-level directory, run `cache:clear --env=prod`, then curl a page.
  2. If the 500 is real, the fix goes in `IbexaDesignHelseExtension::prepend()` or in a new compiler pass next to `FallbackLoaderPass`. Then delete the README and dev-environment paragraphs.

  Once Phase 4 adds real templates to `helse_commerce/`, `.gitkeep` becomes moot.
- **Every config file:**
  - `src/bundle/Resources/config/services.yaml`. Services:
    - `HelseExtension`, `PageBuilderExtension`, `ProjectInformationExtension`, `ContentExtension`
    - `FallbackLoader` (public, monolog channel `helse`)
    - `Coverage\TemplateReferenceCollector`
    - commands `CheckTemplatesCommand`, `CheckTranslationsCommand`, `LintRawTextCommand`
    - controllers `StyleguideController`, `SearchSuggestController`
    - `Event\PrivateUserBlockSubscriber`
  - `src/bundle/Resources/config/dist/design_helse.yaml`, copied by `ibexa.json` to `config/packages/prototype_design_helse.yaml`. Contents:
    - `site_group`: image variations `helse_card` 960×720, `helse_hero` 2400×1200, `helse_portrait` 720×960, `helse_thumb` 320×320
    - `field_templates` priority 100
    - `content_view`: `card.helse_news`, `card.helse_person`, `full.helse_faq_topic`, `widget.helse_store`, `widget.helse_pdf`
    - top-level `ibexa_fieldtype_page` repoints of 9 blocks and the `default` layout
    - `parameters`: the whole `content_view_defaults` hash, and the 4 `fieldtypes.ibexa_richtext.embed.*_denied` templates

    This file is **unconditional**, so storefront-only view rules must not go here. They belong in the prepend file.
  - `src/bundle/Resources/config/dist/routes.yaml`: `helse.styleguide` (`/_helse/styleguide`) and `helse.search_suggest` (`/_helse/search/suggest`). Copied to `config/routes/prototype_design_helse.yaml`.
  - `src/bundle/Resources/config/prepend/design.yaml` and `prepend/design_storefront.yaml`: design lists only.
  - `src/bundle/Resources/encore/ibexa.config.js`: entries `helse-styles` (`scss/helse.scss`) and `helse-js` (`js/helse.js`), plus the alias `helse-generator-variables`.
  - `ibexa.json`: `copy-file` of the two dist files. `composer.json` only suggests `ibexa/storefront`.

## 2. Theme tree and reusable pieces
- `helse_commerce/`: **empty** (only `.gitkeep`).
- `helse/` directories:
  - `_fallback/` (10)
  - `blocks/` (34, plus `_block.html.twig`)
  - `card/`: article, blog_post, default, folder, homepage, job_offer, job_post, news, pdf, person, pressrelease, store
  - `components/` (18)
  - `embed/` (16), `embed_inline/default`
  - `exceptions/`: 403, 404, general, `_error_page`
  - `field_type/ibexa_richtext/…`, `fields/` (`content_fields`, `ibexa_form_field`, `captcha`, custom tags), `ibexa_richtext/…`
  - `form/form_theme.html.twig`, `form_builder/`
  - `full/` (22; **no `full/product`**)
  - `layout/`: `_no_fouc_script`, `footer`, `header`, `header_actions`, `meta`, `search_overlay`, `skip_link`
  - `layouts/` (13)
  - `line/` (10), `widget/` (11)
  - `navigation/` (6)
  - `parts/`: breadcrumbs, `_breadcrumbs_trail`, `language_switcher`, `logo`
  - `styleguide/index.html.twig`
  - `pagelayout.html.twig`

  There is no `*/product.html.twig` anywhere.
- `pagelayout.html.twig` blocks, in order:
  - head: `header_meta` (includes `layout/meta`), `header_styles` (`encore_entry_link_tags('helse-styles', null, 'ibexa')`), `header_styles_custom`, `header_scripts`, `header_scripts_custom`
  - body: `navigation` (includes `layout/header`), then `<main id="main" class="main page-transition">` holding `content_header`, then `content` (which contains `breadcrumbs`: `prototype_render_breadcrumbs(location, true)` unless at the root), then `content_footer`
  - then `footer`, `footer_styles`, `footer_styles_custom`, `footer_scripts` (`helse-js`), `footer_scripts_custom`
  - outside any block: the nav-progress bar, the skip link, and `layout/search_overlay`
- **`header_actions` is a partial, not a block:** `layout/header_actions.html.twig` holds only a comment. It is included by `layout/header.html.twig` l.50, between the search trigger and the language switcher. The comment says "saved list, cart… helse_commerce override this partial by path". Search and the theme toggle are outside it.
- Components (all included `with {…} only`):
  - `components/card.html.twig` is the card shell (port of CardShell). Params:
    - `href`, `title`, `eyebrow`
    - `accent` (brand|accent|ink)
    - `variant` (default|wide|rail)
    - `image` / `avatar` (`{content, field}`)
    - `icon`, `snippet`, `meta` (list), `contact` `{role,email}`, `footer_cta`, `tags` (max 3; 2 on rail)
    - `hover_lift` (default true)

    The whole card is one link (stretched `.card__link` on the title).
  - `components/content_card.html.twig`: params `content`, `location`, `kind` (article|blog_post|news|person|job_post|store|pdf|author|default), `variant`, `unlinked`. Fields are probed with `ibexa_has_field()`. Phase 4 needs a `product` kind, or a separate product card. The Phase 3 handoff also proposes a `resolved` mode for block contexts, to cut the home `main` diff from 0.16 to about 0.03.
  - `components/image.html.twig`: params `content`, `field`, `alias` (default `helse_card`), `class`, `sizes` (not printed), `loading` (lazy), `fallback_icon` (`image-placeholder`). Uses `helse_image_value()`.
  - `components/listing_grid.html.twig` (`items` of rendered HTML, `columns` 2|3, `reveal`) and `components/card_grid.html.twig` (`items` of `{content, location}`, `columns`).
  - `components/pagination.html.twig`: params `pager` (Pagerfanta), `route_params`, `page_param` (default `page`).
  - `components/empty_state.html.twig` (`body`, `heading`), `section_heading.html.twig` (`heading`, `eyebrow`, `count`, `level`, `href`, `external`), `meta_row.html.twig` (`items`, `tone`), `tag_list.html.twig` (`tags`, `max`, `class`).
  - Others: `featured_panel`, `hero_collection`, `carousel` (slider shell), `logo`, `theme_toggle`, `qualifio_frame`.
  - `components/icon.html.twig`: params `name`, `class`, `label` (a translation key). Glyphs:
    - search, chevron-down, chevron-right, menu, close, sun, moon
    - **bookmark** (saved list)
    - linkedin, instagram, facebook, x
    - article, blog, news, person, mail, phone, job, store, **product**, pdf, default
    - image-placeholder, download, arrow-right, folder, copy

    **There is no cart, plus/minus or trash glyph.** The list is mirrored in `TokenCatalogue::ICONS`; the styleguide test checks every icon.
  - Buttons are SCSS only (`.btn` + `--primary|--secondary|--ghost`, `--sm|--md|--lg`), on `<a>` or `<button>`. There is no Twig button component. Badges and chips: `.tag`, `.tag__dot`, `.tag-list__more` (display-only). There is no badge or price component.
  - Form theme `form/form_theme.html.twig` extends `form_div_layout.html.twig`. Blocks: `form_row`, `helse_form_help`, `button_row`, `form_label`, …. Classes: `.helse-form`, `__field`, `__field--check`, `__label`, `__required`, `__input`, `__input--textarea`, `__checkbox`, `__options`, `__option`, `__help`, `__error`, `__error--form`, `__actions`. Wrappers: `.form-card`, `.form-view`. It is applied to Form Builder only; a storefront form would need `{% form_theme form '@ibexadesign/form/form_theme.html.twig' %}`.
- Macros in `components/_macros.html.twig` (import `as helpers`):
  - `safe_href(url, web_only = false)`
  - `is_external(url)`
  - `link_attrs(link)`
  - `file_size(bytes)`
  - `field_text(content, identifier)`
  - `author_names(content, identifier = 'author')`
  - `long_date(content, identifier)`
  - `prose_html(html, modifiers = '')`
  - `prose(content, identifier, modifiers = '')`
  - `country_names(content, identifier, limit = null)`
  - `selection_labels(content, identifier)`

  Results are raw strings; the caller casts them with `~ ''`.

## 3. Twig extensions, loader, commands, subscriber
- `HelseExtension` functions:
  - `helse_has_storefront()`
  - `helse_has_wishlist()`
  - `helse_logo_source()`
  - `helse_siteaccess_path(string $path): string` (adds the URILexer prefix)
- `ContentExtension` (`src/lib/Twig/ContentExtension.php`):
  - `helse_seo_meta(?Content)` (is_safe html)
  - `helse_meta_description(?Content): string`
  - `helse_image_value(?Content $content, string $fieldIdentifier, string $alias = 'original'): ?object`
  - `helse_visible_content_ids(iterable $contentIds): list<int>`
  - `helse_reading_minutes(Content, array $fieldIdentifiers): int`
  - `helse_sibling_locations(Location, string $contentTypeIdentifier, int $limit): list<Location>`
- `PageBuilderExtension` (`src/lib/Twig/PageBuilderExtension.php`):
  - `helse_block_style(?string $css): string`
  - `helse_locations_from_ids(string|iterable|null $ids): list<Location>`
  - `helse_content_from_id(int|string|null $id): ?Content`
  - `helse_youtube_id(?string): ?string`
  - `helse_gallery_layout(iterable $images): array{mode,ratio,count}`
- `ProjectInformationExtension`: `helse_project_information(): array{email, legal}`.
- None of these extensions defines a filter.
- `FallbackLoader` (`src/lib/Twig/FallbackLoader.php`, `final class … implements LoaderInterface`):
  - Public: `LOG_MESSAGE`, `VIEW_TYPE_ALIASES` (card_tall, card_dark, postcard, teaser, carousel, collection, gallery, swiper, side_by_side, flipbox, reference, portal_widget, recommendation, tabs, accordion, targeting → `card`; block_teaser_image_wide → `embed`), `PATH_ALIASES` (`'teaser/image/wide' => 'embed/image'`).
  - Private `MAP`: full, line, embed, embed_inline→embed, card, blocks→block, layouts→layout, and security, user, account, exceptions, errors, search→page. Also `PREFIX_MAP` (rich text → `richtext`), `PAGE_LAYOUT_PATTERN` (`*pagelayout.html.twig` → page), and mail exclusion.
  - Methods: `setEnabled(bool)`, `aliasTarget(string $name): ?string` (same-named template in the target directory, else the target's `default`), `exists`, `getSourceContext`, `getCacheKey`, `isFresh`.
  - Default fallback is `any`.
  - **Consequences for Phase 4:** `widget/product` and `storefront/*`, `cart/*`, `checkout/*` fall back to `any` (a partial). The aliased product rows (`carousel/product` and so on) currently resolve to `card/default` and will switch to `card/product` once it exists.
- `CheckTemplatesCommand` (`src/lib/Command/CheckTemplatesCommand.php`, `helse:check:templates`):
  - Statuses: `HELSE STOCK BUNDLE LIBRARY ALIAS MISSING`. `HELSE_THEMES = ['helse','helse_commerce']`, so a template in `helse_commerce` counts as `helse`.
  - Constants: `LIBRARY_SOURCES`, `BACK_OFFICE_SOURCES` (`content_view.ezplatform_form_builder_content_name.*`), `UPSTREAM_DEFECTS` (`'content_view.teaser.default' => '@ibexa/teaser/default.html.twig'`), `INVENTORIES` (the Creamy and Storefront theme trees, listed in the `--report`).
  - Options: `--report=<file>`, `--only=<comma prefixes, whole dotted segments>`, `--except=<comma fnmatch globs>`, `--strict`, plus Cohesivo's global `--siteaccess`.
  - Exit code 1 on missing or bundle (with `--strict`, also on stock).
  - Sources come from `Ibexa\DesignHelse\Coverage\TemplateReferenceCollector::collect(string $siteAccess)`:
    - `pagelayout` / `page_layout`
    - `content_view`, `location_view`, `user_settings_update_view` (as `<type>.<match>`)
    - `TEMPLATE_PARAMETERS` (`security.login_template`, `user_registration.templates.form`, `user_change_password.templates.form`, `user_settings.templates.list`)
    - `TEMPLATE_LIST_PARAMETERS` (`product_catalog.assets.templates`)
    - `field_templates.N`, `content_view_defaults.*`, `richtext.custom_tag|custom_style.*`
    - `block.<id>.<view>` and `layout.<id>` (minus `BACK_OFFICE_TEMPLATE_PREFIXES`: the dashboard ones)
  - **Gaps relative to spec §11:** it does not collect templates that storefront controllers render by hard-coded name (cart, checkout steps, account, orders, shopping list, catalog search components; only `content_view.full.catalog` reaches them). It also checks only the running kernel's bundle set, so "**without storefront**" has no command run. That half is covered only by `IbexaDesignHelseExtensionTest::testDesignListWithoutStorefront` and `tests/php/Templates/NoStorefrontReferencesTest.php`.
  - `NoStorefrontReferencesTest` scans `themes/helse` only. NEEDLES: `@ibexadesign/storefront/`, `@ibexadesign/cart/`, `ibexa.cart`, `ibexa.checkout`, `ibexa.shopping_list`. Each must be inside `{% if … helse_has_storefront()|helse_has_wishlist() %}`.
  - Phase 4 likely needs a new collector source for storefront route templates (or `INVENTORIES`-based rows) to meet §11.
- `CheckTranslationsCommand` (`helse:check:translations`):
  - Constants: `DOMAIN='helse'`, `SOURCE_LOCALE='en'`, `LOCALES=[en,de,fr,es,da,nl,no,sv,pl,it]`. It scans `views/themes` (helse and helse_commerce).
  - Dynamic prefix keys (`('x.' ~ v)|trans`) count as used.
  - Constructor: `(?string $templatesDir = null, ?string $translationsDir = null)`.
- `LintRawTextCommand` (`helse:lint:raw-text`): option `--path` (array). Default path is the whole themes directory. The exempt marker is `{# helse:raw-ok #}`. It checks `aria-label`, `title`, `alt`, `placeholder` and remaining text nodes.
- `Ibexa\DesignHelse\Event\PrivateUserBlockSubscriber` (`onBlockResponse`, priority -10) makes `user` block responses private. It is the precedent for the cache handling a cart or price block will need.
- Controllers:
  - `StyleguideController::__invoke()` renders `@ibexadesign/styleguide/index.html.twig` with the `TokenCatalogue::*` arrays.
  - `SearchSuggestController::__invoke(Request): JsonResponse`.

## 4. SCSS and JS
- Under `src/bundle/Resources/public/scss/`:
  - `helse.scss` (entry; order: tokens, then base, then components; **each new partial must be `@use`d there**)
  - `_generator.scss`, `_generator-defaults.scss`
  - `tokens/`: `_raw` (data: brand, accent, ink, success-500/100, danger-500/100), `_derived`, `_semantic`, `_type`, `_dark` (`html[data-theme="dark"]`)
  - `base/`: `_fonts`, `_reset`, `_grid` (`.container`, `--wide` 84rem, `--full`, `.grid-12`; breakpoints 40, 48, 64rem), `_prose`, `_motion`, `_page`
  - `components/`: 42 partials, among them `_button`, `_card`, `_tag`, `_listing` (`.listing-grid`, `.pagination`, `.listing-header`, `.listing-featured`), `_form` (inputs), `_section` (`.section-heading`, `.empty-state`), `_hero` (`.editorial-hero`), `_header` (`.icon-button`, `.site-header`), `_search` (`.search-form`, `.search-results`), `_store`, `_fallback`, `_styleguide`
  - **Not present:** filters, facets, price, badge, quantity stepper, table, cart.
- Tokens (`TokenCatalogue`):
  - semantic colours: background, surface, surface-muted, surface-dark, surface-highlight, foreground, muted-foreground…, primary(-hover, -foreground, -text), accent…, border, border-strong, ring, link…
  - state: `--success-500/100`, `--danger-500/100` (usable for availability)
  - `--space-{0-5…28}`, `--radius-{xs,sm,md,lg,xl,2xl,full}`, `--shadow-{sm,md,lg,glow}`, type `--text-*` and `--leading-*`
- `stylelint.config.mjs`:
  - `color-no-hex`
  - no `px` in margin, padding, gap or font-size
  - `selector-class-pattern` kebab-case BEM
  - Exempt files: `**/scss/tokens/**`, `**/scss/_generator*.scss`
  - Run with `npm run lint:scss`.
- JS: `js/helse.js` exports `initAll(root)` and `watchPreviewRefresh(doc)`. Modules in `js/modules/`: accordion, carousel, copy-button, form-redirect, form-validation, mobile-nav, nav-progress, reveal, search-overlay, styleguide, theme-toggle. Each exports an idempotent `init(root)` bound to `data-helse="…"`. A new module is added to the `modules` array.
- Tests: `tests/js/*.test.mjs` (node:test). `tests/js/helpers/dom.mjs` provides `makeDom(html, {url, prefersDark})` (jsdom 29, dialog polyfill, matchMedia stub). `tests/js/idempotent-init.test.mjs` covers `initAll`. `tests/scss/tokens.test.mjs` uses fixtures in `tests/scss/fixtures`. Run with `npm test`.

## 5. Translations
- Domain `helse`, XLIFF 1.2, `src/bundle/Resources/translations/helse.<locale>.xlf` for en, de, fr, es, da, nl, no, sv, pl, it. Each entry is `<trans-unit id="k" resname="k"><source>k</source><target>…</target>`.
- Keys are dotted camelCase: `area.keyName` (`card.byPrefix`, `eyebrow.article`, `sectionEyebrow.<contentType>`, `empty.stores`, `count.items`).
- Count: 341 en keys (Phase 3 run).
- **Commerce keys already present:** only `store.products` ("Products"), `section.product`, `sectionEyebrow.product`, plus "products" inside search placeholder texts. Nothing exists for cart, price, availability, saved, wish list, quantity or checkout. Everything is new, and keys must be taken from headless `en.ts` where they exist.

## 6. Tests
- PHP (`phpunit.xml.dist`, suite `tests/php`):
  - `tests/php/Bundle/DependencyInjection/{IbexaDesignHelseExtensionTest, Compiler/FallbackLoaderPassTest}.php`
  - `tests/php/Bundle/DistConfigTest.php`
  - `tests/php/Command/*`
  - `tests/php/Coverage/{TemplateReferenceCollectorTest, ArrayConfigResolver}.php`
  - `tests/php/Templates/*Test.php` (32 files)
  - `tests/php/Twig/*`
  - `tests/php/Translation/LocaleFallbackTest.php`
- **Template harness:** `Ibexa\Tests\DesignHelse\Twig\TemplateTestCase` (`tests/php/Twig/TemplateTestCase.php`, abstract, extends `TestCase`).
  - Main method: `protected function render(string $template, array $context = [], array $functions = [], array $templates = []): string`.
  - Loader: an `ArrayLoader` of `$templates`, then `@ibexadesign` → `themes/helse_commerce`, then `themes/helse`. **helse_commerce templates are already loadable in tests.**
  - Environment: `strict_variables`; translator is `IdentityTranslator` (assert keys); the real `PageBuilderExtension`.
  - Globals: `app.request` (locale `en`) and `ibexa.configResolver`. (Updated in Task 12b: the `ibexa.rootLocation` global is gone. The themes read `helse_root_location()` and `helse_root_name()`, and the harness stubs them as `{id: 2}` and null.)
  - Stubs: `path`/`url`/`ibexa_path` return route plus a sorted query; `prototype_*` return ''; `helse_has_storefront` and `helse_has_wishlist` return **false** (override through `$functions`); any other `helse_*` returns ''.
  - Hooks: `protected static configResolver(array $parameters = []): object`, `protected translator(): TranslatorInterface`, `protected configureTwig(Environment $twig): void`.
  - Content double: `Ibexa\Tests\DesignHelse\Twig\FakeContent::create(string $type, array $fields, array $opts = [])`. Fields take `type`, `value`, `html`, `empty`, `languageCode`; opts take `name`, `id`, `locationId`, `publishedDate`, `typeName`, `fieldSettings`. It throws on an undeclared field, as Cohesivo does.
  - Product price and availability (storefront Twig functions such as `ibexa_get_product_price`) would need `$functions` stubs. The harness has no product double yet.
- `DistConfigTest`: `testContentViewDefaultsKeepEveryCoreKey`, `testEveryDefaultTemplateIsHelsesExceptTheCoreValuedOnes`, `testFullAndLineDefaultsAreHelses`, `testContentViewEntriesFillTheGapsInThePrototypeConfig`, `testPageBuilderRepointsTheBundleBlocksAndTheDefaultLayout` (`BLOCK_REPOINTS` const), `testEveryRepointedPageBuilderTemplateIsShipped`, `testEveryContentViewTemplateIsShippedByHelse`. **The last one looks only in `themes/helse/`**, so a dist rule pointing at a `helse_commerce` template would fail it.
- `IbexaDesignHelseExtensionTest`: with and without storefront, prospect themes, `testNoPrototypeLegacyThemeInAnyList`, `has_seo`, resources.
- e2e (`tests/e2e/`):
  - `pages.mjs` exports:
    - `pages`: `{id, twigPath, headlessPath, regions:['header','footer','main'], maxRatio?, status?, skip?}`. Entries: home (main 0.16), about-us (0.45), news, news-article, article, blog, blog-post (0.21), person, job-post, careers (0.31), team, stores, store, form (skip), search (skip), not-found (404).
    - `defaultMaxRatio = {header:0.02, footer:0.02, main:0.03}`
    - `fallbackExemptions = [/\/product(_storefront)?\.html\.twig$/]`
    - `twigOnlyPages = [{id:'showcase', twigPath:'/en/forms/helse-block-showcase'}]`
    - `viewports` 390x844 and 1440x900, `themes`, `twigUrl`, `headlessUrl`
  - The comment in `pages.mjs` says the products listing is not compared (`/en/products` redirects to `/en/product-catalog`).
  - `parity.spec.mjs` `KNOWN_DIFFERENCES`:
    - `twig.hide: ['.block_product_collection']`
    - `headless.hide: ['header a[href$="/list"]'` (saved-products link), `'main div.reveal:has(> div > div.prose:empty)'`, `'.landing-page__block:has(a[href*="/products/"])']`
    - plus the `normalise` footer tagline and built-on line (R9)

    Phase 4 should un-hide the product collection on both sides and the saved link once `header_actions` ships.
  - `smoke.spec.mjs`: `MAX_URLS=200`, `SKIP` includes `/checkout` (a GET creates a checkout), `unexpectedFallbacks()`, `partitionNotFound()`.
  - `a11y.spec.mjs` `TARGETS`: home, styleguide, article, search-results (skip), contact-form, not-found, the twigOnlyPages, styleguide-overlay. The teal variant is tagged `@teal`.
  - `nojs.spec.mjs`: mobile menu, dark scheme, FAQ `<summary>`, form POST, search link, reveal.
  - Support files: `support/browser.mjs` (`openThemedPage`, `freeze`), `support/image-diff.mjs`, `support/v6d-variables.mjs`, `support/global-setup.mjs`.
  - `playwright.config.mjs` projects: parity, smoke, nojs, a11y (grepInvert @teal), and a11y-teal (depends on all the others). Settings: workers 4, `channel:'chrome'`, `reducedMotion:'reduce'`.

## 7. Styleguide
- Route `helse.styleguide`, `GET /_helse/styleguide` (so `/en/_helse/styleguide`). Controller: `Ibexa\DesignHelse\Controller\StyleguideController`. Template: `helse/styleguide/index.html.twig` (528 lines).
- The template extends the pagelayout and defines `{% macro heading(id, title, intro) %}` and `{% macro token(name, kind, style) %}`. Each section is `{# ---- Name ---- #}` followed by `<section class="styleguide__section" aria-labelledby="sg-…">{{ sg.heading('sg-…', 'styleguide.x.title'|trans, 'styleguide.x.intro'|trans) }}…`. "Later phases append their components as new sections below."
- Current sections: colour, type, radius, shadow, space, buttons, icons, logo, prose, breadcrumbs, language, fallback card, cards, FAQ, Page Builder, fields, rich text, embeds, form controls, search overlay, error page.
- Tests: `tests/php/Templates/StyleguideTest.php` (`testPhaseTwoSectionsAreOnThePage` and others). Styleguide keys are `styleguide.*` (125 keys).
- Commerce samples must render without the storefront: static markup, or a guard with `helse_has_storefront()`. `NoStorefrontReferencesTest` applies to the styleguide too.

## 8. Every "Phase 4" or TODO mention (outside the plan files)
- `src/bundle/Resources/views/themes/README.md:16` says helse_commerce is "Empty in Phase 1; storefront views arrive in Phase 4". Line 79 says commerce, personalization and dashboard blocks keep their stock templates "(Phase 4 / back office)".
- `README.md:19` has the status row "4 | Storefront (`helse_commerce`) | coming". Line 267 is the known limit "Product views, and the commerce Page Builder blocks … until Phase 4".
- `tests/e2e/pages.mjs:17` (products listing not compared), `:24` (product collection hidden), `:136` (`fallbackExemptions`).
- `tests/e2e/parity.spec.mjs:43,53,58` (hide rules, the "commerce phase" header actions).
- `tests/e2e/smoke.spec.mjs:13`: checkout is skipped, and "the storefront flow gets its own checks with the commerce phase".
- `docs/dev-environment.md:185,215,222,229`.
- `docs/dev/migrations/helse_block_showcase.yaml:17` (commerce blocks excluded).
- `docs/dev/phase-3-inventory.md:106` (prototype-page `@TODO` on `side_by_side`; upstream).
- `docs/superpowers/handoff/2026-10-26-phase-2-handoff.md:63`. `docs/superpowers/handoff/2026-10-26-phase-3-handoff.md:1,56,57,60-64,277`.
- `docs/superpowers/handoff/2026-10-23-phase-1-handoff.md:20` (`header_actions` override is for cart and wish list) and `:33` (`/products` → `/product-catalog` uses the storefront layout; stray checkout sessions in the v6d DB).
- No `TODO` or `FIXME` in `src/` or `tests/`.
- Phase 3 handoff, "What Phase 4 needs":
  - product views `card`, `line`, `embed`, `widget` (8 missing rows: `.product` and `.product_storefront`)
  - `product_collection` first, then `catalog`, `product_embed`, and the personalization blocks
  - a `resolved` mode for `content_card`
  - shrink `fallbackExemptions` to nothing
  - the language switcher (upstream 1)
- Coverage matrix (`docs/coverage-matrix.md`):
  - `stock`: `content_view.full.product` and `full.product_storefront` (storefront's `full/product`), `full.catalog` (`storefront/catalog`), `full.catalog.page_layout` (`storefront/layout.html.twig`), and the blocks `catalog`, `product_collection`, `product_embed` (`product_catalog/page_builder/blocks/*`), `field_templates.5` and `.6` (product_catalog field types)
  - the `creamy_commerce` inventory lists the paths Creamy overrode: `cart/*`, `checkout/*`, `storefront/component/{price, product_availability, product_grid, product_search_filters, product_search_sort, quick_order_menu}`, `storefront/{account_layout, catalog, form_fields, order/detail, quick_order}`, `full/product`, `card/product`, `embed/product`, `ui/sale_countdown`
