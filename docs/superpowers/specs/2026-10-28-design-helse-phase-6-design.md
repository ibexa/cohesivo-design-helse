# design-helse Phase 6: Saved products, My account, and 1.0 tidy-up

Status: approved scope, 2026-10-28. Extends the binding spec `2026-10-23-design-helse-design.md`; where the two
disagree on the account area or the wish list, this document wins.

## 1. Intent and why

Phases 1–5 shipped every surface. Using the storefront as a visitor shows one thing that makes no sense: the
**"My account"** frame (heading, menu, breadcrumb) answers signed-out visitors. A guest who clicks the header's wish
list heart lands on "My account › My wish list" with Edit and Delete buttons for a list they can never own (Cohesivo
refuses shopping lists to the Anonymous user). The account menu offered them "Change password" and "Log out". The order
list shows a sign-in prompt inside an account frame.

The product owner's model, in their words: saving products should not live under "My account" if it works for
anonymous visitors; "My account" is for signed-in users, where they see orders, the wish lists saved to their account,
change the password, and do the other things one normally does there. When a visitor who saved products signs in,
those products should **move** into their account wish list.

Phase 6 also closes the release questions left by the Phase 5 handoff ("Before 1.0") and the parts of the backlog that
matter for a demo and for partners reading the code.

Purposes keep the spec §1 order: a reliable sales demo first, a partner reference second.

## 2. Goals

### A. Saved products (signed out)

- A signed-out visitor saves products to **Saved products**, the browser-local list Helse already has
  (`helse.savedList.v1` in localStorage, page `/<siteaccess>/_helse/list`, share link, CSV, print). Nothing about it
  says "account".
- This holds **with and without** the wish list bundle (`ibexa/shopping-list`). Today, with the bundle, every visitor
  gets the Cohesivo wish list pill and the heart links to `/user/shopping-list`; from Phase 6 that is only for signed-in
  visitors.
- Header: signed out, the heart links to Saved products with its count badge (the existing `_saved_list_link`
  partial). Signed in with the wish list bundle, it links to the account wish list (`ibexa.storefront.shopping_list.default`).
  Signed in without the bundle, it stays Saved products (there is no account list to move to).
- Product Save buttons (cards, product page) follow the same rule: signed out → the saved-list toggle
  (`components/product_save`); signed in with the bundle → the existing Cohesivo wish list pill.
