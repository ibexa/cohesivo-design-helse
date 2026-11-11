# design-helse Phase 5 (Accounts, portal, Site Factory and ship) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Every page the Helse demo instance can show renders through a designed Helse template, and the package is ready to ship. That covers:
- login, registration, forgot and reset password, change password and user settings, on every front siteaccess (`en|fr|de`, `site`, `corporate`, Site Factory);
- the corporate customer portal (`portal` design);
- the three Site Factory designs;
- a catalog listing for installs without the storefront;
- the resolved block card and a working language switcher;
- R10 and the polish backlog;
- a rebrand dry run, the full parity, a11y and smoke sweep, the docs, and the final handoff.

**Architecture:**
- **The Helse design takes over `portal` and `site_factory_design_*` through a compiler pass.**
  - Design lists from several config files are appended to each other, never replaced (inventory B1). A prepend therefore cannot remove Creamy.
  - `DesignListPass` rewrites those entries of the `ibexa.design.list` parameter from the final `helse` list, before the design engine's own passes read it.
  - The Site Factory dark and color designs each put a one-template "variant" theme in front of the list. That template only sets attributes on `<html>`; the tokens do the rest.
- **The Helse front config reaches every Helse siteaccess group.** The extension re-applies the dist file's `site_group` settings to `corporate_group` and the Site Factory groups that exist: image variations, the field-template priority, the `helse_*` views, the view defaults and the denied-embed templates.
- **Account pages share one small kit:**
  - an auth layout (a centred card in the pagelayout);
  - a flashes partial;
  - Helse's existing form theme, extended with a content-form theme for the `fieldsData` forms that registration and the portal edit pages use.

  Each configured logical path is a thin template over the kit, so the `en`, `site`, `corporate` and Site Factory variants of a page cannot drift apart.
- **The portal is rewritten, not reskinned.**
  - Helse ships `customer_portal/**` and the `corporate_account/**` leaf pages the portal controllers render. They extend Helse's portal layout (the pagelayout plus a side menu) and keep the corporate-account JS hooks listed in a hook-contract fixture, as Phase 4 did for the storefront.
  - Admin-ui CSS is never loaded on a Helse page.

**Tech Stack:** As Phase 4. PHP 8.3+, Symfony 7.4, Cohesivo 6.0.x-dev, Twig 3, Encore + Sass, vanilla ES modules, PHPUnit, `node:test` + jsdom, Playwright (`channel: 'chrome'`). New this phase:
- `ibexa/corporate-account` and `ibexa/user` classes are read in tests only, through `vendor/` (already present through Experience);
- the corporate-account Encore build (`ibexa`), which v6d already compiles.

**Spec:** `docs/superpowers/specs/2026-10-23-design-helse-design.md` (§7 corporate portal and Site Factory, §8 rebrand, §10 coverage items 5–6, §11 gates, §13 docs). Read with:
- `docs/superpowers/handoff/2026-10-27-phase-4-handoff.md`: state after Phase 4, rulings to carry forward, upstream findings, "What Phase 5 needs", the Phase 4 backlog;
- **`docs/dev/phase-5-inventory.md`**, which every task cites:
  - Part A: security and user pages (configured paths per siteaccess, stock variables, forms, routes, the mail);
  - Part B: the corporate portal (design-list merging, templates, JS hooks, routes, content, logins, gate);
  - Part C: Site Factory, the Experience catalog, R10, resolved cards, the language switcher, Phase 1 polish;
- the Phase 1 plan's roadmap (Phase 5 = "Site Factory & ship");
- `docs/coverage-matrix.md`.

## Global Constraints

The Global Constraints of Phases 1–4 still apply in full:
- Ruling R1: no raw UI text; every key in all 10 catalogues; headless key names verbatim where headless has the string.
- The v6d rules:
  - no composer; copy dist config by hand;
  - `cache:clear --env=prod`; `configName=ibexa yarn ibexa:dev`;
  - block definitions also need `cache:pool:clear cache.tagaware.filesystem cache.app --env=prod`;
  - read design lists with `debug:container --parameter=ibexa.design.list --env=prod`, because `debug:config ibexa_design_engine` crashes in prod.
- `git -C <repo>`; no cross-bundle `extends`; templates referenced only as `@ibexadesign/…`.
- Theme placement and the storefront guards (`NoStorefrontReferencesTest`); the hook contract for storefront rewrites.
- The caching rule (nothing user-specific in cacheable HTML) and the credentials rule (never commit a password; e2e reads logins from the environment).
- Branch: work on `phase-5-accounts-portal-ship` from `main`.

Phase 5 adds the following.

- **Scope.** The Goal list. Out of scope:
  - a front "profile edit" page for non-portal users (none exists: `ibexa.user.profile.edit` is admin-only, inventory A4);
  - invoices (the portal has no invoice routes);
  - the `@IbexaUser/invitation/form` page (a bundle path the design engine cannot override; it is reached only from admin invitations).
- **Rulings decided in this plan.** Each has a "cost if wrong" so the reviewer can overturn it.
  - **R10.** Outside an editorial context, the `block` and `any` fallbacks render nothing. The `page`, `full`, `card`, `line` and `embed` fallbacks are unchanged: they already show usable generic content or a styled page. The log warning stays for every visitor.
    - Editorial context is any of: the main request has a truthy `editorial_mode` attribute; `ContentPreviewHelper::isPreviewActive()` is true; `%kernel.debug%` is on.
    - Exposed as `helse_is_editorial(): bool`.
    - Cost if wrong: a visitor sees a gap where a block is missing instead of a label; turning `fallback_enabled` off still gives the real error.
  - **CSRF without ESI.** Keep the stock ESI fragment (Phase 4 ruling); no JS-fetched token. Documented in the README known limits. Cost: pages are private without an ESI-capable cache, as stock.
  - **Anonymous `/user/order`.** No Helse change (Helse already shows a sign-in state); it stays an upstream finding. Cost: none for Helse.
  - **Portal content pages.** News articles and folders under the portal root render as Helse full views in the normal Helse chrome, without the portal side menu. The `portal` theme is dropped from the design list. Cost: a portal reader leaves the menu when opening news; the header's account link brings it back.
  - **Address JS without the storefront.** The registration address field gets the storefront address script only when the storefront is installed. Without it, the country select does not reload the address fields. Cost: one country's field layout on Experience-only installs.
- **Theme placement.**
  - `helse` holds:
    - `security/**`, `user/**`;
    - `ui/mail/**`;
    - `customer_portal/**` except the orders pages;
    - `corporate_account/**` (the portal leaf pages);
    - `page_builder/blocks/sales_rep` paths;
    - `product_catalog/listing.html.twig`;
    - the variant partial `layout/design_variant.html.twig`.
  - `helse_commerce` holds:
    - `storefront/security/**`, `storefront/user/**`, `storefront/user_settings_{list,update}.html.twig`;
    - `customer_portal/orders/**`, `customer_portal/pending_orders.html.twig`;
    - `page_builder/blocks/orders.html.twig`.
  - New themes: `helse_variant_dark`, `helse_variant_color`. Each contains only `layout/design_variant.html.twig`.
- **Design lists** (built by `DesignListPass`; `H` is the final `helse` list, with prospect themes first):

  | design | list |
  |---|---|
  | `portal` | `H` without `storefront` and `standard`, then `corporate`, `admin`, then `storefront` if it was in `H`, then `standard` |
  | `site_factory_design_light` | `H` |
  | `site_factory_design_dark` | `[helse_variant_dark] + H` |
  | `site_factory_design_color` | `[helse_variant_color] + H` |

  The parameter `ibexa.design_helse.redefined_designs` (default: all four names) lets a project keep its own list for any of them. `base`, `creamy`, `creamy_commerce` and `portal` (the theme) never appear in these lists.
- **Variant attributes.** `layout/design_variant.html.twig` prints attributes for `<html>`:
  - `helse` prints nothing;
  - dark prints ` data-helse-variant="dark" data-default-theme="dark"`;
  - color prints ` data-helse-variant="color"`.

  The no-FOUC script and `theme-toggle.js` follow this order: the stored choice, then `data-default-theme`, then `prefers-color-scheme`.
- **Color variant tokens.** Under `:root[data-helse-variant="color"]`, the surface tokens of the light semantic layer (`--background`, `--surface`, `--surface-muted`, `--surface-highlight` as named in `_semantic.scss` / `_derived.scss`) are mixed with the brand scale:
  - background: `color-mix(in oklch, var(--brand-50) 70%, <light background>)`;
  - muted surfaces: `var(--brand-100)`;
  - in dark mode: `color-mix(in oklch, var(--brand-900) 35%, <dark background>)`.

  Text tokens are recomputed only if `tokens.test.mjs` shows a contrast below 4.5:1 against the tinted surfaces, for the Helse and the teal generator files. No raw colours.
