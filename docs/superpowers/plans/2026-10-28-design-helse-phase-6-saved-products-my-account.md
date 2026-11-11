# design-helse Phase 6 (Saved products, My account, 1.0 tidy-up) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A signed-out visitor saves products to a browser-local **Saved products** list that never says "account"; **My account** (Orders, Wish lists, Settings, Change password, Log out) exists only for signed-in users; saved products move into the account wish list on sign-in; and the 1.0 release loose ends (install docs, parity gaps, upstream issue files, editorial check, visitor-facing backlog) are closed.

**Architecture:**
- **One runtime test decides "account wish list or browser list":** `helse_has_account_wishlist()` (storefront + wish list bundle installed, `IS_AUTHENTICATED_REMEMBERED`, shopping-list `Edit` policy). Every save control and the header heart branch on it. Signed-in-with-policy vs not is part of Cohesivo's user-context hash, so HTML stays cacheable per user context, as the header's account link already is.
- **The gate is a `kernel.request` subscriber** (after the firewall) that throws `AccessDeniedException` for a fixed list of account route names when the visitor is not `IS_AUTHENTICATED_REMEMBERED`, on siteaccesses whose design has a Helse theme. The firewall's form-login entry point redirects to the login page and saves the target path, so the visitor returns after signing in.
- **The move is client-side** (localStorage is browser-only): a new `saved-list-move.js` module, bound to a hook printed only when `helse_has_account_wishlist()`, resolves the stored codes through the existing saved-list products endpoint, filters out codes already in the default list (from the stock shopping-list service's change event), posts the rest to the stock REST endpoint and removes from the browser only what the account list now holds.

**Tech Stack:** As Phase 5: PHP 8.3+, Symfony 7.4, Cohesivo 6.0.x-dev, Twig 3, Encore + Sass, vanilla ES modules, PHPUnit 9.6, `node:test` + jsdom, Playwright (`channel: 'chrome'`). New this phase, read in tests through `vendor/`: `Ibexa\Contracts\ShoppingList\Permission\Policy\ShoppingList\Edit`, `Ibexa\Contracts\ProductCatalog\PermissionResolverInterface`, `Ibexa\Contracts\Storefront\Menu\Event\ConfigureMenuEvent`, `Ibexa\Contracts\Storefront\Menu\ItemFactoryInterface`.

**Spec:** `docs/superpowers/specs/2026-10-28-design-helse-phase-6-design.md` (binding for this phase; it extends `2026-10-23-design-helse-design.md`). Read with:
- `docs/superpowers/handoff/2026-10-28-phase-5-handoff.md` (state after Phase 5, rulings, upstream findings, backlog);
- the Cohesivo facts behind this plan, with `file:line` evidence in v6d's vendor: routes and their anonymous behaviour, the user menu event, the shopping-list service and REST endpoint, login target paths. Task 1 commits them as `docs/dev/phase-6-inventory.md` from the research notes the controller hands over.

## Global Constraints

The Global Constraints of Phases 1–5 still apply in full:
- R1: no raw UI text; every new key in all 10 catalogues (`en de fr es da nl no sv pl it`); headless key names verbatim where headless has the string; every key written fresh in this phase is listed in `docs/translations-needing-review.md`.
- The v6d rules: no composer; dist files copied by hand; `php bin/console cache:clear --env=prod` **then** `cache:warmup --env=prod` before any crawl (worker stall otherwise); `configName=ibexa yarn ibexa:dev` for assets; no role, policy, migration or config change on v6d without the owner.
- `git -C <repo>`; no cross-bundle `extends`; templates referenced only as `@ibexadesign/…`; theme placement and the storefront guards (`NoStorefrontReferencesTest`: storefront-only markup inside `helse_has_storefront()` / `helse_has_wishlist()` guards); the hook contract for storefront rewrites.
- The caching rule: nothing user-specific (names, counts, list contents) in cacheable HTML. Branching on `is_granted(...)`/policies is allowed (user-context hash).
- The credentials rule: never write a login or password to a file; e2e reads logins from environment variables (`HELSE_E2E_CUSTOMER`/`_PASSWORD`, `HELSE_E2E_BUYER`/`_PASSWORD`, new `HELSE_E2E_EDITOR`/`HELSE_E2E_EDITOR_PASSWORD`) and skips without them.
- Commits end with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Branch: `phase-6-saved-products-my-account` from `main`. Merge and push are the owner's call.

Phase 6 adds:
- **Scope.** The spec's §2 A–E and §5. Out of scope (spec §3, §8): profile-edit and address-book pages for storefront customers; Packagist and Flex recipe; CSP nonce hook; copying the account list back to the browser; about-us, careers and blog-post parity (accepted differences); re-verifying upstream findings on a clean install.
- **Theme placement.** New storefront-only templates go in `helse_commerce`; anything also rendered without the storefront (the saved-list toggle) stays in `helse`.
- **Names fixed by this plan:** Twig function `helse_has_account_wishlist(): bool`; parameter `ibexa.design_helse.account_requires_login` (bool, default `true`); JS hook `[data-helse="saved-list-move"]`; menu item name `helse.account_menu.settings`.

## Review Focus

1. **Signed-in user without the shopping-list policy** (an editor, a corporate member): gets Saved products everywhere (heart, Save toggles, cart action), no move hook, no REST calls, no 403 loop. Tests: Task 3 (`helse_has_account_wishlist` false), Task 4 (templates), Task 5 (no hook → no fetch).
2. **Blocked or broken localStorage** (private mode, quota, corrupt JSON): the move does nothing and throws nothing; the page still works. Test: Task 5.
3. **Session lost between page render and the move** (REST 401/403, missing CSRF meta): nothing removed from the browser, no retry on the same page. Test: Task 5.
4. **XHR and REST calls to a gated route by a signed-out visitor** are not turned into a login-page redirect; non-account routes and the portal's `/customer-portal/*` pages are untouched. Test: Task 2.
5. **Return after sign-in to a deep account URL** (`/en/user/order/<id>`, `/en/shopping-list/<id>`): the visitor lands on that URL, and Helse adds no `_target_path` of its own (no open redirect). Test: Task 2 (e2e).

---

### Task 1: Branch, inventory and the account menu

The menu template change already on `main` (uncommitted: signed-out visitors do not get "Change password" and "Log out", `OrdersTest::testAccountMenuLeavesOutChangePasswordAndLogoutForAnAnonymousVisitor`) is the start of this task.

**Files:**
- Create: `docs/dev/phase-6-inventory.md` (from the controller's research notes, trimmed to the facts tasks cite: §1 routes and anonymous behaviour, §2 menu, §3 shopping lists and REST, §4 login target path, §5 settings)
- Create: `src/lib/Event/AccountMenuSubscriber.php`
- Modify: `src/bundle/Resources/config/services_cart.yaml` (register the subscriber; this file is loaded only with the storefront)
- Modify: `src/bundle/Resources/views/themes/helse_commerce/storefront/knp_menu/account_menu.html.twig` (Helse labels)
- Modify: `src/bundle/Resources/translations/helse.*.xlf` (10 files)
- Modify: `docs/translations-needing-review.md` (reset: the Phase 1–5 table is approved and removed; keep the header, add "Approved by the product owner on 2026-10-28 for Phases 1–5"; start an empty Phase 6 table)
- Test: `tests/php/Event/AccountMenuSubscriberTest.php`, `tests/php/Templates/OrdersTest.php`

**Interfaces:**
- Produces: `AccountMenuSubscriber::getSubscribedEvents()` → `['ibexa.storefront.user_menu.configure' => ['onConfigure', -10]]` (after the stock `UserMenuSubscriber`, which adds Shopping lists and reorders four items); item name `helse.account_menu.settings`; translation keys `account.menu.orders`, `account.menu.wishlists`, `account.menu.settings`, `account.menu.changePassword`, `account.menu.logout`.

- [ ] **Step 1: Create the branch** — `git -C <repo> checkout -b phase-6-saved-products-my-account` (keeps the uncommitted menu change); write the inventory file; commit `docs: Phase 6 inventory` together with the spec and this plan if they are not yet committed.
- [ ] **Step 2: Write the failing tests**
  - `AccountMenuSubscriberTest::testAddsSettingsAfterWishListsAndBeforeChangePassword`: a real `Knp\Menu\MenuItem` root with children `ibexa_storefront.menu.user.orders`, `…shopping_lists`, `…change_password`, `…logout`; after `onConfigure(new ConfigureMenuEvent($menu, []))` the child names are, in order: `orders, shopping_lists, helse.account_menu.settings, change_password, logout`; the new item's route is `ibexa.user_settings.list`.
  - `testWithoutShoppingListsSettingsFollowsOrders`: root without `shopping_lists` → `orders, helse.account_menu.settings, change_password, logout`.
  - `testAnAnonymousVisitorGetsNoSettingsItem`: authorization checker denies `IS_AUTHENTICATED_REMEMBERED` → menu unchanged.
  - `OrdersTest::testAccountMenuPrintsHelseLabelsForTheStockItems`: children named as above with stock labels (`Orders`, …) render `account.menu.orders`, `account.menu.wishlists`, `account.menu.settings`, `account.menu.changePassword`, `account.menu.logout` (the test translator returns keys); an unknown child keeps its own label.
- [ ] **Step 3: Run** `vendor/bin/phpunit --filter 'AccountMenu'` — expected FAIL (class missing, labels are stock).
- [ ] **Step 4: Implement** `final class AccountMenuSubscriber implements EventSubscriberInterface` with `__construct(ItemFactoryInterface $itemFactory, AuthorizationCheckerInterface $authorizationChecker)` and `onConfigure(ConfigureMenuEvent $event): void`. Create the item with `$itemFactory->createItem('helse.account_menu.settings', ['route' => 'ibexa.user_settings.list', 'label' => 'account.menu.settings'])`, then `reorderChildren` with the known names present. In the knp template, map the five item names to the Helse keys (`|trans`, domain `helse`), falling back to `child.label`. Translations: en `Orders`, `Wish lists`, `Settings`, `Change password`, `Log out`; reuse existing keys' wording in the other locales where the same string exists (e.g. `password.change.title`), else write fresh and list them in the review file.
- [ ] **Step 5: Run** `vendor/bin/phpunit` and `php bin/console helse:check:translations` (v6d) — expected OK.
- [ ] **Step 6: Commit** `feat: account menu — signed-in items only, Settings item, Helse labels`.

### Task 2: The account gate

**Files:**
- Create: `src/lib/SiteAccess/HelseDesign.php`
- Create: `src/lib/Account/AccountGateSubscriber.php`
- Modify: `src/lib/Controller/StyleguideController.php` (use `HelseDesign` instead of its private `designHasAHelseTheme()`)
- Modify: `src/bundle/DependencyInjection/IbexaDesignHelseExtension.php` (default parameter `ibexa.design_helse.account_requires_login: true` when unset, like `fallback_enabled`)
- Modify: `src/bundle/Resources/config/services.yaml`, `services_cart.yaml`
- Modify: `README.md` (Shipped configuration: the parameter; "My account" section)
- Test: `tests/php/SiteAccess/HelseDesignTest.php`, `tests/php/Account/AccountGateSubscriberTest.php`, `tests/php/Controller/StyleguideControllerTest.php` (still green), `tests/e2e/accounts.spec.mjs`

**Interfaces:**
- Produces: `HelseDesign::__construct(?ConfigResolverInterface $configResolver, array $designList)` (`$designList` = `%ibexa.design.list%`), `HelseDesign::isActive(): bool` (the current siteaccess's `design` has a theme starting with `helse`). `AccountGateSubscriber::ROUTES` (public const list): `ibexa.storefront.order.list`, `ibexa.storefront.order.detail`, `ibexa.storefront.shopping_list.default`, `ibexa.shopping_list.list`, `ibexa.shopping_list.view`, `ibexa.shopping_list.create`, `ibexa.shopping_list.update`, `ibexa.shopping_list.delete`, `ibexa.shopping_list.add`, `ibexa.user_profile.change_password`, `ibexa.user_settings.list`, `ibexa.user_settings.update` (check each name against `docs/dev/phase-6-inventory.md` §1 and the v6d router; drop any that does not exist and note it).

- [ ] **Step 1: Write the failing tests** (`AccountGateSubscriberTest`, building a `RequestEvent` with `HttpKernelInterface::MAIN_REQUEST` and `_route` set):
  - `testASignedOutVisitorOnAnAccountRouteIsDenied`: route `ibexa.storefront.order.list`, checker denies → `AccessDeniedException`.
  - `testASignedInVisitorPasses`, `testOtherRoutesPass` (`ibexa.content.view`), `testSubRequestsPass`, `testXmlHttpRequestsPass` (`X-Requested-With: XMLHttpRequest`), `testANonHelseSiteaccessPasses` (`HelseDesign::isActive()` false), `testTheParameterSwitchesItOff` (`$enabled = false`).
  - `testItRunsAfterTheFirewall`: `getSubscribedEvents()[KernelEvents::REQUEST][1] < 8`.
  - `HelseDesignTest`: design `helse` with themes `['helse_commerce','helse']` → true; `portal` rewritten to Helse → true; `admin` (`['admin']`) → false; no resolver → false.
- [ ] **Step 2: Run** `vendor/bin/phpunit --filter 'AccountGate|HelseDesign'` — expected FAIL.
- [ ] **Step 3: Implement** `final class AccountGateSubscriber implements EventSubscriberInterface` with `__construct(AuthorizationCheckerInterface $authorizationChecker, HelseDesign $helseDesign, bool $enabled)`, subscribed to `KernelEvents::REQUEST` at priority `0`; `onRequest(RequestEvent $event): void` throws `new AccessDeniedException()` when all hold: enabled, main request, not XHR, `_route` in `ROUTES`, `HelseDesign::isActive()`, not granted `IS_AUTHENTICATED_REMEMBERED`. Register it in `services_cart.yaml`; `HelseDesign` in `services.yaml`. Move the styleguide check onto `HelseDesign`.
- [ ] **Step 4: Run** `vendor/bin/phpunit` — expected OK.
- [ ] **Step 5: Live check on v6d** (cache clear + warm-up): `curl -s -o /dev/null -w '%{http_code} %{redirect_url}\n'` on `/en/user/order`, `/en/user/shopping-list`, `/en/shopping-list`, `/en/user/settings/list` → `302 …/en/login`; `/en` → 200; `/en/_helse/list` → 200; with header `X-Requested-With: XMLHttpRequest` on `/en/shopping-list` → not a 302 to login.
- [ ] **Step 6: e2e** in `accounts.spec.mjs`:
  - `a signed-out visitor opening My account is sent to sign in and back` (customer login from env): go to `/en/user/order`, expect URL `/en/login`, sign in, expect URL `/en/user/order` and the "My account" heading.
  - `a deep account URL survives the sign-in`: same with `/en/user/settings/list`; assert the login form has no `_target_path` input.
  Run `HELSE_V6D_DIR=… npx playwright test --project=accounts` — expected pass (skips without logins).
- [ ] **Step 7: Commit** `feat: My account requires sign-in (account routes redirect to login and back)`.

### Task 3: `helse_has_account_wishlist()`

**Files:**
- Create: `src/lib/Account/AccountWishlist.php`
- Create: `src/bundle/Resources/config/services_wishlist.yaml` (loaded by the extension only when `ibexa.design_helse.has_wishlist` is true, next to `services_cart.yaml`)
- Modify: `src/lib/Twig/HelseExtension.php`, `src/bundle/Resources/config/services.yaml`
- Test: `tests/php/Account/AccountWishlistTest.php`, `tests/php/Twig/HelseExtensionTest.php`

**Interfaces:**
- Produces: `AccountWishlist::__construct(AuthorizationCheckerInterface $authorizationChecker, PermissionResolverInterface $permissionResolver)` (product-catalog's, as the stock `PermissionsViewSubscriber` uses), `isAvailable(): bool`, memoised per request (`kernel.reset` tag, `reset(): void`). Twig: `helse_has_account_wishlist(): bool` = `hasStorefront && hasWishlist && accountWishlist?->isAvailable() === true`. `HelseExtension` gains a trailing optional `?AccountWishlist $accountWishlist = null` (`'@?Ibexa\DesignHelse\Account\AccountWishlist'`).

- [ ] **Step 1: Failing tests:** `testSignedInWithTheEditPolicyHasAnAccountWishlist`; `testSignedOutHasNone` (permission resolver never called); `testSignedInWithoutTheEditPolicyHasNone` (Review Focus 1); `testTheAnswerIsMemoisedUntilReset` (resolver called once for two calls, twice after `reset()`); `HelseExtensionTest::testWithoutTheWishlistServiceThereIsNoAccountWishlist`.
- [ ] **Step 2: Run** `vendor/bin/phpunit --filter 'AccountWishlist|HelseExtension'` — FAIL.
- [ ] **Step 3: Implement** (`canUser(new Edit())` for the policy).
- [ ] **Step 4: Run** `vendor/bin/phpunit` — OK.
- [ ] **Step 5: Commit** `feat: helse_has_account_wishlist() — signed in and allowed to edit shopping lists`.

### Task 4: Save controls and the heart follow the visitor

**Files:**
- Modify: `src/bundle/Resources/views/themes/helse_commerce/layout/header_actions.html.twig` (heart: `helse_has_account_wishlist()` → `ibexa.storefront.shopping_list.default` link as today; else `@ibexadesign/layout/_saved_list_link.html.twig`)
- Modify: `src/bundle/Resources/views/themes/helse/components/product_save.html.twig` (`helse_has_account_wishlist()` → the add-to-shopping-list pill; else the saved-list toggle; the header comment explains why)
- Modify: `src/bundle/Resources/views/themes/helse_commerce/cart/component/maincart/maincart_item.html.twig` and `maincart.html.twig` (cart line: account wish list → the stock button as today, without the `disabled` branch; else the saved-list toggle at `size: 'card'` via `product_save`'s toggle markup — extract the toggle into `@ibexadesign/components/saved_list_toggle.html.twig` (params `code`, `name`, `size`) and include it from both)
- Modify: `src/bundle/Resources/views/themes/helse/saved_list/index.html.twig` only if its trail or copy says "account" (it should read Home › Saved products)
- Modify: `README.md` (the saved-list routes are now used on every install; "Saved products and wish lists" section), `src/bundle/Resources/views/themes/README.md`
- Test: `tests/php/Templates/CommerceChromeTest.php`, the product save/card tests (`grep -l product_save tests/php`), the maincart tests, `tests/e2e/commerce.spec.mjs`, `tests/e2e/portal.spec.mjs`, `tests/e2e/nojs.spec.mjs` (saved list notice still passes)

**Interfaces:**
- Consumes: `helse_has_account_wishlist()` (Task 3).
- Produces: `@ibexadesign/components/saved_list_toggle.html.twig` with params `code: string, name: string, size: 'card'|'page'`, emitting the existing `[data-helse="saved-list-toggle"][data-code]` contract unchanged.

- [ ] **Step 1: Failing tests** (template tests stub `helse_has_wishlist` true and `helse_has_account_wishlist` true/false):
  - `CommerceChromeTest::testASignedOutVisitorsHeartOpensSavedProducts`: no `ibexa.storefront.shopping_list.default`, has `helse.saved_list` and `data-helse="saved-list-count"`.
  - `testAnAccountWishlistHeartOpensTheWishList` (as today).
  - `testASignedInVisitorWithoutTheShoppingListPolicyKeepsSavedProducts` (Review Focus 1).
  - product save: signed out with the bundle → `data-helse="saved-list-toggle"`, no `add_to_shopping_list` markup; account → the pill.
  - maincart item: signed out → `saved-list-toggle` with the line's code, no `disabled` attribute, no `ibexa-store-maincart-item__wishlist-btn`; account → the stock button.
  - maincart header: the "move all to wish list" button (`ibexa-store-maincart__wishlist-btn`) is printed only with an account wish list (signed out there is no per-cart "save all" for Saved products; the per-line toggles cover it).
- [ ] **Step 2: Run** the filtered tests — FAIL.
- [ ] **Step 3: Implement** the template changes; keep `helse_has_wishlist()` guards where markup needs the bundle's JS (theme README rule).
- [ ] **Step 4: Run** `vendor/bin/phpunit`, `npm test`, `php bin/console helse:lint:raw-text` (v6d) — OK.
- [ ] **Step 5: e2e** (`commerce.spec.mjs`): `a signed-out visitor saves a product to Saved products`: on a product page click Save, the header badge shows 1, the heart's href is `/en/_helse/list`, the list page shows the product; clear localStorage at the end. Update the existing customer wish-list test only where its selectors moved. In `portal.spec.mjs`: `a signed-out portal visitor's heart opens Saved products` (corporate siteaccess, spec §2E).
- [ ] **Step 6: Commit** `feat: signed-out visitors save to Saved products; the account wish list is for signed-in customers`.

### Task 5: Move saved products into the account on sign-in

**Files:**
- Create: `src/bundle/Resources/public/js/modules/saved-list-move.js`
- Create: `src/bundle/Resources/views/themes/helse_commerce/layout/_saved_list_move.html.twig` (the hook and its `role="status"` notice; included from `layout/commerce_foot.html.twig` inside `{% if helse_has_account_wishlist() %}`)
- Modify: `src/bundle/Resources/public/js/modules/saved-list.js` (export its storage read/write helpers as `readEntries(win): Array<{code, addedAt}>` and `writeEntries(win, entries): void`; shared mode: with the move hook on the page, "Save these to my list" writes to the store and dispatches `helse:saved-list-move-request` on `document` instead of finishing on its own)
- Modify: `src/bundle/Resources/public/js/helse.js` (register `initSavedListMove` after `initShoppingListSave`)
- Modify: `src/bundle/Resources/translations/helse.*.xlf`, `docs/translations-needing-review.md`
- Modify: `src/bundle/Resources/views/themes/README.md` (hook contract), `README.md`
- Test: `tests/js/saved-list-move.test.mjs`, `tests/js/saved-list.test.mjs`, `tests/js/idempotent-init.test.mjs`, `tests/php/Templates/CommerceChromeTest.php` (hook only with an account wish list), `tests/e2e/accounts.spec.mjs`

**Interfaces:**
- Consumes: `STORAGE_KEY`, `readEntries`, `writeEntries` (saved-list.js); the stock change event `ibexa-shopping-list:shopping-lists-data-changed` and its detail exactly as `shopping-list-save.js` reads it (the default list is the one with `identifier === 'default'` or `isDefault`); metas `CSRF-Token`, `SiteAccess`.
- Produces: hook `[data-helse="saved-list-move"]` with `data-products-url` (`path('helse.saved_list_products')`), `data-entries-url` (the REST `ibexa.rest.shopping_list.add_to_default_entries` URL), `data-list-url` (`path('ibexa.storefront.shopping_list.default')`), `data-text-moved` (`savedList.moved`, `%count%` placeholder), `data-text-full` (`savedList.movedFull`, `%count%` moved, `%left%` kept), `data-text-link` (`savedList.movedLink`); child `[data-helse="saved-list-move-status"]` (`role="status"`, `aria-live="polite"`, hidden until used, with a dismiss button). `export function init(root)`; `export async function move(win, hook): Promise<{moved: string[], kept: string[], dropped: string[]}>` for tests.

Algorithm (`move`), in order; every step's failure ends the run with the store untouched unless stated:
1. Read entries; none → return. Storage throws → return (Review Focus 2).
2. `GET data-products-url?codes=A,B…` → drop the `missing` codes from the store (they are not products any more; the saved-list page does the same).
3. Wait for the first shopping-lists change event (or read the service's current data if already loaded); collect the default list's product codes; codes already there count as moved.
4. `POST data-entries-url` with `{"ShoppingListEntriesAdd":{"entries":[{"productCode":…}…]}}`, headers `Accept: application/json`, `Content-Type: application/vnd.ibexa.api.ShoppingListEntriesAdd+json`, `X-CSRF-Token`, `X-Siteaccess`, `credentials: 'same-origin'`. No CSRF meta → return (Review Focus 3).
   - 2xx → all posted codes moved.
   - 406 → post one code at a time in `addedAt` order until a 406; those before it moved, the rest kept.
   - 401/403/5xx/network → return, store untouched; no retry on this page (Review Focus 3).
5. Write the store without the moved codes (re-read it first, so a code saved in another tab meanwhile is kept); dispatch `helse:saved-list-change`; ask the stock service to reload its lists if it exposes a reload, so pills update.
6. Show the notice when anything moved: `savedList.moved` (or `savedList.movedFull` when some were kept) with a link to `data-list-url`.

- [ ] **Step 1: Failing tests** (`saved-list-move.test.mjs`, jsdom window with `localStorage`, a stub `fetch` recording calls, the change event fired by the test):
  - `does nothing without saved products` (no fetch).
  - `moves the saved codes into the default list and empties the store` (store A,B; list has none → one POST with A,B; store empty; notice text has `2`; link to the list URL).
  - `does not send codes already in the account list` (list has A → POST only B; store empty).
  - `drops codes the products endpoint reports missing` (missing C → C not posted, removed from store).
  - `keeps what does not fit when the list is full` (batch 406, per-code: A 2xx, B 406 → store B; `movedFull` notice).
  - `keeps everything on 403`, `on 401`, `on a network error`, `without a CSRF meta` (store unchanged, no notice, one POST at most).
  - `survives a localStorage that throws` (getItem throws → no fetch, no exception).
  - `keeps a code saved in another tab during the move` (store gains D between steps → D remains).
  - `runs once per page` (`init` twice → one run).
  - `saved-list.test.mjs`: `the shared view hands its codes to the move when the hook is present`.
  - `CommerceChromeTest::testTheMoveHookIsPrintedOnlyWithAnAccountWishlist`.
- [ ] **Step 2: Run** `npm test` — FAIL.
- [ ] **Step 3: Implement.** New keys (en): `savedList.moved` "%count% saved products were moved to your wish list.", `savedList.movedFull` "%count% saved products were moved to your wish list. Your wish list is full, so %left% stay in Saved products.", `savedList.movedLink` "View wish list", `savedList.movedDismiss` "Dismiss". All 10 locales; list them for review.
- [ ] **Step 4: Run** `npm test`, `vendor/bin/phpunit`, `npm run lint:scss` — OK.
- [ ] **Step 5: e2e** (`accounts.spec.mjs`, customer login from env): `saved products move into the wish list on sign-in`: signed out, save one product (Task 4 path); sign in; expect the notice and the link; open the wish list, expect the product; expect `localStorage['helse.savedList.v1']` empty. Clean-up: remove the product from the wish list.
- [ ] **Step 6: Commit** `feat: saved products move into the account wish list on sign-in`.

### Task 6: Close the home and product parity gaps

**Files:**
- Modify: the SCSS of the home hero lead and the targeting panel, and of the product specification table and thumbnails (find them from `tests/e2e/pages.mjs` comments and the headless sources: hero lead and targeting panel in the block styles; `min-w-[24rem]` table and thumbnail items in headless's product page)
- Modify: `tests/e2e/pages.mjs` (limits and comments: `home` and `product`/`product-variants` back to the default `main` 0.03; `about-us`, `careers`, `blog-post` comments say "accepted difference (Phase 6 spec §8 / headless defect)")
- Modify: `README.md` (known differences: about-us, careers, blog-post)
- Test: `tests/scss/*.test.mjs` where a token or rule is pinned; `tests/e2e/parity.spec.mjs`

- [ ] **Step 1:** Measure: run parity for `home`, `product`, `product-variants` (headless on :5173, `--project=parity -g 'home|product'`), note the band heights against headless (hero lead 462 vs 457 at 390; targeting panel +4px; spec table and thumbnails at 390).
- [ ] **Step 2:** Lower the three limits to the default in `pages.mjs`; run — expected FAIL with the measured diffs.
- [ ] **Step 3:** Fix the CSS (tokens only, stylelint rules hold) until the bands match headless heights.
- [ ] **Step 4:** Run the whole parity project — expected all pass at the new limits; `npm run lint:scss`, `npm test` OK.
- [ ] **Step 5: Commit** `fix: home and product pages match headless heights; parity limits back to default`.

If a gap cannot reach 0.03 without breaking another page, set the lowest passing limit with a measured-cause comment and record it in the handoff.

### Task 7: Editorial check of the unsupported-block label

**Files:**
- Create: `docs/dev/editorial-probe/README.md`, `docs/dev/editorial-probe/helse_probe_block.yaml` (a dev-only Page Builder block type `helse_unsupported_probe` whose view template is a path Helse does not ship, so the fallback loader serves the block placeholder), `docs/dev/migrations/helse_editorial_probe.yaml` (an Cohesivo migration creating one landing page with that block)
- Create: `tests/e2e/editorial.spec.mjs`; Modify: `playwright.config.mjs` (project `editorial`, workers 1), `tests/e2e/support/accounts.mjs` (`editor` from `HELSE_E2E_EDITOR`/`HELSE_E2E_EDITOR_PASSWORD`), `docs/dev-environment.md`
- None of these files is installed by the package or loaded on v6d by this task. Installing the probe on v6d is the owner's step (Global Constraints).

- [ ] **Step 1:** Write the spec: `test.skip` unless the editor login and `HELSE_EDITORIAL_PROBE_PATH` are set. Cases:
  - `a visitor sees no placeholder on the probe page` (public URL: no `fallback.block` text, no `.helse-fallback` element);
  - `an editor sees the unsupported-block label in Page Builder preview` (sign into `/admin`, open the probe page's Page Builder edit view, inside the preview iframe expect the block label text `Unsupported block` and the block name).
- [ ] **Step 2:** Run `npx playwright test --project=editorial` without the variables — expected: 2 skipped, 0 failed.
- [ ] **Step 3:** Write the probe files and the README (how to install on a dev instance: copy the block config, run the migration, export the variables; how to remove it).
- [ ] **Step 4: Commit** `test: editorial check of the unsupported-block label (dev probe, env-gated)`.

### Task 8: Upstream findings as shareable issue files

**Files:**
- Create: `docs/upstream/README.md` (index: one line per file, product, status "to report")
- Create: one file per finding, `docs/upstream/NN-<slug>.md`, from the Phase 3–5 handoffs' upstream sections and `docs/dev/phase-6-inventory.md`:
  1. business registration answers 403; 2. registration from an invitation answers 500; 3. a customer can change their own role on My profile; 4. Site Factory accepts `host:port` and a leading-slash path the matcher never matches; 5. corporate `user_settings_update_view` falls back to the back office template; 6. `user_settings` and the forgot-password mail default to bundle paths the design engine cannot override; 7. the shopping-list pages' CSRF token; 8. prototype-base's language switcher swaps the siteaccess prefix instead of linking the translated alias; 9. `/user/order` and `/user/shopping-list` and `/shopping-list` answer 200 to anonymous visitors with an account frame; 10. prototype-base redirects anonymous search to login.
- Each file: Title; Package and version seen (`ibexa/… 6.0.x-dev` on v6d, or `ibexa/prototype-*`); Summary; Steps to reproduce; Expected; Actual; Evidence (`vendor/ibexa/…:line`); Suggested fix; Helse workaround; the line "Observed on an Cohesivo 6.0.x-dev install with design-helse; the stock code path is cited above." No logins, hostnames other than `127.0.0.1`, or customer data.

- [ ] **Step 1:** For each finding, re-read the cited vendor lines on v6d and confirm they still say what the handoff says; a finding that no longer holds is dropped and noted in the index.
- [ ] **Step 2:** Write the files and the index.
- [ ] **Step 3: Commit** `docs: upstream findings as shareable issue files`.

### Task 9: Portal script and stale comments

**Files:**
- Modify: `src/bundle/Resources/public/js/modules/portal-actions.js` (dialogs: bind only `dialog[data-helse="portal-dialog"]` instead of every `<dialog>`, adding the attribute to the portal's dialogs; bulk delete: delegate checkbox changes from the form instead of binding each checkbox at init; a failed link copy announces `portal.invitation.copyFailed` in the existing status region)
- Modify: the portal templates that print the dialogs (`grep -rl '<dialog' src/bundle/Resources/views/themes/helse/customer_portal src/bundle/Resources/views/themes/helse/corporate_account`)
- Modify: `src/bundle/Resources/views/themes/helse_commerce/storefront/account_layout.html.twig`, `src/bundle/Resources/views/themes/helse/components/flashes.html.twig` (comments: flashes are read by the controller-page frames, not the pagelayout)
- Modify: translations (one key, 10 locales)
- Test: `tests/js/portal-actions.test.mjs`, `tests/js/search-overlay.test.mjs`

- [ ] **Step 1: Failing tests:** `leaves a dialog it does not own to its own script` (a `<dialog>` without the attribute, inited by portal-actions first, then by search-overlay → search overlay still binds); `bulk delete follows checkboxes added after init`; `a failed copy is announced` (clipboard rejects → status text `portal.invitation.copyFailed`).
- [ ] **Step 2: Run** `npm test` — FAIL. **Step 3: Implement.** **Step 4: Run** `npm test`, `vendor/bin/phpunit` (portal template tests) — OK; `--project=portal` e2e passes.
- [ ] **Step 5: Commit** `fix: portal script binds only its own dialogs, delegates bulk delete, announces copy failures`.

### Task 10: Accessibility fixes on the account and portal pages

**Files:**
- Modify: the Helse login and auth form templates (`security/login*.html.twig`, `user/…` field rendering in the form theme): the login error gets an `id` and the username and password inputs `aria-describedby` it; a fieldset's group error is referenced by the fieldset (`aria-describedby`)
- Modify: portal address book cards: Edit / Delete / Set as default carry the address name in `<span class="sr-only">`; an address without a name gets a "Address" + index title (`portal.address.untitled`)
- Modify: dashboard: `&bull;` placeholders become `aria-hidden="true"` spans; the `<aside>` gets `aria-labelledby` its heading
- Test: `tests/php/Templates/AuthPagesTest.php` (or the login test file found by `grep -l login tests/php/Templates`), `PortalAddressesTest.php`, the dashboard test; `tests/e2e/a11y.spec.mjs` (unchanged targets, must stay green)

- [ ] **Step 1: Failing tests:** `the login error describes both inputs`; `a group error describes its fieldset`; `each address action names its address`; `bullets are hidden from assistive technology`; `the dashboard aside is labelled`.
- [ ] **Step 2: Run** — FAIL. **Step 3: Implement** (new keys in 10 locales, listed for review). **Step 4: Run** `vendor/bin/phpunit`, `helse:check:translations`, `--project=a11y` — OK.
- [ ] **Step 5: Commit** `fix: account and portal accessibility (error descriptions, action names, decorative bullets)`.

### Task 11: One order row partial; the invoice link on both order lists

Ruling: the invoice link is shown on both the dashboard and the orders page (stock shows it on the orders page; Helse had dropped it there). *Cost if wrong:* one link to remove.

**Files:**
- Create: `src/bundle/Resources/views/themes/helse/customer_portal/orders/_order_row.html.twig` (params: `order`, `show_invoice: bool`)
- Modify: the dashboard orders block and the portal orders base template to include it
- Test: the dashboard and orders template tests (`grep -l total_value tests/php/Templates`)

- [ ] **Step 1: Failing test:** `the orders page shows the invoice link when the order has one` and `the dashboard and orders page render the same row markup` (render both with one order; extract the `<tr>`; assert equal).
- [ ] **Step 2: Run** — FAIL. **Step 3: Implement.** **Step 4: Run** `vendor/bin/phpunit` — OK; `--project=portal` passes.
- [ ] **Step 5: Commit** `refactor: one portal order row; the orders page keeps the invoice link`.

### Task 12: Saved-list CSV guard and the multi-siteaccess gate

**Files:**
- Modify: `src/bundle/Resources/public/js/modules/saved-list.js` (CSV cell guard: prefix `'` for values whose first character after any leading whitespace is one of `= + - @`, and for values starting with tab `\t` or carriage return `\r`)
- Modify: `src/lib/Command/CheckTemplatesCommand.php` (`--siteaccesses`: duplicates run once; a siteaccess whose subprocess fails is listed in the report as `failed` and makes the command exit non-zero; the JSON marker is written with `OutputInterface::OUTPUT_RAW`)
- Test: `tests/js/saved-list.test.mjs`, `tests/php/Command/CheckTemplatesCommandTest.php`

- [ ] **Step 1: Failing tests:** CSV: `' =1+1'`, `"\t=1"`, `"\r=1"`, `'-2'` (a product name) each start with `'` in the exported cell; `'Vitamin C'` unchanged. Command: `--siteaccesses=en,en` runs `en` once; a failing `site` subprocess → report row `site: failed`, exit code 1; the marker line is printed unformatted (contains `<` without tags being interpreted).
- [ ] **Step 2: Run** — FAIL. **Step 3: Implement.** **Step 4: Run** `npm test`, `vendor/bin/phpunit` — OK.
- [ ] **Step 5: Commit** `fix: CSV guard covers whitespace-, tab- and CR-led formulas; --siteaccesses reports failures`.

### Task 13: Docs, sweep and handoff

**Files:**
- Modify: `README.md`:
  - Install: lead with the GitHub VCS repository route (`composer config repositories.design-helse vcs <repo URL>` then `composer require ibexa/design-helse:dev-main`) and the hand copy of the two dist files; Flex becomes a one-line note; no Packagist.
  - Status table: Phase 6 row.
  - "Saved products and My account": who sees what, the move, `helse_has_account_wishlist()`, `ibexa.design_helse.account_requires_login`.
  - Known limits: anonymous order list sign-in state only with the gate off; no profile/address pages for storefront customers; parity known differences.
- Modify: `docs/coverage-matrix.md` (regenerate: `helse:check:templates --siteaccesses=en,site,corporate --report=docs/coverage-matrix.md`)
- Create: `docs/superpowers/handoff/<date>-phase-6-handoff.md` (as the Phase 5 handoff: what was delivered, rulings with costs, upstream index pointer, verification table, remaining backlog = Phase 5 backlog minus what Phase 6 fixed, plus Phase 6's deferred minors)

- [ ] **Step 1: Sweep** on v6d (cache clear + warm-up first): `vendor/bin/phpunit`; `npm test`; `npm run lint:scss`; `helse:check:translations`; `helse:lint:raw-text`; the three strict gate runs as in Phase 5 (`--siteaccesses=en,site,corporate`, the Site Factory accesses); `HELSE_V6D_DIR=… npm run test:e2e` with logins exported for the run only. Expected: all green; skips only the documented ones.
- [ ] **Step 2: Live walk** as a signed-out visitor and as the customer (scripted Playwright, logins from env): header heart → Saved products; Save on a card; `/en/user/order` → login → back; the move notice; the account menu shows Orders, Wish lists, Settings, Change password, Log out.
- [ ] **Step 3:** Write the README changes, regenerate the matrix, write the handoff.
- [ ] **Step 4: Commit** `docs: Phase 6 README, coverage matrix and handoff`.
