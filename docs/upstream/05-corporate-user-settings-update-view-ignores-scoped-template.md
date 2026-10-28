# user_settings_update_view ignores a siteaccess group's user_settings.templates.update

**Package and version seen:** `ibexa/user` 6.0.x-dev, with `ibexa/corporate-account` 6.0.x-dev (which sets the value that is ignored).

## Summary

The user settings update page is rendered through the `user_settings_update_view` content view. Its built-in default rule gets its template from a container parameter reference to the **default** scope's `user_settings.templates.update`, resolved once at container build time. A value set for a siteaccess group is never read by that rule. Corporate-account sets one for its group, so the customer portal's settings update page renders the stock (back office oriented) template, which includes a template that exists only in the admin theme.

## Steps to reproduce

1. Install `ibexa/user` and `ibexa/corporate-account`, with a siteaccess in `corporate_group` and a design that does not include the admin theme.
2. Sign in on that siteaccess and open `<siteaccess>/user/settings/update/<a valid settings group identifier>`, for example the `location` group.
3. The page renders the stock `@IbexaUser/user_settings/update.html.twig`, not the template corporate-account configured for the group.

The list page is not affected: it reads `user_settings.templates.list` directly.

## Expected

The update page uses `user_settings.templates.update` of the current siteaccess's scope.

## Actual

It uses the default scope's value. The stock template extends the page layout and includes `@ibexadesign/ui/component/table/table_header.html.twig`, which only the admin theme has, so a front design shows the fallback or fails to render that part.

## Evidence

- `vendor/ibexa/user/src/bundle/Resources/config/ibexa_core_default_settings.yaml:30-35`: `user_settings_update_view_defaults` has `full.default.template: "%ibexa.site_access.config.default.user_settings.templates.update%"`, the static default-scope parameter.
- `vendor/ibexa/user/src/bundle/Resources/config/ibexa_core_default_settings.yaml:37-38`: the stock values (`@@IbexaUser/user_settings/list.html.twig` and `.../update.html.twig`).
- `vendor/ibexa/user/src/bundle/DependencyInjection/Configuration/Parser/UserSettingsUpdateView.php:15`: `NODE_KEY = 'user_settings_update_view'`.
- `vendor/ibexa/corporate-account/src/bundle/Resources/config/default_settings.yaml:45-46`: sets `corporate_group.user_settings.templates.list` and `.update`.
- `vendor/ibexa/user/src/bundle/Controller/UserSettingsController.php:58`: `updateAction(Request $request, UpdateView $view)`, so the template comes from the view config.
- `vendor/ibexa/user/src/bundle/Resources/views/user_settings/update.html.twig:1,8`: the stock template (extends `page_layout`; includes `@ibexadesign/ui/component/table/table_header.html.twig`).

## Suggested fix

Have the default rule resolve the template per siteaccess (read `user_settings.templates.update` from the config resolver when the view is built) instead of baking in the default scope's value at compile time. Alternatively, document that a scoped `user_settings_update_view` rule is needed and have corporate-account add one.

## Helse workaround

design-helse prepends a `user_settings_update_view.full.default` rule for each Helse siteaccess group, including the corporate group when corporate-account is installed (`IbexaDesignHelseExtension::prependSettingsUpdateViews()`).

Observed on an Ibexa DXP 6.0.x-dev install with design-helse; the stock code path is cited above.
