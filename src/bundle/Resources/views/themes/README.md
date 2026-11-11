# Themes

Cohesivo resolves a template name written as `@ibexadesign/<path>` against the **design list** of the current siteaccess: it looks for `<path>` in each theme directory in order and takes the first hit. That is why every Helse template refers to others only as `@ibexadesign/...` and never by bundle path: a project theme placed earlier in the list can then replace any one file.

## The Helse lists

Chosen at container build time (`IbexaDesignHelseExtension::prepend()`):

```
without ibexa/storefront:  helse: [helse, standard]
with ibexa/storefront:     helse: [helse_commerce, helse, storefront, standard]
```

| Theme | Directory | Role |
|---|---|---|
| `helse_commerce` | `helse_commerce/` | Full rewrites of the stock storefront templates (Phase 4), see [Storefront](#storefront-helse_commerce) |
| `helse` | `helse/` | The Helse design: `pagelayout.html.twig`, `layout/`, `navigation/`, `parts/`, `components/`, the content views (`full/`, `line/`, `card/`, `widget/`, `embed/`, `embed_inline/`), `fields/`, `field_type/` and `ibexa_richtext/` (field renderers, rich text), `form/` and `form_builder/` (Form Builder), `exceptions/` (error pages), `styleguide/`, `_fallback/` |
| `storefront` | (ibexa/storefront) | Stock storefront templates, inherited |
| `helse_variant_dark`, `helse_variant_color` | `helse_variant_dark/`, `helse_variant_color/` | One file each (`layout/design_variant.html.twig`), first in the Site Factory dark and color designs, see [Site Factory designs](#site-factory-designs-helse_variant_dark-helse_variant_color) |
| `standard` | (ibexa/core) | Cohesivo's default templates, last resort |

`base`, `creamy` and `creamy_commerce` are deliberately absent: Helse is self-contained and does not depend on another design's markup.

The `portal` and Site Factory designs are built from the final `helse` list by `DesignListPass` (root README, "The
customer portal and Site Factory"): `portal` is that list with `corporate` and `admin` before `storefront` and
`standard`; the Site Factory lists are that list, with a variant theme in front for dark and color.

A project adds a prospect theme with the parameter `ibexa.design_helse.prospect_themes: [acme]` and templates in `templates/themes/acme/`; the extension then puts `acme` in front of the lists above. Redefining `design_list.helse` in project config would not work: Cohesivo appends it to the prepended list, which leaves the project theme behind `helse`. See the root README.

## What is in `helse/`

- `pagelayout.html.twig` keeps the block names Creamy used (`header_meta`, `header_styles`, `navigation`, `content`, `footer`, `footer_scripts_custom`, ...). Prototype-package and storefront templates extend `@ibexadesign/pagelayout.html.twig` and fill these blocks, so the names must not change.
- `components/` are small reusable pieces taking explicit variables, included with `only`: `logo`, `icon`, `theme_toggle`, the card shell (`card`) and its content mapping (`content_card`), `image`, `listing_grid`, `section_heading`, `meta_row`, `tag_list`, `empty_state`, `pagination`, `qualifio_frame`, the Page Builder pieces (`featured_panel`, `hero_collection`, `card_grid`, `carousel`), and the shared readers in `_macros`.
- `parts/` are templates that prototype-base calls by name (`parts/logo.html.twig` is what `prototype_logo()` renders, `parts/breadcrumbs.html.twig`) and `parts/language_switcher.html.twig`, which the header includes with the `links` of `helse_language_links()`.
- `layouts/` and `blocks/` are the Page Builder layouts and blocks (below).
- `_fallback/` is explained further down.

Every template that renders text starts with `{% trans_default_domain 'helse' %}`; no raw UI text (`helse:lint:raw-text` enforces it).

## View types and card variants

Every content-type template of the `line`, `card`, `widget` and `embed` view types is one line: it hands the item to
`components/content_card.html.twig` with a `kind` (article, blog_post, news, person, job_post, store, pdf, author,
default) and a variant of the card shell (`components/card.html.twig`, after headless `CardShell`):

| View type | Card variant | Used by |
|---|---|---|
| `card` | `default` (vertical, image on top), or `wide` when the caller passes `params: {variant: 'wide'}` | listing grids, the blog index lead (wide), related bands |
| `line` | `rail` (dense, one footer line) | prototype lists and rails |
| `widget` | `rail` | sidebars and rails (`widget/store`, `widget/pdf` are Helse entries in `config/dist/design_helse.yaml`) |
| `embed` | `wide` inside `embed/_card.html.twig` (`not-prose`, an editor link wraps the whole card) | rich text embeds; `embed/pdf` is a file row, `embed/image` a figure, `embed/form` the form, `embed/audio` and `embed/chart` their players |
| `embed_inline` | none: a link with the item's name | inline rich text embeds |

A person's card shows the role and the e-mail on two lines (`contact`); on a rail card they share one line.

## Page Builder: layouts, blocks and aliases

**Layouts** (`layouts/`). Every layout includes `layouts/_zone.html.twig`, which renders one zone and its blocks: the
zone element carries `data-ibexa-zone-id` and `landing-page__zone landing-page__zone--<id>`, each block
`landing-page__block block_<type>` and `data-ibexa-block-id` (Page Builder's editor looks for these), and each block is
its own ESI fragment (`BlockController::renderAction`). Zones are taken by position, never by id, and a page with fewer
zones than its layout still renders. On the live site an empty zone renders nothing; in the editor it stays as a drop
target. A zone has a presentation: `band` (contained, 72rem), `band-wide` (84rem), `full` (edge to edge, gutters kept),
`hero` (tinted ground, no container: its blocks bring their own), `muted` (contained on the muted surface) or `column`.

| Layout | Zones |
|---|---|
| `default`, `default_contained` | every zone a contained band, stacked |
| `homepage` | hero, band, full, muted, full (headless `PageLayout` homepage refinement) |
| `left_sidebar`, `right_sidebar`, `split`, `three_way` (`layouts/_columns.html.twig`) | a full-width hero, then the other zones side by side from 64rem (1/3 + 2/3, 2/3 + 1/3, halves, thirds), stacked below; each column zone is a size container (`landing-column`) |
| the `_contained` variants | the same, with the hero zone contained |

Headless has no column layouts (it stacks every zone), so the columns are a Helse design from the same tokens.

**Blocks** (`blocks/`). Every block template extends `blocks/_block.html.twig`: a `div.block.block--<type>` wrapper with
the editor's `block_class` (escaped) and `block_style` filtered through `helse_block_style()` (an allow-list of
properties and values). Attributes that name content go through `helse_content_from_id()` / `helse_locations_from_ids()`,
which leave out deleted, hidden and unreadable items; a block left with nothing renders only its wrapper. Editor URLs
go through `safe_href`. Helse ships a template for every non-commerce block view on Cohesivo 6.0 with the prototype
packages: double headline, rich text, code (`tag`), RSS, collection (hero and two columns), targeting, scheduler,
teaser (grid and full width), content list, tagged content list, embed, banner, the five call-to-action views, download,
image, video, prototype video, gallery, carousel, the two matrix blocks, form, user profile, SeenThis and Qualifio.
The nine bundle blocks and the `default` layout are repointed to them in `config/dist/design_helse.yaml`; the rest are
answered by name. Commerce, personalization and dashboard blocks keep their stock templates (Phase 4 / back office).
Shared pieces: `components/featured_panel`, `hero_collection`, `card_grid`, `carousel` (the slider shell).

**Block-only view types** (`FallbackLoader::VIEW_TYPE_ALIASES`). The prototype configuration defines view types that
only Page Builder blocks ask for. Helse draws them with an existing view of the same content type instead of shipping
copies; `helse:check:templates` reports them as `alias`:

| View type | Drawn with |
|---|---|
| `card_tall`, `card_dark`, `postcard`, `teaser`, `carousel`, `collection`, `gallery`, `swiper`, `side_by_side`, `flipbox`, `reference`, `portal_widget`, `recommendation`, `tabs`, `accordion`, `targeting` | `card/<type>` |
| `block_teaser_image_wide` | `embed/<type>`; its configured path `teaser/image/wide` maps to `embed/image` (`PATH_ALIASES`) |

`content_view.teaser.default` in prototype-design-creamy points at `@ibexa/teaser/default.html.twig`, a path outside the
design namespace that resolves nowhere; it is a known upstream defect (reported `library`), not a Helse gap.

## Storefront (`helse_commerce`)

**Theme placement.** A template goes in `helse_commerce/` only when it cannot render without `ibexa/storefront`;
everything an install without the storefront also shows lives in `helse/`.

| `helse/` (renders with or without the storefront) | `helse_commerce/` (storefront installed) |
|---|---|
| the product views (`{full,card,line,embed,widget}/product.html.twig`), `components/product_*.html.twig` (card, price, availability badge, gallery, hero, variant selector, save control), `product_catalog/page_builder/blocks/*`, `personalization/page_builder/blocks/*`, `product_catalog/richtext/embed/*`, the saved list (`saved_list/`) | `storefront/**` (catalog, category, product page bridge, account layout, orders, form theme, components), `cart/**`, `checkout/**`, `shopping_list/**`, `order_management/**`, `address/field_type/content_edit_form/address_country_form.html.twig`, and `layout/header_actions.html.twig` (mini cart, wish list and account links) |

In `helse/`, anything that exists only with the storefront (its routes, its Twig functions, an
`@ibexadesign/{storefront,cart,checkout,shopping_list}/…` include, an `ibexa-store-*` / `ibexa-crt-*` / `ibexa-sl-*`
class) sits inside `{% if helse_has_storefront() %}` or `{% if helse_has_wishlist() %}`. Twig resolves functions when it
compiles a template, so an unguarded call breaks every product page of an install without the storefront; `NoStorefrontReferencesTest`
fails on one (`helse_has_account_wishlist()` counts as a wish list guard). The save controls follow the visitor, not the
install: a visitor with an account wish list (`helse_has_account_wishlist()`: the bundle, signed in, shopping-list Edit
policy) gets the stock Save pill, the heart to the shopping list and the cart's move buttons; everyone else, signed out
or without the policy, gets the saved-list toggle (`components/saved_list_toggle.html.twig`, localStorage,
`helse.saved_list`) and the heart to Saved products. A template that must differ for the two branches on
`helse_has_account_wishlist()`, never on `helse_has_wishlist()` alone.

**Saved products move into the account.** `layout/commerce_foot.html.twig` prints `layout/_saved_list_move.html.twig`
inside `{% if helse_has_account_wishlist() %}`: the hook `[data-helse="saved-list-move"]` with `data-products-url`
(`helse.saved_list_products`), `data-entries-url` (REST `ibexa.rest.shopping_list.add_to_default_entries`),
`data-list-url` (`ibexa.storefront.shopping_list.default`), `data-saved-url` (`helse.saved_list`), `data-text-moved` /
`data-text-full` / `data-text-link` / `data-text-saved-link` (`savedList.moved` and `savedList.movedFull`, plural
messages counting what moved and what a full list kept back; `savedList.movedLink`, `savedList.movedSavedLink`), and
its notice: the card
`[data-saved-list-move-card]` (visually hidden until the script sets `data-open`) around the live region
`[data-helse="saved-list-move-status"]` (`role="status"`, `aria-live="polite"`, always rendered and never `hidden`, so
the text written into it is announced) and a `[data-saved-list-move-dismiss]` button labelled `savedList.movedDismiss`
(`hidden` while the card is closed; the reset's `[hidden] { display: none !important }` beats `.notice__close`'s
`display: flex`, so it is neither shown nor focusable). It carries URLs and template strings only, nothing about the
visitor, so the page stays cacheable per user context. `saved-list-move.js` reads the browser's Saved products (each
code once), drops the codes the products endpoint reports missing, skips the codes the default list already holds
(from the stock shopping-list service and its `ibexa-shopping-list:shopping-lists-data-changed` event), posts the rest
with the layout's `CSRF-Token` and `SiteAccess` metas (on 406, one code at a time until the list is full), removes
what moved from the browser, asks the stock service to reload its lists and shows the notice. When a full list keeps
codes back (some or all), the notice says so and links to Saved products, and sessionStorage
`helse.savedListMove.full` keeps later pages of the session from posting again while the browser list is unchanged.
On 401, 403, a network error, a missing CSRF meta or stock lists that do not load within 10 s nothing else is removed
(only codes reported missing are dropped) and nothing is retried on that page. Every run ends with
`helse:saved-list-move-done` (`{moved, kept, dropped}`) on the document; the shared saved-list view shows its own
"saved" line when nothing moved. An override that drops the hook
turns the move off; one that keeps it must keep every attribute above.

Product data reaches templates through `ProductExtension` (`helse_product`, `helse_product_summary`,
`helse_product_variants`, …): a `ProductSummary` with prices already formatted in the active currency, the availability
state and the image, so templates never do price arithmetic and the styleguide can render cards from plain sample data.

**Hook contract.** The storefront's own JavaScript (cart, mini cart, add to cart, coupon, shopping lists, checkout) boots
from the stock markup: hook classes (`ibexa-store-*`, `ibexa-crt-*`, `ibexa-sl-*`, `ibexa-checkout*`), `data-*`
attributes and element ids. Every Helse rewrite keeps all of them, next to its own BEM classes, and Helse SCSS styles
every state class the scripts toggle (`--hidden`, `--collapsed`, `--open`, `--highlight`, `--active`, `--disabled`,
`--in`/`--out`), because the storefront CSS is never loaded. `data-*` item templates (cart lines, notifications,
shopping-list rows) are rendered by Twig, so their text comes from `helse` keys.
`tests/fixtures/storefront-hooks.json` lists the hooks of every stock template in scope, and
`StorefrontHookContractTest` checks each shipped rewrite (and the templates it includes, embeds or extends) against it.
After a storefront upgrade, regenerate the fixture from an install and review the diff:

```bash
php tests/tools/storefront-hooks.php <ibexa-dir>    # writes tests/fixtures/storefront-hooks.json
vendor/bin/phpunit tests/php/Templates/StorefrontHookContractTest.php
```

A stock template the fixture gains and Helse does not ship yet goes in the test's `PENDING` list (empty since Phase 4).
`storefront/layout.html.twig` is deliberately not in the fixture: Helse's copy is a bridge onto the pagelayout, not a
rewrite, so it cannot carry the stock chrome classes. The storefront scripts' layout hooks (the notifications container,
its `data-*` template, the modal wrapper) live in `layout/commerce_foot.html.twig` and are pinned by `PagelayoutTest`.

**Storefront JavaScript (ruling).** Storefront pages run the storefront's own scripts from its Encore build
(`encore_entry_script_tags('<entry>', null, 'storefront')`): `ibexa-storefront-js`, `ibexa-storefront-cart-js` and
`ibexa-storefront-shopping-list-js` on every page when the storefront is installed (`layout/commerce_foot.html.twig`),
and `ibexa-storefront-checkout-js`, `ibexa-storefront-account-js` and `ibexa-storefront-notice-card-js` only on their own
pages (the notice-card script also on the checkout pages, whose warnings are dismissable notice cards). `ibexa-storefront-css`, `ibexa-storefront-product-list-js` and `ibexa-storefront-product-details-js` are never
loaded: Helse's own modules replace the catalog filters (`catalog-filters.js`), the gallery (`product-gallery.js`) and
variant selection (links to `?variant=`). Reimplementing the cart, shopping list and checkout scripts against REST
would have been weeks of work for no visible gain.

**Page layout.** Commerce pages extend `@ibexadesign/pagelayout.html.twig`, directly or through Helse's
`storefront/layout.html.twig`, `storefront/account_layout.html.twig` and `checkout/layout.html.twig`. Helse's
`storefront/layout.html.twig` bridges the stock block names (`content`, `stylesheets`, `javascripts`, `body_class`)
onto the pagelayout's, so a stock storefront page Helse does not rewrite still renders in Helse chrome. The pagelayout
`<head>` carries the stock storefront meta tags (`CSRF-Token` through the uncached ESI fragment, `SiteAccess`,
`UserId`, `CartIdentifier`, `ActiveCurrencyCode`, `AnonymousUserId`); nothing else user-specific is printed into
cacheable HTML (the mini cart count is a literal `0` that the cart script fills).

## Accounts (`helse`, `helse_commerce`)

**Theme placement.** Every sign-in, registration and password page is in `helse/`, because an install without the storefront has
them too: `security/**` (login, registration and its confirmation, change password and its success page),
`user/**` (the `import`/storefront login, the auth layout, forgot and reset password, the settings pages), `ui/mail/**`
(the mail base and its components) and the portal's own variants under `customer_portal/account/**`. Only the
storefront's own pages are in `helse_commerce/`: `storefront/security/**` (registration with the storefront's address
and register permission), `storefront/user/**` (change password in the account layout) and
`storefront/user_settings_{list,update}.html.twig`.

