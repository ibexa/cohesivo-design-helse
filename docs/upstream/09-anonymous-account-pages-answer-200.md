# Account pages of the storefront and shopping lists answer 200 to anonymous visitors

**Package and version seen:** `ibexa/storefront` 6.0.x-dev and `ibexa/shopping-list` 6.0.x-dev.

## Summary

`/user/order`, `/user/shopping-list` and `/shopping-list` (and the list create and add pages) have no login requirement. For a signed-out visitor each runs its query as the shared Anonymous user and renders an account page: an empty order list, the "no default list" page, an empty shopping list index, a create form. Neighbouring pages are gated: `/user/order/{id}` checks the `View` permission, and the change-password and settings pages require `IS_AUTHENTICATED_REMEMBERED` and redirect to the login page.

This describes the **stock** behaviour. Helse gates these routes itself (below), so a design-helse site no longer shows it.

## Steps to reproduce

1. On an install with the storefront and shopping lists, without design-helse's gate (or with it switched off), request these without a session:
   - `GET <siteaccess>/user/order`
   - `GET <siteaccess>/user/shopping-list`
   - `GET <siteaccess>/shopping-list`
   - `GET <siteaccess>/shopping-list/create`
2. Each answers 200 (observed on the installed v6d before the gate; `/user/order/<unknown id>` answers 404 and an existing order is access-checked).

## Expected

A redirect to the login page, as for `/user/settings/list` and `/user/change-password`; at least for the order list.

## Actual

200 with an account page for the Anonymous user. For the order list the query is scoped to the current user, so what a visitor sees is the list of orders owned by the Anonymous user. On the observed install that list was empty; whether guest checkouts create orders owned by that user was not checked, and if they do, the stock template would show them to every visitor.

## Evidence

- `vendor/ibexa/storefront/src/bundle/Resources/config/routing.yaml:16-18`: `ibexa.storefront.order.list` at `/user/order`.
- `vendor/ibexa/storefront/src/bundle/Controller/Order/ListController.php:54-64`: `listAction()` builds `OrderQuery(new OwnerCriterion($data->getCurrentUser()))` for whoever is current; no `denyAccessUnlessGranted`.
- `vendor/ibexa/storefront/src/bundle/Controller/Order/DetailController.php:73-74`: by comparison, the detail page checks `View`.
- `vendor/ibexa/storefront/src/bundle/Resources/config/routing.yaml:29-31`: `ibexa.storefront.shopping_list.default` at `/user/shopping-list`.
- `vendor/ibexa/storefront/src/bundle/Controller/ShoppingList/DefaultViewController.php:29-55`: looks up the default list of the current user, renders `no_default_list.html.twig` or redirects; no check.
- `vendor/ibexa/shopping-list/src/bundle/Controller/ShoppingListListController.php:37-42`: `/shopping-list` with no check.
- `vendor/ibexa/user/src/lib/EventListener/PerformAccessCheckSubscriber.php:27-40` and `vendor/ibexa/user/src/contracts/Controller/AuthenticatedRememberedCheckTrait.php:13-16`: the mechanism the settings and change-password controllers use to require a login; the storefront controllers above do not use it.

## Suggested fix

Require `IS_AUTHENTICATED_REMEMBERED` for the order list, the default-list redirect and the shopping-list pages (a `#[IsGranted]` attribute or the existing `RestrictedControllerInterface`), so an anonymous visitor is sent to the login page and back.

## Helse workaround

design-helse's `AccountGateSubscriber` throws an `AccessDeniedException` for these routes on signed-out main GET/HEAD page loads on Helse siteaccesses, so the firewall redirects to the login page and returns the visitor to the page they asked for. XHR, REST and non-GET requests are not touched. The parameter `ibexa.design_helse.account_requires_login: false` switches it off.

Observed on an Ibexa DXP 6.0.x-dev install with design-helse; the stock code path is cited above.
