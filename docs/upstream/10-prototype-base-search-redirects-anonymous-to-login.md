# prototype-base's search page redirects anonymous visitors to the login page

**Package and version seen:** `ibexa/prototype-base` dev-v6-dev (with `ibexa/admin-ui` 6.0.x-dev and `ibexa/user` 6.0.x-dev).

## Summary

The public `/search` page is served by a controller that extends the back office base controller. That base class requires an authenticated user, so an anonymous visitor is redirected to the login page, with or without a query. The other public controllers of the package extend core's controller instead.

## Steps to reproduce

1. On an install with prototype-base, without a session, request `http://127.0.0.1:8000/en/search?search%5Bquery%5D=test` (or `/en/search`).
2. The response is a 302 to the siteaccess's login page. The back office search route `/en/adminsearch` answers 200, so the site and the firewall are not at fault.

## Expected

The search page is public for the content types it searches.

## Actual

302 to `/en/login`.

## Evidence

- `vendor/ibexa/prototype-base/src/bundle/Resources/config/routing.yaml:1-3`: `base.search` at `/search`.
- `vendor/ibexa/prototype-base/src/bundle/Controller/SearchController.php:13,33`: `use Ibexa\Contracts\AdminUi\Controller\Controller; class SearchController extends Controller`.
- `vendor/ibexa/admin-ui/src/contracts/Controller/Controller.php:17-19`: the base class implements `RestrictedControllerInterface` and uses `AuthenticatedRememberedCheckTrait`.
- `vendor/ibexa/user/src/contracts/Controller/AuthenticatedRememberedCheckTrait.php:13-16`: `performAccessCheck()` calls `denyAccessUnlessGranted('IS_AUTHENTICATED_REMEMBERED')`.
- `vendor/ibexa/user/src/lib/EventListener/PerformAccessCheckSubscriber.php:27-40`: runs that check for every such controller.
- For comparison, `vendor/ibexa/prototype-base/src/bundle/Controller/{Menu,Sitemap,Manifest,Breadcrumb}Controller.php:11` extend `Ibexa\Bundle\Core\Controller`, which has no such check.

## Suggested fix

Extend `Ibexa\Bundle\Core\Controller` (or `AbstractController`) in `SearchController`, or override `performAccessCheck()` with an empty body, as the application controller of corporate-account does for its public form.

## Helse workaround

None for the redirect itself. design-helse's own search suggestions route (`helse.search_suggest`) is separate; the Helse search results page can only be checked signed in on installs with this controller, and the e2e parity and accessibility runs of that page are skipped with a note.

Observed on an Ibexa DXP 6.0.x-dev install with design-helse; the stock code path is cited above.
