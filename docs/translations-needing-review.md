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
| `savedList.moved`, `savedList.movedFull`, `savedList.movedLink`, `savedList.movedSavedLink`, `savedList.movedDismiss` | %count% saved product was moved to your wish list.\|%count% saved products were moved to your wish list.; Your wish list is full, so %count% saved product stays in Saved products.\|Your wish list is full, so %count% saved products stay in Saved products.; View wish list; View Saved products; Dismiss | de fr es da nl no sv pl it | The notice of the saved-products move on sign-in (`layout/_saved_list_move.html.twig`, filled in by `saved-list-move.js`). Headless has no such notice. Built from the approved `account.wishlist` and `savedList.h1` ("Saved products") of each locale. `moved` and `movedFull` are plural messages (`one\|other`; Polish `one\|few\|many`), picked by the script like the saved-list count label: `moved` counts what went into the wish list, `movedFull` (its own sentence, shown after `moved` or alone when nothing fitted) counts what a full list left in Saved products; check each form, and that `movedFull` reads on its own. `movedSavedLink` links to Saved products when codes stay behind. `movedDismiss` is the close verb of each locale. |
| `portal.invitation.copyFailed` | Could not copy the link | de fr es da nl no sv pl it | Announced in the invitations page's status region when the Clipboard API refuses a link copy (`portal-actions.js`). Headless has no portal. Pairs with the approved `portal.invitations.copied` ("Link copied"). |
| `portal.address.untitled` | Address %index% | de fr es da nl no sv pl it | Title of an address-book card whose address has no name (`customer_portal/address_book`); `%index%` is its position on the page. Headless has no portal. The noun is the plain word for "address" in each locale (Adresse, Adresse, Dirección, Adresse, Adres, Adresse, Adress, Adres, Indirizzo). |
| `order.invoice` | Invoice %symbol% | de fr es da nl no sv pl it | The link to an order's invoice in the portal order rows (`customer_portal/orders/_order_row`); `%symbol%` is the invoice's own symbol. Headless has no portal. The plain noun in each locale (Rechnung, Facture, Factura, Faktura, Factuur, Faktura, Faktura, Faktura, Fattura). |