- The decision is made with the same check the header's account link uses today (`is_granted('IS_AUTHENTICATED_REMEMBERED')`),
  so the HTML stays cacheable per user context exactly as the header already is (spec caching rule: nothing
  user-specific in cacheable HTML; signed-in vs signed-out is the user-context split Cohesivo's HTTP cache already makes).

### B. Moving saved products into the account on sign-in

- On the first page a signed-in visitor loads (any front page with the storefront and the wish list bundle), if the
  browser's Saved products is non-empty, the codes are added to the user's **default wish list** and removed from the
  browser. The visitor sees one polite notice: "N saved products were moved to your wish list" with a link to it
  (an `aria-live` status, not a modal; dismissible; no notice when nothing moved).
- It must be safe and idempotent:
  - codes already in the account list are not sent again (Cohesivo rejects a whole batch on one duplicate);
  - a code that no longer resolves to a product is dropped, and must not block the others (Cohesivo also rejects the
    whole batch on one invalid code);
  - on the list limit (HTTP 406) the codes that fit are moved and the rest stay in the browser, with a notice that the
    list is full;
  - on any other failure (network, 401/403, no CSRF meta) nothing is removed from the browser and it retries on a
    later page load; it never loops within a page;
  - two tabs signing in at once must not double-add (the duplicate filter covers it; the second tab finds an empty
    store or already-present codes).
- Transport: the stock REST endpoint the storefront JS already uses (`POST %rest_prefix%/shopping-list/default/entries`,
  `ShoppingListEntriesAdd` payload, `X-CSRF-Token` and `X-Siteaccess` from the layout metas). Server-side import at
  login is impossible (localStorage is browser-only). *Builder's call:* whether to reuse `window.ibexaShoppingList`
  (which already loads the lists and entries) or call REST directly; per-code requests or one filtered batch.
- Sign-out does **not** copy the account list back into the browser.

### C. My account (signed in only)

- Every storefront account page requires a signed-in user. A signed-out visitor who opens one is sent to the sign-in
  page and, after signing in, back to the page they asked for (Symfony's saved target path; no `_target_path` field
  needed). Pages:
  - `ibexa.storefront.order.list` (`/user/order`), `ibexa.storefront.order.detail`;
  - `ibexa.storefront.shopping_list.default` (`/user/shopping-list`) and the `ibexa.shopping_list.*` pages (list,
    view, create, update, delete, add);
  - `ibexa.user_profile.change_password`, `ibexa.user_settings.list`, `ibexa.user_settings.update` (already gated by
    Cohesivo; listed for completeness and tests).
- Mechanism: the bundle denies access for those route names when the visitor is not `IS_AUTHENTICATED_REMEMBERED`
  (an `AccessDeniedException` on `kernel.controller`, the same path Cohesivo's own `RestrictedControllerInterface`
  takes), so the firewall's form-login entry point redirects and saves the target path. No project `access_control`
  is needed. It applies on siteaccesses whose design is Helse; the corporate portal keeps its own gate. A bundle
  parameter switches it off (`ibexa.design_helse.account_requires_login`, default `true`). *Builder's call:* the exact
  hook (controller listener vs request listener), as long as XHR/REST and non-GET requests are not turned into login
  redirects they would not have had.
- The account menu, in this order: **Orders**, **Wish lists**, **Settings**, **Change password**, **Log out**.
  Settings (`ibexa.user_settings.list`) is added through the supported menu event
  (`ibexa.storefront.user_menu.configure`); Wish lists is the stock item (present only with the bundle and the
  policy). Labels come from the Helse catalogue.
- The menu change already made on `main` (uncommitted) — signed-out visitors do not get "Change password" and "Log
  out" — is kept as defence in depth for installs that switch the gate off.
- Header: signed in, the account icon opens My account (Orders, as today); signed out, Sign in (as today).
- The order list's in-frame sign-in state stays for installs with the gate off; it is no longer reachable by default.
  This closes the "Anonymous `/user/order`" open decision from the Phase 5 handoff.
- Profile details and an address book for storefront customers are out of scope (§8).

### D. Release tidy-up ("Before 1.0")

- **Install channel.** No Packagist and no Flex recipe for now; the package is installed from the GitHub repository
  (Composer VCS repository) and the two dist files are copied by hand. The README install section leads with that
  route; the Flex sentence becomes a footnote. `ibexa.json` stays (harmless). The owner publishes the repository.
- **Translations.** The native review of every string in `docs/translations-needing-review.md` is done and approved.
  The file is reset to list only strings added after 2026-10-28 (Phase 6's own new keys), so the process keeps working.
- **Parity.** Close the two measured gaps that are Helse's: home (hero lead 5px, targeting panel 4px taller than
  headless; target: home back to the default 0.03) and product/product-variants at 390px (the headless spec table's
  minimum width and its 9px taller thumbnails; target: the default 0.03). Careers and blog-post stay raised and are
  documented as headless defects (headless has no CareersView registration and no factbox renderer). about-us stays
  raised as an accepted difference (§8).
- **Upstream findings as shareable issues.** One self-contained Markdown file per finding under `docs/upstream/`
  (title, product/package, version seen, steps to reproduce on a stock install, expected, actual, evidence with
  `file:line`, suggested fix, Helse's workaround). Starting set, from the Phase 3–5 handoffs: business registration
  403, from-invite 500, self role change on My profile, the Site Factory public-access validator (host:port and
  leading slash), corporate `user_settings_update_view`, the `user_settings`/mail bundle-path defaults, the
  shopping-list CSRF token, the language switcher's prefix-swap links, the anonymous `/user/order` and shopping-list
  pages answering 200, prototype-base anonymous search redirect. An index file lists them.
- **Editorial check.** A Playwright test that signs into the back office as an editor, opens Page Builder preview on
  the block showcase page and asserts the unsupported-block label shows there and not on the public page. It reads
  the login from environment variables and is skipped without them (credentials rule).
- **Backlog.** The Phase 5 minors that affect visitors or partners reading the code are fixed (§5 lists them); the
  rest stay in the backlog, carried to the Phase 6 handoff.

### E. Calls made after the builder check (the builder's questions, settled)

- **"Has an account wish list" means signed in *and* allowed to edit shopping lists.** On v6d the shopping-list
  policies come from the "Shopping List User" role on the Customers group only; an editor or a corporate member may be
  signed in without them. One Twig test, `helse_has_account_wishlist()`: the wish list bundle is installed,
  `IS_AUTHENTICATED_REMEMBERED`, and the shopping-list edit policy (the same check the stock
  `can_edit_shopping_list` comes from). Everywhere §2A says "signed in with the bundle", read this test. Without it the
  visitor keeps Saved products (header link, Save toggles) even when signed in, and the move never runs. Caching:
  roles are part of Cohesivo's user-context hash, so the split stays per user context. *Cost if wrong:* a signed-in user
  without the policy gets the browser list instead of an account list — which is what they can actually use.
- **Invalid codes vs policy 403.** The REST endpoint answers 403 for both. The move resolves the codes first through
  the saved list's products endpoint (`helse.saved_list_products`, which reports `missing` codes), drops the missing
  ones, filters out codes already in the account list, and only then posts. A 403 after that is treated as "not
  allowed": keep everything in the browser, do not retry on this page.
- **Corporate siteaccess.** §2A–C apply on every siteaccess that renders the Helse storefront header, `corporate`
  included (signed-out portal visitors get Saved products; the gate covers the storefront account routes there too,
  redirecting to that siteaccess's login). "The corporate portal keeps its own gate" means the `/customer-portal/*`
  pages, which are unchanged. `portal.spec.mjs` gets a signed-out header case.
- **Other save controls.** The cart line's "add to wish list" follows the rule: signed out (or no account wish list)
  it is the Saved products toggle; with an account wish list, the stock action as today. The shared saved-list view's
  "Save these to my list": with an account wish list, the codes go into the browser store and the move runs at once
  (one code path, one notice); otherwise as today.
- **Upstream issue evidence.** Steps are derived from the vendor code (`file:line`) and from what was observed on v6d,
  and each file says so ("Observed on an Cohesivo 6.0.x-dev install with design-helse; the stock path is …"). No clean
  install is set up for this.

## 3. Non-goals

- Packagist publication, a Flex recipe, a Symfony recipe endpoint.
- A CSP nonce/hash hook for the no-FOUC script (stays a README known limit).
- Copying the account wish list back to the browser on sign-out; merging into a non-default list; choosing the target
  list.
- Changing Cohesivo's shopping-list policies or the Anonymous role on v6d.
- Re-verifying the upstream findings on a clean Cohesivo install.
- Profile-edit and address-book pages for storefront customers (§8).
- Matching headless on about-us (§8).
- The corporate customer portal's own gate and menu (unchanged).
- Closing the careers/blog-post parity gaps (they are headless defects).

## 4. Anti-goals

- A signed-out visitor sees any "My account" frame, account menu, or account wording.
- A visitor's saved products are lost on sign-in (moved = present in the account list before removed from the browser).
- Anything user-specific (names, counts, list contents) printed into cacheable HTML.
- The sign-in redirect becomes an open redirect, or REST/XHR calls start answering with a login page.
- New untranslated strings (R1: every new key in all 10 catalogues).

## 5. Backlog folded into Phase 6

From the Phase 5 handoff "Remaining backlog" and the parked rulings:

- `portal-actions.js`: `fresh(root,'dialog')` claims every `<dialog>` (safe only by init order) → scope it to the
  portal's own dialogs; bulk delete binds checkboxes at init → delegate; a failed link copy is silent → announce it.
- Stale comments: `account_layout` and `components/flashes.html.twig` ("read by the pagelayout").
- Login error linked to its input (`aria-describedby`), fieldset group errors referenced.
- Address book: per-card action names carry the address name (`sr-only`); `&bull;` placeholders not read aloud;
  the dashboard's unlabelled `<aside>`.
- Orders: one invoice-link decision for the dashboard and the orders page; the duplicated row markup becomes one partial.
- The saved list's CSV guard covers leading tab, carriage return and whitespace-led formulas.
- `--siteaccesses`: a failed siteaccess is reported, not silently dropped from `--report`; duplicates de-duplicated;
  the JSON marker written raw.

Everything else in the Phase 5 backlog is carried forward unchanged.

## 6. Constraints

All Global Constraints of Phases 1–5 hold: R1 translations in 10 locales; no raw UI text; tokens only; theme
placement and the storefront guards; hook contracts for storefront rewrites; `@ibexadesign/…` references only;
v6d rules (no composer, dist files copied by hand, `cache:clear --env=prod` then warm-up); the credentials rule
(never write a login to a file; e2e reads logins from the environment); Playwright with `channel: 'chrome'`.
Work happens on a branch from `main`; merge and push are the owner's call.

## 7. Left to the builder

The hook for the gate (within §2C's limits), the JS shape of the move (§2B), the notice's markup (from existing
components), test split, task order, and how the Saved products page is labelled in breadcrumbs (no "account").

## 8. Decisions by the product owner (2026-10-28)

1. **Profile and addresses: left out.** My account is Orders, Wish lists, Settings, Change password, Log out. Cohesivo
   ships no profile-edit or address-book page for storefront customers; building them is a possible later phase.
2. **about-us parity: accepted.** Helse lists 7 children, headless 9 (headless also shows the Our Teams and Stores
   sub-folders that the prototype `folder` query leaves out). The raised limit stays and is documented as a known
   difference.
