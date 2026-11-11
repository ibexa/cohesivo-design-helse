# design-helse — Phase 5 handoff (the last phase)

Date: 2026-10-28 · Branch: `phase-5-accounts-portal-ship` (from `main` bdcdbd1; 18 tasks, each reviewed, with controller rulings P1–P5; Task 18 is the rebrand dry run, the styleguide sections, the e2e sweep, the gate, the docs and this handoff)

## Read first
- Spec (binding): `docs/superpowers/specs/2026-10-23-design-helse-design.md`
- Phase 5 inventory: `docs/dev/phase-5-inventory.md` (auth pages and their parameters, the portal pages and hooks, the logins, Site Factory, R10, the language switcher); Phase 4 handoff: `docs/superpowers/handoff/2026-10-27-phase-4-handoff.md`
- Coverage: `docs/coverage-matrix.md` (regenerated in Task 18 with `helse:check:templates --siteaccesses=en,site,corporate --report=docs/coverage-matrix.md`, one section per siteaccess)
- Partner docs: `README.md` (status, "The customer portal and Site Factory", shipped configuration, the Phase 5 gate, the rebrand steps as corrected by the dry run, known limits), `src/bundle/Resources/views/themes/README.md` (new "Accounts" section, the portal's theme placement, the variant themes), `docs/dev-environment.md` (the portal logins, the `accounts` and `portal` e2e projects, the Site Factory public accesses)
- SDD ledger: `.superpowers/sdd/2026-10-27-design-helse-phase-5-accounts-portal-ship/progress.md` — **not committed** (git-ignored); every ruling it holds is repeated under "Rulings" below
- Strings awaiting native review: `docs/translations-needing-review.md`

## What Phase 5 delivered
- **Design lists (T1).** `DesignListPass` rewrites the `portal` and the three `site_factory_design_*` lists from the final `helse` list after all configuration is merged (`ibexa.design_helse.redefined_designs` keeps a project's own list); the front groups (`ibexa.design_helse.front_groups`: corporate and the three Site Factory groups) get the shipped `site_group` configuration prepended and Helse's view defaults merged key by key (`FrontGroupDefaultsPass`); `helse_is_portal()`, `helse_is_editorial()`.
- **Gate (T2).** `helse:check:templates` collects the user page parameters, `user_invitation.templates.*` (`library`) and the portal pages (`portal.<template>` rows); `--siteaccesses=a,b,c` runs one subprocess per siteaccess and merges the sections and exit codes (Ruling P4).
- **Early fixes (T3).** One product type label (`ProductTypeLabel`) and one original price (`OriginalPrice`); `helse_has_wishlist()` requires the storefront.
- **Auth kit and login (T4), registration (T5), passwords and the mail base (T6), user settings (T7).** `user/auth_layout`, `components/{auth_card,password_field,flashes}`, `password-toggle.js`; the login pages of `en`/`site` and the portal, the error from Symfony's `security` catalogue with the username kept; registration and its confirmation on `form/content_form_fields.html.twig` (address with the storefront script only when installed); forgot, reset and change password with their success and invalid-link pages; `ui/mail/base_mail_template` and its components; the settings list and form (`helse_setting_value()` shows a dash where a definition cannot show its value).
- **Portal (T8–T12).** The frame (`customer_portal/layout`, `layout_with_menu`, `edit_layout`, the menu), the portal JS decision (Helse's `portal-actions.js`; corporate-account's common JS needs admin-ui), `tests/fixtures/portal-hooks.json` and `PortalHookContractTest` (`PENDING` empty); the customer center, profile and its edit, contact, landing page, the sales rep block, the portal change-password and settings pages (Ruling P1); members and invitations with `<dialog>` confirmations; the address book, the address forms and the business application; past and pending orders and the Page Builder `orders` block.
- **Site Factory variants (T13).** `helse_variant_dark` and `helse_variant_color` (one partial each, `layout/design_variant.html.twig`), the theme order stored choice → `data-default-theme` → `prefers-color-scheme` in the no-FOUC script and `theme-toggle.js`, the color tokens in `tokens/_variants.scss` (AA checked on the tinted surfaces for the Helse and teal palettes).
- **Experience catalog (T14).** `ExperienceCatalogController` on the catalog root of an install without the storefront: type and in-stock filters (GET form), 12 a page by name.
- **Resolved cards (T15).** `content_card` `mode: 'resolved'` for block contexts; the double headline line height (home `main` limit 0.16 → 0.103).
- **Language switcher (T16).** `helse_language_links()`: each translation's own URL, `hreflang` as a BCP 47 tag.
- **R10 and polish (T17).** The `block` and `any` fallbacks render nothing outside an editorial context; the polish backlog.
- **Task 18.** The rebrand dry run (README corrected, the `layout/head_extra.html.twig` extension point); the styleguide's Accounts, Portal, Catalog (Experience) and Variants sections; `accounts.spec.mjs` and `portal.spec.mjs` (projects `accounts`, `portal`), smoke from `/site/` and the three Site Factory homes and the auth pages with the stricter fallback rule, a11y on the auth pages, the portal and the Site Factory homes, three no-JS checks; the Helse forgot-password mail and settings paths set per Helse group (`UserTemplatesPass`, fix round 1); the stock field-type libraries classified `library`; the gate at exit 0 everywhere; the docs; this handoff.

## Fixed along the way (Task 18)
- **No `bundle` row left: the forgot-password mail.** On `en`, `site` and every Site Factory site `user_forgot_password.templates.mail` was the stock default `@IbexaUser/forgot_password/mail/forgot_user_password.html.twig`, a bundle path (the gate's only `bundle` row). The portal's Helse mail moved to `user/forgot_password/mail.html.twig` (the portal's now extends it). Fix round 1 replaced the first approach (a default-scope parameter in `design_helse.yaml`, which would have reached siteaccesses of other designs, and would have made their forgot-password POST fail on a template their design lacks): the new compiler pass `UserTemplatesPass` sets this parameter and the two settings paths (until then default-scope too, Task 7) for `site_group` and the configured front groups only. A group that sets its own value keeps it (corporate). A siteaccess that gets a value from another of its groups keeps it (the storefront group's settings list on `site`; Cohesivo takes the first group with a value, so a `site_group` value would have shadowed it); the group's other siteaccesses get Helse's at their own scope. The settings form's view, whose default rule reads the default scope only, gets a `user_settings_update_view` `full.default` rule per Helse group, extending Task 9's corporate rule (`prependSettingsUpdateViews`). The default scope is stock again on v6d. Tests: `UserTemplatesPassTest` (six cases, a group of another design gets nothing), `IbexaDesignHelseExtensionTest::testTheSettingsUpdateViewRuleGoesToHelseGroupsOnly`, `DistConfigTest::testNoHelseTemplateIsSetAtTheDefaultScope`, `PasswordPagesTest::testTheHelseMailsRenderTheResetLinkInHelseWords` (site and portal). Live: `en`, `site`, `corporate` and the color site resolve the expected list, update and mail templates; the update view is Helse's on `en` and the Site Factory sites, the storefront's on `site`, the portal's on `corporate`.
- **Stock field-type libraries are `library` (fix round 1).** The first gate run excluded `field_templates.*` from `--strict`, which also hid Helse's own field template rows (`fields/ibexa_form_field`, `fields/content_fields`). `CheckTemplatesCommand::STOCK_FIELD_LIBRARIES` now classifies the seven other-bundle field-type libraries a stock theme answers as `library`, by source (`field_templates.*`) and template; any other stock field template stays `stock` (`CheckTemplatesCommandTest::testAStockFieldTypeLibraryIsLibraryButHelsesOwnFieldTemplateStaysHelse`, RED then GREEN). The strict gate excludes `dashboard*` and `richtext.custom_tag.seenthis` only.
- **Buyer test (fix round 1).** `portal.spec.mjs`'s buyer test accepted any status below 500; on v6d a Company Buyer gets the members page (200, the table of members), which the test now asserts along with the absent actions.
- **Back-office row on the portal.** `content_view.ezplatform_form_builder_content_name` (Form Builder's view for a form's name in the submission list) is `library` "however it resolves", the command's comment said, but only `bundle`/`missing` were reclassified; on `corporate`, whose design lists the `admin` theme, it was `stock` and failed `--strict`. `CheckTemplatesCommand` now reclassifies `stock` too (`CheckTemplatesCommandTest::testFormBuilderContentNameIsLibraryWhenTheAdminThemeAnswersIt`, RED then GREEN).
- **Footer links to 404 on the portal.** Smoke from `/corporate/login` found `/corporate/privacy-policy` and `/corporate/terms-and-conditions` (404): the portal's tree root has no `project_information` item, so the footer fell back to prototype-base's default paths, which exist in no demo tree. New `helse_path_resolves()` (`ProjectInformationExtension`): a configured path is linked only when it is a URL alias inside the siteaccess' tree (absolute URLs are not checked). Tests: `ProjectInformationExtensionTest` (two cases), `FooterAndBreadcrumbsTest::testAConfiguredLegalPathThatLeadsNowhereIsLeftOut`. `en` and `site` keep their three relation links.
- **Rebrand: a prospect stylesheet had nowhere to go.** README step 3 said "in a prospect theme stylesheet", but a theme holds templates only and the pagelayout had no extension point in `<head>`. New `layout/head_extra.html.twig` (empty in Helse), included after the Helse stylesheet outside every block (`PagelayoutTest`: two tests). The README now says where the font files and the stylesheet go and what the theme overrides.
- **Empty language switcher (Task 16 regression).** Every switcher link had no text (axe `link-name`, serious, on every a11y target): prototype-base defines `base_language_switcher.name: ~` at the default scope, so `hasParameter()` is always true and the null value became an empty name. `LanguageSwitcherExtension::name()` now falls back to the siteaccess name for a null or empty value (`LanguageSwitcherExtensionTest::testAnUnsetSwitcherNameFallsBackToTheSiteaccessName`, RED then GREEN). Parity did not catch it: the header diff stayed under its threshold.
- **Login error contrast.** The form-level error (`.helse-form__error--form`: the login error, the styleguide's error card) printed `--danger-500` on `--danger-100`, 4.3:1 in light (axe, serious). The text is now `--foreground`, as a danger notice's; the border and the fill keep the tone (`polish.test.mjs`).
- **Parity settle timeout.** The home page timed out about one run in eight in `settle()`, waiting for an image that never loaded under four parallel workers. Pending lazy images are switched to eager, and each image wait is capped at 20 s, so a missing image shows as a diff rather than a timeout (16 home runs green after the change; no limit changed).
- **Undefined token.** `_settings.scss` used `--leading-h4`, which no token defines (carried from Task 9); now `--leading-h3`, as the other `--text-h4` titles.
- **Auth card on a page with several cards.** `components/auth_card.html.twig` takes `heading_level` and `title_id` (defaults h1, `auth-card-title`), so the styleguide's two cards keep the page's single h1 and unique ids (`AuthPagesTest`).
- **Experience filter form shared.** The listing's filter form is `product_catalog/_filters.html.twig`, included by the listing and the styleguide (`ExperienceCatalogTest` unchanged and green; `StyleguideTest` covers the styleguide's copy).
- **Commerce styleguide test boundary.** `StyleguideTest::testCommerceSectionIsOnThePage` matched up to the last `</section>` of the page, which would have counted the new sections' product cards; it now stops at the Accounts section.

## Final review fixes
The whole-branch review (bdcdbd1..ef3b3e0) found two important issues, five minors and three promoted deferred minors. Each fix was test-first (RED, then GREEN); the full evidence is in the SDD folder's `final-fix-report.md` (not committed).
- **Front groups lost core view defaults (important).** A group scope replaces the default scope's `content_view_defaults`, so the corporate group and the Site Factory groups had only `full`, `line`, `embed`, `embed-inline` and lost `text_linked`, `asset_image` and `content_query_field` (a regression for Site Factory against Phase 4). `FrontGroupDefaultsPass` now adds every key of the `site_group` hash the group lacks (`$merged += $helse`), keeping the group's own keys. Tests: `FrontGroupDefaultsPassTest::testCreatesTheHashWhenTheGroupHasNone` (all source keys), `…::testACorporateLikeHashKeepsItsKeysAndGainsTheMissingViewTypes`, `…::testBothPassesKeepEveryViewTypeOfTheSourceHash` (`FrontGroupDefaultsPass` then `UserTemplatesPass`). Gate: the three rows are now on `corporate` and every Site Factory access as on `en` (`library` 15 → 18; see Gate).
- **Flashes in cacheable HTML (important).** The pagelayout read and printed the flash bag on every page, content views included. It no longer reads it (ruling below); `user/auth_layout`, `customer_portal/layout` (so every portal page) and the storefront `account_layout` (orders, shopping lists, the storefront settings and password pages) each read the bag once, only with a session, and render `components/flashes`. `commerce_foot` keeps `data-notifications="[]"`. The shopping-list add page's own `app.flashes('success')` loop, dead since the pagelayout emptied the bag first, is gone (the frame shows that flash). Tests: `PagelayoutTest::testThePagelayoutPrintsNoFlashAndTheStorefrontScriptGetsNone`, `…PrintsNoFlashWithoutTheStorefront`, `…NeverReadsTheFlashBag`; new `FlashFramesTest` (four frames: a flash renders once inside `<main>` above the page, the bag is read once, never without a session); `ShoppingListTest` (the add page's flash once, from the frame). README known limit added. Live: the settings round-trip shows "User settings 'location' updated." once on `/site/user/settings/list` (account_layout) and `/corporate/user/settings/list` (portal frame), gone after a reload; a content view in the same session has no `.flashes`.
- **Stale mail comment.** `user/forgot_password/mail.html.twig` now says `UserTemplatesPass` sets it per Helse group, never at the default scope.
- **README.** "Upgrading from Phase 4" (`rm -rf var/cache/prod` for the new constructor arguments and passes; copy `routes.yaml` and `design_helse.yaml` again; remove the three interim default-scope user parameters); §front_groups: the prepended `ibexa.system` hash comes from the bundle's dist file, not the project's copy (the view defaults and denied embeds come from the `site_group` parameters, which the copy defines); known limits: the Experience catalog root rule is prepended for `site_group` only.
- **Dark Site Factory design without JavaScript.** `:root[data-default-theme="dark"]:not([data-theme="light"])` joins the explicit-dark selector list of `_dark.scss` (one token block, no new values) and of the four component rules that swap a raw light step in dark (`_richtext`, `_product`, `_theme-toggle`, `_styleguide`). Tests: `tokens.test.mjs` "the dark design is dark without JavaScript…" and "every explicit-dark component rule also selects the dark design…". Live: `/sf-dark/` with JavaScript off and the OS light has the dark page (`rgb(8, 26, 43)`), as with JavaScript; a stored light choice still gives light.
- **T4: the password toggle** keeps the constant label "Show password" (`auth.showPassword`) and carries the state in `aria-pressed` only; `auth.hidePassword` is removed from the 10 catalogues and the review doc. Tests: `password-toggle.test.mjs` (label constant over two clicks; a hide label on the markup is ignored), `AuthPagesTest` (no `data-hide-label`). Live on `/en/login`.
- **T11: address-book delete confirmation.** The per-card Delete and "Delete selected" forms are `data-helse="portal-confirm"`: `portal-actions.js` holds the submit, fills `#address-delete-dialog`'s title from the form's `data-confirm-title` and opens it; the dialog's confirm button posts the held stock `delete_address_form` (`form.submit()`), Cancel and Esc drop it. Without JavaScript (or without the dialog) the forms post at once. New keys `address.delete.confirmOne`, `address.delete.confirmSelected`, `address.delete.confirmNote` in the 10 catalogues and the review doc; the confirm button reuses `address.delete`. Tests: five jsdom cases in `portal-actions.test.mjs`, `PortalAddressesTest::testBothDeletesAskForConfirmationAndStillPostTheStockForms` and `…WithoutShippingAddressesThereIsNoDeleteDialog`. Live: the dialog opened and was cancelled (button and Esc) for a card and for "Delete selected"; no address was deleted.
- **T9: dashboard total tile.** Hidden when `latest_orders` is empty, even with a non-null zero `OrdersSum`, so "no orders, no tiles" holds. Test: `PortalDashboardTest::testNoOrdersWithAZeroSumShowNoTotalTile`. Live: the demo company's customer center (no paid or confirmed orders) shows no tiles.

## Rebrand dry run (Step 1, on v6d)
Followed README "Rebrand for a prospect" literally, then restored. Prospect theme `templates/themes/prospect/` with `components/logo.html.twig` (a text logo) and, after the fix, `layout/head_extra.html.twig` linking `public/prospect/prospect.css` (`@font-face` "Prospect Sans" from `@fontsource-variable/fraunces/files/fraunces-latin-wght-normal.woff2`, copied to `public/prospect/`, not committed; `--font-sans` and `--font-serif` set to it); `public/variables.scss` = `tests/e2e/fixtures/teal-variables.scss`; `ibexa.design_helse.prospect_themes: [prospect]` in `config/services.yaml`; `translations/helse.en.xlf` with `logo.title`/`logo.alt`.
- Result (scripted Chrome): `/en/`, `/site/login`, `/corporate/login`, `/sf-color/` all 200, the prospect logo twice (header, footer), "Prospect Sans" loaded and on `body`, the teal brand (`--brand-600` = `color-mix(in oklch, #288790 87%, black)`, primary button `rgb(40, 135, 144)`), `/sf-color/` still `data-helse-variant="color"` with its tinted background, no page error. Design lists: `helse`, `portal` and the three Site Factory lists all had `prospect` in front (the variant themes first). The project translation changed `logo.title` for `en` only; `de` kept "Helse".
- README fixes: (1) step 3 had no way to load a stylesheet → the `head_extra` extension point and concrete instructions; (2) step 4 named only `logo.alt`/`logo.title` → the nine brand-bearing keys, per locale, and the mail wordmark colour; (3) steps 5 and "Assign the design" said `debug:config ibexa_design_engine design_list`, which exits 1 in prod (checked) → `debug:container --parameter=ibexa.design.list --env=prod`; (4) step 5 did not say that the `portal` and Site Factory lists get the prospect theme too; (5) step 6 "clear the cache" → delete `var/cache/<env>/` after adding or removing a theme directory, and which pages to check; (6) step 1 now names the teal fixture and `--env=prod`; (7) an undo paragraph.
- Restore: theme directory, `public/prospect/`, the project translation and the parameter removed, `docs/dev/helse-variables.scss` copied back to `public/variables.scss`, `var/cache/prod` deleted and rebuilt, assets rebuilt. Verified: `git status --short` of v6d identical to before the run, `md5` of `public/variables.scss` and `config/services.yaml` identical, `ibexa.design.list` `helse` = `[helse_commerce, helse, storefront, standard]`, no "prospect" in `/en/`, `/site/login`, `/corporate/login`, `/sf-color/`.

## State on the dev instance (v6d)
- http://127.0.0.1:8000, `APP_ENV=prod`. `config/packages/prototype_design_helse.yaml` was refreshed from the package (it no longer sets any default-scope parameter; the user pages are set by `UserTemplatesPass`); `public/variables.scss` is the Helse file; assets rebuilt with `configName=ibexa yarn ibexa:dev`; cache rebuilt.
- **Registered user:** none. No `phase5-register` user was created: v6d's Anonymous role lacks `content/create`, so every registration field renders disabled (stock too); the confirmation page and live error placement are covered by tests only (Task 5 ruling).
- **Invitation:** the invitation Task 10 sent (`phase5-invite@helse.test`) was deleted again from `ibexa_user_invitation`; the table is as before Phase 5.
- **Site Factory sites:** ids 1 Site Light (`/sf-light`, public access `4a06c1a6487374434bebab572f86d38dd94db2a2`, tree root 489), 2 Site Dark (`/sf-dark`, `783ab5daaa1cd7ae723c1fb04838d96dcf6bee31`, 491), 3 Site Color (`/sf-color`, `e90ca87f9fa857626dd178a2787dc7f8b4376480`, 493), created and fixed (host `127.0.0.1`, paths without a slash) by the user in the back office. Deleting a site in the back office undoes it. No v6d YAML was changed for Site Factory.
- **Reset tokens:** the e2e forgot-password test for the customer's e-mail stores a reset token each run (`MAILER_DSN=null://null`, so no mail leaves the instance), as any visitor's request does.
- **Carts and wish list:** as Phase 4 describes (each guest flow leaves an anonymous cart; the customer's default wish list stays, empty).
- **Not changed:** the routes copy (`config/routes/prototype_design_helse.yaml`) predates the styleguide route's `siteaccess_group_whitelist` and was left as found; no vendor patch, no composer, no migration, no role or policy change.
- Headless app: started for the e2e run on :5173 and stopped afterwards.
- **Worker stalls.** Twice, right after `cache:clear --env=prod`, smoke's four parallel crawl workers left every PHP worker of the local server waiting for about 16 minutes (ordinary pages that answer in under a second alone); a run on a warm cache took a minute. Cause not found; warm the cache with sequential requests before a run (`docs/dev-environment.md`, known instance issues).

## Rulings
The SDD ledger is not committed, so every Phase 5 ruling is repeated here, each with its cost if wrong.

**Controller (process)**
- **P1.** The portal's `customer_portal/account/change_password/index.html.twig` and `customer_portal/account/settings/{list,update}.html.twig` were built in Task 9, after the portal frame, not in Tasks 6/7. Cost: two templates landed three tasks later; none of T6–T8's tests needed them.
- **P2.** Live checks are scripted Playwright runs with `channel: 'chrome'`; demo and portal logins are read at runtime from the vendor migrations and exported only for the run. Cost: none beyond Phase 4's practice.
- **P3.** `embed.non_portal_page` and `full.non_portal_page` belonged to Task 8 (the portal frame), so the gate ends with no `bundle` row. Cost: one more template in T8.
- **P4.** The multi-siteaccess gate is `--siteaccesses=en,site,corporate` (each a subprocess); Cohesivo's `--siteaccess` keeps one name. Cost: docs and later tasks say `--siteaccesses` for lists.
- **P5 (lifted).** While the Site Factory sites did not exist, their smoke, a11y and gate entries were to skip; the user created and fixed the sites, and Task 18 ran all three for real. Cost: none now.

**Tasks**
- **T1: `redefined_designs`** lists the designs Helse rewrites (default all four); a project keeps its own list by leaving a name out. Cost: a rename of the parameter's meaning in the README.
- **T4: flashes print messages as stored** (no `|trans`): Cohesivo's notification handler translates before the flash bag. Cost: an untranslated third-party flash, as with the old toasts.
- **T5: no live registration.** v6d's Anonymous role lacks `content/create`; granting it is a security-relevant role change. Cost: the confirmation page and live error placement are verified by tests only.
- **T6: the mail `from` block stays empty**: admin-ui's stock base declares it empty and a value would override the configured sender. Cost: one block to fill.
- **T7: settings paths were parameters at the default scope** — **superseded in Task 18 fix round 1** (controller ruling: Helse-only template paths never sit at the default scope). They, and the forgot-password mail, are set per Helse group by `UserTemplatesPass`, with a `user_settings_update_view` rule per Helse group. Cost if wrong: a project siteaccess in `site_group` or a front group that wants the stock settings pages sets its own value at its siteaccess or group scope; a project group outside those gets the stock pages, never Helse's.
- **T8: "Set as default" is a per-card stock POST form** (`company_update_default_shipping_address`), working without JS. Cost: one more click than a radio that submits itself.
- **T12: the orders block reads the stock column id `total_value`** (the brief said `total`). Cost: none (unknown ids are skipped).
- **T13: the color variant tints `--background` and `--surface-muted` only**; cards (`--surface`) and `--surface-highlight` stay untinted, keeping the elevation order. Cost: two more token lines and a contrast re-check.
- **T14: catalog pills are native checkboxes with `filter-pill--active`, no `aria-pressed`** (invalid on checkboxes). Cost: none for a11y.
- **T15: the double-headline line-height fix was folded into Task 15** (36.96px → headless 34.72px), the measured cause of most of the home gap. Cost: one SCSS line touching Phase 3 blocks.
- **T16: the switcher's fallback name is the siteaccess label** (EN/FR/DE), as before and as headless. Cost: one line.

**Final review (controller rulings)**
- **Flashes render only in controller-page frames, never in the pagelayout.** The pagelayout also frames content views, which a shared cache may store, and a flash is one visitor's. The frames are `user/auth_layout`, `customer_portal/layout` and the storefront `account_layout`; each reads the bag once (`app.request.hasPreviousSession() ? app.flashes : []`). Cost: a flash added before a redirect to a content view, or to a controller page outside these frames, is not shown by Helse (the cart is not affected: it reads its own typed flashes, which the quick order, reorder and checkout redirects use); a project that needs one renders `components/flashes` in its own frame (README known limit).
- **T9: the dashboard total tile follows the orders**, not the sum. Cost: a company whose sum is non-zero while its latest-orders list is empty (none paid or confirmed) sees no total.
- **T11: one generic confirm contract** (`data-helse="portal-confirm"`, `data-confirm-dialog`, `data-confirm-title`, `[data-helse="portal-confirm-submit"]`) rather than address-specific code. Cost: none beyond three attributes per form.

**Plan rulings (from the plan's constraints, unchanged)**: R10 (block/any fallbacks silent outside an editorial context; cost: a visitor sees a gap, not a label), CSRF without ESI (pages private without an ESI-capable cache; cost: as stock), anonymous `/user/order` (no Helse change; cost: none), portal content pages in the plain Helse chrome (cost: a reader leaves the menu on news), address JS without the storefront (cost: one country's field layout on Experience installs).

**Task 18**
- **Stock field-type libraries are `library` by source and template** (`STOCK_FIELD_LIBRARIES`: address, matrix, taxonomy, customer group, measurement, SEO, DAM preview); the strict gate excludes `dashboard*` and `richtext.custom_tag.seenthis` (the SeenThis connector's own player) only. Cost: a new third-party field template shows as `stock` and fails `--strict` until it is added to the list or styled.
- **The forgot-password mail is Helse's on the Helse groups' siteaccesses** (`UserTemplatesPass`), so its wording is Helse's `password.mail.*` instead of `ibexa_forgot_password`. Cost: a project that wants the stock wording sets the parameter at its group or siteaccess scope.
- **Legal links need a URL alias inside the tree.** A configured path that is a Symfony route, not an alias, is not linked. Cost: a partner with a route-based privacy page loses its footer link (use an absolute URL or a content relation).
- **Smoke allows content fallbacks (`full|card|line|embed`) outside `<main>`** and fails any other fallback anywhere; inside `<main>` every marker still fails. Cost: none today (no marker on v6d).
- **`MAX_URLS` 200 → 300** for seven crawl starts. Cost: about a minute of smoke time.
- **Parity image waits are capped at 20 s** (`settle()`). Cost: a page whose image is slow is compared without it (a diff, not a timeout).

## Upstream findings (Phase 4's list, updated)
1. **Anonymous `GET /<sa>/user/order` answers 200** (storefront `ibexa.storefront.order.list`); Helse prints a sign-in state (Phase 4, unchanged).
2. **Missing stock templates referenced by configuration:** `@ibexadesign/user/reset_password/success`, `@ibexadesign/storefront/user_settings_{list,update}` and `@ibexadesign/customer_portal/account/settings/{list,update}` exist in no package (inventory A2; Helse ships all five); `storefront/quick_order_form_fields` and `recommendation/product_from_catalog` (Phase 4). The `user_settings` and forgot-password mail defaults are `@IbexaUser` bundle paths no design can override.
3. **`personalized` block by bundle path**; **4. the stock checkout layout extends the storefront layout by bundle path**; **5. `?variant=` garbage** → 404/400; **6. the price filter on Legacy search** → 500; **7. personalization untested against a service**; **8. v6d data** (Phase 4, unchanged).
9. **Shopping list "add all to cart" has no CSRF token** (Phase 4, unchanged).
10. **`/<sa>/customer-portal/register` answers 403** for every visitor: the anonymous role cannot load the application's parent location (inventory B3). The application, confirmation and wait pages are tested only.
11. **`/<sa>/from-invite/register/<hash>` answers 500** for an unknown hash (`/en/` and `/corporate/`), before any template runs (Helse error page; inventory A5, B3).
12. **`@IbexaUser` mails depend on `ui/mail/*`**, which exists only in admin-ui's `admin` theme: on a front design without it the stock mail cannot render its `from`/`body` blocks (Helse ships `ui/mail/**`; inventory A6).
13. **macOS case-insensitive match.** Before Phase 5, `/en/login` rendered core's `Security/login` only because macOS matched `security/login` against core's `Security/login` in the `standard` theme map; on Linux it would have been a 404 template (inventory A5; the Task 2 coverage note).
14. **`debug:config ibexa_design_engine` crashes in prod** ("Adding definition to a compiled container is not allowed"); use `debug:container --parameter=ibexa.design.list --env=prod`.
15. **The Site Factory public-access form accepts `host:port` and a leading-slash path** (`HostnameWithOptionalPort`), which `SiteAccessMatcher` can never match (it compares `Request::getHost()`, which has no port, and the first path element, which has no slash); such a site falls through to the default siteaccess.
16. **The portal's billing seed data fails validation on an unchanged save** (GB address without a region, a phone number the validator rejects), so "Save" on the billing form cannot succeed until the data is fixed.
17. **A member can submit their own `role` through the stock my-profile edit form** (the member edit form has a required `role` field; Helse hides it, but the server must refuse a self-change).
18. **The corporate `user_settings.templates.update` parameter is not read by `user_settings_update_view`**, whose default rule resolves the default scope's value; Helse adds a `user_settings_update_view.full.default` rule for the corporate group.
19. **A stale container after constructor changes** (a service gaining an argument) needs `rm -rf var/cache/prod`: `cache:clear` boots the old container first.
20. **prototype-base's default legal paths** (`/privacy-policy`, `/terms-and-conditions`) exist in no demo tree; a siteaccess without a `project_information` item (the portal) linked them as 404s until Helse checked them (Task 18).
21. **Page Builder preview of the R10 label not verified live:** no permitted editor login was available, so the editorial branch (`editorial_mode`, preview, debug) is covered by tests only. Not an upstream defect, an open verification.
22. Still open from Phases 1–4: the `content_view.teaser.default` typo (prototype-design-creamy), banner block `loadContent()` throwing, the stock `user` profile block's public fragment, Qualifio without Engage, v6d `DATABASE_URL`, the anonymous `base.search` redirect.

## Gate (Step 4)
Run on v6d (`APP_ENV=prod`) on 2026-10-28 after the last template change, `cache:clear --env=prod` and `configName=ibexa yarn ibexa:dev`. The Site Factory public accesses are siteaccesses named by their identifiers.

```bash
php bin/console helse:check:templates --siteaccesses=en,site,corporate --strict \
    --except='dashboard*,richtext.custom_tag.seenthis' --env=prod
# exit 0
# en         helse: 193, stock: 0, bundle: 0, library: 19, alias: 47, missing: 0
# site       helse: 196, stock: 0, bundle: 0, library: 19, alias: 47, missing: 0
# corporate  helse: 208, stock: 0, bundle: 0, library: 18, alias: 22, missing: 0

php bin/console helse:check:templates \
    --siteaccesses=4a06c1a6487374434bebab572f86d38dd94db2a2,783ab5daaa1cd7ae723c1fb04838d96dcf6bee31,e90ca87f9fa857626dd178a2787dc7f8b4376480 \
    --strict --except='dashboard*,richtext.custom_tag.seenthis' --env=prod
# exit 0
# sf-light   helse: 190, stock: 0, bundle: 0, library: 18, alias: 40, missing: 0
# sf-dark    helse: 190, stock: 0, bundle: 0, library: 18, alias: 40, missing: 0
# sf-color   helse: 190, stock: 0, bundle: 0, library: 18, alias: 40, missing: 0

php bin/console helse:check:templates --siteaccesses=en,site,corporate --report=docs/coverage-matrix.md --env=prod
# exit 0 (no missing, no bundle)
# en         helse: 193, stock: 1, bundle: 0, library: 19, alias: 47, missing: 0
# site       helse: 196, stock: 1, bundle: 0, library: 19, alias: 47, missing: 0
# corporate  helse: 208, stock: 1, bundle: 0, library: 18, alias: 22, missing: 0
```

(Re-run after the final review fixes.) `library` rose from 15 to 18 on `corporate` and the three Site Factory accesses: `content_view_defaults.{text_linked,asset_image,content_query_field}.default` are back (`FrontGroupDefaultsPass`), with the same templates and status as on `en`. Every other count is unchanged.

(Re-run in fix round 1, after `UserTemplatesPass` and `STOCK_FIELD_LIBRARIES`.) In every strict run the `user_settings.templates.{list,update}`, `user_forgot_password.templates.mail` and Helse's own `field_templates` rows (`fields/ibexa_form_field`, `fields/content_fields`) are `helse` on all six siteaccesses. Before Task 18 each siteaccess had one `bundle` row (the forgot-password mail) and `corporate` a `stock` back-office row; each Site Factory access showed `helse 188, stock 8, bundle 1, library 8, alias 40`. The report's one `stock` row per siteaccess is the SeenThis rich text tag, the strict runs' named exception.

## Step 6 verification
Run on 2026-10-28 from the repository root and on v6d (`APP_ENV=prod`).

| Check | Result |
|---|---|
| `vendor/bin/phpunit` | `OK (1815 tests, 8032 assertions)` (fix round 1; 1808 before it) |
| `npm test` | `tests 289 · pass 289 · fail 0` |
| `npm run lint:scss` | exit 0, no problems |
| `php bin/console helse:check:translations` | `[OK] Every key exists in all locales.` |
| `php bin/console helse:lint:raw-text` | `[OK] No literal UI text in 419 templates.` |
| the gate runs | all three exit 0 (above) |
| `HELSE_V6D_DIR=/Users/kamil/Work/PoC/v6d npm run test:e2e` (logins exported for the run only, headless app on :5173) | **190 passed, 12 skipped, 0 failed** (6.0 min); smoke crawled 300 URLs (389 discovered) from 7 homes and the 8 auth pages |

After fix round 1 (`UserTemplatesPass`, field libraries, buyer test, parity annotation), `--project=accounts --project=portal --project=smoke` ran again: 12 passed, 0 failed; parity `home` and `news*` (12 runs, headless restarted for it) passed.

After the final review fixes: `vendor/bin/phpunit` `OK (1826 tests, 8082 assertions)`; `npm test` 297 pass, 0 fail; `npm run lint:scss` exit 0; `helse:check:translations` OK; `helse:lint:raw-text` OK (419 templates); `--project=accounts --project=portal` 9 passed, `--project=smoke` 3 passed (300 URLs), `--project=nojs` 13 passed, `--project=a11y` on the auth, portal and Site Factory targets 16 passed, 0 failed.

Per project (the skips: parity `form` and `search`, 4 runs each; a11y and teal `search-results`, light and dark — the documented upstream blocks):

| project | passed | skipped | failed |
|---|---:|---:|---:|
| parity | 68 | 8 | 0 |
| smoke | 3 | 0 | 0 |
| nojs | 13 | 0 | 0 |
| commerce | 5 | 0 | 0 |
| accounts | 6 | 0 | 0 |
| portal | 3 | 0 | 0 |
| a11y | 46 | 2 | 0 |
| a11y-teal | 46 | 2 | 0 |

Per-page parity (worst of 390×844 and 1440×900, light and dark), at the current limits (chrome 0.02, `main` 0.03 unless raised in `pages.mjs`: home 0.103, about-us 0.45, blog-post 0.21, careers 0.31, product and product-variants 0.08). No limit was raised in Task 18.

| page | header (max) | footer (max) | main (min–max) |
|---|---:|---:|---:|
| about-us | 0.0000 | 0.0140 | 0.1623–0.4221 |
| article | 0.0000 | 0.0000 | 0.0000–0.0011 |
| blog | 0.0000 | 0.0000 | 0.0020–0.0057 |
| blog-post | 0.0000 | 0.0092 | 0.0989–0.1943 |
| careers | 0.0000 | 0.0024 | 0.2270–0.2943 |
| home | 0.0000 | 0.0061 | 0.0539–0.0925 |
| job-post | 0.0000 | 0.0000 | 0.0047–0.0111 |
| news | 0.0000 | 0.0000 | 0.0015–0.0028 |
| news-article | 0.0000 | 0.0000 | 0.0042–0.0071 |
| not-found | 0.0000 | 0.0000 | 0.0000–0.0008 |
| person | 0.0000 | 0.0000 | 0.0005–0.0012 |
| product | 0.0000 | 0.0033 | 0.0135–0.0593 |
| product-variants | 0.0000 | 0.0072 | 0.0167–0.0762 |
| products | 0.0000 | 0.0000 | 0.0000–0.0003 |
| store | 0.0000 | 0.0000 | 0.0104–0.0196 |
| stores | 0.0000 | 0.0000 | 0.0003–0.0011 |
| team | 0.0000 | 0.0000 | 0.0006–0.0015 |

Earlier runs of Task 18 failed and were fixed (see "Fixed along the way"): run 1, 31 failures (every a11y target: the language switcher's empty link names; one home parity timeout); run 2, 2 failures (the login error's contrast, on `/en/login` and the styleguide); run 3, one home parity timeout; run 4 green. Two smoke runs before that timed out on a server-side worker stall (Concerns).

## Remaining backlog (every `minor (deferred)` of the Phase 5 ledger, grouped, de-duplicated)

### Gate, design lists and front groups
- `FrontGroupDefaultsPass` hard-codes the dist `site_group` source name; its denied-embed values overwrite a group's own (add an intent comment); no test for a missing `ibexa.site_access.groups`. (T1)
- `DesignListPassTest::testRecordsTheRedefinedDefaultWhenUnset` is misnamed and redundant. (T1)
- `FallbackLoader::PAGE_PREFIXES` `storefront/user` has no trailing slash (intent comment); `TemplateReferenceCollector::portal()` special-cases the orders pages (an `ORDERS_TEMPLATES` constant is cleaner). (T2)
- `--siteaccesses`: a failed siteaccess is silently left out of `--report`; duplicate names run twice; the JSON marker goes through the formatter (use `OUTPUT_RAW`). (T2)
- The coverage matrix's old `en` `security.login_template` `bundle` row was a macOS case-insensitive artefact (now `helse`). (T2)

### Tests and test helpers
- `TemplateTestCase`'s `helse_is_editorial` stub (true) needs its comment kept in step with T9/T17 overrides; three ways to fake `app.request` (anonymous class, `FakeRequest::from`, inline). (T1, T4)
- Missing or weak assertions: `PasswordPagesTest` never asserts `_token`; the field-error tests set `error_bubbling=false` (real errors bubble to the root); `RegistrationTest`'s "never translated" assertion cannot fail; `_role_choice_theme` selected/required untested; the address `date_based_publisher` timestamp untested; a weak h1 assertion in the orders tests; `rendersOwningForm` accepts any whole-token mention of the form variable (tighten to `form_*` calls); vacuous contract cases on empty lists; nested `str_replace` in a dashboard test; helper classes at file scope in `PortalAddressesTest`; inline FQCNs (`InputBag`, tests). (T4–T12)
- `DesignVariantTest` relies on per-render environment state; the theme-order logic is duplicated in the no-FOUC script and `theme-toggle.js` without a shared table test. (T13)
- A JS test name, an `assert.ok(win)` no-op and the other Phase 4 test items remain (Phase 4 handoff, "Plumbing, gate and tests").

### Accounts (login, registration, passwords, settings)
- The login error is not linked to the input through `aria-describedby`; fieldset group errors are not referenced either. (T4, T5)
- `flashes`: an empty-type container and `loop.first`/`loop.last` fragility; markup in a flash is escaped. (T4)
- The portal login's class block has an inconsistent leading space; `helse_route_exists` generates a URL per call. (T4)
- The address widget's storefront branch duplicates the storefront `form_fields` block (drift risk); `helse-form__field--invalid` is unstyled and `--group` unused. (T5)
- Dead `userForgotPasswordReasonMigration` global, a breadcrumbs test name without an assertion, loose provider params, a `twig()` helper hack; the mail's dark-mode `<style>` sits in the body, not the head. (T6)
- `list_body`'s `|raw` needs a trusted-output note; `HelseExtension` names "v6d" in a comment. (T7)

### Portal
- `portal-actions.js`: bulk delete binds checkboxes at init (delegate instead); a failed link copy is silent; `edit_layout`'s `submit_name` is unguarded. (T8)
- The menu drops a linked parent with no displayed children; `display: contents` list semantics; a magic `4.5rem` header height; a long README line; stock leaves lack `<title>` text. (T8)
- Dashboard: hidden role select errors invisible and the current role untested; `_billing_address` `is empty` hides a fields-only address, `fields.region` unguarded; `&bull;` placeholders read aloud; an unlabelled `<aside>`. (T9)
- `_role_choice_theme` always emits an empty option on required selects and drops `multiple`/preferred/per-choice attributes; the invite form has a single entry (no add-more). (T10)
- Address book: repeated Edit/Delete/Set-as-default names per card (add the address name in `sr-only`), an empty address title, `display: contents` on a form, a 1.25rem checkbox target; Spanish mixes formal and informal; an unexplained `helse:raw-ok` marker. (T11)
- The orders page drops the stock invoice link (the dashboard keeps it: pick one); about 20 lines of row markup are duplicated between the dashboard and the orders base (a shared partial). (T12)

### Site Factory variants and tokens
- In light color mode `--surface-muted` equals `--surface-highlight` (brand-100), so highlight-on-muted loses its distinction; the 4.502:1 link margin needs a comment at the 70% mix; the inline no-FOUC script against a strict CSP (now a README known limit). (T13)
- The dark skeleton shimmer may darken; single-use fallback/measure tokens grow the global layer; the placeholder SVG's dark mode follows the OS, not the toggle. (T17)

### Catalog, cards and switcher
- `ExperienceCatalogController`: the filter shell is hand-copied from the storefront shell (drift; now one partial on the Helse side). (T14)
- Home `main` stays above 0.03: the hero lead is 5px and the targeting panel 4px taller than headless; one parity flake (home 1440 light, a 2-minute page-load timeout). (T15)
- Inject `LocaleConverterInterface` instead of the concrete service id; a POSIX `@modifier` could stay in `hreflang` (theoretical); test import order. (T16)

### Commerce (from Phase 3–4 code, touched in Phase 5)
- `CartExtension` use order and a stray blank line, a repeated `class_exists(DISCOUNT_STAMP)` guard, `OriginalPrice` returns the first stamp in a loop; the PIM type name now beats a `producttype.*` translation (plan-mandated, flagged). (T3)
- The saved list's CSV guard misses leading tab, carriage return and whitespace-led formulas. (T17)
- The Phase 4 backlog's commerce items not addressed by Task 17 stay as listed in the Phase 4 handoff.

### Styleguide (Task 18)
- The Portal section and the orders block are static copies of the portal markup (as the Commerce section is of the storefront's) and can drift from it; the members table sample has no pagination or search form.

## Before 1.0 (open product decisions)
- **Packagist and Flex recipe.** The package is installed from a path or VCS repository; `ibexa.json` copies the dist files only with Flex. Decide the release channel and whether the recipe should also copy the routes whitelist.
- **CSRF without ESI.** Keep the stock ESI fragment (pages private without an ESI-capable cache) or fetch the token with JavaScript so pages stay public.
- **Anonymous `/user/order`.** Whether Helse should redirect anonymous visitors to the login instead of printing the sign-in state, pending the upstream fix.
- **Upstream fixes to request:** the business registration 403, from-invite 500, the self role change on my profile, the Site Factory public-access validator, the corporate `user_settings_update_view`, the `user_settings`/mail bundle-path defaults, the shopping-list CSRF token.
- **Native review** of every string in `docs/translations-needing-review.md` (Phases 1–5).
- **Editorial verification.** Check the R10 label in the Page Builder preview with an editor login.
- **Parity limits.** Accept the remaining page limits (home 0.103, about-us 0.45, blog-post 0.21, careers 0.31, product 0.08) as design differences or close the measured gaps.
- **Strict CSP.** Whether to give the no-FOUC script a nonce or hash hook.
- **Experience installs.** A price filter for the Experience catalog on Solr/Elasticsearch, and the address script without the storefront.

## How Phase 5 was run
As Phases 2–4: superpowers:writing-plans → superpowers:subagent-driven-development with the SDD ledger, a pre-flight scan of task pairs (rulings P1–P4), one implementer per task, a review after each, fix rounds, controller rulings with a "cost if wrong", deferred minors collected per task (above). Task 13's site creation was blocked by the permission boundary (no permitted back-office login; Ruling P5) until the user created the sites, and the user fixed their public access after Task 13 found the matcher's host and path rules. Every live check used a scripted Playwright run with `channel: 'chrome'`, with logins read at runtime from the vendor migrations and never written to a file.
