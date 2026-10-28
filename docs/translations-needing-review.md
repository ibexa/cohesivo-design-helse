# Translations needing review

Catalogues: `src/bundle/Resources/translations/helse.<locale>.xlf` for `en de fr es da nl no sv pl it`.

Most keys reuse the headless frontend's dictionaries (`headless-demo/frontend/lib/i18n/*.ts`), matched by meaning;
those were reviewed there and are not listed. The keys below had no headless equivalent, or the headless text had a
different meaning, so their translations were written for this package and need a native speaker's review.

Approved by the product owner on 2026-10-28 for Phases 1–5. This file lists only strings added after that date.

## Phase 6

| Key | en | Written fresh in | Note |
|---|---|---|---|
| `account.menu.wishlists`, `account.menu.logout` | Wish lists; Log out | de fr es da nl no sv pl it | Labels of the account menu (`storefront/knp_menu/account_menu`). `wishlists` is the plural of the approved `account.wishlist` ("Wish list") in each locale; headless has no account menu, so there is no source for `logout` (the wording is the verb every storefront uses: Abmelden, Se déconnecter, Cerrar sesión, Log ud, Uitloggen, Logg ut, Logga ut, Wyloguj się, Esci). `account.menu.orders`, `account.menu.settings` and `account.menu.changePassword` reuse the approved wording of `order.title`, `settings.title` and `password.change.title` and are not listed. |