- **Front groups.** `ibexa.design_helse.front_groups` (default `[corporate_group, site_factory_group_light, site_factory_group_dark, site_factory_group_color]`). Each name that exists in the app's `ibexa.siteaccess.groups` config gets the dist `site_group` hash prepended. Content-view defaults and denied-embed parameters for those groups are merged by `FrontGroupDefaultsPass`: Helse's `full`, `line`, `embed`, `embed-inline` keys over the group's existing hash, keeping every other key (corporate-account's `non_portal_page`).
- **Auth pages.**
  - Each configured auth path renders `components/auth_card` inside `user/auth_layout.html.twig`, which extends the pagelayout. Login, register and password pages use the full-width header with no breadcrumbs, and set `<meta name="robots" content="noindex">`.
  - Login error messages are `error.messageKey|trans(error.messageData, 'security')` (Symfony's own catalogue, which covers all 10 locales). The username is kept.
  - Forms post the stock field names and CSRF fields exactly (inventory A3).
  - The register button and links appear only when the route exists and, on `site`, when `ibexa_storefront_has_register_access()` is true (inside a `helse_has_storefront()` guard).
- **Portal pages.** Every portal page extends `@ibexadesign/customer_portal/layout_with_menu.html.twig`:
  - the Helse pagelayout;
  - a left menu from `knp_menu_get('customer_portal.menu.main')` from 64rem, a scrollable pill row below (the Phase 4 account layout pattern);
  - an `h1`.

  Tables become stacked cards below 48rem (`_table.scss`). Status pills use the Phase 4 tone mapping. Member status: active → success, inactive → neutral; invitation pending → accent.
- **Portal JS (ruling, made in Task 8 Step 1).**
  - Helse loads `ibexa-corporate-account-common-js` (build `ibexa`) only on the members and address-book pages, and only if Task 8's check shows that its modules boot without admin-ui globals (`window.ibexa.helpers`, bootstrap's `Modal`, `.ibexa-dropdown` widgets).
  - Otherwise Helse ships `js/modules/portal-actions.js` (vanilla): `<dialog>` confirmations for activate/deactivate and role change, copy-invitation-link, and bulk-delete toggling. Each action posts the stock forms.
  - Either way, the corporate-account hook classes and ids stay on the markup, and `tests/fixtures/portal-hooks.json` pins them.
- **Translations.**
  - New keys under `auth.*`, `password.*`, `settings.*`, `portal.*`, `member.*`, `address.*`, `catalog.*` (Experience listing only) and `language.*`, in all 10 catalogues, listed in `docs/translations-needing-review.md`.
  - Existing `account.*`, `products.*`, `filter.*`, `landing.*`, `order.*` and `card.*` keys are reused, not duplicated.
  - Stock form labels in the `forms`, `ibexa_*` domains are never shown. Templates pass Helse labels to `form_row(..., {label: '...'|trans})`.
- **Credentials.**
  - e2e adds `HELSE_E2E_PORTAL_ADMIN`, `HELSE_E2E_PORTAL_ADMIN_PASSWORD` (the company admin in inventory B5) and `HELSE_E2E_PORTAL_BUYER`, `HELSE_E2E_PORTAL_BUYER_PASSWORD` (a Company Buyer).
  - The forgot-password test reads the customer's e-mail from the same vendor migration at runtime.
- **Site Factory sites on v6d.** Task 13 creates three sites (light, dark, color) in the back office with public accesses `127.0.0.1:8000/sf-light`, `/sf-dark`, `/sf-color`. Record the site ids in the handoff; deleting the sites in the back office undoes it.

## Review Focus