**The auth kit.** Each page extends `user/auth_layout.html.twig`, which extends the pagelayout (full-width header, no
breadcrumbs, `<meta name="robots" content="noindex">`) and renders `components/auth_card.html.twig` from the blocks
`auth_title` (the h1 and page title), `auth_lead`, `auth_body`, `auth_footer`, with `auth_error` set at the top of a
page that has one. The pieces:

- `components/auth_card.html.twig`: the card; `error` is a `role="alert"` line above the form. `heading_level` and
  `title_id` let a page with several cards (the styleguide) keep one h1.
- `components/password_field.html.twig`: a labelled password input that is plain without JavaScript;
  `js/modules/password-toggle.js` adds the show/hide button.
- `components/flashes.html.twig`: the flash bag as notices above the page content (success, danger, neutral), read
  once by the controller-page frames (`user/auth_layout`, `customer_portal/layout`, the storefront `account_layout`),
  never by the pagelayout, which also frames cacheable content views.
- `user/password_form.html.twig` and `form/content_form_fields.html.twig`: the stock forms with Helse labels; the
  field names and CSRF fields are the stock ones, so the stock controllers handle every post.

The login error is the exception's message key translated in Symfony's `security` domain (all ten locales); the
username stays in the field. Pages behind `security: false` (forgot and reset password, the invitation's
registration) read nothing about the visitor: the header renders the anonymous state. The register link shows only
when the route exists and, with the storefront, when the stock register permission allows it
(`storefront/security/register_access.html.twig`, inside a `helse_has_storefront()` guard).

