# Side task: make prototype-base's search page public

**Repo:** `/Users/kamil/Work/Repositories/prototype-base` (`ibexa/prototype-base`, GitLab `ibexa-sa/prototype-base`, default branch `master`).
**Follow-up repo:** this one (design-helse), once a prototype-base version with the fix is installed on v6d.

## Problem

Anonymous visitors to `/en/search` (route `base.search`) get `302 → /en/login`. Found in design-helse Phase 2 Task 15; diagnosis in `docs/dev-environment.md` ("Anonymous `/en/search` redirects to `/en/login`").

Cause: `src/bundle/Controller/SearchController.php` extends `Ibexa\Contracts\AdminUi\Controller\Controller`. That back-office base class uses `AuthenticatedRememberedCheckTrait`, whose `performAccessCheck()` requires `IS_AUTHENTICATED_REMEMBERED`. The site front end is public, so every anonymous search ends on the login page.

Every other front-end controller in prototype-base (`MenuController`, `BreadcrumbController`, `ManifestController`, `SitemapController`) extends `Ibexa\Bundle\Core\Controller`, which has no such check.

## Fix

1. Branch from `master` in prototype-base (e.g. `public-search-controller`).
2. Test first (`tests/bundle/Controller/SearchControllerTest.php`): assert that `SearchController` does not use `AuthenticatedRememberedCheckTrait` / is not an AdminUi `Controller` (for example `assertNotInstanceOf(\Ibexa\Contracts\AdminUi\Controller\Controller::class, …)` via reflection), and, if practical, that `search()` renders for a request with no token. Run it and see it fail.
3. Change `SearchController` to extend `Ibexa\Bundle\Core\Controller`, like its siblings. Check the methods it relies on (`render()`) exist there; `FormFactory` stays injected. If that turns out to be impractical, fall back to overriding `performAccessCheck()` as a documented no-op ("the search page is public").
4. `latestContent()` and `relatedContent()` live on the same controller and are rendered as sub-requests from public pages; confirm they keep working anonymously after the change.
5. Run prototype-base's checks: `vendor/bin/phpunit`, `vendor/bin/php-cs-fixer fix --dry-run`, `vendor/bin/rector --dry-run`.
6. Commit. **Ask before pushing or opening the merge request** (shared GitLab repo).

## Verify on v6d

v6d installs prototype-base under `vendor/`; vendor is never patched by hand. Once a version containing the fix is available (or temporarily via a Composer path repository pointing at the local clone, reverted afterwards — ask first, it changes v6d's `composer.json`/lock):

```bash
curl -sI 'http://127.0.0.1:8000/en/search?search%5Bquery%5D=helse'   # expect 200, not 302
```

Also check logged in, and that `/en/adminsearch` (back office) still requires login.

## Follow-up in design-helse

- Un-skip the search-page entries in `tests/e2e/pages.mjs` (parity) and `a11y.spec.mjs` (search results), run `npm run test:e2e`, and set a real threshold for the search parity entry.
- Strengthen the no-JS "trigger navigates" check in the smoke/nojs spec to assert the search results page loads.
- Update `docs/dev-environment.md` (the section above becomes "fixed in prototype-base x.y.z") and the Phase 2 handoff's upstream findings.
