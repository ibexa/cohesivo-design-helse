# design-helse

A Twig design for [Cohesivo 6](https://cohesivo.com/): the **Helse** look (a fictional pharma company) as a self-contained design package.

It has two jobs:

- **Sales demo.** Sales engineers install it on a demo instance, regenerate the brand colours and, if needed, add a thin prospect theme with the prospect's logo and fonts.
- **Reference.** Partner developers can read it to see how a Cohesivo-style template set is built: design list, theme layers, tokens, fallbacks, quality gates.

The visual language is the same as the headless demo (same tokens, fonts and components), so a Twig site and a headless site look alike.

## Status

| Phase | Scope | State |
|---|---|---|
| 1 | Foundation: design list, tokens, fonts, page layout, header, footer, navigation, breadcrumbs, logo, theme toggle, language switcher, fallback templates, styleguide, translations, quality gates | done |
| 2 | Content views: full, line, card, widget and embed views for every demo content type, field renderers, rich text (embeds, custom tags and styles), FAQ, Form Builder forms, search page and ⌘K overlay, error pages, reveal motion | done |
| 3 | Page Builder: every layout, every non-commerce block view, the block-only view types (drawn with card and embed views), code copy button, carousel | done |
| 4 | Catalog and storefront: product views, the product page (gallery, variants, availability, price), product cards, the catalog with filters, the commerce and personalization blocks, header cart and wish list, cart and quick order, checkout, order history and detail, shopping lists, and the saved list for installs without the wish list bundle | done |
| 5 | Accounts, portal and polish: sign-in, registration, forgot/reset/change password and the password mail, user settings, the customer portal (dashboard, members and invitations, address book, profile, orders, business registration), the `portal` and Site Factory designs (light, dark, color), the no-storefront catalog listing, R10 (no fallback notes for visitors), the language switcher, the styleguide's Accounts, Portal, Catalog and Variants sections | done |
| 6 | Saved products and My account: Saved products for every signed-out visitor (with or without the wish list bundle), the account wish list for customers who may edit shopping lists, the move of Saved products into it on sign-in, the sign-in gate on the storefront account pages and the account menu (Orders, Wish lists, Settings, Change password, Log out), the Phase 5 accessibility and portal fixes, parity fixes for home and the 390px product pages, the editorial probe, `docs/upstream/` | done |
| 7 | Catalog and content polish: tag pages, the storefront catalog's page size, price sort and price range, add to cart on catalog and saved-list cards, the cart's busy state, X and Facebook posts in rich text, the careers page, the footer, per-visitor meta out of cached pages, the saved list's page cache and rate limit | done |

Every configured template of the `en`, `site` and `corporate` siteaccesses and of the three Site Factory sites resolves to a Helse template, a documented `library` or `alias` row, or, for one row (the SeenThis connector's rich text tag), the connector's own stock template; nothing is `missing` or `bundle` (`docs/coverage-matrix.md`, regenerated in Phase 5). A view a project adds without a Helse template still renders a styled placeholder (see [Fallback loader](#fallback-loader)).

## Requirements

- Cohesivo 6.0.x (`ibexa/core`, `ibexa/prototype-base`, `ibexa/prototype-page`), PHP 8.3 or 8.4.
- `ibexa/storefront` is optional. When it is installed the `helse_commerce` theme layer is added to the design.
- `ibexa/taxonomy` (tag pages), `ibexa/http-cache` (cache tags on the tag page) and `symfony/rate-limiter` (the saved list endpoint's limit) are optional; each feature is skipped without its package.
- Node 22 or newer, only for the dev tooling (tests, stylelint). Using the package needs only the Encore build your project already has.

## Install

The package is not on Packagist. Install it from its GitHub repository as a Composer VCS repository, then copy the two
dist files by hand:

```bash
composer config repositories.design-helse vcs <repository-url>   # the GitHub URL of this repository
composer require ibexa/design-helse:dev-main
```

(For a local checkout use `composer config repositories.design-helse path /path/to/design-helse` and
`composer require ibexa/design-helse:@dev`.)

Copy the two files in `src/bundle/Resources/config/dist/` (again after every update) and register
`Ibexa\Bundle\DesignHelse\IbexaDesignHelseBundle` in `config/bundles.php` if it is not there:

| Source (`src/bundle/Resources/config/dist/`) | Copied to | What |
|---|---|---|
| `routes.yaml` | `config/routes/prototype_design_helse.yaml` | the styleguide route, the search suggestion endpoint of the ⌘K overlay, the saved list page and its products endpoint, and the tag page (`/<siteaccess>/tags/<identifier>`, which the tag chips link to; copy the file again when upgrading, or the chips stay plain) |
| `design_helse.yaml` | `config/packages/prototype_design_helse.yaml` | image variations, field templates, `content_view_defaults` and a few view rules, all for `site_group` (see [Shipped configuration](#shipped-configuration)) |

```bash
cp vendor/ibexa/design-helse/src/bundle/Resources/config/dist/routes.yaml config/routes/prototype_design_helse.yaml
cp vendor/ibexa/design-helse/src/bundle/Resources/config/dist/design_helse.yaml config/packages/prototype_design_helse.yaml
php bin/console cache:clear
```

`ibexa.json` marks the package as a Cohesivo design; with Flex it would copy the same two files. There is no Flex recipe
and no Packagist release, so do not rely on it.

### Upgrading from Phase 4

- **Delete the compiled container.** Phase 5 adds compiler passes and constructor arguments (`HelseExtension`,
  `ProductExtension`, `StyleguideController`, the new `LanguageSwitcherExtension`). `cache:clear` boots the old
  container first and can fail on it, so remove it before clearing:

  ```bash
  rm -rf var/cache/prod   # and var/cache/dev
  php bin/console cache:clear --env=prod
  ```

- **Copy both dist files again.** `routes.yaml` now limits the styleguide route to the Helse siteaccesses
  (`options.siteaccess_group_whitelist: [site_group]`), and `design_helse.yaml` changed (the view defaults and the
  denied-embed templates the front groups take, and the user templates it no longer sets). Copy them over your
  `config/routes/prototype_design_helse.yaml` and `config/packages/prototype_design_helse.yaml` as in the commands
  above, then re-apply any local edits.
- **Remove the old default-scope user parameters** if your copy of `design_helse.yaml` came from an interim Phase 5
  build and still has them: `ibexa.site_access.config.default.user_settings.templates.list`,
  `ibexa.site_access.config.default.user_settings.templates.update` and
  `ibexa.site_access.config.default.user_forgot_password.templates.mail`. Helse now sets these per Helse group
  (`UserTemplatesPass`); at the default scope they would reach siteaccesses of other designs, which have no Helse
  templates.

A project needs no `templates/themes/helse_commerce/` directory: the design engine registers an app-level theme
directory only when it exists. If you delete one from an installed project, delete `var/cache/<env>/` as well:
`cache:clear` boots the old container, which still lists the directory, and fails.

## Assign the design

A Cohesivo *design* is a named, ordered list of *themes*. The engine resolves `@ibexadesign/foo.html.twig` by looking in each theme of the active design in turn, so a theme only has to ship what differs from the next one.

Helse registers the design list itself:

| Storefront installed | `helse` design list |
|---|---|
| no | `[helse, standard]` |
| yes | `[helse_commerce, helse, storefront, standard]` |

This is the "conditional `helse_commerce`": the bundle looks at the installed bundles when the container is built (`IbexaDesignHelseExtension::prepend()`), so no configuration is needed. Twig can ask the same through `helse_has_storefront()` and `helse_has_wishlist()`. There is deliberately no `base`, `creamy` or `creamy_commerce` in the list.

Then point your siteaccesses at it, for example in `config/packages/prototype_design_configuration.yaml`:

```yaml
ibexa:
    system:
        site_group:
            design: helse
```

Check the result with `php bin/console debug:container --parameter=ibexa.design.list --env=prod` (`debug:config
ibexa_design_engine` crashes in the `prod` environment; it works with `--env=dev`).

### The customer portal and Site Factory

The corporate portal (`corporate_group`, design `portal`) and the three Site Factory designs keep their names, so
their siteaccesses need no configuration: Helse rewrites their lists. `H` is the final `helse` list above, prospect
themes first:

| Design | List |
|---|---|
| `portal` | `H` without `storefront` and `standard`, then `corporate`, `admin`, then `storefront` (if installed), `standard` |
| `site_factory_design_light` | `H` |
| `site_factory_design_dark` | `[helse_variant_dark] + H` (dark is the default theme; a visitor's choice still wins) |
| `site_factory_design_color` | `[helse_variant_color] + H` (the page and muted fills are tinted with the brand colour) |

- **How the rewrite wins.** Cohesivo's design lists append, so a prepended `portal` list would land in front of the one
  prototype-corporate-portal defines and leave `creamy`, `base` and the `portal` theme in the chain. Helse rewrites the
  `ibexa.design.list` parameter in a compiler pass (`DesignListPass`) after all configuration is merged and before
  the design engine reads it. `base`, `creamy`, `creamy_commerce` and the `portal` theme never appear in these lists.
- **`ibexa.design_helse.redefined_designs`** (a container parameter, default all four names) lists the designs Helse
  rewrites. Leave a name out to keep your own list for that design:

  ```yaml
  # config/services.yaml
  parameters:
      ibexa.design_helse.redefined_designs: [site_factory_design_light, site_factory_design_dark, site_factory_design_color]
  ```

- **`ibexa.design_helse.front_groups`** (default `[corporate_group, site_factory_group_light, site_factory_group_dark,
  site_factory_group_color]`). Each group that exists in the project's `ibexa.siteaccess.groups` gets the shipped
  `site_group` configuration prepended (image variations, field templates, view rules), and `FrontGroupDefaultsPass`
  merges Helse's `full`, `line`, `embed` and `embed-inline` view defaults and the denied-embed templates over the
  group's own hash, key by key, so corporate-account's `non_portal_page` stays; every other view type of the
  `site_group` hash the group lacks (`text_linked`, `asset_image`, `content_query_field`) is added too, because a
  group's hash hides the default scope's. A group that does not exist (no corporate account, no Site Factory) is
  skipped silently.
- **The front groups take the bundle's dist file, not your copy.** The `ibexa.system` hash prepended to them (image
  variations, field templates, view rules) is read from the bundle's own
  `vendor/ibexa/design-helse/src/bundle/Resources/config/dist/design_helse.yaml`, so edits to that part of your copied
  `config/packages/prototype_design_helse.yaml` reach `site_group` only; configure a front group under its own name
  (`ibexa.system.corporate_group`, `ibexa.system.site_factory_group_dark`, …) to change it. The view defaults and
  denied-embed templates are the exception: `FrontGroupDefaultsPass` copies them from the `site_group` parameters,
  which your copy defines.
- Site Factory sites are created in the back office; each site's public access gets the group of its template. See
  `docs/dev-environment.md` for the matcher's host and path rules.

## Saved products and My account

Two different lists, and the visitor decides which one they see by who they are:

| Visitor | Header heart, Save buttons, cart "add to wish list" | Account pages (orders, wish lists, settings, change password) |
|---|---|---|
| Signed out (any install) | Saved products: the browser-local list (`/<siteaccess>/_helse/list`, share link, CSV, print); the heart shows its count | Redirect to the sign-in page, and back to the page asked for afterwards |
| Signed in, no shopping-list policy (an editor, a corporate member), or no wish list bundle | Saved products, as above | Orders, Settings, Change password (Wish lists only where the bundle and the policy exist) |
| Signed in, may edit shopping lists (a storefront customer) | The account wish list: the Save pill, the heart to `/user/shopping-list`, the cart's move buttons | All of them |

- **The decision** is one Twig function, `helse_has_account_wishlist()`: the wish list bundle is installed, the user is
  authenticated and holds the shopping-list edit policy. Roles are part of Cohesivo's user-context hash, so the HTML stays
  cacheable per user context; nothing user-specific (names, counts, contents) is printed into it.
- **The move.** On the first page a customer loads after signing in, the codes in Saved products are added to the default
  wish list and removed from the browser (see [Shipped configuration](#shipped-configuration)); the hook is
  `[data-helse="saved-list-move"]`. Without the policy there is no hook and no REST call.
- **The gate.** `ibexa.design_helse.account_requires_login` (bool, default `true`) sends signed-out visitors from the
  storefront account pages to sign-in. Set it to `false` to get the stock behaviour back; the order list then keeps its
  in-page sign-in state.
- **The account menu** reads Orders, Wish lists, Settings, Change password, Log out (Settings is added through
  `ibexa.storefront.user_menu.configure`). A signed-out visitor never gets Change password or Log out, even with the
  gate off.
- **The corporate siteaccess.** Its portal pages (`/customer-portal/*`) keep their own gate and menu. On the demo
  instance the corporate siteaccess requires sign-in for every page (instance configuration, not Helse), so a signed-out
  portal visitor who follows the heart ends up on `/corporate/login`.

## Shipped configuration

`config/packages/prototype_design_helse.yaml` (from `src/bundle/Resources/config/dist/design_helse.yaml`) holds the Helse configuration that
does not depend on the installed bundles. It is scoped to `site_group`, like the prototype packages' own
`prototype_design_views.yaml`, which it never edits:

- **Image variations** `helse_card`, `helse_hero`, `helse_portrait`, `helse_thumb`.
- **Field templates.** `field_templates` adds `@ibexadesign/fields/content_fields.html.twig` at priority 100. Cohesivo
  takes each field block from the first template, by priority, that defines it, counting the blocks a template
  inherits; the taxonomy and DAM field templates extend core's at 50 and 40 and would otherwise win every core block.
  A partner's own field template below 100 is therefore shadowed for the blocks Helse defines; give it a higher
  priority to win.
- **`content_view_defaults`** (a container parameter for `site_group`, because Cohesivo keeps the defaults as one hash per
  siteaccess and a partial hash would drop core's other entries): the whole core hash, with `full` and `line` pointing
  at `full/default.html.twig` and `line/default.html.twig`, `embed` and `embed-inline` at Helse's, so a content type or
  view type without a rule never reaches an unstyled `@IbexaCore` template. `text_linked`, `asset_image` and
  `content_query_field` keep core's (or ibexa/fieldtype-query's) value on purpose. The four
  `fieldtypes.ibexa_richtext.embed.*_denied` templates are Helse's too (no "You do not have permission" text in a body).
- **View rules** with `helse_`-prefixed keys, for what the prototype config leaves unmatched or shadowed: the
  `faq_topic` full view, the `store` and `pdf` widgets, and the `news` and `person` cards. Cohesivo takes the first rule
  that matches, and prototype-design-base's match-all `card.default` comes before prototype-page's news and person
  card rules, so without these the demo's news and team listings show the generic card.

- **Page Builder repoints** (top-level `ibexa_fieldtype_page`, because block and layout definitions are global): the
  `default` view of the nine blocks ibexa/fieldtype-page and ibexa/form-builder ship (`banner`, `contentlist`, `embed`,
  `gallery`, `richtext`, `rss`, `tag`, `video`, `form`) and the `default` layout point at
  `@ibexadesign/blocks/<type>.html.twig` and `@ibexadesign/layouts/default.html.twig`, instead of unstyled `@Ibexa...`
  templates. Since Phase 4 it also repoints the `personalized` block of ibexa/personalization, whose stock view names a
  bundle path (`@IbexaPersonalization/blocks/personalized.html.twig`) that the design engine cannot override, at
  `@ibexadesign/personalization/page_builder/blocks/personalized.html.twig`. Only the template is replaced; name, attributes and priority keep the bundle's values. The file loads
  before `prototype_page_*.yaml` (alphabetical), which sets none of these ten keys, so it is not overwritten; a key
  a project redefines in a later file wins. If a prototype-page release does start defining one, move that repoint
  into the bundle extension's `prepend()`.

Rich text custom tags and styles need no siteaccess setting: Cohesivo renders them from their global definitions, and the
templates they name are Helse's.

- **User settings and the password mail** are not in the shipped file. Their stock values are bundle paths the
  design engine cannot override, and they are plain parameters, so a value at the `default` scope would reach the
  siteaccesses of other designs too. The bundle sets them for the Helse groups only (`site_group` and the configured
  front groups, `UserTemplatesPass`): `user_settings.templates.list` → `@ibexadesign/user/settings/list.html.twig`,
  `user_settings.templates.update` → `@ibexadesign/user/settings/update.html.twig` and
  `user_forgot_password.templates.mail` → `@ibexadesign/user/forgot_password/mail.html.twig`. A group that sets its own
  value keeps it (corporate-account's portal pages and mail); a siteaccess that gets a value from another of its groups
  keeps it too (the storefront group's settings list on `site`), and the group's other siteaccesses get Helse's at
  their own scope. The settings form is a view whose default rule reads `templates.update` at the default scope only,
  so each Helse group also gets a `user_settings_update_view` `full.default` rule (the portal's in the portal frame). The
  other user pages (login, registration, forgot and reset password, change password) need no setting: their configured
  names are `@ibexadesign/…` paths the Helse themes answer.

- **My account requires sign-in.** With the storefront installed, a signed-out visitor who opens an account page
  (the order list and order pages, the default shopping list, the `/shopping-list` pages, change password and
  settings) is sent to the sign-in page and back to that page afterwards (`AccountGateSubscriber`; the Helse login
  form posts no `_target_path`, so Symfony's saved target path is used). Only page loads (GET/HEAD, not XHR) on a
  siteaccess whose design has a Helse theme are gated; REST, XHR, POSTs and the portal's pages are untouched.
  Switch it off with `ibexa.design_helse.account_requires_login: false` (in `config/services.yaml`) to get the stock
  behaviour back (an empty order list with an in-page sign-in note).

`config/routes/prototype_design_helse.yaml` (from `routes.yaml`) holds, besides the styleguide and the search
suggestions, the **saved list** routes: `helse.saved_list` (`/<siteaccess>/_helse/list`, `?items=A,B` for a shared
list) and `helse.saved_list_products` (`/<siteaccess>/_helse/saved-list/products`, the cards and rows the page loads).
The page is cached like a content view (`public`, `s-maxage` of `content.default_ttl` when `content.view_cache` is on);
the products endpoint answers at most 48 codes a request (the page asks in batches), privately, and is rate limited to
120 requests a minute per client IP. Change that limit under `framework.rate_limiter.helse_saved_list` in the project's
config; over it the endpoint answers 429 and the page keeps the codes for the next load.
They serve **Saved products**, the browser-local list (localStorage) that the Save buttons, the header heart and the
cart lines use on every install: for a signed-out visitor, for a signed-in user without the shopping-list policy (an
editor, a corporate member), and on installs without the wish list bundle (`ibexa/shopping-list`). Only a signed-in
customer who may edit shopping lists gets the account wish list (the Save pill, the heart to `/user/shopping-list`,
the cart's move buttons); the Twig function `helse_has_account_wishlist()` decides. When such a customer signs in,
the first page they load moves their Saved products into the default wish list (through the stock REST endpoint
`POST /api/ibexa/v2/shopping-list/default/entries`, skipping codes that no longer exist or are already in the list) and
shows a dismissible notice with a link to it; whatever does not fit a full list stays in the browser (the notice says
so and links to Saved products; later pages of the session leave it alone until the browser list changes), and on any
other failure nothing else leaves the browser and the next page load tries again. Signing out does not copy the wish list
back into the browser.

## Build the assets

The bundle adds two Encore entries (`helse-styles`, `helse-js`) to Cohesivo's bundle config. On a project:

```bash
php bin/console assets:install      # copies the self-hosted fonts to public/bundles/
configName=ibexa yarn ibexa:dev     # builds the bundle entries
```

- Plain `yarn encore dev` builds only the application config, not the bundle entries. Use `configName=ibexa yarn ibexa:dev` (or `ibexa:build` for production).
- The `helse-generator-variables` alias (see below) is resolved when Encore starts. If you run `encore --watch` and the generator file appears or changes afterwards, restart the watcher.
- Rebuild after any SCSS or JS change, then clear the cache.

## Brand colours: the generator file

Cohesivo's prototype generator writes the brand values to `public/variables.scss` in the project. Helse reads that file: when it exists it wins, otherwise the bundled defaults (`_generator-defaults.scss`, which is empty and means "Helse values") are used. Only five of the generator's variables drive the theme:

| Generator variable | Helse role | Token |
|---|---|---|
| `$prototypePrimaryColor` | brand | `--brand-*` scale |
| `$prototypeBackgroundPrimaryColor` | accent | `--accent-*` scale |
| `$prototypeFontColor` | ink (text) | `--ink-*` scale, `--foreground` |
| `$prototypeHyperlinkColor` | link | `--link` |
| `$prototypeHoverColor` | link hover | `--link-hover` |

The other generator variables (secondary, tertiary, quaternary) are ignored.

Helse defaults: brand `#1c75bc`, accent `#00aeef`, ink `#101828`, link `#1c75bc`, hover `#154e80`. A copy of the full Helse file is in `docs/dev/helse-variables.scss`.

- **Derived scales.** If a colour equals the Helse default the hand-tuned headless scale is used (the default demo is pixel-identical to headless). Any other colour gets a 50-900 scale computed in the browser with `color-mix()` in OKLCH, so hue is kept and lightness steps evenly.
- **Contrast-checked foregrounds.** Text on a filled surface cannot be chosen by CSS, so Sass picks it at build time: `--primary-foreground` and `--accent-foreground` are white or a dark brand ink, whichever has the better contrast on the new colour. A rebrand to a pale colour therefore keeps readable buttons.
- Every other colour, spacing, radius, shadow and font size is a CSS custom property in `src/bundle/Resources/public/scss/tokens/`; components use only those.

## Rebrand for a prospect

1. **Regenerate `public/variables.scss`** with the prospect's colours (prototype generator; keep the current file to
   switch back) and rebuild: `configName=ibexa yarn ibexa:dev`, `php bin/console cache:clear` (`--env=prod` on a prod
   instance). `tests/e2e/fixtures/teal-variables.scss` is the generator's default palette, a quick way to see a
   rebrand.
2. **Logo.** Either:
   - use the CMS logo: set the parameter `ibexa.design_helse.logo_source: cms` (in `config/services.yaml` under `parameters:`) and configure prototype-base's `base_logo` for the siteaccess (`location_id`, `remote_location_id` or `filepath`). Helse then calls `prototype_logo()`; or
   - add a prospect theme (below) containing `components/logo.html.twig`.
3. **Fonts.** Put the font files and a stylesheet in your project's `public/` (for example `public/acme/acme.css` with
   the `@font-face` rules, and `:root { --font-sans: "Acme Sans", …; --font-serif: …; }`), and load it from the
   prospect theme (step 5) by overriding `layout/head_extra.html.twig`, the empty extension point at the end of the
   page `<head>`, after the Helse stylesheet:

   ```twig
   {# templates/themes/acme/layout/head_extra.html.twig #}
   <link rel="stylesheet" href="{{ asset('acme/acme.css') }}">
   ```

   No Encore build is needed for it. Helse's own fonts (Hanken Grotesk, Fraunces) are only the default values of those
   tokens. Check the font's licence before you put it on a demo.
4. **Texts.** The brand name is in a few keys of the `helse` translation domain: `logo.title`, `logo.alt`,
   `nav.logoHome`, `meta.site_name_fallback`, `footer.tagline`, `footer.copyright`, `search.h1Fallback`,
   `search.dialogTitle` and `products.lead`. Override the ones you need in your project's
   `translations/helse.<locale>.xlf`, once per locale you show (a key you leave out keeps the Helse text; a locale you
   leave out keeps every Helse text). The e-mail base (`ui/mail/base_mail_template.html.twig`) prints `logo.title` as
   its wordmark in the Helse blue; a prospect theme overrides that template for other mail colours.
5. **Prospect theme, if you need one.** Put templates in `templates/themes/acme/` in your project (Cohesivo finds themes there) and list the theme in a container parameter:

   ```yaml
   # config/services.yaml
   parameters:
       ibexa.design_helse.prospect_themes: [acme]
   ```

   Helse puts those themes in front of its own, so the `helse` design becomes `[acme, helse_commerce, helse, storefront, standard]` (without storefront: `[acme, helse, standard]`), and so do the `portal` and Site Factory designs, which are built from it (the variant themes stay first). Anything in `templates/themes/acme/` (for example `components/logo.html.twig`) wins over the Helse file of the same path. Do not redefine `ibexa_design_engine.design_list.helse` yourself: Cohesivo appends a project's list to the one the bundle prepends, so your theme would end up behind `helse` and never win. Confirm with `php bin/console debug:container --parameter=ibexa.design.list --env=prod`.
6. Rebuild (`configName=ibexa yarn ibexa:dev`) and rebuild the container: after adding or removing a theme directory,
   delete `var/cache/<env>/` rather than running `cache:clear`, which boots the old container first (it fails once a
   directory it lists is gone). Check the home page, a login page (`/<siteaccess>/login`), the portal login and a Site
   Factory site.

To undo a rebrand: remove the theme directory, the `prospect_themes` parameter, the project's `helse` translations and
the files under `public/`, put the generator file back, delete `var/cache/<env>/` and rebuild.

## Fallback loader

Cohesivo's view configuration (prototype packages, project config) points at many `@ibexadesign/...` templates that a design may not ship yet. Normally that is a 500. `Ibexa\DesignHelse\Twig\FallbackLoader` is the last loader in Twig's chain: when nothing in the design list answers an `@ibexadesign/...` name, it serves a styled placeholder from `_fallback/` (`full`, `line`, `embed`, `card`, `block`, `layout`, `richtext`, `page`, `any`), chosen from the first path segment. The page keeps the Helse header and footer, and shows "This section has no Helse template yet."

- Every use is logged once per template and request as a warning on the `helse` Monolog channel, message `helse.fallback: no template for ...`. Grep the log to find gaps while clicking through a demo.
- Switch it off with the parameter `ibexa.design_helse.fallback_enabled: false` (in `config/services.yaml`) to get the real error.
- It only answers inside siteaccesses whose design contains Helse; the back office is untouched.
- **Caveat:** inside a Helse siteaccess every `@ibexadesign/...` name "exists", because the fallback answers it. Custom code that probes with `exists()`/`ignore missing`, or builds an include list from the first existing template, will always take the first candidate. Probe with the checker below, or test against a path under `_fallback/` explicitly.

### Finding gaps

```bash
php bin/console helse:check:templates --siteaccess=en            # exit 1 if anything is missing
php bin/console helse:check:templates --siteaccess=en --strict   # also fail on templates inherited from another theme
php bin/console helse:check:templates --siteaccess=en --report=docs/coverage-matrix.md
php bin/console helse:check:templates --siteaccesses=en,site,corporate --report=docs/coverage-matrix.md   # one section per siteaccess; exit code is the worst
```

The Phase 5 gate, which exits 0 on the demo instance (each Site Factory public access is a siteaccess of its own,
named by its public access identifier, shown in the back office's Site management and stored in
`ibexa_site_public_access`):

```bash
php bin/console helse:check:templates --siteaccesses=en,site,corporate --strict \
    --except='dashboard*,richtext.custom_tag.seenthis'
php bin/console helse:check:templates --siteaccesses=<sf-light>,<sf-dark>,<sf-color> --strict \
    --except='dashboard*,richtext.custom_tag.seenthis'
php bin/console helse:check:templates --siteaccesses=en,site,corporate --report=docs/coverage-matrix.md   # no missing, no bundle
```

The `--strict` runs leave out two kinds of row: `dashboard*` (back-office dashboard blocks) and
`richtext.custom_tag.seenthis` (the SeenThis connector's rich text tag, answered by the connector's own player markup
in the stock theme; the Page Builder SeenThis block is Helse's). Other bundles' field-type block libraries that a stock
theme answers (address, matrix, taxonomy, customer group, measurement, SEO, DAM preview:
`CheckTemplatesCommand::STOCK_FIELD_LIBRARIES`, matched by source and template) are `library` rows: Helse's own field
template sits at priority 100 and wins every block it defines, and its own field template rows stay `helse` and are
checked like any other.

`--siteaccess` is Cohesivo's global option and takes one name. `--siteaccesses` takes a comma list and runs the command
once per siteaccess in its own process (`--env`, `--strict`, `--only` and `--except` are passed on), because the design
engine resolves `@ibexadesign/` against the design of the siteaccess the process starts in. The exit code is the worst
of the runs. Besides the view configuration, the gate lists every user page parameter
(`user_registration`, `user_change_password`, `user_forgot_password*`, `user_reset_password`, `user_settings` templates),
`user_invitation.templates.*` (reported `library`: a bundle path that is not themable, reached only from the admin
invitation flow) and, with the corporate account bundle on a siteaccess whose design is `portal`, the portal pages as
`portal.<template>` rows (the orders pages need the order management bundle).

It resolves every template that the siteaccess' view configuration, block definitions and layouts reference, with the fallback switched off, and gives each a status:

| Status | Meaning |
|---|---|
| `helse` | a Helse theme ships it |
| `stock` | another theme of the list answers (storefront, standard) |
| `bundle` | a bundle template outside any theme: unstyled markup inside a Helse page; fails like `missing` |
| `library` | a `stock` field-type block library of another bundle (`STOCK_FIELD_LIBRARIES`: address, matrix, taxonomy, customer group, measurement, SEO, DAM preview), or a `bundle` template that is not a page Helse restyles (or a back-office-only view such as Form Builder's `ezplatform_form_builder_content_name`): another bundle's `field_templates` block library (taxonomy, DAM, query, Page Builder, rich text, core), or one of the `text_linked`, `asset_image` and `content_query_field` defaults kept on purpose; also a known upstream configuration defect (`CheckTemplatesCommand::UPSTREAM_DEFECTS`: `content_view.teaser.default` → `@ibexa/teaser/default.html.twig` in prototype-design-creamy, a path outside the design namespace that nothing can answer); reported, does not fail |
| `alias` | a block-only view type (`card_tall`, `carousel`, `targeting`, …) that Helse draws with another view's template (`FallbackLoader::VIEW_TYPE_ALIASES`); the `resolved` column names it; does not fail |
| `missing` | nothing answers it; at runtime the fallback renders |

Run it on a siteaccess with a Helse design. `--strict` is for when you want to own every template. `--only` takes
source prefixes, matched by whole dotted segments (`content_view.card` is the card view type, not `card_dark`), and
`--except` drops sources by glob. The Phase 2 gate (content views, defaults, field templates and rich text, products
excluded; exits 0):

```bash
php bin/console helse:check:templates --siteaccess=en \
    --only=content_view.full,content_view.line,content_view.embed,content_view.card,content_view.widget,content_view_defaults,field_templates,richtext \
    --except='*product*,*catalog*'
```

The Phase 3 gate adds Page Builder blocks and layouts (commerce, personalization and back-office blocks excluded;
exits 0 with every block-only view type `alias` and no `missing` row). Dashboard blocks and layouts are left out of
every run: they render only in the back office.

```bash
php bin/console helse:check:templates --siteaccess=en \
    --only=content_view,block,layout,field_templates,richtext \
    --except='*product*,*catalog*,*personaliz*,dashboard*,*orders*,*sales_rep*'
```

## Content views, search, forms and error pages

- **Search.** The header's search icon is a link to prototype-base's search page (`base.search`, `full/search.html.twig`
  renders it in Helse). With JavaScript it opens the ⌘K overlay instead (also ⌘K / Ctrl+K anywhere), which asks
  `helse.search_suggest`, `GET /<siteaccess>/_helse/search/suggest?q=…` (`SearchSuggestController`), for up to 8
  suggestions as JSON (`hits`: type label, name, snippet, href; `totalCount`). The endpoint is anonymous, answers 200
  with escaped plain text for any input (2 characters minimum, longer queries capped), and is not cached (`no-store`).
- **Form Builder.** Forms render through the Helse form theme (`form/form_theme.html.twig`) by template name, with no
  configuration: Form Builder asks for `@ibexadesign/fields/ibexa_form_field.html.twig` and
  `@ibexadesign/fields/captcha.html.twig`, and its submit actions for `form_builder/form_submit_message.html.twig` and
  `form_submit_redirect.html.twig`, all of which the design answers from the Helse theme. Forms post natively and are
  validated by Form Builder on the server; `modules/form-validation.js` adds the same inline errors before submitting.
- **Error pages.** `exceptions/404.html.twig`, `403.html.twig` and `general.html.twig` keep the Helse chrome. They are
  rendered by prototype-base's exception subscriber, which only acts in the `prod` environment; in `dev` Symfony's
  debug page shows instead. An anonymous visitor to a forbidden page is sent to the login page by the firewall, so the
  403 page shows for a logged-in user without access.
- **Reveal motion.** Listing grids and bands fade in as they scroll into view; with reduced motion, without JavaScript
  or without IntersectionObserver everything is visible at once.
- **Tag pages** (with `ibexa/taxonomy`). `helse.tag`, `/<siteaccess>/tags/<identifier>` (`TagController`,
  `tag/index.html.twig`), lists every visible page of the site tagged with one entry of the `tags` taxonomy, as cards,
  newest first, 12 a page. An unknown tag, a tag the visitor may not read, or an install without taxonomy answers 404.
  The tag chips on cards, the featured panel and the taxonomy field link to it only when the route exists, so copy
  `routes.yaml` again when upgrading. The page is cached like a content view; with `ibexa/http-cache` it carries the
  tags of the locations it lists, so editing one of them purges it. The route takes `/tags` on every siteaccess of
  `site_group`, ahead of any content at that URL alias.
- **Careers.** The careers folder (matched on its remote ID by the prototype config) has its own full view: a hero with
  the number of open roles, a "Now hiring" board of the four newest, the description and a numbered job board.
- **X and Facebook posts.** The `eztwitter` and `ezfacebook` rich text tags print a link card to the post, which works
  without JavaScript. With JavaScript, when the post scrolls near the viewport, `tweet-embed.js` and
  `facebook-embed.js` put the network's own embed iframe in front of it (`platform.twitter.com`, `www.facebook.com`),
  without loading X's or Facebook's script. The X post follows the site's light or dark theme. If the iframe has not
  answered within 10 seconds, it is removed and the card stays.
- **Rich text in snippets.** The `helse_richtext_without_config` filter strips the editor-only `<ezconfig>` and
  `<ezattribute>` elements, so their values never leak into card snippets or search suggestions.

## Catalog and cart

With the storefront installed (`services_storefront.yaml`):

- **Page size.** The catalog and category listings show 12 products a page (whole rows of the three-column grid):
  `ibexa.design_helse.product_list_limit` (int, default `12`) replaces `storefront.product_list_limit` on Helse
  siteaccesses. A page number past the end shows the last page.
- **Price sort.** The sort select gains "Price, low to high" and "Price, high to low" (`BasePrice`). Solr and
  Elasticsearch sort in the search engine. The Legacy engine cannot, so there Helse sorts the listing by the price each
  card shows, in memory (`Ibexa\DesignHelse\Catalog\`), up to 500 products. Above that the listing stays unsorted.
- **Price range.** The price filter's inputs show the lowest and highest card price of the catalog or category as
  placeholders (same 500-product cap).
- **Add to cart on cards.** Catalog cards and Saved products cards get an Add to cart button
  (`[data-helse="add-to-cart"]`, `add-to-cart-button.js`, through the storefront's cart script). It appears for a
  product without variants, or with exactly one variant, which it adds. The button is enabled only when the product has
  a price, is in stock or low on stock, and the cart bundle allows it. It confirms in place and announces the result in
  a status region.
- **Cart busy state.** While a cart request runs for longer than 150 ms, the cart says "Updating…" (`cart-busy.js`).
- **Per-visitor meta out of cached pages.** The CSRF token, `UserId` and `AnonymousUserId` meta tags come from
  `helse_commerce/layout/visitor_meta.html.twig` through the storefront's uncached ESI fragment, so a page cached by a
  reverse proxy never carries one visitor's values to another.

## Styleguide

`/<siteaccess>/_helse/styleguide` (for example `/en/_helse/styleguide`) shows the tokens, type scale, buttons, icons, logo and prose, the Phase 2 components (cards in every variant, field renderers, rich text with every custom tag and custom style, embeds, the FAQ accordion, form controls with errors, an open search overlay and the error page), a Page Builder section (zone presentations, double headline, code block, a call-to-action split card, the carousel) and a Commerce section (product cards in every state and card variant, availability badges, prices, the variant selector, the catalog filters open and folded, the quantity stepper, a cart line, the checkout steps, order status badges and the saved list's empty state, all from sample data, so it renders without the storefront), and the Phase 5 sections: Accounts (the auth card idle and with an error, the password field, a flash of each tone, a settings list), Portal (the menu, the dashboard tiles, the members table with its actions, an address card, the orders block), Catalog (no storefront) (the real filter form, which submits to the styleguide, and sample cards) and Variants (the color design's page, muted and card surfaces), all from sample data. Blocks that need content are on the block showcase page, which is development data only: `docs/dev/migrations/helse_block_showcase.yaml` is a Cohesivo migration that creates one landing page with every non-commerce block on the demo content (see `docs/dev-environment.md`); it is not part of the package and is never installed by it. It needs the route file from `src/bundle/Resources/config/dist/routes.yaml` (copied by Flex). Use it to check a rebrand at a glance, light and dark.

## Translations

All text is in the `helse` domain, in `src/bundle/Resources/translations/helse.<locale>.xlf` (XLIFF 1.2) for ten locales: `en de fr es da nl no sv pl it`. `en` is the source catalogue. Templates never contain raw UI text. Strings that need a native speaker's review are listed in `docs/translations-needing-review.md`.

Two gates keep this honest:

```bash
php bin/console helse:check:translations   # every key used in templates exists in all 10 catalogues, and en keys exist in the other 9
php bin/console helse:lint:raw-text        # no literal UI text in templates
```

Brand words that should stay literal (the HELSE wordmark) are exempted per line with `{# helse:raw-ok #}`. `--path` limits the lint to given files.

## Known limits

- Parity with the headless demo (`tests/e2e/pages.mjs`): every compared page is within the default 0.03 for the page
  body except three accepted differences. about-us lists the seven children of the prototype `folder` query where
  headless lists nine (the Our Teams and Stores sub-folders); careers shows Helse's careers view where headless does
  not register its own for that folder; blog-post renders the `factbox` custom tag as a styled aside where headless
  has no factbox renderer and prints the bare paragraph. The last two are headless defects.
- Listing views (folder, careers, our team, stores, blog index) show every hit their query returns. Cohesivo's core
  query types cap a result at 25 items, while the headless app pages 12 at a time. The demo folders hold nine items
  or fewer, so there is no pager; a larger folder would show its first 25 items only.
- The search page groups results per page. prototype-base's search controller pages at 10 results, so a content
  type whose hits fall on another page is grouped there; the headless app fetches 200 results and groups them all.
- prototype-base's search page (`base.search`) redirects anonymous visitors to the login page: its controller extends
  the back-office base controller, whose access check requires a logged-in user. The overlay's suggestions work
  anonymously; its "View all results" link and the no-JavaScript search link need the upstream fix (see
  `docs/dev-environment.md`).
- The catalog listing (`/<siteaccess>/product-catalog`) is the storefront's when the storefront is installed: its
  controller and filter form come from `ibexa/storefront`. An install without the storefront gets Helse's
  own listing (`ExperienceCatalogController`) on the catalog root, with type and availability filters, 12 products a
  page sorted by name. That listing has no price filter, because the Legacy search engine cannot filter by price, and
  no sort. That catalog root rule is prepended for `site_group` only: on a front group (the portal, a Site Factory
  site) the catalog root renders as a folder unless the project adds the rule (`helse_catalog_root` in
  `src/bundle/Resources/config/prepend/catalog_experience.yaml`) to that group.
- The anonymous order list's in-page sign-in state is reachable only with the gate off
  (`ibexa.design_helse.account_requires_login: false`); by default `/user/order` redirects to sign-in.
- Storefront customers have no profile or address pages: My account is Orders, Wish lists, Settings, Change password
  and Log out. Cohesivo ships no profile-edit or address-book page for them (a possible later phase).
- Parity with the headless demo: about-us (seven children against nine), careers and blog-post stay raised and are
  accepted differences (see the first item above); home and the 390px product pages are at the default 0.03.
- Signing out does not copy the account wish list back into the browser, and the move always targets the default list.
- Anonymous `GET /<siteaccess>/user/order` answers 200 upstream (the stock controller would list the orders of the
  anonymous user, which every guest checkout shares). Helse shows a sign-in state there and never lists orders for an
  anonymous visitor; the route itself should require a login (an upstream fix).
- Add to cart needs JavaScript: the storefront's cart script posts to REST. Without it the product page, the catalog
  filters (a GET form), the variant links and the cart page work, but the add to cart button does nothing.
- Storefront pages, and every Helse page when the storefront is installed, carry the stock storefront meta tags, with
  the CSRF token rendered through an ESI fragment. Without an ESI-capable cache in front, that fragment renders inline
  and starts a session, so pages answer `Cache-Control: private`, as stock storefront pages do. Behind Varnish/Fastly
  or Symfony's HttpCache with ESI they stay public.
- On the prototype data, storefront customers (`users/customers/*`) may log in only on the `site` siteaccess.
- The registration address field gets the storefront's address script only when the storefront is installed. On an
  install without the storefront the country select does not reload the address fields for the chosen country.
- **CSRF and ESI.** The login, registration and password forms carry their stock CSRF fields, and the pagelayout prints
  the stock `CSRF-Token` meta tag through the uncached ESI fragment when the storefront is installed. Without an
  ESI-capable cache in front, pages answer `Cache-Control: private` (see above); there is no JavaScript-fetched token.
- `/<siteaccess>/customer-portal/register` (corporate-account's business registration) answers 403 for every visitor
  on the prototype data: an upstream permission setup, not a template; Helse's registration pages render when the
  route is allowed.
- The invitation pages (`user_invitation.templates.*`, `@IbexaUser/invitation/…`) are bundle paths the design engine
  cannot override; they are reached only from an admin invitation and keep the stock markup (`library` in the gate).
- The page `<head>` has an inline no-FOUC theme script; a strict Content-Security-Policy needs a hash or nonce for it.
- With the Legacy search engine, a catalog price filter answers 500 (product-catalog has no Legacy handler for the
  `BasePrice` criterion; the stock templates do the same). Solr and Elasticsearch are not affected.
- Page Builder blocks are ESI fragments. The `user` (profile) block's response is made private
  (`PrivateUserBlockSubscriber`), but where `render_esi` falls back to an inline render (no ESI-capable cache in
  front), the page's own cache headers apply to the whole page; put such a page behind Varnish/Fastly or Symfony's
  HttpCache with ESI, or keep it out of shared caches.
- Flash messages are shown only on controller pages (the sign-in, registration, password and settings pages, the
  customer portal, the storefront account pages), never in the pagelayout, because a content view may be stored by a
  shared cache. A project flash added before a redirect to a content view is not shown.
- X and Facebook posts load the network's iframe, a third-party request that can set that network's cookies. A site
  that needs consent first should override `ibexa_richtext/custom_tags/eztwitter.html.twig` and `ezfacebook.html.twig`
  in its prospect theme and leave out the `data-helse` hook, so only the link card shows.
- On the Legacy search engine, the price sort and the price range work only up to 500 matching products (sorted and
  priced in memory). A larger catalog needs Solr or Elasticsearch.
- The tag page lists only the `tags` taxonomy, not product categories or other taxonomies.
- The `qualifio` block needs Qualifio configured (`ibexa_connector_qualifio`); without it the connector's block
  subscriber throws before any template runs, and Page Builder hides the block from editors.

## Quality checks (dev tooling)

Run from the repository root after `composer install` and `npm install`:

| Command | What |
|---|---|
| `vendor/bin/phpunit` | PHP unit tests: extension, loader, commands, templates rendered in isolation |
| `npm test` | Node tests (needs Node >= 22): tokens, Encore config, JS modules. Use the npm script, not `node --test <dir>` |
| `npm run lint:scss` | stylelint over `src/**/*.scss` |
| `npm run test:e2e` | Playwright against a running instance, see below |

The end-to-end suite (`tests/e2e/`) compares the Twig header, footer and page body with the headless app by screenshot (per-page thresholds and their reasons are in `tests/e2e/pages.mjs`), crawls each siteaccess (the Site Factory sites and the sign-in and password pages included) for errors and for views that fell back to a placeholder, tests the no-JS menu, theme, FAQ, forms, search link, reveal content, catalog filters, variant links, product image, saved list notice, login form, password field and no-storefront catalog filter, walks the storefront flows (add to cart, cart quantity and removal, guest checkout to the summary, a buyer's orders, a customer's wish list), the account flows (a wrong password, a customer's sign-in, forgot password, an invalid reset link, the change-password and settings pages) and the portal (the admin's pages, a buyer without member actions), and runs axe accessibility checks on content pages, the contact form, the 404 page, the styleguide with the search overlay open, the catalog, product, cart, checkout, wish list and order pages, the login, registration and forgot-password pages, the portal's customer center and members, and the home of each Site Factory site (also on the generator's default teal palette). The signed-in checks read their logins from environment variables and are skipped without them. It needs a running Cohesivo site, the headless app, and the system Chrome. `HELSE_V6D_DIR` must point to the Cohesivo install for the teal run, which swaps `public/variables.scss` and rebuilds. See [`docs/dev-environment.md`](docs/dev-environment.md) for variables, URLs and how to start everything.

## Repository layout

```
src/bundle/   Symfony bundle: DI extension, Encore config, translations, themes, SCSS, JS, fonts
src/lib/      Twig extensions, fallback loader, console commands, styleguide controller
tests/        php (phpunit), js and scss (node), e2e (playwright)
docs/         dev-environment.md, coverage-matrix.md, translations-needing-review.md
```

Notes for partners: [`src/bundle/Resources/views/themes/README.md`](src/bundle/Resources/views/themes/README.md) (theme layering) and [`src/bundle/Resources/public/README.md`](src/bundle/Resources/public/README.md) (SCSS, tokens, JS, fonts).

## Licence

MIT, see `LICENSE`. Copyright (c) 2026 Ibexa AS. The bundled fonts (Hanken Grotesk, Fraunces) are SIL OFL 1.1; see `THIRD_PARTY.md`. The repository contains no photographs and loads nothing from a CDN.
