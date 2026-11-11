# Upstream findings

Defects and gaps in Cohesivo packages that design-helse works around. Each file is written to be pasted into an issue: what was seen, how to reproduce it, the vendor lines, a suggested fix, and what Helse does meanwhile.

Evidence is the vendor code (`file:line` under `vendor/ibexa/`) and what was observed on an Cohesivo 6.0.x-dev install running design-helse. No clean install was set up for these; the steps are derived from the code and from those observations, and each file says where a step was derived rather than tried. Nothing here has been filed yet.

| # | Finding | Product | Status |
|---|---|---|---|
| 01 | [Business account registration answers 403](01-business-registration-403.md) | `ibexa/corporate-account` | to report |
| 02 | [Registration from an invitation answers 500 for an unknown hash](02-registration-from-invitation-500.md) | `ibexa/user` | to report |
| 03 | [The member edit form on My profile carries a role that is applied on save](03-member-can-change-own-role-on-my-profile.md) | `ibexa/corporate-account` | to report |
| 04 | [Site Factory accepts `host:port` and a leading-slash path the matcher never matches](04-site-factory-public-access-host-port-and-leading-slash.md) | `ibexa/site-factory` | to report |
| 05 | [`user_settings_update_view` ignores a group's `user_settings.templates.update`](05-corporate-user-settings-update-view-ignores-scoped-template.md) | `ibexa/user`, `ibexa/corporate-account` | to report |
| 06 | [`user_settings` and mail defaults are bundle paths a design cannot override](06-user-settings-and-mail-defaults-are-bundle-paths.md) | `ibexa/user` | to report |
| 07 | ["Add all to cart" on a shopping list has no CSRF token](07-shopping-list-add-to-cart-has-no-csrf-token.md) | `ibexa/storefront` | to report |
| 08 | [prototype-base's language switcher swaps the siteaccess prefix](08-prototype-base-language-switcher-swaps-the-prefix.md) | `ibexa/prototype-base` | to report |
| 09 | [Order and shopping-list account pages answer 200 to anonymous visitors](09-anonymous-account-pages-answer-200.md) | `ibexa/storefront`, `ibexa/shopping-list` | to report |
| 10 | [prototype-base's search redirects anonymous visitors to login](10-prototype-base-search-redirects-anonymous-to-login.md) | `ibexa/prototype-base` | to report |

## Dropped

None. Every finding's cited vendor lines were re-read on the observed install and still say what the handoffs said. Two points were adjusted in the write-up: finding 03 states that the role change depends on the acting member's `role/assign` permission (not exercised), and finding 09 states the exposure for guest orders as unverified.
