# design-helse — Phase 6 handoff (saved products, My account, 1.0 tidy-up)

Date: 2026-10-28 · Branch: `phase-6-saved-products-my-account` (from `main` 78cfa69; 13 tasks, each reviewed; Task 13 is the sweep, the README, the coverage matrix and this handoff). Merge and push are the owner's call.

## Read first
- Spec (binding): `docs/superpowers/specs/2026-10-28-design-helse-phase-6-design.md` (extends the 2026-10-23 spec; where they disagree on the account area or the wish list, it wins)
- Phase 6 inventory: `docs/dev/phase-6-inventory.md` (the storefront routes, menu event, shopping-list REST contract, with `file:line` in v6d's vendor); previous handoff: `docs/superpowers/handoff/2026-10-28-phase-5-handoff.md`
- Upstream issue files: `docs/upstream/README.md` (index) and ten files `01-…` to `10-…`
- Coverage: `docs/coverage-matrix.md` (regenerated in Task 13; the content is unchanged from Phase 5, see Verification)
- Partner docs: `README.md` (install now leads with the GitHub VCS route; status row 6; "Saved products and My account"; "Shipped configuration" holds the gate and the move; known limits)
- SDD ledger: `.superpowers/sdd/2026-10-28-design-helse-phase-6-saved-products-my-account/progress.md` — **not committed** (git-ignored); every ruling is repeated below
- Strings awaiting native review: `docs/translations-needing-review.md` (reset: it lists only Phase 6's own new keys)

## What Phase 6 delivered
- **Account menu (T1).** Signed-in items only; Orders, Wish lists, Settings, Change password, Log out through `ibexa.storefront.user_menu.configure` (`helse.account_menu.settings`); Helse labels. The menu change that was uncommitted on `main` is kept as defence in depth.
- **Sign-in gate (T2).** `AccountGateSubscriber`: a signed-out page load (GET/HEAD, not XHR) of a storefront account route is denied, so the form-login entry point redirects and saves the target path; the visitor returns to `/en/user/order/<id>` or `/en/shopping-list/<id>`, and Helse adds no `_target_path`. Switch: `ibexa.design_helse.account_requires_login` (default `true`). `HelseDesign` says which siteaccesses have a Helse design.
- **`helse_has_account_wishlist()` (T3).** Wish list bundle installed, `IS_AUTHENTICATED_REMEMBERED` and the shopping-list edit policy; `AccountWishlist` is reset with `kernel.reset` (checked with `debug:container` on v6d prod).
- **Saved products for everyone else (T4).** Header heart, product Save buttons (`components/product_save`), the cart line and the shared view follow the function: signed out, or no account wish list → the Saved products toggle (in the `helse` theme, so it renders without the storefront); an account wish list → the stock pill and `ibexa.storefront.shopping_list.default`.
- **The move (T5).** `saved-list-move.js` (`[data-helse="saved-list-move"]`): resolves the codes through `helse.saved_list_products`, drops `missing` ones, filters codes already in the default list, posts one batch to the stock REST endpoint, removes from the browser only what the list now holds; 406 moves what fits, the rest stays with a "list is full" notice (also when nothing fits) and a link to Saved products, and later pages of the session skip the move while the browser list is unchanged (sessionStorage `helse.savedListMove.full`); stock lists that do not load within 10 s end the run like a failure; 401/403/5xx/network/missing CSRF meta/blocked or corrupt localStorage leave everything in place, throw nothing and never retry on the same page. One dismissible `aria-live` notice with a link to the list. No hook without the policy, so no REST call.
- **Parity (T6).** Home hero lead and targeting panel, product and product-variants at 390px: the page limits for home, product and product-variants are gone (default 0.03). about-us (0.45), blog-post (0.21) and careers (0.31) stay raised and documented.
- **Editorial probe (T7).** `editorial.spec.mjs` (project `editorial`) opens the Page Builder preview of a probe page and asserts the unsupported-block label shows there and not on the public page; the probe is `docs/dev/migrations/helse_editorial_probe.yaml` plus `docs/dev/editorial-probe/`. Not run live (the owner installs the probe).
- **Upstream files (T8).** Ten self-contained issue files under `docs/upstream/`, each with seven sections, steps, `file:line` evidence, suggested fix and Helse's workaround.
- **Portal script and accessibility (T9, T10).** `portal-actions.js` binds only its own dialogs, delegates bulk delete and announces a failed copy; the login error and field errors are linked with `aria-describedby`; per-card address actions carry the address name; decorative bullets are hidden; the dashboard aside is named; the stale flash comments are corrected.
- **One order row (T11).** The dashboard and the orders page share one row partial; the orders page keeps the invoice link (one decision for both).
- **Gate command (T12).** CSV guard covers whitespace-, tab- and CR-led formulas; `--siteaccesses` de-duplicates, reports failed siteaccesses (console and `--report`), writes the report when all fail, and writes the JSON marker raw.
- **Task 13.** README (install, status, section, known limits), matrix, this handoff, the sweep below.

## Fix rounds during the phase
- **T5, round 1:** the move notice's live region was hidden and filled in the same tick (now always rendered, filled later); a code saved twice in the browser was posted twice, which the REST endpoint rejects as a batch (`UniqueProductCodesInBatch`); now each code once. `ProductExists` parity with the products endpoint was verified (no change). A second finding (the dismiss button's `hidden` overridden by `.notice__close { display: flex }`) did not reproduce: `_reset.scss` has `[hidden] { display: none !important }`; round 2 pins that with an SCSS test.
- **T7, round 1:** the editor test used `frameLocator('#page-builder-preview')` on the preview route, which returns the page itself; it now asserts on the page.
- **Final review wave (T5):** a full list that took nothing showed no notice and retried every page; the notice now says the list is full (with a link to Saved products) and the session remembers the outcome. Plural forms for `savedList.moved` and `savedList.movedFull` in all 10 catalogues (`%left%` gone: the full-list sentence has its own count). The shared view confirms the save itself when the move moves nothing; the lists wait times out after 10 s; dropping missing codes is announced to the page's store at once.
- **T12, round 1:** a failed siteaccess was in the console but absent from the `--report` file; now listed there, and the report is written even when every siteaccess fails.

## Rulings
The ledger is not committed, so every Phase 6 ruling is repeated here, each with its cost if wrong.
- **Branch in place, no worktree.** Task 1 names this branch and had to carry the uncommitted menu change on `main`. Cost: none (local, unmerged).
- **Task 1's inventory is researched from v6d's vendor** (file:line), because the controller's research notes the plan cites were not available. Cost: an inventory less complete than the original notes; later tasks re-checked vendor anyway.
- **The gate also passes non-GET/HEAD requests** (`testNonSafeMethodsPass`), as spec §2C binds; the plan listed XHR only. Cost: a signed-out POST to an account route gets the stock answer instead of a login redirect.
- **The editorial test uses the plan's dev probe page, not the block showcase** (spec §2D said showcase): the showcase has only supported blocks, so the label could never show there. Cost: a test on a page the owner must install first.
- **Storefront-only services live in `services_storefront.yaml`**, loaded when `IbexaStorefrontBundle` is present (the plan said `services_cart.yaml`, which loads with the cart bundle, which does not require the storefront). Cost: one extra config file.
- **Tests use same-named stand-ins for storefront contracts** (`tests/php/Event/Stub/StorefrontMenuContracts.php`, declared only when absent), because `ibexa/storefront` is not in the repository's vendor. Cost: tests could drift from the real contract; the v6d live checks cover it.
- **The corporate siteaccess requires sign-in for every page on v6d** (instance configuration, not Helse), so the signed-out portal heart leads to `/corporate/login`. Spec §2E behaviour is kept. Cost: none in code; a note to drop where an instance does not do this.
- **The editorial test uses the Page Builder preview route with extra env vars** (`HELSE_EDITORIAL_PROBE_CONTENT_ID`, `HELSE_EDITORIAL_PROBE_LOCATION_ID`, optional `_VERSION`, `_SITEACCESS`) instead of the draft edit view, and the real `.fallback--block` instead of a `.helse-fallback` class that did not exist. Cost: the owner sets two more env vars; the probe is untested until installed.
- **Controller resolutions recorded in the ledger:** the settings page uses `account_layout` (heading "My account" holds); the v6d database holds Corporate Access `order/view`, so the dashboard's order-detail link does not 403 for portal members (read-only query); Task 8's ten files were checked for seven sections and the closing line.

## Upstream index pointer
`docs/upstream/README.md` lists the ten findings: business registration 403, from-invite 500, a member changing their own role on My profile, the Site Factory public-access validator, corporate `user_settings_update_view`, the `user_settings`/mail bundle-path defaults, the shopping-list CSRF token, the language switcher's prefix swap, anonymous account pages answering 200, and prototype-base's anonymous search redirect. Steps were derived from vendor code and from what was observed on v6d, not from a clean install; re-check each on a stock install before filing.

## Verification
Run on 2026-10-28 from the repository root and on v6d (`APP_ENV=prod`; `configName=ibexa yarn ibexa:dev`, then `cache:clear` and `cache:warmup --env=prod`, before any crawl). **No `HELSE_E2E_*` login was set**: every login-dependent test skipped; nothing was written to a file.

| Check | Result |
|---|---|
| `vendor/bin/phpunit` | `OK (1879 tests, 8312 assertions)` |
| `npm test` | tests 323, pass 323, fail 0 |
| `npm run lint:scss` | exit 0, no problems |
| `php bin/console helse:check:translations` | exit 0, `[OK] Every key exists in all locales.` |
| `php bin/console helse:lint:raw-text` | exit 0, `[OK] No literal UI text in 422 templates.` |
| gate, `--siteaccesses=en,site,corporate --strict --except='dashboard*,richtext.custom_tag.seenthis'` | exit 0; en helse 193, stock 0, bundle 0, library 19, alias 47, missing 0; site 196/0/0/19/47/0; corporate 208/0/0/18/22/0 |
| gate, the three Site Factory accesses, same flags | exit 0; each helse 190, stock 0, bundle 0, library 18, alias 40, missing 0 |
| coverage matrix, `--siteaccesses=en,site,corporate --report=docs/coverage-matrix.md` | exit 0; counts as Phase 5 (stock 1 is the SeenThis row, outside `--strict`); the file is byte-identical to Phase 5's, so Phase 6 added no configured template |
| `HELSE_V6D_DIR=/Users/kamil/Work/PoC/v6d npm run test:e2e` (headless on :5173, no logins) | **169 passed, 41 skipped, 0 failed** (4.6 min) |

Per project (e2e):

| project | passed | skipped | failed |
|---|---:|---:|---:|
| parity | 68 | 8 | 0 |
| smoke | 3 | 0 | 0 |
| nojs | 13 | 0 | 0 |
| commerce | 5 | 2 | 0 |
| accounts | 3 | 6 | 0 |
| portal | 1 | 3 | 0 |
| editorial | 0 | 2 | 0 |
| a11y | 38 | 10 | 0 |
| a11y-teal | 38 | 10 | 0 |

**Skipped for want of logins (29):** accounts (6): the customer signs in on `/site/login`, forgot password for the customer's e-mail, signed in change-password and settings, a signed-out visitor opening My account is sent to sign in and back, a deep account URL survives the sign-in, saved products move into the wish list on sign-in; commerce (2): a buyer sees their orders and opens one, a customer saves a product to the wish list and removes it; portal (3): the portal admin signs in, every portal page answers 200, a company buyer sees no member actions; editorial (2): the visitor and the editor cases (also need the probe installed); a11y and a11y-teal (16): wish-list, order-list, portal-customer-center and portal-members, light and dark, in each project.
**Skipped, documented upstream block (12):** parity `form` and `search` (4 runs each: the forms folder is outside the headless root; prototype-base redirects anonymous search) and a11y/a11y-teal `search-results` (light and dark each).

Parity per page: every compared region is within its limit; no limit was raised or lowered in Task 13. Home, product and product-variants run at the default 0.03; about-us, blog-post and careers keep their documented raises.

**Live walk (scripted Playwright, `channel: 'chrome'`, signed out) on http://127.0.0.1:8000:**
- `/en/product-catalog`: 10 Save toggles; the header heart's href is `/en/_helse/list`; pressing the first toggle set `aria-pressed="true"`, the badge to 1 and `helse.savedList.v1` to one entry.
- Heart → `/en/_helse/list`: h1 "Saved products", no "My account" text on the page.
- `/en/user/order` → ended at `/en/login`, which shows the sign-in form and no "My account" text.
- **Not run (no logins):** back to the order page after signing in, the move notice, the account menu with Orders, Wish lists, Settings, Change password, Log out. These are covered by tests only (Task 2, Task 4 and Task 5 PHP and JS tests) and by the skipped e2e cases.

## Owner steps
1. **Run the login e2e with the logins exported for the run only:** `HELSE_E2E_CUSTOMER`/`_PASSWORD`, `HELSE_E2E_BUYER`/`_PASSWORD`, the portal logins as `docs/dev-environment.md` lists them, and `HELSE_E2E_EDITOR`/`HELSE_E2E_EDITOR_PASSWORD` (accounts, commerce customer, portal and the signed-in a11y targets, and the editorial probe). Expect the 29 login skips above to run.
2. **Editorial probe:** import `docs/dev/migrations/helse_editorial_probe.yaml`, set `HELSE_EDITORIAL_PROBE_CONTENT_ID` and `HELSE_EDITORIAL_PROBE_LOCATION_ID` (optional `_VERSION`, `_SITEACCESS`) and run `--project=editorial`.
3. **Verify the move and the return after sign-in by hand once** (save two products signed out, sign in as a customer, expect the notice, the products in the default wish list, an empty Saved products page; open `/en/user/order/<id>` signed out and expect to return to it after sign-in).
4. Re-check each `docs/upstream/` finding on a stock install before filing; publish the GitHub repository (the README install route needs it).
5. Merge and push `phase-6-saved-products-my-account`.

## State on the dev instance (v6d)
- No role, policy, migration or configuration change. Assets rebuilt (`configName=ibexa yarn ibexa:dev`; the Task 11 SCSS is in the build), `var/cache/prod` cleared and warmed.
- Signed-out walk left a localStorage entry in a throwaway browser context only; no server state. The headless app was started on :5173 for the parity run and stopped afterwards.

## Known limits (new in Phase 6)
- The anonymous order list's in-page sign-in state is reachable only with the gate off.
- Storefront customers have no profile or address pages.
- The corporate siteaccess on v6d requires sign-in for every page (instance configuration), so a signed-out portal visitor's heart leads to its login page.
- Signing out does not copy the account list back; the move targets the default list only.
- Login-dependent behaviour (the return after sign-in, the live move, the account menu) is unverified live in this phase's sweep (no logins).

## Remaining backlog

The Phase 5 backlog minus what Phase 6 fixed (the `portal-actions.js` dialogs, bulk delete and copy announcement; the stale flash comments; the login error description; address action names, `&bull;` placeholders and the dashboard aside; the one order row and the invoice link; the CSV guard; the home and 390px product parity gaps; the `--siteaccesses` report), then Phase 6's own deferred minors.

### Gate, design lists and front groups
- `FrontGroupDefaultsPass` hard-codes the dist `site_group` source name; its denied-embed values overwrite a group's own (add an intent comment); no test for a missing `ibexa.site_access.groups`. (T1)
- `DesignListPassTest::testRecordsTheRedefinedDefaultWhenUnset` is misnamed and redundant. (T1)
- `FallbackLoader::PAGE_PREFIXES` `storefront/user` has no trailing slash (intent comment); `TemplateReferenceCollector::portal()` special-cases the orders pages (an `ORDERS_TEMPLATES` constant is cleaner). (T2)
- The coverage matrix's old `en` `security.login_template` `bundle` row was a macOS case-insensitive artefact (now `helse`). (T2)

### Tests and test helpers
- `TemplateTestCase`'s `helse_is_editorial` stub (true) needs its comment kept in step with T9/T17 overrides; three ways to fake `app.request` (anonymous class, `FakeRequest::from`, inline). (T1, T4)
- Missing or weak assertions: `PasswordPagesTest` never asserts `_token`; the field-error tests set `error_bubbling=false` (real errors bubble to the root); `RegistrationTest`'s "never translated" assertion cannot fail; `_role_choice_theme` selected/required untested; the address `date_based_publisher` timestamp untested; a weak h1 assertion in the orders tests; `rendersOwningForm` accepts any whole-token mention of the form variable (tighten to `form_*` calls); vacuous contract cases on empty lists; nested `str_replace` in a dashboard test; helper classes at file scope in `PortalAddressesTest`; inline FQCNs (`InputBag`, tests). (T4–T12)
- `DesignVariantTest` relies on per-render environment state; the theme-order logic is duplicated in the no-FOUC script and `theme-toggle.js` without a shared table test. (T13)
- A JS test name, an `assert.ok(win)` no-op and the other Phase 4 test items remain (Phase 4 handoff, "Plumbing, gate and tests").

### Accounts (login, registration, passwords, settings)
- `flashes`: an empty-type container and `loop.first`/`loop.last` fragility; markup in a flash is escaped. (T4)
- The portal login's class block has an inconsistent leading space; `helse_route_exists` generates a URL per call. (T4)
- The address widget's storefront branch duplicates the storefront `form_fields` block (drift risk); `helse-form__field--invalid` is unstyled and `--group` unused. (T5)
- Dead `userForgotPasswordReasonMigration` global, a breadcrumbs test name without an assertion, loose provider params, a `twig()` helper hack; the mail's dark-mode `<style>` sits in the body, not the head. (T6)
- `list_body`'s `|raw` needs a trusted-output note; `HelseExtension` names "v6d" in a comment. (T7)

### Portal
- `edit_layout`'s `submit_name` is unguarded. (T8) (The `portal-actions.js` items moved to Phase 6.)
- The menu drops a linked parent with no displayed children; `display: contents` list semantics; a magic `4.5rem` header height; a long README line; stock leaves lack `<title>` text. (T8)
- Dashboard: hidden role select errors invisible and the current role untested; `_billing_address` `is empty` hides a fields-only address, `fields.region` unguarded. (T9)
- `_role_choice_theme` always emits an empty option on required selects and drops `multiple`/preferred/per-choice attributes; the invite form has a single entry (no add-more). (T10)
- Address book: an empty address title, `display: contents` on a form, a 1.25rem checkbox target; Spanish mixes formal and informal; an unexplained `helse:raw-ok` marker. (T11)

### Site Factory variants and tokens
- In light color mode `--surface-muted` equals `--surface-highlight` (brand-100), so highlight-on-muted loses its distinction; the 4.502:1 link margin needs a comment at the 70% mix; the inline no-FOUC script against a strict CSP (now a README known limit). (T13)
- The dark skeleton shimmer may darken; single-use fallback/measure tokens grow the global layer; the placeholder SVG's dark mode follows the OS, not the toggle. (T17)

### Catalog, cards and switcher
- `ExperienceCatalogController`: the filter shell is hand-copied from the storefront shell (drift; now one partial on the Helse side). (T14)
- Inject `LocaleConverterInterface` instead of the concrete service id; a POSIX `@modifier` could stay in `hreflang` (theoretical); test import order. (T16)

### Commerce (from Phase 3–4 code, touched in Phase 5)
- `CartExtension` use order and a stray blank line, a repeated `class_exists(DISCOUNT_STAMP)` guard, `OriginalPrice` returns the first stamp in a loop; the PIM type name now beats a `producttype.*` translation (plan-mandated, flagged). (T3)
- The Phase 4 backlog's commerce items not addressed by Task 17 stay as listed in the Phase 4 handoff.

### Styleguide (Task 18)
- The Portal section and the orders block are static copies of the portal markup (as the Commerce section is of the storefront's) and can drift from it; the members table sample has no pagination or search form.

### Phase 6 deferred minors (from the SDD ledger)
- **Menu and services.** `account_menu.html.twig` header comment badly wrapped; no extension test that `services_storefront.yaml` loads only with `IbexaStorefrontBundle`. (T1)
- **Gate.** `AccountGateSubscriber` unparenthesised `!A && !B || chain` (readability, or `isMethodSafe`); `HelseDesign` returns false for an empty design list where the old styleguide served (note in the class comment); the two e2e cases duplicate code across two paths. (T2)
- **Account wish list check.** `HelseExtensionTest` import order, a fake checker that ignores the attribute, a stub `Edit` taking `?object`. (T3)
- **Header and cart.** The `cart-lines.js` change is not in the brief (necessary, tested); a possibly dead `can_edit_shopping_list` input elsewhere; the portal e2e asserts the heart's href only. (T4)
- **The move.** Test gaps: 5xx, a failing products endpoint, 406 followed by a non-406 per-code failure; codes in neither `rows` nor `missing` stay silently (comment); a stale `present` set on a second move run (a code removed from the account list in another tab is still treated as present, so it leaves the browser without being posted); the gate exempts only `X-Requested-With`, not a plain `fetch()` JSON GET (a signed-out `fetch()` to a gated route gets the login redirect). (T5; the last two by controller ruling)
- **Parity CSS.** product-variants at 390 dark has a thin margin (0.020; two 1px errors cancel); the `featured-panel__title` negative margin couples to the body gap; a gallery thumbnail comment says `<button>` where the Twig is an `<a>`. (T6)
- **Editorial probe.** The probe migration sets the page field in `create` (the showcase creates then updates); the editor test also skips on `HELSE_EDITORIAL_PROBE_PATH`, which it does not use. (T7)
- **Upstream files.** `docs/dev/phase-6-inventory.md` cites `DetailController` `:44/:45`, v6d has `:73/:74`; the owner should re-check each finding on a stock install before filing it (out of Phase 6's scope). (T8)
- **Portal script.** The copy-failure text is never cleared (stale after a success, a repeat is not re-announced); no PHP test for the invitations status region; the bulk-delete document `change` listener is bound per button. (T9)
- **Auth and dashboard.** `login.html.twig` hard-codes `auth-card-error` while the auth card's `error_id` is overridable; the dashboard's "Sales representative" aside covers a third of the content and duplicates the inner section's name; the address index is untitled per page. (T10)
- **Orders row.** No test for a no-storefront row with an invoice; the translator stubs differ between tests; one storefront stub array is duplicated in two tests; the SCSS dist rebuild belongs to the assets step. (T11)
- **Gate command.** The `'failed'` literal is duplicated in the console and `writeReport`; `writeReport`'s `$failures` default is unused; console-only `--siteaccesses=en,en` was not run live. (T12)

## Before 1.0 (what is still open)
Closed in Phase 6: the install channel (GitHub VCS route, no Packagist, no Flex recipe), anonymous `/user/order` (redirect by default), the native review of Phases 1–5 strings, the parity gaps that were Helse's, the upstream findings as files, the editorial test (written, not yet run).
- **CSRF without ESI.** Keep the stock ESI fragment (pages private without an ESI-capable cache) or fetch the token with JavaScript so pages stay public.
- **Upstream fixes to request** from `docs/upstream/`, after the stock-install re-check.
- **Native review** of the Phase 6 strings in `docs/translations-needing-review.md`.
- **Strict CSP.** Whether to give the no-FOUC script a nonce or hash hook.
- **Experience installs.** A price filter for the Experience catalog on Solr/Elasticsearch, and the address script without the storefront.
- **Profile and address pages for storefront customers** (a possible later phase).

## How Phase 6 was run
Spec, plan, then superpowers:subagent-driven-development with the SDD ledger, a pre-flight scan of task pairs, one implementer per task, a review after each, controller rulings with a "cost if wrong", deferred minors per task (above). Live checks were scripted Playwright runs with `channel: 'chrome'`; no login was available in the session, so every signed-in live check is deferred to the owner steps and nothing credential-like was written to a file.
