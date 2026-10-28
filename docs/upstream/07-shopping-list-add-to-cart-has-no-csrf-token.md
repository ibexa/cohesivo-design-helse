# "Add all to cart" on a shopping list posts without a CSRF token

**Package and version seen:** `ibexa/storefront` 6.0.x-dev (with `ibexa/shopping-list` 6.0.x-dev).

## Summary

The shopping list page offers "Add all to cart" as a plain HTML form that posts to `ibexa.storefront.shopping_list.add_to_cart`. The form has no CSRF token and the controller checks none. The other mutating shopping-list forms are Symfony forms (the delete form, for example, is built with `form_start`). A page on another site can therefore submit that form in a signed-in customer's browser and add the customer's list to their cart.

## Steps to reproduce

1. Sign in as a customer who owns a non-empty shopping list, and note the list identifier from `/shopping-list/<identifier>`.
2. From any other page, submit `POST <siteaccess>/shopping-list/<identifier>/add-to-cart` with no body fields (an auto-submitting form is enough).
3. The request is accepted and redirects to the cart, now holding the list's products.

The exposure depends on the session cookie's `SameSite` setting: with `Lax` or `Strict` a cross-site POST does not carry the session. The observed install's `config/packages/framework.yaml` does not set it, and a cross-site request was not tried. The missing token is verifiable from the template and controller alone.

## Expected

The form includes a token and the controller refuses a request without a valid one, as for the other state-changing forms of the storefront.

## Actual

No token is rendered and none is checked.

## Evidence

- `vendor/ibexa/storefront/src/bundle/Resources/views/themes/storefront/shopping_list/view.html.twig:29-42`: `<form method="post" action="{{ path('ibexa.storefront.shopping_list.add_to_cart', ...) }}">` with only the button, no `csrf_token()` field.
- `vendor/ibexa/storefront/src/bundle/Resources/config/routing.yaml:45-48`: the route, `methods: [POST]`.
- `vendor/ibexa/storefront/src/bundle/Controller/ShoppingList/AddToCartController.php:27-49`: `addToCart()` loads the list, adds it to the cart and redirects; no token check.
- `vendor/ibexa/storefront/src/bundle/Resources/views/themes/storefront/shopping_list/view.html.twig:52`: for comparison, the delete form uses `form_start(delete_form)`.

## Suggested fix

Render `<input type="hidden" name="_token" value="{{ csrf_token('shopping_list_add_to_cart') }}">` in the form and check it with `isCsrfTokenValid()` in the controller, or convert the button to a Symfony form type as the delete action is.

## Helse workaround

None yet. design-helse's `helse_commerce/shopping_list/view.html.twig` keeps the stock form for parity; it can add the field as soon as the controller checks it, since an extra field is harmless before that.

Observed on an Ibexa DXP 6.0.x-dev install with design-helse; the stock code path is cited above.
