# Business account registration page answers 403 to every anonymous visitor

**Package and version seen:** `ibexa/corporate-account` 6.0.x-dev (with `ibexa/user` 6.0.x-dev, `ibexa/core` 6.0.x-dev).

## Summary

`/customer-portal/register` is the public application form for a new business account. Its controller opts out of the login check, but loads the application's parent location through the permission-checked location service. The anonymous role cannot read that location, so the page answers 403 for exactly the visitors it is meant for. The confirmation and wait pages are reachable, so the flow is only broken at its first step.

## Steps to reproduce

1. Use an install with `ibexa/corporate-account` and a siteaccess that loads the customer portal routes (on the observed install, a siteaccess of the corporate group).
2. Without signing in, request `GET <siteaccess>/customer-portal/register`, for example `http://127.0.0.1:8000/corporate/customer-portal/register`.
3. Compare with the same path on a siteaccess that does not load the portal routes: that one answers 404, which is expected.

## Expected

The form renders for an anonymous visitor (the controller declares it public), or the visitor is sent to the login page.

## Actual

HTTP 403 with no login redirect. The cause is derived from the code, not traced at runtime: `createAction()` calls `loadLocationByRemoteId()` for the application parent location, which an anonymous user is not permitted to read.

## Evidence

- `vendor/ibexa/corporate-account/src/bundle/Resources/config/routing_customer_portal.yaml:110-113`: the route, mapped to `ApplicationController::createAction`.
- `vendor/ibexa/corporate-account/src/bundle/Controller/CorporatePortal/ApplicationController.php:62-64`: `performAccessCheck()` is empty, so the controller is public by design.
- `vendor/ibexa/corporate-account/src/bundle/Controller/CorporatePortal/ApplicationController.php:74-76`: `loadLocationByRemoteId($this->corporateAccount->getApplicationParentLocationRemoteId())`, using the permission-aware `LocationService`.
- `vendor/ibexa/corporate-account/src/bundle/Controller/CorporatePortal/ApplicationController.php:79-82`: the form is built from that location.

## Suggested fix

Load the parent location with `Repository::sudo()` (it is only used as the parent of the application being created), or ship the `content/read` grant for that one location with the anonymous role in the install data. The create step already runs through the application service, so only the read needs elevating.

## Helse workaround

None. design-helse ships the registration, confirmation and wait templates (they are covered by template tests), but the form itself cannot be seen anonymously until the permission is fixed. A site owner can grant Anonymous read access to the application parent location.

Observed on an Ibexa DXP 6.0.x-dev install with design-helse; the stock code path is cited above.