1. **Login and password errors.**
   - A wrong password, an expired CSRF token, or a disabled account shows a translated error in the auth card and keeps the username. Nothing renders blank and nothing answers 500.
   - A forgot-password request for an unknown e-mail and for a known one both reach the success page (the mail renders through Helse's `ui/mail` base, inventory A6).
   - An invalid reset link shows the invalid-link page.

   Pinned in Task 4 (`AuthPagesTest`: an error with `messageKey`), Task 6 (`PasswordPagesTest`: the mail template renders the `subject`, `from` and `body` blocks with a `hash_key`) and Task 18 (`accounts.spec.mjs`: wrong password; forgot for a known and an unknown e-mail; invalid reset link).
2. **Pages behind `security: false`** (forgot and reset password, from-invite). There is no token. The header renders the anonymous state, and `is_granted`, `app.user` and `helse_root_location()` never throw. Pinned in Task 6 (a render with `app.user` null and an `is_granted` stub that throws when called without a token) and Task 18 (smoke visits `/en/user/forgot-password`, `/site/user/reset-password/abc`, `/corporate/user/forgot-password`).
3. **A portal member with few rights or an empty company.** A Company Buyer sees no invite, edit or role controls. A company with no sales rep, no billing address, no shipping addresses, no orders or no invitations shows an empty state for each, never an error or an empty table head. Pinned in Task 9 (dashboard with `sales_rep` null, `latest_orders` empty), Task 10 (`can_invite` false, every `can_*_map` empty), Task 11 (address book with no addresses) and Task 12 (orders empty).
4. **Theme preference against the dark design.**
   - On `site_factory_design_dark`, a visitor with a stored `light` choice gets light with no flash. A visitor with no choice gets dark, whatever the OS says.
   - The toggle's `aria-pressed` matches what is shown on first paint.
   - The color variant passes AA with the Helse file and with the teal generator file.

   Pinned in Task 13 (`theme-toggle.test.mjs` cases for `data-default-theme`; a no-FOUC script test; `tokens.test.mjs` contrast on tinted surfaces) and Task 18 (a11y on the three SF sites).
5. **Missing optional bundles.**
   - Without the storefront:
     - the container builds;
     - `portal` and the SF lists have no `helse_commerce` or `storefront`;
     - the Experience catalog listing answers on the catalog root;
     - the auth pages have no storefront reference.
   - Without corporate-account, or without the SF groups, `FrontGroupDefaultsPass` and the prepend skip silently.

   Pinned in Task 1 (`DesignListPassTest`, `FrontGroupConfigTest` with and without the groups), Task 14 (`ExperienceCatalogTest` and a container test with storefront off) and `NoStorefrontReferencesTest` (new templates are scanned automatically).

---

## File Structure

Paths under `src/bundle/Resources/` are shortened as before (`views/` = `views/themes/`, `scss/` = `public/scss/`, `js/` = `public/js/`).

```
src/bundle/IbexaDesignHelseBundle.php                     # registers DesignListPass, FrontGroupDefaultsPass (Task 1)
src/bundle/DependencyInjection/IbexaDesignHelseExtension.php   # front-group prepend, new parameters (Task 1)
src/bundle/DependencyInjection/Compiler/{DesignListPass,FrontGroupDefaultsPass}.php        # Task 1
config/dist/design_helse.yaml                             # user_settings templates for site_group (Task 7)
config/services.yaml                                      # new Twig extensions and controller (Tasks 1, 3, 14, 16, 17)
config/dist/routes.yaml                                   # styleguide limited to Helse siteaccesses (Task 17)
src/lib/Twig/HelseExtension.php                           # helse_is_portal, helse_is_editorial (Task 1)
src/lib/Twig/LanguageSwitcherExtension.php                # helse_language_links (Task 16)
src/lib/Twig/ProductExtension.php, CartExtension.php      # shared DiscountStamp + type label (Task 3)
src/lib/Commerce/{ProductTypeLabel,OriginalPrice}.php     # Task 3
src/lib/Controller/ExperienceCatalogController.php        # Task 14
src/lib/Coverage/TemplateReferenceCollector.php           # new parameters, PORTAL_TEMPLATES (Task 2)
src/lib/Command/CheckTemplatesCommand.php                 # --siteaccess accepts a list (Task 2)
src/lib/Twig/FallbackLoader.php                           # customer_portal/, corporate_account/, storefront/ → page (Task 2)
tests/tools/portal-hooks.php  tests/fixtures/portal-hooks.json                               # Task 8
views/helse/
  user/auth_layout.html.twig  components/{auth_card,flashes,password_field}.html.twig        # Task 4
  security/{login,register,register_confirmation,change_password,change_password_success}.html.twig
  user/{login,register,register/register_confirmation}.html.twig
  user/forgot_password/{index,success,with_login}.html.twig  user/reset_password/{index,invalid_link,success}.html.twig
  user/settings/{list,update}.html.twig
  ui/mail/{base_mail_template,components/action_btn}.html.twig                               # Task 6
  form/content_form_fields.html.twig                                                         # Task 5
  customer_portal/{layout,layout_with_menu,menu}.html.twig                                   # Task 8
  customer_portal/account/{login/index,register/index,register/register_confirmation,
      forgot_password/{index,index_with_login,confirmation_page,mail},
      reset_password/{index,invalid_link_page,confirmation_page},change_password/index,settings/{list,update}}.html.twig
  customer_portal/{dashboard/dashboard,full/landing_page,profile/{my_profile,my_profile_edit},contact/contact}.html.twig  # Task 9
  customer_portal/page_builder/blocks/{sales_rep,no_sales_rep_context}.html.twig  common/user_profile.html.twig
  customer_portal/members/{members,members_active_users,members_invitation}.html.twig                                   # Task 10
  corporate_account/member/{create/create_member,edit/edit_member}.html.twig  customer_portal/edit_layout.html.twig
  customer_portal/address_book/address_book.html.twig  customer_portal/edit/{billing_address,shipping_address}.html.twig  # Task 11
  corporate_account/shipping_address/{create/create_shipping_address,edit/edit_shipping_address}.html.twig
  customer_portal/registration/{registration_layout,registration,registration_confirmation,registration_wait}.html.twig
  customer_portal/corporate_account_application/create/create_corporate_account_application.html.twig
  product_catalog/listing.html.twig                                                          # Task 14
  layout/design_variant.html.twig                                                            # Task 13
views/helse_variant_dark/layout/design_variant.html.twig  views/helse_variant_color/layout/design_variant.html.twig
views/helse_commerce/
  storefront/security/register.html.twig  storefront/user/change_password.html.twig  storefront/user_settings_{list,update}.html.twig
  customer_portal/orders/{base,past_orders,pending_orders}.html.twig  customer_portal/pending_orders.html.twig
  page_builder/blocks/orders.html.twig                                                       # Task 12
scss/components/{_auth,_portal,_settings}.scss  scss/tokens/_variants.scss
js/modules/{portal-actions (conditional, Task 8)}.js  js/modules/theme-toggle.js
tests/php/Bundle/DependencyInjection/Compiler/{DesignListPass,FrontGroupDefaultsPass}Test.php
tests/php/Templates/{AuthPages,Registration,PasswordPages,UserSettings,PortalChrome,PortalDashboard,PortalMembers,
                     PortalAddresses,PortalOrders,PortalHookContract,DesignVariant,ExperienceCatalog,ResolvedCard,
                     LanguageSwitcher}Test.php
tests/php/Controller/ExperienceCatalogControllerTest.php  tests/php/Twig/LanguageSwitcherExtensionTest.php
tests/e2e/{accounts,portal}.spec.mjs (+ pages, smoke, a11y, nojs, parity, playwright.config)
```

---

### Task 1: Design lists, front groups and portal detection

**Files:**
- Create: `src/bundle/DependencyInjection/Compiler/DesignListPass.php`, `FrontGroupDefaultsPass.php`
- Modify:
  - `src/bundle/IbexaDesignHelseBundle.php`;
  - `IbexaDesignHelseExtension.php`;
  - `src/lib/Twig/HelseExtension.php`, `config/services.yaml`;
  - `tests/php/Twig/TemplateTestCase.php` (stubs for the new functions).
- Test: `DesignListPassTest`, `FrontGroupDefaultsPassTest`, `IbexaDesignHelseExtensionTest`, `HelseExtensionTest`

**Interfaces:**
- Produces:
  - `DesignListPass implements CompilerPassInterface`, registered at `PassConfig::TYPE_BEFORE_OPTIMIZATION`, priority **10**. It reads `ibexa.design.list` and `ibexa.design_helse.redefined_designs` and writes the lists from Global Constraints.
  - `FrontGroupDefaultsPass`, same type, priority 10. For each existing front group it merges `ibexa.site_access.config.<group>.content_view_defaults` and the four `…fieldtypes.ibexa_richtext.embed.*_denied` parameters.
  - Parameters `ibexa.design_helse.redefined_designs` (`list<string>`) and `ibexa.design_helse.front_groups` (`list<string>`), each defaulted in `prepend()` only when the project has not set it.
  - The prepend reads `$container->getExtensionConfig('ibexa')`. For each configured `siteaccess.groups` key that is in `front_groups`, it prepends the dist file's `ibexa.system.site_group` hash under that group. The dist file path is `Resources/config/dist/design_helse.yaml`, added as a `FileResource`.
  - Twig `helse_is_portal(): bool`: the config resolver's `design` is `portal`.
  - Twig `helse_is_editorial(): bool` per the R10 ruling: the **main** request (from `RequestStack`; blocks render in sub-requests) has a truthy `editorial_mode` attribute, or `ContentPreviewHelper::isPreviewActive()`, or `%kernel.debug%`. Used by Tasks 9 and 17.

- [ ] **Step 1: Write failing tests.**
  - `DesignListPassTest`:
    - with `helse: [prospect, helse_commerce, helse, storefront, standard]` and the v6d `portal` list → `portal === [prospect, helse_commerce, helse, corporate, admin, storefront, standard]`;
    - without the storefront (`helse: [helse, standard]`) → `[helse, corporate, admin, standard]`;
    - `site_factory_design_dark === ['helse_variant_dark', ...H]`;
    - a design missing from the parameter is created;
    - with `redefined_designs: [portal]`, the SF lists keep their input value;
    - `creamy` never appears in an output list.
  - `FrontGroupDefaultsPassTest`:
    - a corporate hash with `embed.non_portal_page` keeps that key and gets Helse's `full.default`;
    - a group not in the siteaccess groups is untouched.
  - `IbexaDesignHelseExtensionTest`:
    - an app config with `corporate_group` → a prepended `ibexa.system.corporate_group.image_variations.helse_card`;
    - no such group → no prepend for it.
  - `HelseExtensionTest`: `helse_is_portal()` true for design `portal`, false for `helse`; `helse_is_editorial()` true for a main request with `editorial_mode`, false for a sub-request carrying it while the main request does not.
- [ ] **Step 2: Run, expect FAIL.** `vendor/bin/phpunit --filter 'DesignListPass|FrontGroupDefaults|IbexaDesignHelseExtension|HelseExtension'`
- [ ] **Step 3: Implement.** Comment for partners, in the pass, why a pass and not a prepend (lists append; inventory B1).
- [ ] **Step 4: Run, expect PASS.** On v6d, after `cache:clear --env=prod`:
  - `debug:container --parameter=ibexa.design.list --env=prod` shows the four lists;
  - `ibexa:debug:config content_view_defaults --siteaccess=corporate --env=prod` has Helse's `full.default` and corporate-account's `non_portal_page`;
  - `/en/` still answers 200;
  - `helse:check:templates --siteaccess=corporate` now reports `helse` rows (no longer `helse: 0`).
- [ ] **Step 5: Commit** `feat: helse takes over the portal and site factory designs`.

---

### Task 2: Gate across siteaccesses, new user parameters, portal rows, fallback map

**Files:**
- Modify:
  - `src/lib/Coverage/TemplateReferenceCollector.php`;
  - `src/lib/Command/CheckTemplatesCommand.php`;
  - `src/lib/Twig/FallbackLoader.php`;
  - README "Finding gaps".
- Test: `TemplateReferenceCollectorTest`, `CheckTemplatesCommandTest`, `FallbackLoaderTest`

**Interfaces:**
- `TEMPLATE_PARAMETERS` gains every parameter of inventory A2:
  - `user_registration.templates.confirmation`;
  - `user_change_password.templates.success`;
  - `user_forgot_password.templates.{form,mail}`;
  - `user_forgot_password_success.templates.form`, `user_forgot_password_login.templates.form`;
  - `user_reset_password.templates.{form,invalid_link,success}`;
  - `user_settings.templates.update`.

  `user_invitation.*` is collected as `library` (a bundle path by design; reason "not themable, admin flow").
- `PORTAL_TEMPLATES`: the controller-rendered paths of inventory B2 and B3 (every `customer_portal/**` page and the four `corporate_account/**` leaf pages). They are emitted as rows `portal.<path>` when `IbexaCorporateAccountBundle` is registered and the siteaccess design is `portal`. The orders paths are emitted only with `IbexaOrderManagementBundle`.
- `helse:check:templates --siteaccess=en,site,corporate` (comma list) runs each siteaccess and prints one section per siteaccess in the report. The exit code is the worst across them.
- `FallbackLoader::MAP` adds `customer_portal/`, `corporate_account/` and `storefront/security/` / `storefront/user` → `page`. Mail names keep `any`.

- [ ] **Step 1: Write failing tests:**
  - the collector yields the 10 new parameter rows from an `ArrayConfigResolver`;
  - `portal.customer_portal/members/members.html.twig` is present with the bundle and the `portal` design, and absent without the bundle;
  - the command with `--siteaccess=en,corporate` prints two sections and exits 1 if either has a `missing` row;
  - `FallbackLoader` maps `customer_portal/dashboard/dashboard.html.twig` to `_fallback/page`.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run, expect PASS.** On v6d, run `helse:check:templates --siteaccess=en,site,corporate --report=docs/coverage-matrix.md` and keep the report. Its `missing` rows are the Phase 5 work list. Check that every path named in Tasks 4–12 is in it, and add any path the report has and those tasks miss to the owning task's Files before continuing.
- [ ] **Step 5: Commit** `feat: template gate covers user pages, the portal and several siteaccesses`.

---

### Task 3: Early Phase 4 follow-ups

**Files:**
- Create: `src/lib/Commerce/ProductTypeLabel.php`, `src/lib/Commerce/OriginalPrice.php`
- Modify:
  - `src/lib/Twig/HelseExtension.php` (`helse_has_wishlist`);
  - `ProductExtension.php`, `CartExtension.php`;
  - `src/lib/Controller/SavedListProductsController.php`;
  - `views/helse/components/{product_card,product_hero}.html.twig`.
- Test: `HelseExtensionTest`, `ProductExtensionTest`, `CartExtensionTest`, `SavedListProductsControllerTest`, `ProductCardTest`

**Interfaces:**
- `helse_has_wishlist()` returns `hasStorefront && hasWishlist`.
- `ProductTypeLabel::for(?string $typeName, string $identifier, TranslatorInterface $t): string` returns:
  - the type's name when it is non-empty;
  - else the `producttype.<identifier>` key when the catalogue has it;
  - else `eyebrow.productDefault`, translated.

  This replaces the humanised-identifier fallback in all three places, and the Twig function `helse_product_type_label(product)` exposes it to templates.
- `OriginalPrice::fromStamps(iterable $stamps): ?Money`: the **first** `DiscountStamp`'s original price, as product-catalog uses. `ProductExtension` and `CartExtension` both call it.

- [ ] **Step 1: Write failing tests:**
  - wish list false when the storefront is off and the shopping-list bundle is on;
  - type label: name given → name; empty name with a known identifier → `producttype.vitamins`; unknown → `eyebrow.productDefault`;
  - two stacked stamps → the first original;
  - the saved-list controller and the card render the same label for the same product.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.** Drop the duplicate code paths.
- [ ] **Step 4: Run, expect PASS** (full `vendor/bin/phpunit`).
- [ ] **Step 5: Commit** `refactor: one product type label and one original price; wish list requires the storefront`.

---

### Task 4: Auth kit and login pages

**Files:**
- Create in `views/helse/`:
  - `user/auth_layout.html.twig`;
  - `components/{auth_card,flashes,password_field}.html.twig`;
  - `security/login.html.twig`, `user/login.html.twig`, `customer_portal/account/login/index.html.twig`.
- Create: `scss/components/_auth.scss`
- Modify:
  - `views/helse/pagelayout.html.twig`: read the flashes **once** (`app.request.hasPreviousSession() ? app.flashes : []`; reading `app.flashes` empties the bag) and render `components/flashes` above `content`;
  - `views/helse_commerce/layout/commerce_foot.html.twig`: `data-notifications` becomes `[]` (the container and its `data-template` stay for notifications the storefront JS adds client-side), so a flash is shown once, server-side, with or without JS;
  - the translation catalogues.
- Test: `tests/php/Templates/AuthPagesTest.php`, `PagelayoutTest`

**Interfaces:**
- Produces:
  - `user/auth_layout.html.twig`: extends the pagelayout; blocks `auth_title`, `auth_lead`, `auth_body`, `auth_footer`; no breadcrumbs; robots `noindex`. The card is 28rem wide, centred, `--radius-xl`, with the Helse surface and border tokens. The serif `h1` uses the headless `h2` size token.
  - `components/auth_card.html.twig` with `{title, lead, error: ?string, body, footer}` (body and footer as rendered HTML).
  - `components/flashes.html.twig` with `{flashes: array<string, list<string>>}`: one notice per message, tone from the type (`success`, `error`/`danger` → danger, else neutral), `role="status"`. Messages are translated in their stock domain (`ibexa_user_settings` and others) with the `|trans({}, domain)` the controller used.
  - `components/password_field.html.twig` with `{name, id, label, autocomplete}`: an input plus a show/hide toggle. The toggle is a progressive `<button>` added by `helse-js` (`data-helse="password-toggle"`); without JS it is a plain password input.
  - The three login templates differ only in links:
    - `security/login` and `user/login`: forgot password, and register when `ibexa.user.register` is routable;
    - the portal login: forgot password and "apply for a business account" (`/customer-portal/register`).
- Copy: keys `auth.signIn.title`, `auth.signIn.lead`, `auth.username`, `auth.password`, `auth.submit`, `auth.forgot`, `auth.noAccount`, `auth.register`, `auth.applyBusiness`, `auth.showPassword`, `auth.hidePassword`.

- [ ] **Step 1: Write failing tests** in `AuthPagesTest` for each of the three login paths:
  - the form posts to `login_check` with `_username` (value `last_username`), `_password` and `_csrf_token`;
  - `error` with `messageKey: 'Invalid credentials.'` → the auth card shows the translated key in the `security` domain, with `role="alert"`;
  - no `ibexa-btn`, `.form-group` or `alert-danger` class (stock markup gone);
  - `<meta name="robots" content="noindex">`;
  - the portal login contains `.ibexa-ca-login__input--name` and `.ibexa-ca-login__input--password` and the sign-in button class (hook fixture, Task 8).

  `PagelayoutTest`: a flash renders once in `components/flashes`, and `commerce_foot`'s `data-notifications` is `[]` while its `data-template` stays (`StorefrontHookContractTest` still passes).
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement**, plus the password toggle module (`js/modules/password-toggle.js`, with a jsdom test `tests/js/password-toggle.test.mjs`: click switches `type` and `aria-pressed`, idempotent init).
- [ ] **Step 4: Run, expect PASS.** In Chrome on v6d:
  - `/en/login`, `/site/login` and `/corporate/login` show the Helse card;
  - a wrong password shows the error and keeps the username;
  - signing in as `$HELSE_E2E_CUSTOMER` on `/site/login` lands on the stock target.
- [ ] **Step 5: Commit** `feat: helse auth layout and login pages`.

---

### Task 5: Registration and the content-form theme

**Files:**
- Create:
  - `views/helse/form/content_form_fields.html.twig`;
  - `views/helse/security/{register,register_confirmation}.html.twig`, `user/register.html.twig`, `user/register/register_confirmation.html.twig`;
  - `views/helse/customer_portal/account/register/{index,register_confirmation}.html.twig`;
  - `views/helse_commerce/storefront/security/register.html.twig`.
- Test: `tests/php/Templates/RegistrationTest.php`

**Interfaces:**
- Produces `form/content_form_fields.html.twig`: a form theme over Helse's `form/form_theme.html.twig` for content-forms `fieldsData` rows. It covers the block prefixes of text line, e-mail, user account (username, e-mail, password repeated, each through `components/password_field`), address (name, country, fields, keeping the `.ibexa-store-address*` hooks and `data-*` attributes of inventory A3), selection, checkbox and phone/text. One label per field comes from `field_definition.name`, the content type's translated field name (content, not UI text). Errors are listed under each field.
- All four register paths render `auth_card` with:
  - the form (`form_theme form '@ibexadesign/form/content_form_fields.html.twig'`; on `site` the storefront's `storefront/form_fields.html.twig` too, after it);
  - the submit `auth.register.submit`;
  - a link to login.
- The address script `ibexa-storefront-security-js` loads on register pages only inside `helse_has_storefront()`.
- Confirmations: `auth_card` with `auth.register.done.title` / `.lead` and a sign-in link.
- The portal from-invite register shows `member` fields (first, last, phone, user) and no address.

- [ ] **Step 1: Write failing tests:**
  - a fake `fieldsData` form with `first_name`, `last_name`, `billing_address`, `user_account` → every input name of inventory A3 is present, `_token` is present, and the password fields come in pairs with show/hide toggles;
  - errors on `user_account` render under it;
  - `site` registers include the `.ibexa-store-address__fields-wrapper` with its five `data-*` attributes;
  - with storefront off: no `ibexa-storefront-security-js` and no storefront reference (`NoStorefrontReferencesTest` passes).
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.** Extend `TemplateTestCase` with a minimal `FormView` builder if none exists (reuse the Phase 4 `CheckoutTest` helpers).
- [ ] **Step 4: Run, expect PASS.** On v6d, `/en/register` and `/site/register` show the Helse card in Helse chrome. On `/site/register`, changing the country reloads the address fields. Register one user on `en` (`phase5-register@helse.test`) to see the confirmation page, and record it in the handoff (undo: delete the user in the back office).
- [ ] **Step 5: Commit** `feat: helse registration pages and content-form theme`.

---

### Task 6: Forgot, reset and change password; the mail base

**Files:**
- Create:
  - `views/helse/user/forgot_password/{index,success,with_login}.html.twig`;
  - `user/reset_password/{index,invalid_link,success}.html.twig`;
  - `security/{change_password,change_password_success}.html.twig`;
  - `ui/mail/base_mail_template.html.twig`, `ui/mail/components/action_btn.html.twig`;
  - `customer_portal/account/forgot_password/{index,index_with_login,confirmation_page,mail}.html.twig`;
  - `customer_portal/account/reset_password/{index,invalid_link_page,confirmation_page}.html.twig`, `customer_portal/account/change_password/index.html.twig`;
  - `views/helse_commerce/storefront/user/change_password.html.twig`.
- Test: `tests/php/Templates/PasswordPagesTest.php`

**Interfaces:**
- Consumes `auth_layout`, `auth_card`, `password_field` (Task 4).
- Variables as inventory A3 (`form_forgot_user_password`, `reason`, `form_forgot_user_password_with_login`, `form_reset_user_password`, `form_change_user_password`).
  - `reason == 'migration'` adds the notice `password.migrationNotice`.
  - Success pages link to login (`password.backToLogin`).
- `ui/mail/base_mail_template.html.twig` defines the same blocks as admin-ui's base (read `vendor/admin-ui/src/bundle/Resources/views/themes/admin/ui/mail/base_mail_template.html.twig` for the names: at least `subject`, `from`, `body`, plus every `mail_*` block it declares).
  - The HTML e-mail uses inline styles built from the token **values** (an e-mail client has no custom properties). This is the one documented exception to token discipline, and stylelint does not see Twig.
  - The Helse wordmark is text, not the SVG.
- `action_btn.html.twig` takes `{href, label}`.
- The change-password page on `site` extends `storefront/account_layout.html.twig` (Phase 4) so the account menu stays. On `en` it uses `auth_layout`; the portal version uses `customer_portal/layout_with_menu`.

- [ ] **Step 1: Write failing tests:**
  - every page renders its form fields with the stock names;
  - `reason: 'migration'` shows the notice;
  - rendering `@IbexaUser/forgot_password/mail/forgot_user_password.html.twig` against the Helse loader (add vendor `ibexa/user` views to the test loader as `@IbexaUser`) and calling `renderBlock('subject')`, `renderBlock('from')` and `renderBlock('body', {hash_key: 'abc'})` returns non-empty strings, and the body contains `ibexa.user.reset_password?hashKey=abc`;
  - the forgot page with `app.user` null and an `is_granted` stub that throws renders (Review Focus 2).
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run, expect PASS.** On v6d:
  - submit `/en/user/forgot-password` with an unknown e-mail, then with the e-mail of `$HELSE_E2E_CUSTOMER` (read from the migration at runtime): both reach the success page, with no 500 in `var/log/prod.log`;
  - `/en/user/reset-password/abc` shows the invalid-link page;
  - signed in, `/site/user/change-password` shows the form inside the account layout.
- [ ] **Step 5: Commit** `feat: helse password pages and mail base`.

---

### Task 7: User settings

**Files:**
- Create:
  - `views/helse/user/settings/{list,update}.html.twig`;
  - `views/helse/customer_portal/account/settings/{list,update}.html.twig`;
  - `views/helse_commerce/storefront/user_settings_{list,update}.html.twig`.
- Create: `scss/components/_settings.scss`
- Modify: `config/dist/design_helse.yaml` (and its copy on v6d): `site_group.user_settings.templates.list: '@ibexadesign/user/settings/list.html.twig'`, `.update: '@ibexadesign/user/settings/update.html.twig'`, with a comment that the stock values are bundle paths the design engine cannot override.
- Test: `tests/php/Templates/UserSettingsTest.php`, `DistConfigTest`

**Interfaces:**
- `list` reads `grouped_settings`, `value_definitions` and `can_change_password`.
  - Each group is a section with a definition list (setting name, current value as `value_definitions[id].getDisplayValue(value)`, an "Edit" link to `ibexa.user_settings.update`).
  - It links to change password when `can_change_password`.
- `update` reads `form`, `title` and `user_setting_group` and renders the subform's `value` widget with Helse's form theme. It does not include `ui/component/table/table_header`.
- Setting names and descriptions come from the setting definitions (translated by Cohesivo); headings and buttons are `settings.*` keys.
- The storefront variants include the `helse` partials inside `storefront/account_layout`; the portal variants include them inside `layout_with_menu`.

- [ ] **Step 1: Write failing tests:**
  - two groups → two sections with edit links;
  - `can_change_password` false → no change-password link;
  - `update` renders the `value` field and the submit, and no `table_header` include;
  - `DistConfigTest`: the two settings paths are under `site_group`.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run, expect PASS.** On v6d (after copying the dist file): signed in on `en` and on `site`, the settings list and an update round-trip show the success flash through `components/flashes`.
- [ ] **Step 5: Commit** `feat: helse user settings pages`.

---

### Task 8: Portal frame, menu and hook contract

**Files:**
- Create:
  - `views/helse/customer_portal/{layout,layout_with_menu,menu,edit_layout}.html.twig`;
  - `tests/tools/portal-hooks.php`, `tests/fixtures/portal-hooks.json`;
  - `tests/php/Templates/PortalHookContractTest.php`, `PortalChromeTest.php`;
  - `scss/components/_portal.scss`.
- Modify:
  - `views/helse_commerce/layout/header_actions.html.twig` and `views/helse/layout/header_actions.html.twig` (on the portal, the account link goes to the customer center);
  - `views/helse/layout/mobile_nav_actions.html.twig`.
- Conditional create: `js/modules/portal-actions.js` + `tests/js/portal-actions.test.mjs` (see Step 1).

**Interfaces:**
- `customer_portal/layout.html.twig` extends the pagelayout. It maps the stock blocks (`content`, `header`, `breadcrumbs`, `javascripts`, `stylesheets`, `body_class`, `title`) onto the pagelayout's, so stock leaf templates Helse does not rewrite still render in Helse chrome. This is the Phase 4 `storefront/layout` bridge pattern.
- `layout_with_menu.html.twig` adds the menu column and `{% block portal_title %}`, `{% block portal_actions %}`, `{% block portal_content %}`. The default `content` is `ibexa_render_content(content)` when `content` is defined, as stock.
- `menu.html.twig` renders `customer_portal.menu.main` with Helse classes. The current item has `aria-current="page"`, and labels come from the menu (translated by corporate-account).
- `edit_layout.html.twig`: `layout_with_menu` plus a form card with `{form, title, close_href}`, `form_theme '@ibexadesign/form/content_form_fields.html.twig'`, submit and cancel. It is used by Tasks 9–11.
- `portal-hooks.json` maps each stock `customer_portal/**` and `corporate_account/**` leaf template (inventory B2) to its hook classes, `data-*` names and ids. `PortalHookContractTest` asserts each Helse rewrite carries them, with a `PENDING` list emptied by Task 12.
- `helse_is_portal()` (Task 1) switches the header account link to `customer_center` (route name confirmed with `debug:router`; record it in the inventory).

- [ ] **Step 1: Portal JS decision.** On v6d, open `/corporate/customer-portal/members` as `$HELSE_E2E_PORTAL_ADMIN` with only Helse's assets plus `ibexa-corporate-account-common-js`, and check the console. Then decide:
  - **Zero errors, and the invite form and the status modal open** → use that entry, and write a jsdom-free note in the themes README.
  - **Otherwise** → `portal-actions.js`.

  Record the decision and the console evidence in the inventory (Part B, "Task 8 decision"). Either way, never load `ibexa-customer-portal-css`, `ibexa-corporate-account-css` or any `ibexa-admin-ui-*` entry.
- [ ] **Step 2: Write failing tests:**
  - `PortalChromeTest`:
    - `layout_with_menu` renders the menu with the current item;
    - a stock child template filling `content` renders inside Helse chrome;
    - the header on the portal links to the customer center when signed in and to login otherwise;
    - no admin-ui entry tag is requested (`encore_entry_link_tags` spy).
  - `PortalHookContractTest` against the generated fixture.
  - If `portal-actions.js` is used: dialogs open from `.ibexa-ca-user-status-change-btn`, the confirm submits the stock form, and Esc closes.
- [ ] **Step 3: Run, expect FAIL.**
- [ ] **Step 4: Implement.** Generate the fixture with `php tests/tools/portal-hooks.php /Users/kamil/Work/PoC/v6d/vendor`.
- [ ] **Step 5: Run, expect PASS.** On v6d, `/corporate/customer-portal/my-profile` (stock leaf) renders in Helse chrome with the Helse menu.
- [ ] **Step 6: Commit** `feat: helse portal frame, menu and hook contract`.

---

### Task 9: Portal dashboard, profile, contact, landing page and the sales rep block

**Files:**
- Create in `views/helse/`:
  - `customer_portal/dashboard/dashboard.html.twig`, `customer_portal/full/landing_page.html.twig`;
  - `customer_portal/profile/{my_profile,my_profile_edit}.html.twig`, `customer_portal/contact/contact.html.twig`;
  - `customer_portal/page_builder/blocks/{sales_rep,no_sales_rep_context}.html.twig`, `common/user_profile.html.twig`.
- Test: `tests/php/Templates/PortalDashboardTest.php`

**Interfaces:**
- Dashboard reads `company`, `latest_orders`, `orders_sum` and `sales_rep`:
  - a greeting `portal.dashboard.title` with `%name%` = `ibexa_content_name(app.user.APIUser)`;
  - stat tiles: orders total (`orders_sum`, formatted by the stock `ibexa_format_price` when present, else hidden), and the latest order date;
  - a latest-orders table (identifier, date, status pill, total; empty state `order.empty`);
  - the sales rep card through `common/user_profile` (or `portal.salesRep.none`);
  - the company card (name, billing address via the Phase 4 `format_address` macro when the storefront is installed, else plain lines).
- `landing_page` renders the page field in the portal frame, with a breadcrumb trail from the Phase 2 partial.
- `my_profile` is a definition list of the member's fields. `my_profile_edit` uses `edit_layout`.
- `contact` shows the company and its contact person.
- `sales_rep` (block) is a card with avatar initials, name, e-mail and phone. `no_sales_rep_context` renders nothing for visitors and `portal.salesRep.editorOnly` in an editorial context (`helse_is_editorial()`, Task 1).

- [ ] **Step 1: Write failing tests:**
  - dashboard with `sales_rep` null → `portal.salesRep.none`, no empty card;
  - `latest_orders` empty → `order.empty` and no `<table>`;
  - `orders_sum` null → no total tile;
  - `my_profile_edit` renders the form through `content_form_fields`;
  - the sales rep block prints the e-mail as a `mailto:` link.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run, expect PASS.** On v6d, as the portal admin and as the portal buyer: the customer center, my profile, profile edit (save once with no change) and contact render in Helse. The portal Home landing page renders its blocks (user profile, collections, rich text, image) through Helse block templates.
- [ ] **Step 5: Commit** `feat: helse portal dashboard, profile and contact`.

---

### Task 10: Portal members and invitations

**Files:**
- Create in `views/helse/`: `customer_portal/members/{members,members_active_users,members_invitation}.html.twig`, `corporate_account/member/{create/create_member,edit/edit_member}.html.twig`
- Test: `tests/php/Templates/PortalMembersTest.php`

**Interfaces:**
- `members` renders two stacked sections, "Active users" and "Invitations", each with an `h2` and an in-page link at the top (no tabs widget; stock's admin-ui tabs are not reproduced). It reads `can_invite`, `can_assign_role_map` and `can_edit_member_map`.
- Active users: a search form (`members_search_form`, GET) and a table of name, e-mail, role, status pill and actions (edit, change role, activate/deactivate), each action only when its map allows it.
- Invitations: the invite form (e-mails plus role) when `can_invite`, and a list with resend, reinvite and copy link.
- Every hook from `portal-hooks.json` stays. The modals are `components/modal` (Phase 4) or `<dialog>`, per the Task 8 decision.
- `create_member` / `edit_member` use `edit_layout` with the stock form.

- [ ] **Step 1: Write failing tests:**
  - a buyer (all maps empty, `can_invite` false) → no invite form, no edit or role buttons, and the table still lists members;
  - an admin → the buttons, with the stock ids `#member_role_change_new_role` and the status-change classes;
  - no invitations → `portal.invitations.empty`;
  - the deactivate action renders a confirmation with `portal.member.deactivate.confirm`.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.** Remove the member templates from `PortalHookContractTest::PENDING`.
- [ ] **Step 4: Run, expect PASS.** On v6d, as the portal admin:
  - the members list;
  - open and cancel the deactivate dialog;
  - change a buyer's role and change it back;
  - send one invitation to `phase5-invite@helse.test` (record it; undo: delete the invitation);
  - `/corporate/customer-portal/members/add` renders the form.

  As the buyer: no action controls.
- [ ] **Step 5: Commit** `feat: helse portal members and invitations`.

---

### Task 11: Portal addresses and the business-account application

**Files:**
- Create in `views/helse/`:
  - `customer_portal/address_book/address_book.html.twig`, `customer_portal/edit/{billing_address,shipping_address}.html.twig`;
  - `corporate_account/shipping_address/{create/create_shipping_address,edit/edit_shipping_address}.html.twig`;
  - `customer_portal/registration/{registration_layout,registration,registration_confirmation,registration_wait}.html.twig`;
  - `customer_portal/corporate_account_application/create/create_corporate_account_application.html.twig`.
- Test: `tests/php/Templates/PortalAddressesTest.php`

**Interfaces:**
- Address book:
  - a billing card with "Edit";
  - a grid of shipping address cards, each with "Set as default" (the stock POST form with `#company_update_default_shipping_address_address`), "Edit" and "Delete" (`delete_address_form`, bulk-delete hooks);
  - "Add address";
  - the default card badged `address.default`;
  - empty state `address.empty`.
- Edit and create pages use `edit_layout`.
- The application form (`registration.html.twig`) renders `grouped_fields` as fieldsets through `content_form_fields`, inside `auth_layout` (wider card, 40rem). It shows the Helse notice `portal.apply.lead`. Confirmation and wait pages are `auth_card`s.

- [ ] **Step 1: Write failing tests:**
  - no shipping addresses → `address.empty` and the add button;
  - three addresses with one default → one `address.default` badge and three delete forms;
  - the application form renders each group as a `<fieldset>` with a legend;
  - `is_submitted` true → the confirmation copy.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.** Update `PENDING`.
- [ ] **Step 4: Run, expect PASS.** On v6d, as the portal admin: the address book, edit billing (save without change), and create a shipping address `phase5` then delete it. `/corporate/customer-portal/register` answers 403 upstream (inventory B3). Check the Helse templates by rendering them in the test only, and list the 403 in the handoff's upstream findings.
- [ ] **Step 5: Commit** `feat: helse portal addresses and business application`.

---

### Task 12: Portal orders and the orders block

**Files:**
- Create in `views/helse_commerce/`: `customer_portal/orders/{base,past_orders,pending_orders}.html.twig`, `customer_portal/pending_orders.html.twig`, `page_builder/blocks/orders.html.twig`
- Test: `tests/php/Templates/PortalOrdersTest.php`

**Interfaces:**
- Consumes the Phase 4 order components: `order_management/component/status_badge`, `_table.scss` stacked cards, `components/pagination`.
- The pending and past pages share `base`: a table of identifier, date, status pill, total and a link to the storefront order detail (`ibexa.storefront.order.detail`), with empty states `order.empty` and pagination.
- The `orders` block reads `orders` (Pagerfanta) and `columns` (the stock column identifiers; unknown columns are skipped). It uses `helse_block_style()` and the block wrapper.

- [ ] **Step 1: Write failing tests:**
  - two orders → two rows with tone classes;
  - empty → `order.empty`;
  - a `columns` list without `total` → no total column;
  - with storefront off, the block template is not in the `helse` theme (`NoStorefrontReferencesTest` unchanged).
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.** `PortalHookContractTest::PENDING` must now be empty.
- [ ] **Step 4: Run, expect PASS.** On v6d, as the portal buyer: past and pending orders. No `orders` block is placed on v6d content, and none is added: the block is checked through its test and the styleguide sample (Task 18).
- [ ] **Step 5: Commit** `feat: helse portal orders and orders block`.

---

### Task 13: Site Factory design variants

**Files:**
- Create:
  - `views/helse/layout/design_variant.html.twig` (empty);
  - `views/helse_variant_dark/layout/design_variant.html.twig`, `views/helse_variant_color/layout/design_variant.html.twig`;
  - `scss/tokens/_variants.scss`.
- Modify:
  - `views/helse/pagelayout.html.twig` (`<html …{{ include('@ibexadesign/layout/design_variant.html.twig') }}>`);
  - `views/helse/layout/_no_fouc_script.html.twig`;
  - `js/modules/theme-toggle.js`;
  - `views/helse/components/theme_toggle.html.twig` (drop the static `aria-pressed="false"`: the attribute is absent until `theme-toggle.js` sets it from `currentTheme()` on init, so it is never wrong);
  - `scss/helse.scss`.
- Test: `tests/php/Templates/DesignVariantTest.php`, `tests/js/theme-toggle.test.mjs`, `tests/js/no-fouc.test.mjs` (new), `tests/scss/tokens.test.mjs`

**Interfaces:**
- Attributes and order: Global Constraints "Variant attributes" and "Color variant tokens".
- The no-FOUC script: if storage holds `dark` or `light`, set it. Else, if `<html>` has `data-default-theme`, set `data-theme` to that value. Else, set nothing.

- [ ] **Step 1: Write failing tests:**
  - `DesignVariantTest` with a loader that puts `helse_variant_dark` first → `<html` carries both attributes; plain `helse` → neither;
  - `no-fouc.test.mjs` (run the script's source in jsdom): stored `light` plus default dark → `light`; nothing stored plus default dark → `dark`; nothing stored and no default → no attribute;
  - `theme-toggle.test.mjs`: `currentTheme()` returns `dark` with `data-default-theme="dark"` and an OS in light;
  - `tokens.test.mjs`: compile with the Helse and with the teal generator files; under `[data-helse-variant="color"]`, `--foreground` on `--background` and `--muted-foreground-on-muted` on `--surface-muted` are ≥ 4.5:1 in light and dark.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run, expect PASS.** On v6d:
  - rebuild assets;
  - in the back office, create the three sites (Global Constraints "Site Factory sites"), each from its skeleton;
  - open `/sf-light/`, `/sf-dark/` and `/sf-color/`: Helse chrome, dark by default on `sf-dark`, tinted surfaces on `sf-color`;
  - `helse:check:templates --siteaccess=<each new public access>` shows no `missing` row.
- [ ] **Step 5: Commit** `feat: site factory light, dark and color designs on helse`.

---

### Task 14: Catalog listing for Experience-only installs

**Files:**
- Create:
  - `src/lib/Controller/ExperienceCatalogController.php`;
  - `views/helse/product_catalog/listing.html.twig`;
  - `src/bundle/Resources/config/prepend/catalog_experience.yaml`.
- Modify: `IbexaDesignHelseExtension.php` (prepend that file only without the storefront), `config/services.yaml`
- Test: `tests/php/Controller/ExperienceCatalogControllerTest.php`, `tests/php/Templates/ExperienceCatalogTest.php`, `IbexaDesignHelseExtensionTest`

**Interfaces:**
- `catalog_experience.yaml`: `ibexa.system.site_group.content_view.full.helse_catalog_root` with:
  - `controller: Ibexa\DesignHelse\Controller\ExperienceCatalogController::viewAction`;
  - `template: '@ibexadesign/product_catalog/listing.html.twig'`;
  - `match: { '@Ibexa\Contracts\ProductCatalog\ViewMatcher\LocationBased\RootLocation': true }`.

  It is prepended so it comes before `full.folder`.
- `ExperienceCatalogController::viewAction(ContentView $view, Request $request): ContentView`:
  - builds a `ProductQuery` with `ProductType` criteria from `?type[]` (identifiers) and an availability filter from `?availability=in`;
  - sorts by name ascending, 12 per page, `?page`;
  - sets `products` (Pagerfanta over `ProductServiceInterface::findProducts`), `product_types` (`list<{identifier, name, count?}>` from `ProductTypeServiceInterface::findProductTypes`), `selected_types` and `availability_only`;
  - garbage parameters are ignored, never a 4xx/5xx.
- `listing.html.twig` reuses:
  - the listing header band (`products.eyebrow`, `products.h1`, `products.lead`);
  - the filter shell markup with `data-helse="catalog-filters"` (type pills plus an availability pill, a GET form with a submit button; no price filter, because the Legacy engine cannot filter by price);
  - the count (`count.products`);
  - `components/product_card_grid`, `empty_state`, `pagination`.

  It has no storefront reference.

- [ ] **Step 1: Write failing tests:**
  - the controller with `?type[]=vitamins&page=2` → a query with one `ProductType` criterion, offset 12, limit 12;
  - `?type=garbage&page=-3` → no criterion, page 1;
  - the template with 0 products → `empty_state`;
  - with 3 types → 3 pills, the selected one `aria-pressed="true"`;
  - the extension without the storefront prepends `helse_catalog_root`, and with it does not.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run, expect PASS.** v6d has the storefront, so check the listing by rendering it in the styleguide (Task 18: a "Catalog (Experience)" sample with sample summaries) and through the tests. Add a README known-limit line: the Experience listing has no price filter.
- [ ] **Step 5: Commit** `feat: catalog listing for installs without the storefront`.

---

### Task 15: Resolved content cards in blocks

**Files:**
- Modify:
  - `views/helse/components/content_card.html.twig` (a `mode` param: `kind` default, `resolved`);
  - `components/card.html.twig` (CTA tone `outline`, unlinked footer);
  - the block callers listed in inventory C4 (`card_grid`, `hero_collection`, `collection/cards_two_columns`, `schedule/default`, `carousel/default`, `blocks/embed`, `embed/_card`), each passing `mode: 'resolved'`;
  - `tests/e2e/pages.mjs` (home limit).
- Test: `tests/php/Templates/ResolvedCardTest.php`, existing block tests

**Interfaces:**
- `mode: 'resolved'` follows headless `ResolvedContentCard` (inventory C4):
  - title: the content name;
  - eyebrow: `sectionEyebrow.<identifier>` (add any key headless `lib/i18n/en.ts` has and Helse lacks, in all 10 catalogues), else the humanised identifier;
  - accent defaults to `ink`;
  - avatar only for `person`;
  - snippet: the first `ibexa_text`, else `ibexa_richtext`, at 200 characters (the existing `first_snippet` macro);
  - meta: date only, from `date`, `publish_date`, `posted_on`, then any date field, formatted `format_date('medium')`;
  - footer: linked → `card-cta` `landing.explore` (sm on rail); unlinked → `landing.unavailable` muted, with no anchor.
- Card, line and widget views keep `kind` mode (no change).

- [ ] **Step 1: Write failing tests:**
  - an article in resolved mode → full name (not `short_title`), date meta only, and the `landing.explore` CTA;
  - a person → avatar plus name;
  - unlinked → `landing.unavailable` and no `<a`;
  - `card_grid` passes `mode: 'resolved'`.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.** Update the Phase 3 block tests whose expectations change, with the reason in the commit body.
- [ ] **Step 4: Run, expect PASS.** Run `npm run test:parity -- --grep home`. Lower `home.maxRatio.main` to the measured worst plus 0.01, and to the default 0.03 if it fits. Record the numbers.
- [ ] **Step 5: Commit** `feat: blocks render headless-style resolved content cards`.

---

### Task 16: Translation-aware language switcher

**Files:**
- Create: `src/lib/Twig/LanguageSwitcherExtension.php`
- Modify: `views/helse/layout/header.html.twig`, `views/helse/parts/language_switcher.html.twig`, `config/services.yaml`, `tests/e2e/smoke.spec.mjs` (drop the switcher-404 tolerance)
- Test: `tests/php/Twig/LanguageSwitcherExtensionTest.php`, `tests/php/Templates/LanguageSwitcherTest.php`, `HeaderTest`

**Interfaces:**
- `helse_language_links(?Location $location): list<array{siteaccess: string, language: string, name: string, href: string, active: bool}>`:
  - one entry per `TranslationHelper::getAvailableLanguages()`;
  - `href` is `ibexa_path(location, {language})` when the content has that translation (`ContentInfo` / `VersionInfo::getLanguageCodes()`), else the target siteaccess root (`/<sa>/`), as headless does: never a dead link;
  - without a location (controller pages), the target siteaccess root;
  - `name` comes from `base_language_switcher.name` when configured (prototype-base's setting), else the language name.
- The header passes the current `location` when defined. `parts/language_switcher.html.twig` reads the new list (same markup and classes).

  Reason for not using prototype-base: its link reuses the current path (inventory C5). A comment names the upstream fix.

- [ ] **Step 1: Write failing tests:**
  - a location translated into fre-FR and eng-GB on siteaccesses en, fr, de → en and fr link to their aliases, and de links to `/de/`;
  - no location → three roots;
  - the active entry has `aria-current`.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run, expect PASS.** On v6d, on `/fr/about-us/nos-mission` the EN link resolves to the English alias (200) and DE either resolves or goes to `/de/`. Run `npx playwright test --project=smoke`: no switcher 404 is left.
- [ ] **Step 5: Commit** `fix: language switcher links to each translation's own url`.

---

### Task 17: R10 and the polish backlog

**Files:**
- Modify:
  - `views/helse/_fallback/{block,any}.html.twig`;
  - `scss/components/_button.scss`, `base/_motion.scss`, `base/_prose.scss`, `components/_fallback.scss`, `components/_header.scss`;
  - `config/dist/routes.yaml`;
  - `tests/e2e/support/global-setup.mjs`;
  - `views/helse_commerce/storefront/component/image_placeholder.svg.twig`;
  - `views/helse_commerce/storefront/order/list.html.twig`, `detail.html.twig`;
  - `js/modules/saved-list.js`;
  - `views/helse/product_catalog/richtext/embed/product_inline.html.twig`.
- Test: `FallbackTemplatesTest`, `stylelint`, `OrdersTest`, `saved-list.test.mjs`, `CardTest`

**Interfaces:**
- Consumes `helse_is_editorial()` (Task 1).
- Polish items, each with its test:
  1. **Ghost button dark hover.** Use a semantic token that is remapped in dark (a `--surface-highlight`-based hover), not `--brand-50`.
  2. **Raw values.** Move the raw `rgb()`/em/rem values in `_motion`, `_prose`, `_fallback` and `_header` into tokens. Relative em in `_prose` stays only where it scales with the font. Stylelint passes with no new disables.
  3. **Styleguide route.** Restrict it to Helse siteaccesses (`siteaccess_group_whitelist: [site_group]`, plus a controller guard returning 404 when the design has no Helse theme).
  4. **Variables restore.** `global-setup` fails loudly when `HELSE_V6D_DIR` is unset and the teal project is selected.
  5. **Placeholder colours.** `image_placeholder.svg` uses `currentColor` and CSS custom properties, not hex.
  6. **Order list labels.** The anonymous order list uses a sign-in heading key (`order.signInTitle`); the VAT rate uses a translated `order.vatRate` with `%rate%`.
  7. **CSV formula injection.** The saved-list CSV prefixes cells starting with `=`, `+`, `-` or `@` with `'`; remove the invisible BOM character from the source (emit it as `﻿`).
  8. **Inline embed link.** `product_inline` links through `summary.content`, so a variant code renders linked.

- [ ] **Step 1: Write failing tests:**
  - `_fallback/block` and `_fallback/any` render `''` (trimmed) when not editorial and the label when editorial;
  - one test per polish item as listed.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run, expect PASS** (`vendor/bin/phpunit`, `npm test`, `npm run lint:scss`). On v6d, an anonymous page with an unknown block type shows no label, and the same page in Page Builder preview shows it.
- [ ] **Step 5: Commit** `fix: hide unsupported-block notes from visitors; polish backlog`.

---

### Task 18: Rebrand dry run, styleguide, e2e sweep, gate, docs and final handoff

**Files:**
- Modify:
  - `views/helse/styleguide/index.html.twig`, `StyleguideController.php`;
  - `tests/e2e/{pages.mjs,parity.spec.mjs,smoke.spec.mjs,a11y.spec.mjs,nojs.spec.mjs,playwright.config.mjs}`;
  - `docs/coverage-matrix.md`, `docs/dev-environment.md`, `README.md`, `src/bundle/Resources/views/themes/README.md`, `docs/translations-needing-review.md`, `THIRD_PARTY.md` (check only).
- Create: `tests/e2e/{accounts,portal}.spec.mjs`, `docs/superpowers/handoff/<date>-phase-5-handoff.md`

**Interfaces:**
- Styleguide sections:
  - "Accounts": the auth card idle and with an error, the password field, flashes of each tone, a settings list;
  - "Portal": the menu, dashboard tiles, the members table with actions, an address card, the orders block with sample rows;
  - "Catalog (Experience)": Task 14 with sample summaries;
  - "Variants": three swatches showing the color-variant surfaces.

  `StyleguideTest` checks the section ids.
- `accounts.spec.mjs` (project `accounts`, 1 worker):
  1. a wrong password on `/en/login` → an error, username kept;
  2. `$HELSE_E2E_CUSTOMER` signs in on `/site/login` → signed-in header;
  3. forgot password for an unknown e-mail and for the customer's e-mail → the success page;
  4. `/en/user/reset-password/abc` → the invalid-link page;
  5. signed in, change-password and settings pages render (no submit).
- `portal.spec.mjs`:
  1. the portal admin signs in on `/corporate/login` → customer center;
  2. members, address book, my profile and past orders answer 200 with Helse chrome and no `data-fallback-template`;
  3. the portal buyer sees no member action buttons.
  Tests skip with a message when the env vars are missing.
- `smoke.spec.mjs`:
  - the crawl starts also at `/site/`, `/sf-light/`, `/sf-dark/` and `/sf-color/`;
  - it visits the auth URLs of Review Focus 2;
  - it fails on any `data-fallback-template` whose name is not under `_fallback/full|card|line|embed`.
- `a11y.spec.mjs` adds `/en/login` (with an error), `/en/register`, `/en/user/forgot-password`, the portal customer center and members (signed in), and the home page of each SF site. Each runs in light, dark and teal.
- `nojs.spec.mjs` adds: the login form posts and shows the error; the password field is a plain input; the Experience listing filter (styleguide sample) submits.
- `parity.spec.mjs` / `pages.mjs`: the full sweep at the current limits. Raise a limit only with a measured, named cause.

- [ ] **Step 1: Rebrand dry run.** Follow the README's "Rebrand for a prospect" steps literally on v6d:
  - copy the teal generator file;
  - add a throwaway prospect theme `templates/themes/prospect/` with a logo override and a font swap (an OFL font already in `node_modules/@fontsource-variable/*`, not committed);
  - set `ibexa.design_helse.prospect_themes: [prospect]`;
  - rebuild, clear the cache and check `/en/`, `/site/login`, `/corporate/login` and `/sf-color/`.

  Fix the README wherever a step is wrong or missing. Then restore v6d (remove the theme and the parameter; Helse variables file).
- [ ] **Step 2: Styleguide** sections and test.
- [ ] **Step 3: e2e.** Implement the changes above, start the headless app as `docs/dev-environment.md` says, and run `HELSE_V6D_DIR=/Users/kamil/Work/PoC/v6d npm run test:e2e` with every login exported for the run only. Fix failures in the owning templates.
- [ ] **Step 4: Gate.** On v6d:
  - `helse:check:templates --siteaccess=en,site,corporate --strict --except='dashboard*'` → exit 0;
  - the same for each SF public access;
  - `helse:check:templates --siteaccess=en,site,corporate --report=docs/coverage-matrix.md` → exit 0 (no `missing`, no `bundle`).
- [ ] **Step 5: Docs.**
  - README:
    - status row 5 done;
    - "Assign the design" covers `portal` and SF (how the pass wins; `redefined_designs`; `front_groups`);
    - known limits: Experience listing without a price filter, address JS without the storefront, CSRF and ESI, `/customer-portal/register` 403 upstream, invitation pages are bundle paths;
    - shipped configuration: the user settings paths.
  - Themes README: an "Accounts" and a "Portal" section (theme placement, the auth kit, the portal hook contract and the JS decision, the variant themes).
  - `dev-environment.md`: the portal env vars and the SF public accesses.
  - `translations-needing-review.md`: every new key.
  - Check `THIRD_PARTY.md` still lists every bundled asset.
- [ ] **Step 6: Full verification.** Run, and paste the outputs into the handoff:
  - `vendor/bin/phpunit`, `npm test`, `npm run lint:scss`;
  - on v6d: `helse:check:translations`, `helse:lint:raw-text`, and the gate runs;
  - the e2e run with per-project counts and the per-page parity table.
- [ ] **Step 7: Final handoff** in the Phase 4 handoff's shape:
  - what was delivered and what was fixed along the way;
  - v6d state (the registered user, the invitation, the SF site ids, anything created);
  - rulings with their costs;
  - upstream findings (Phase 4's list updated, plus `/customer-portal/register` 403, from-invite 500, the `ui/mail` dependency of `@IbexaUser` mails, the macOS case match, the missing `reset_password/success` / `storefront/user_settings_*` / `customer_portal/account/settings/*` templates, `debug:config ibexa_design_engine` crashing in prod);
  - the remaining backlog;
  - "Before 1.0" (the open product decisions).
- [ ] **Step 8: Commit** `test: phase 5 accounts and portal flows, full sweep; styleguide, docs and final handoff`.