**Mails.** `ui/mail/base_mail_template.html.twig` declares every block of admin-ui's mail base (subject, from, body,
the template and mail blocks), with inline styles from the token values (mail clients have no custom properties). The
forgot-password mail is Helse's on the Helse siteaccesses (`user/forgot_password/mail.html.twig`, set per Helse group
by `UserTemplatesPass`; the portal's extends it). The other `@IbexaUser` mails extend
`@ibexadesign/ui/mail/base_mail_template.html.twig`, so they take the Helse frame with their stock wording.

## Customer portal (`helse`)

**Theme placement.** The portal pages are in `helse/`, because the corporate account bundle does not need the
storefront: `customer_portal/**` (the frame, the menu, the dashboard, members and invitations, the address book, the
profile, the contact page, the business registration and the portal's account pages) and `corporate_account/**` (the
member and shipping address forms), plus the `sales_rep` block (`customer_portal/page_builder/blocks/`). The order
pages need the order management bundle and the storefront, so they are in `helse_commerce/`:
`customer_portal/orders/**`, `customer_portal/pending_orders.html.twig` and the Page Builder `orders` block
(`page_builder/blocks/orders.html.twig`).

**Frame.** Every portal page extends `customer_portal/layout_with_menu.html.twig`, which extends
`customer_portal/layout.html.twig`, which extends the pagelayout. `customer_portal/layout.html.twig` is a bridge, as
`storefront/layout.html.twig` is: it prints the stock block names (`breadcrumbs`, `context_menu`, `header`, `content`)
inside <main> through the pagelayout's `helse_main` block and maps `title` onto the page title. `stylesheets`,
`javascripts` and `body_class` are declared but printed nowhere, so no stock portal page loads a portal, corporate-account
or admin-ui entry (its own or the stock layout's), so a stock portal page Helse does not rewrite renders in the Helse chrome with the Helse menu.
Helse's own portal pages fill `portal_title` (the h1), `portal_actions` and `portal_content`; edit pages extend
`customer_portal/edit_layout.html.twig` (`form`, `title`, `close_href`, optional `submit_name`). The menu
(`customer_portal.menu.main`, `customer_portal/menu.html.twig`) prints corporate-account's labels in their own domain.
Content under the portal root that matches a Helse full view (news, folders) renders in the plain Helse chrome; the
corporate group's catch-all `non_portal_page` renders the rest in `layout_with_menu` with its embed view
(`default/content/embed.html.twig` → `embed/default.html.twig`).

**Portal JavaScript (ruling).** `ibexa-corporate-account-common-js` is not loaded: its modules need admin-ui's globals
(bootstrap's `Modal`, `ibexa.helpers`, Popper, the Bazinga `Translator`) and fail at boot without them
(docs/dev/phase-5-inventory.md, "Task 8 decision"). Helse's `js/modules/portal-actions.js` (part of `helse-js`)
replaces it: native <dialog> confirmations for activate/deactivate and role change, the invitation link copy, resend and
reinvite, bulk-delete toggling and the default shipping address, each posting the stock forms. It binds to the stock
hook classes and `data-*` attributes, which `tests/fixtures/portal-hooks.json` pins per stock page (only the hooks
corporate-account's scripts read) and `PortalHookContractTest` checks on every Helse rewrite:

```bash
php tests/tools/portal-hooks.php <ibexa-dir>    # writes tests/fixtures/portal-hooks.json
vendor/bin/phpunit tests/php/Templates/PortalHookContractTest.php
```

The stock pages Helse does not rewrite yet are the test's `PENDING` list (empty since Phase 5).

## Site Factory designs (`helse_variant_dark`, `helse_variant_color`)

The three Site Factory designs are Helse (`DesignListPass`): `site_factory_design_light` is the Helse list,
`site_factory_design_dark` and `site_factory_design_color` put a one-file theme in front of it. That file,
`layout/design_variant.html.twig`, prints attributes inside the pagelayout's `<html>`; Helse's own copy is empty.

| Design | `<html>` attributes | Effect |
|---|---|---|
| light | none | plain Helse |
| dark | `data-helse-variant="dark" data-default-theme="dark"` | dark unless the visitor picked light |
| color | `data-helse-variant="color"` | brand-tinted page and muted fills (`scss/tokens/_variants.scss`), light and dark |

The theme is chosen in this order by both the no-FOUC head script and `theme-toggle.js`: the stored choice
(`helse-theme`), then `data-default-theme`, then `prefers-color-scheme`. The toggle has no `aria-pressed` in the markup;
the script sets it from the theme shown. The color variant keeps the text tokens: `tokens.test.mjs` checks them at
4.5:1 on the tinted surfaces for the Helse and the teal generator palettes.

## Remote-ID folder views

Three folders of the demo content get their own full view, matched by the folder's remote id in the prototype view
configuration (`prototype_design_views.yaml`), not by content type:

| Remote id | View (prototype key) | Template | Items |
|---|---|---|---|
| `content__careers` | `careers_folder` | `full/careers.html.twig` | job posts (`jobPosts`, subtree depth 2), CAREERS kicker, no section heading |
| `content__our_team` | `leadership_folder` | `full/leadership.html.twig` | people (`children`), "Meet our team" |
| `content__stores` | `stores_folder` | `full/stores.html.twig` | stores (`stores`) |

All three, the generic `full/folder.html.twig` and `full/blog_folder.html.twig` share `full/_listing.html.twig`
(header, description beside the folder image, card grid). A folder without its own `short_name` kicker shows
"Section", as headless FolderView does.

## Search

The header's search icon (`layout/header.html.twig`) is a link to prototype-base's search page (`base.search`) with `data-helse="search-open"`; `modules/search-overlay.js` turns a plain click on it, or ⌘K / Ctrl+K anywhere, into the overlay in `layout/search_overlay.html.twig`, which `pagelayout.html.twig` includes outside every block. The overlay asks `helse.search_suggest` (`/<siteaccess>/_helse/search/suggest?q=…`, `SearchSuggestController`) for up to 8 suggestions. Neither the trigger nor the overlay is part of `layout/header_actions.html.twig`, so `helse_commerce` (or a project theme) overriding `header_actions` adds its own controls without affecting search.

## Fallback

When no theme answers an `@ibexadesign/...` name, the `FallbackLoader` (the last loader in Twig's chain) serves one of the templates in `helse/_fallback/`, chosen from the first path segment:

| Requested under `@ibexadesign/` | Fallback |
|---|---|
| `full/` | `_fallback/full.html.twig` |
| `line/` | `line` |
| `embed/`, `embed_inline/` | `embed` |
| `card/`, `card_tall/`, `card_dark/`, `postcard/`, `teaser/`, `carousel/`, `collection/`, `gallery/`, `swiper/` | `card` |
| `blocks/` | `block` |
| `layouts/` | `layout` |
| `field_type/ibexa_richtext/`, `fields/ibexa_richtext/` (custom tags and styles) | `richtext` (passes the rendered inner text through) |
| `security/`, `user/`, `account/`, `exceptions/`, `errors/`, `search/`, top-level `*pagelayout.html.twig` (whole pages Cohesivo renders directly: login, registration, passwords, error pages) | `page` (extends the pagelayout; names with a `/mail/` segment stay `any`) |
| anything else (partials) | `any` |

`_item.html.twig` is a shared partial of these. Names under `_fallback/` itself are never rewritten: a missing fallback is a real error. The loader logs `helse.fallback` once per template on the `helse` channel and can be disabled with `ibexa.design_helse.fallback_enabled: false`.

To replace a fallback with a real template, add the file at the requested path inside `helse/`; the design engine then finds it first. `php bin/console helse:check:templates --siteaccess=en` lists what is still open (`docs/coverage-matrix.md` is its last report).

Because the fallback answers every `@ibexadesign/` name, `exists()` and `ignore missing` checks in custom code always succeed in a Helse siteaccess.

## Default views and content types without a template

`content_view_defaults` (`config/dist/design_helse.yaml`) points `full` at `full/default.html.twig` and `line` at `line/default.html.twig`, so a content type with no `content_view` rule (`audio`, `video`, `chart`, `pdf`, `image`, `tag`, or a partner's own type) is shown in the Helse chrome: content type tag, name, first image, then every filled field under a visually hidden heading. Only `text_linked`, `asset_image` and `content_query_field` keep core or field-type-bundle values; none of them is a page.

`link` and `manifest` need no template: their controllers redirect (`LinkController::follow`) and answer JSON (`ManifestController::view`) and never render Twig.
