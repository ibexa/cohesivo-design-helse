# user_settings and forgot-password mail defaults are bundle paths that a design cannot override

**Package and version seen:** `ibexa/user` 6.0.x-dev (`ibexa/design-engine` 6.0.x-dev for the resolver, `ibexa/admin-ui` 6.0.x-dev for the templates the mail needs).

## Summary

Most user pages are configured with `@ibexadesign/...` names, which the design engine resolves through the siteaccess's theme list, so a design can supply its own. The settings pages and the two mails are configured with `@@IbexaUser/...` bundle paths instead. The design engine only rewrites names in the design namespace, so these are loaded verbatim from the bundle and no design can replace them without changing the configuration of every siteaccess. The mail templates also extend templates that exist only in the admin theme, so on a front design without them the mail cannot render.

## Steps to reproduce

1. Install `ibexa/user` with a front design that provides its own `user/settings/*` and `forgot_password/mail` templates but does not include the admin theme.
2. Open `<siteaccess>/user/settings/list` signed in: the design's template is not used.
3. Request a password reset for an existing account: the mail is built from `@@IbexaUser/forgot_password/mail/forgot_user_password.html.twig`, which extends `@ibexadesign/ui/mail/base_mail_template.html.twig`. Under a design without `ui/mail/*` that resolves to a fallback with no `from` or `body` block, so the notification cannot be built.

Step 3 was derived from the code and the template search order; no mail was sent on the observed install.

## Expected

The defaults use `@ibexadesign/...` names (as the other user pages do), or the settings are semantic configuration a design can set per design.

## Actual

`user_settings.templates.list`, `user_settings.templates.update`, `user_forgot_password.templates.mail` and `user_invitation.templates.mail` default to bundle paths. They are plain parameters, so overriding them needs a compiler pass or per-siteaccess configuration.

## Evidence

- `vendor/ibexa/user/src/bundle/Resources/config/ibexa_core_default_settings.yaml:9`: `user_forgot_password.templates.mail: "@@IbexaUser/forgot_password/mail/forgot_user_password.html.twig"`.
- `vendor/ibexa/user/src/bundle/Resources/config/ibexa_core_default_settings.yaml:26`: `user_invitation.templates.mail: "@@IbexaUser/invitation/mail/user_invitation.html.twig"`.
- `vendor/ibexa/user/src/bundle/Resources/config/ibexa_core_default_settings.yaml:37-38`: `user_settings.templates.list` and `.update`.
- `vendor/ibexa/design-engine/src/lib/Templating/ThemeTemplateNameResolver.php:29-40`: only names containing the design namespace (`@ibexadesign`) are rewritten.
- `vendor/ibexa/user/src/contracts/Notification/UserPasswordReset.php:33-38`: loads the configured template and renders its `subject`, `from` and `body` blocks.
- `vendor/ibexa/user/src/bundle/Resources/views/forgot_password/mail/forgot_user_password.html.twig:1,18`: extends `@ibexadesign/ui/mail/base_mail_template.html.twig` and includes `@ibexadesign/ui/mail/components/action_btn.html.twig`.
- `vendor/ibexa/admin-ui/src/bundle/Resources/views/themes/admin/ui/mail/base_mail_template.html.twig:1-3`: the only package with `ui/mail/base_mail_template`, in the `admin` theme.

## Suggested fix

Default the four values to `@ibexadesign/...` names and ship the templates in a theme that every front design includes, so a design can override them through its own theme. The admin-ui package already ships design-namespaced mail templates (`themes/admin/account/forgot_password/mail.html.twig` and `themes/admin/user/invitation/mail.html.twig`), which shows the intended shape; the settings pages and the shared `ui/mail/*` base would need the same treatment.

## Helse workaround

design-helse sets `user_settings.templates.list`, `user_settings.templates.update` and `user_forgot_password.templates.mail` for its own siteaccess groups only, in a compiler pass (`UserTemplatesPass`), never at the default scope, and ships `ui/mail/**` so the stock mail blocks resolve.

Observed on an Ibexa DXP 6.0.x-dev install with design-helse; the stock code path is cited above.
