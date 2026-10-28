# Registration from an invitation answers 500 for an unknown hash

**Package and version seen:** `ibexa/user` 6.0.x-dev (`ibexa/core` 6.0.x-dev).

## Summary

`registerFromInvitationAction()` looks the invitation up by the hash in the URL and only handles the case where the invitation exists but is not valid. For a hash that matches no invitation the persistence handler throws `NotFoundException`, which the controller does not catch, and the visitor gets a 500 page instead of a 404 (or the 401 that the controller already uses for invalid invitations).

## Steps to reproduce

1. On an install with `ibexa/user`, request `GET <siteaccess>/from-invite/register/<any string that is not an invitation hash>` without signing in, for example `http://127.0.0.1:8000/en/from-invite/register/abc`.
2. The same on a second siteaccess (`/corporate/from-invite/register/abc`) gives the same result.

## Expected

A client error: 404 for an unknown hash, as for any other unknown resource, and 401/403 for an expired or used one.

## Actual

HTTP 500 ("This page hit a snag" in the observed design) before any template of the registration page runs. That the cause is the uncaught `NotFoundException` is derived from the code; the exception was not inspected at runtime.

## Evidence

- `vendor/ibexa/user/src/bundle/Resources/config/routing.yaml:40-47`: routes `/from-invite/register/{inviteHash}` and `/user/from-invite/register/{inviteHash}`.
- `vendor/ibexa/user/src/bundle/Controller/UserRegisterController.php:72`: `getInvitation($request->get('inviteHash'))`, not wrapped.
- `vendor/ibexa/user/src/bundle/Controller/UserRegisterController.php:74-76`: only `isValid()` is handled (`UnauthorizedHttpException`).
- `vendor/ibexa/user/src/lib/Invitation/InvitationService.php:137-142`: `getInvitation()` delegates to the handler.
- `vendor/ibexa/user/src/lib/Invitation/Persistence/Handler.php:49-56`: `throw new NotFoundException('invitation', $hash)` for an empty row.

## Suggested fix

Catch `NotFoundException` in `registerFromInvitationAction()` and throw `NotFoundHttpException` (or treat it like the invalid case). A guessed or mistyped link then gets an error page the design can style.

## Helse workaround

None needed for the page: the 500 is rendered inside the Helse error page, so the chrome is intact. The invitation form itself is covered by template tests only, since no valid invitation exists on the observed install.

Observed on an Ibexa DXP 6.0.x-dev install with design-helse; the stock code path is cited above.
