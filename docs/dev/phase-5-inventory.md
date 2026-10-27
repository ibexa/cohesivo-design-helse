# Phase 5 inventory

Read-only research on v6d (`/Users/kamil/Work/PoC/v6d`, prod, 2026-10-27) for the Phase 5 plan. `V6` = v6d, `vendor/` = `V6/vendor/ibexa`, `@d/` = `@ibexadesign/`, `R/` = `src/bundle/Resources`. Line numbers are as of that date; re-check before relying on one.

Tooling: `php bin/console debug:config ibexa_design_engine --env=prod` **fails** in prod ("Adding definition to a compiled container is not allowed"). Read design lists with `debug:container --parameter=ibexa.design.list --env=prod` and siteaccess values with `ibexa:debug:config <param> --siteaccess=<sa> --env=prod`.

---

## Part A — Security and user pages

### A1. Siteaccesses and groups

- Siteaccesses: `import, site, admin, corporate, en, admin_en, fr, admin_fr, de, admin_de`; `default_siteaccess: en`; `URIElement: 1`.
- Groups: `site_group [import, site, en, fr, de]`, `storefront_group [site]`, `corporate_group [corporate]`, `prototype_group [en, fr, de]`, `admin_group [...]`, `site_factory_group_{light,dark,color} []`.
- Designs: `site_group` → `helse`; `corporate_group` → `portal`; `site_factory_group_<x>` → `site_factory_design_<x>`; admin → `prototype_admin`. `page_layout` is `@d/pagelayout.html.twig` everywhere front (including corporate, via `prototype_design_views.yaml:446`).

### A2. Configured templates (resolved per siteaccess)

| parameter | en / fr / de | site | import | corporate |
|---|---|---|---|---|
| `security.login_template` | `@d/security/login` | `@d/user/login` | `@d/user/login` | `@d/customer_portal/account/login/index` |
| `user_registration.templates.form` | `@d/security/register` | `@d/storefront/security/register` | `@d/user/register` | `@d/customer_portal/account/register/index` |
| `user_registration.templates.confirmation` | `@d/security/register_confirmation` | `@d/user/register/register_confirmation` | as site | `@d/customer_portal/account/register/register_confirmation` |
| `user_change_password.templates.form` | `@d/security/change_password` | `@d/storefront/user/change_password` | `@d/security/change_password` | `@d/customer_portal/account/change_password/index` |
| `user_change_password.templates.success` | `@d/security/change_password_success` | same | same | same |
| `user_forgot_password.templates.form` | `@d/user/forgot_password/index` | same | same | `@d/customer_portal/account/forgot_password/index` |
| `user_forgot_password_success.templates.form` | `@d/user/forgot_password/success` | same | same | `…/forgot_password/confirmation_page` |
| `user_forgot_password_login.templates.form` | `@d/user/forgot_password/with_login` | same | same | `…/forgot_password/index_with_login` |
| `user_forgot_password.templates.mail` | `@IbexaUser/forgot_password/mail/forgot_user_password` | same | same | `…/forgot_password/mail` |
| `user_reset_password.templates.form` | `@d/user/reset_password/index` | same | same | `…/reset_password/index` |
| `user_reset_password.templates.invalid_link` | `@d/user/reset_password/invalid_link` | same | same | `…/reset_password/invalid_link_page` |
| `user_reset_password.templates.success` | `@d/user/reset_password/success` | same | same | `…/reset_password/confirmation_page` |
| `user_settings.templates.list` | `@IbexaUser/user_settings/list` | `@d/storefront/user_settings_list` | `@IbexaUser/…` | `@d/customer_portal/account/settings/list` |
| `user_settings.templates.update` | `@IbexaUser/user_settings/update` | same as en, but `user_settings_update_view.full.default` = `@d/storefront/user_settings_update` | same | `…/account/settings/update` |
| `user_invitation.templates.form` / `.mail` | `@IbexaUser/invitation/form` / `@IbexaUser/invitation/mail/user_invitation` | same | same | same |
| `user_registration.user_type_identifier` | customer | customer | customer | member |
| allowed registration fields | first_name, last_name, billing_address, user_account | same | — | first_name, last_name, phone_number, user |

All `.html.twig`. Sources:
- core `default_settings.yml:170-171`;
- ibexa/user `ibexa_core_default_settings.yaml:4-38`;
- storefront `defaults.yaml:14-24`, `prepend.yaml:47-51`;
- prototype-design-base `default_settings.yaml:3-15`;
- `V6/config/packages/prototype_parameters.yaml:5-17` (prototype-base dist);
- `prototype_design_storefront_views.yaml:2` (prototype-commerce: `storefront_group.security.login_template` → `user/login`);
- `ibexa.yaml:149-154`;
- corporate-account `default_settings.yaml:28-56`;
- `prototype_site_factory_ibexa.yaml:18-19,28-29,38-39` (SF groups: login → `security/login`).

Missing in every package: `@d/user/reset_password/success`, `@d/storefront/user_settings_list`, `@d/storefront/user_settings_update`, `@d/customer_portal/account/settings/{list,update}`.

### A3. Stock templates, controllers, forms

**ibexa/user** (`vendor/user/src/bundle/Resources/views/`):
- Every page except the confirmation extends `view_base_layout is defined ? view_base_layout : page_layout`. Core's `ViewbaseLayout` injector always sets `@IbexaCore/viewbase_layout.html.twig`, a bare `{% block content %}`, so the stock pages render chromeless.
- Variables per page:
  - change password: `form_change_user_password`;
  - forgot password: `form_forgot_user_password`, `reason` (`migration` adds a notice);
  - forgot with login: `form_forgot_user_password_with_login`;
  - reset password: `form_reset_user_password`;
  - settings list: `grouped_settings`, `value_definitions`, `can_change_password`;
  - settings update: `form`, `title`, `user_setting_group`. It includes `@d/ui/component/table/table_header`, which only the admin theme has.
- Controllers:
  - `PasswordResetController`: forgot `:51` (more than one user for the e-mail redirects to `ibexa.user.forgot_password.login`), with-login `:87`, reset `:124` (`X-Robots-Tag: noindex`).
  - `PasswordChangeController:44`: `SuccessView` on front siteaccesses.
  - `UserRegisterController`: register `:34` (needs `user/register`, else `UnauthorizedHttpException`), confirm `:65`, from-invite `:70`.
  - `UserSettingsController`: list `:46`; update `:58` (flash `user_setting.update.success`, domain `ibexa_user_settings`, then redirects to the list).
- Forms (`vendor/user/src/lib/Form/Type/`, domain `forms`):

| form | fields |
|---|---|
| `user_password_forgot` | `email`, `reset` |
| `user_password_forgot_with_login` | `login`, submit |
| `user_password_reset` | `new_password[first|second]`, `update` |
| `user_password_change` | `oldPassword`, `newPassword[first|second]`, `change` |
| `user_setting_update` | `identifier` (hidden), one subform per setting with `value`, `update` |
| `ezplatform_content_forms_user_register` | `fieldsData[first_name][value]`, `[last_name][value]`, `[billing_address][value][name|country|fields][email|locality|phone_number|postal_code|region|street]`, `[user_account][value][username|email|password][first|second]`, `redirectUrlAfterPublish`, `register`, `_token` |

**Core login** (`vendor/core/src/bundle/Core/Resources/views/Security/login.html.twig`):
- Variables `last_username`, `error`, `layout`.
- Posts `_username`, `_password`, `_csrf_token` (`csrf_token('authenticate')`) to `path('login_check')`.
- Firewall: `form_login`, `enable_csrf: true`, `login_path: login`, `check_path: login_check` (`V6/config/packages/security.yaml:197-210`).

**Storefront** (`vendor/storefront/src/bundle/Resources/views/themes/storefront/storefront/`):
- `security/layout`: a standalone document with entries `ibexa-storefront-security-css` / `-js`; the JS is only `store.address.field.js`.
- `security/login`: shows the register button when `ibexa_storefront_has_register_access()`.
- `security/register`:
  - `form_theme '@d/storefront/form_fields.html.twig'` (Helse ships it);
  - renders `first_name`, `last_name`, `billing_address`, `user_account`;
  - body class `ibexa-store-register-view`.
- `user/change_password`: extends the page layout, form class `ibexa-store-change-password-form`.
- Address JS (`store.address.field.js:2-30`):
  - hooks `.ibexa-store-address` and `.ibexa-store-address__fields-wrapper`, reading `data-content-type-identifier`, `-field-identifier`, `-language-code`, `-parent-location-id` and `-form-name`;
  - hooks `.ibexa-store-select`;
  - fetches `/address/form/...` without a siteaccess prefix.
- User menu (`Menu/Builder/UserMenuBuilder.php:43-80`): orders, change password (`ibexa.user_profile.change_password`), logout.

**prototype-design-base `base`** (not in any Helse list):
- `user/{login,register,register/register_confirmation,forgot_password/{index,success,with_login},reset_password/{index,invalid_link}}`, `security_pagelayout`.

**Helse today:**
- No `security/`, `user/` or `account/` templates.
- `FallbackLoader.php:83-100` maps `security/`, `user/` and `account/` to `_fallback/page`. `storefront/` and `ui/` fall through to `_fallback/any`, a bare note without chrome.
- Flashes are surfaced only in `helse_commerce/layout/commerce_foot.html.twig:16-22`, for the storefront JS.
- Links into these pages:
  - `helse_commerce/storefront/component/user_menu.html.twig:21,24`;
  - `helse_commerce/layout/header_actions.html.twig:20,24`;
  - `helse_commerce/layout/mobile_nav_actions.html.twig:8`;
  - `helse/exceptions/403.html.twig:20`.
- Existing keys: `account.signIn`, `account.register`, `account.myAccount`, `forbidden.login`. Headless has no auth UI and no auth keys.

### A4. Routes (no siteaccess prefix shown)

| path | route |
|---|---|
| `/login` | `login` |
| `/login_check` | `login_check` |
| `/logout` | `logout` |
| `/register`, `/user/register` | `ibexa.user.register`, `ibexa.user.user_register` |
| `/register-confirm`, `/user/register-confirm` | `ibexa.user.register_confirmation`, `ibexa.user.user_register_confirmation` |
| `/from-invite/register/{inviteHash}` (also under `/user/`) | `ibexa.user.from_invite.*` |
| `/user/change-password` | `ibexa.user_profile.change_password` |
| `/user/forgot-password` | `ibexa.user.forgot_password` |
| `/user/forgot-password/migration` | `…forgot_password.migration` |
| `/user/forgot-password/login` | `…forgot_password.login` |
| `/user/reset-password/{hashKey}` | `ibexa.user.reset_password` |
| `/user/settings/list/{page}` | `ibexa.user_settings.list` |
| `/user/settings/update/{identifier}` | `ibexa.user_settings.update` |

- `ibexa.user.profile.edit` is admin-only (`/en/user/profile/edit` returns 404): there is **no front profile-edit page**.
- These paths run with `security: false` (`security.yaml:58-64`), so there is no token and the header always shows the anonymous state:
  - `/user/(forgot-password|reset-password)`;
  - `/from-invite/register`.

### A5. What renders today (anonymous curl)

| URL | status | renders |
|---|---|---|
| `/en/login` (also fr, de) | 200 | core's unstyled form in Helse chrome; only works because macOS matches `security/login` against core's `Security/login`, since core's views dir is in the `standard` theme path map |
| `/site/login` | 200 | Helse fallback |
| `/en/register` | 200 | fallback |
| `/site/register` | 200 | stock storefront security layout (no Helse chrome) |
| `/en/register-confirm` | 200 | fallback |
| `/en/user/forgot-password` (+ `/login`, `/migration`) | 200 | fallback |
| `/en/user/reset-password/abc` | 200 | fallback `invalid_link`, `noindex` |
| change-password, settings | 302 | to login |
| `/en/from-invite/register/abc` | 500 | Helse error page (upstream) |

### A6. Mail

- `UserPasswordReset` (`vendor/user/src/contracts/Notification/UserPasswordReset.php:31-50`) loads the mail template and calls `renderBlock('subject')`, `renderBlock('from')` and `renderBlock('body', {hash_key})`.
- `@IbexaUser/forgot_password/mail/forgot_user_password.html.twig`:
  - extends `@d/ui/mail/base_mail_template.html.twig`;
  - includes `@d/ui/mail/components/action_btn.html.twig`, which builds `url('ibexa.user.reset_password', {hashKey})`.
- Both `ui/mail/*` templates exist only in admin-ui's `admin` theme (`vendor/admin-ui/src/bundle/Resources/views/themes/admin/ui/mail/`). Under `helse` they resolve to `_fallback/any`, which has no `from`/`body` block, so a reset request for an existing e-mail most likely throws. The invitation mail has the same dependency.

### A7. Coverage collector gaps (`src/lib/Coverage/TemplateReferenceCollector.php`)

- `TEMPLATE_PARAMETERS` (`:36-41`) holds only 4 of the parameters above.
- It does not collect:
  - `user_registration.templates.confirmation`, `user_change_password.templates.success`;
  - `user_forgot_password.templates.{form,mail}`, `user_forgot_password_success.templates.form`, `user_forgot_password_login.templates.form`;
  - `user_reset_password.templates.{form,invalid_link,success}`;
  - `user_settings.templates.update`, `user_invitation.templates.*`.
- The gate runs on `en` only, so `site` and `corporate` values are never checked.

---

## Part B — Corporate portal

### B1. Configuration

- `V6/config/packages/prototype_corporate_portal.yaml`, copied by prototype-corporate-portal's install command:
  - `corporate_group.design: portal`;
  - tree root 406;
  - `ibexa_design_engine.design_list.portal: [portal, creamy_commerce, creamy, corporate, admin, base, storefront, standard]` (L18-20).
  - No other package defines `portal`.
- corporate-account `ibexadesign.yaml:1-16`:
  - `corporate: [corporate, admin, standard]`;
  - `page_layout @d/ui/layout.html.twig`, which the app overrides to the pagelayout.
- **Design lists append, never replace** (`design-engine Configuration.php:22-29`, a prototyped scalar list; Symfony `PrototypedArrayNode::mergeValues`). Prepended configs come first, then the app files. A prepended `portal` list therefore ends up `[helse…, portal, creamy_commerce, creamy, …]`, and Creamy stays in the chain.
- Deterministic override: a compiler pass at `TYPE_BEFORE_OPTIMIZATION` with priority > 0 that rewrites the `ibexa.design.list` parameter before `TwigThemePass` (priority 0) and `AssetThemePass` (`TYPE_OPTIMIZE`) read it.
- Effective `ibexa.design.list` today:
  - `portal` = `[portal, creamy_commerce, creamy, corporate, admin, base, storefront, standard]`;
  - `corporate` = `[corporate, admin, standard]`;
  - `helse` = `[helse_commerce, helse, storefront, standard]`.
- Helse's dist config (`design_helse.yaml`) is scoped to `site_group`:
  - its image variations, field-template priority, `helse_*` content views and `content_view_defaults` do **not** reach `corporate_group`;
  - its global block view overrides do apply to corporate, so on `portal` they resolve as `missing` (the gate shows 28 missing there).

### B2. Templates (corporate-account `themes/corporate/` unless noted)

| logical path | extends | variables, notes |
|---|---|---|
| `customer_portal/layout` | `page_layout` ?? `ui/layout` | blocks `body_class, title, header_row, user_menu_container, main_container, side_column, content_column, content_header, breadcrumbs, context_menu, header, content, javascripts, stylesheets`; entries `ibexa-corporate-account-common-js`, `ibexa-admin-ui-tabs-js`, `ibexa-customer-portal-js`, `ibexa-customer-portal-css` |
| `customer_portal/layout_with_menu` | layout | `knp_menu_get('customer_portal.menu.main')` (`DynamicCustomerPortalMenuBuilder.php`: portal child pages, dashboard, pending/past orders, contact, members, address book, my profile) |
| `customer_portal/dashboard/dashboard` | layout_with_menu | `company`, `latest_orders`, `orders_sum`, `sales_rep`; includes `common/user_profile` |
| `customer_portal/full/landing_page` | layout_with_menu | `ibexa_render_field(content,'page')`, `ui/breadcrumbs`, `ui/page_title` |
| `customer_portal/members/members` (+ `members_active_users`, `members_invitation`) | layout_with_menu | `can_invite`, `can_assign_role_map`, `can_edit_member_map`, search form, invitation forms; modal `corporate_account/common/user_status_change_confirmation_modal` (admin theme) |
| `customer_portal/address_book/address_book` | layout_with_menu | `billing_address`, shipping addresses, `delete_address_form` |
| `customer_portal/contact/contact` | layout_with_menu | `contact`, `billing_address` |
| `customer_portal/orders/{base,past_orders,pending_orders}`, `customer_portal/pending_orders` (legacy) | layout_with_menu | orders |
| `customer_portal/profile/my_profile` | layout_with_menu | — |
| `customer_portal/profile/my_profile_edit` | `corporate_account/edit` (admin) | content edit form |
| `customer_portal/edit/billing_address`, `edit/shipping_address` | admin edit templates | content edit forms |
| `customer_portal/corporate_account_application/create/create_corporate_account_application` | `corporate_account/edit` (admin) | content edit form |
| `customer_portal/registration/{registration_layout,registration,registration_confirmation,registration_wait}` | layout | `form`, `parent_location`, `language`, `content_type`, `grouped_fields`, `is_submitted`; admin `content/edit/*` includes, `ibexa-admin-ui-edit-base-js` |
| `customer_portal/account/base` | standalone document | `ibexa-customer-portal-login-css` (admin-ui bootstrap) |
| `customer_portal/account/{login/index, register/index, register/register_confirmation, forgot_password/{index,index_with_login,confirmation_page}, reset_password/{index,invalid_link_page,confirmation_page}}` | account/base | login: `ibexa-customer-portal-login-js` (`.ibexa-ca-login__btn--sign-in`, `__input--name`, `__input--password`) |
| `customer_portal/account/change_password/index` | `ui/edit_base` (admin) | `ibexa-admin-ui-change-user-password-js` |
| `customer_portal/account/forgot_password/mail` | `ui/mail/base_mail_template` | — |
| `common/user_profile` | — | `ui/component/user_thumbnail` |
| `page_builder/blocks/orders` (corporate, and order-management `standard`) | — | `orders` (Pagerfanta), `columns`, `block_id`, `block_class`, `block_style` |
| `customer_portal/page_builder/blocks/sales_rep`, `no_sales_rep_context` (`standard`) | — | `sales_rep` |

**Admin-theme pages the portal controllers render directly:**
- `corporate_account/member/create/create_member` (`MembersController.php:170`);
- `…/member/edit/edit_member` (`:203`);
- `corporate_account/shipping_address/create/create_shipping_address` (`ShippingAddressController.php:102`);
- `…/edit/edit_shipping_address` (`:137`).

Their chain is `create|edit` → `corporate_account/edit_base` → admin-ui `content/edit_base`, with the corporate-account and admin-ui JS. The variables are `form`, `language`, `location`, `parent_location`, `content`, `content_type`, `is_published`, `close_href` and `company`.

**JS hooks** (`vendor/corporate-account/src/bundle/Resources/public/js/`):
- `ibexa-ca-bulk-delete*`;
- `ibexa-ca-invitation-table*`, plus the ids `#ibexa_user_invitation_resend-form` and `#…reinvite-form`;
- `ibexa-ca-invite-members*`;
- `ibexa-ca-tucked-menu*`;
- `#company_update_default_shipping_address_address`;
- `ibexa-ca-user-role-change-modal`, `ibexa-ca-user-change-role-btn`, `#member_role_change_*`;
- `ibexa-ca-user-status-change-confirmation-modal*`, `ibexa-ca-user-status-change-btn`;
- `ibexa-ca-main-header__user-*`.

Several of these use admin-ui widgets (`.ibexa-dropdown`, `.ibexa-popup-menu`, bootstrap modals).

**`portal` theme** (prototype-corporate-portal): `full/{article,folder}` (extend `customer_portal/layout_with_menu`), `card/{article,pdf}`, `embed/image`.

### B3. Routes (`/corporate` prefix; `routing_customer_portal.yaml`)

| path | renders |
|---|---|
| `/customer-portal/customer-center` | dashboard |
| `/customer-portal/pending-orders` | `orders/pending_orders` |
| `/customer-portal/past-orders` | `orders/past_orders` |
| `/customer-portal/contact` | `contact/contact` |
| `/customer-portal/edit/billing_address` | billing address edit |
| `/customer-portal/members` | members page |
| `/customer-portal/members/add` | `create_member` |
| `/customer-portal/members/edit/{memberId}` | `edit_member` |
| activate, deactivate, change role | POST actions, no template |
| `/customer-portal/address-book` | address book |
| `/customer-portal/my-profile` | my profile |
| `/customer-portal/my-profile/edit` | my profile edit |
| set default shipping address, delete shipping address | POST actions |
| `/customer-portal/address/{id}/edit` | `edit_shipping_address` |
| `/customer-portal/address/create` | `create_shipping_address` |
| invite, reinvite, resend | redirect to members |
| `/customer-portal/register` | the application form; then `/register/confirmation` or `/register/wait` |

- The site root and portal root redirect through `CustomerPortalEntryController`.
- There are no invoice routes.
- Anonymous visits:
  - every portal page answers 302 to `/corporate/login`;
  - **`/customer-portal/register` answers 403** (upstream permission: the anonymous role cannot load the application parent location);
  - `/corporate/from-invite/register/abc` answers 500.

### B4. Page Builder and content

- `orders` block (order-management `prepend.yaml:72-100`, view `@d/page_builder/blocks/orders.html.twig`, attributes `columns`, `statuses`).
- `sales_rep` block (corporate-account `page_builder/blocks.yaml:2-9`, `SalesRepBlockSubscriber.php:77-97` switches to `no_sales_rep_context` without a member).
- The `user` block, view `profile`: Helse already ships it.
- Content types: `customer_portal_page` (full → `customer_portal/full/landing_page`) and `customer_portal` (redirect).
- Content (`prototype-corporate-portal/.../migrations/content/corporate_portal.yaml`):
  - Portal (root 406) › Home (`corporate_portal_home`, layout `split`, with user/profile, richtext, `collection/cards_two_columns` of 3 articles and 3 PDFs, and an image embed);
  - Home › News (3 articles).
  - No `orders` or `sales_rep` block is placed anywhere.

### B5. Logins and gate

- Demo members: `vendor/prototype-language-english/src/bundle/Resources/migrations/corporate/company.yaml` (company "Willbur & Smith LTD"). The company admin holds Corporate Access + Company Admin; the buyers hold Company Buyer only. Never copy the values into a committed file.
- `helse:check:templates --siteaccess=corporate` works today and exits 1: `helse 0, stock 164, bundle 1, library 5, alias 4, missing 28`.
- The controller-rendered `customer_portal/*` and `corporate_account/*` templates are not config-referenced, so they appear in no row.

### Task 8 decision (portal JS) and the customer center route

- **Route** of the customer center (portal dashboard): `ibexa.corporate_account.customer_portal.customer_center`
  (`/corporate/customer-portal/customer-center`, `debug:router --env=prod`). The header's account link on the portal
  (`helse_is_portal()`) goes there when signed in, else to `login`.
- **Check** (2026-10-27, v6d prod, Playwright `channel: 'chrome'`, signed in as the company admin of B5):
  `/corporate/customer-portal/members` with only Helse's assets (`helse-styles`, `helse-js`, the storefront's three
  always-on scripts) plus `ibexa-corporate-account-common-js` injected before `</body>`:
  - console: `pageerror: Translator.trans is not a function` at load (a `window.Translator` exists without `trans`);
  - globals: `window.bootstrap` undefined, `window.ibexa.helpers` undefined, `window.Popper` undefined;
  - hooks present (3 status buttons, 2 status modals, the invite modal, 4 role buttons, the role modal, the invitation
    table), but clicking `.ibexa-ca-user-status-change-btn` leaves the confirmation modal at `display: none`, and the
    invite button leaves `.ibexa-ca-invite-members` at `display: none`.
  - The sources agree: `user.status.change.confirmation.modal.js` and `user.role.change.js` call
    `bootstrap.Modal.getOrCreateInstance`, `invite.members.js` extends admin-ui's `UserInvitationModal` and builds
    `ibexa.core.Dropdown`s, `invitation.table.js` uses `bootstrap.Tooltip` and `ibexa.helpers.notification`,
    `tucked.menu.js` uses `Popper`.
- **Decision:** not zero errors and the dialogs do not open, so Helse ships `js/modules/portal-actions.js` (in
  `helse-js`) and never loads `ibexa-corporate-account-common-js`, `ibexa-customer-portal-js`,
  `ibexa-customer-portal-css`, `ibexa-corporate-account-css` or any `ibexa-admin-ui-*` entry. The hooks stay on the
  markup (`tests/fixtures/portal-hooks.json`).

---

## Part C — Site Factory, Experience catalog, R10, resolved cards, language switcher, polish

### C1. Site Factory

- Only prototype-site-factory defines the designs:
  - `prototype_site_factory_design.yaml:1-5`: `site_factory_design_{light,dark,color}: [<x>, creamy_commerce, creamy, base, storefront, standard]`;
  - `prototype_site_factory_ibexa.yaml`: groups, `@Ibexa\SiteFactory\SiteAccessMatcher`, `design: site_factory_design_<x>`, EUR/GBP, `united_kingdom`;
  - `prototype_site_factory.yaml`: three templates with thumbnails `/bundles/ibexaprototypesitefactory/assets/images/sf_<x>.png` and skeleton remote ids `siteFactorySiteSkeleton<X>`.
- No `light`, `dark` or `color` theme exists anywhere, so all three designs render as plain creamy_commerce. Creamy has no colour variants.
- The skeletons (`step1/landing_page.yaml`, `step2/project_information.yaml`) are identical apart from their names. Skeleton locations: 414 Color, 416 Dark, 418 Light, under 56.
- **There is no Site Factory site on v6d**: `ibexa_site` and `ibexa_site_public_access` are empty.
- Runtime: `SiteAccessMatcher` matches the host plus the first path element against `ibexa_site_public_access`. The siteaccess group is the template's `siteaccess_group`, and the design is that group's `design`. `ibexa.configResolver.getParameter('design')` gives the design name in Twig.
- The SF groups get `prototype_design_views` and `prototype_page_views` through the `*front_end_group_configuration` alias, but none of Helse's `site_group` dist config.
- Dark mode today:
  - pagelayout `<html>` has no `data-theme`;
  - `_no_fouc_script.html.twig:6` sets it only from `localStorage['helse-theme']`;
  - `theme-toggle.js` `currentTheme()` reads attribute → storage → `prefers-color-scheme`;
  - `tokens/_dark.scss:67-75` applies under `@media (prefers-color-scheme: dark) :root:not([data-theme="light"])` and `:root[data-theme="dark"]`;
  - the light semantic layer is `tokens/_semantic.scss:30-84`;
  - there is no brand-tinted surface layer.

### C2. Experience-only catalog

- product-catalog front route `/product/list` (`ibexa.product_catalog.product.list`) is admin-oriented and needs a login (302).
- Query types: `IbexaProductSearch` (`SearchQueryType.php`: `query_string`, `criteria`, `filter`, `sort_clauses`, `category_id`, `product_types`, `availability`, …) and `Catalog`.
- Matcher `@Ibexa\Contracts\ProductCatalog\ViewMatcher\LocationBased\RootLocation` (`RootLocation: true`): location remote id = `ibexa_product_catalog_root` (node 60, a `folder` outside the site root; URL alias `product-catalog`; `prototype_ibexa_roots.yaml:7` excludes the prefix).
- Products sit directly under node 60, by type: `blood_gas_system` 8, `coaching` 2, `self_care_medicine` 6, `skin_care_product` 10, `vitamins` 4.
- With the storefront: `prototype_design_storefront_views.yaml:9-15` (from prototype-commerce) matches `full.catalog` to the storefront `ListController::catalogAction`.
- Without it, node 60 falls to `prototype_design_views.yaml:104-117` `full.folder` (`children` query restricted to `article, product, faq, person, news, job_post`). That is **no products**.
- Reusable Helse parts: `components/product_card_grid` (a Pagerfanta, a list of products or codes), `product_card`, `listing_grid`, `pagination`, `empty_state`, `parts/_breadcrumbs_trail`, the `listing-header` markup in `helse_commerce/storefront/component/product_grid.html.twig:39-57`, and the filter-shell markup and `catalog-filters.js` (`data-helse="catalog-filters"`).
- `SavedListProductsController.php` is the example of a controller-built product listing.
- Headless `/products` (`app/[locale]/products/page.tsx`): 12 per page, sorted by name, filters `?type`, `?category`, `?minPrice`, `?maxPrice`, `?page`; header band (eyebrow, h1, lead, rule), filters, count, 1/2/3-column grid, empty state, pagination.

### C3. R10 (placeholders for anonymous visitors)

- `FallbackLoader` serves `_fallback/*` for every missing `@ibexadesign` name.
- Visible text:
  - `block` → "Unsupported block" plus the block name;
  - `page` → "Not designed yet";
  - `any` → "This section has no Helse template yet.";
  - `full`, `card`, `line`, `embed` → generic content with no warning text.
- The output is the same for anonymous visitors and in Page Builder preview.
- Switch: `ibexa.design_helse.fallback_enabled` (default `true`).
- Editorial signals:
  - Page Builder sets the main-request attribute `editorial_mode` (`page-builder PageController.php:56,152`);
  - `ContentPreviewHelper::isPreviewActive()` is true in preview (`ActivePreviewInEditorialModeRequestSubscriber.php:31-36`);
  - blocks render in ESI sub-requests, so a block template must read the **main** request.
- On v6d today, anonymous pages show no fallback except `/site/login`.

### C4. `content_card` resolved mode

- Helse `components/content_card.html.twig` takes `content`, `location`, `kind`, `variant` (default | wide | rail) and `unlinked`.
  - Per kind: short titles, bylines, addresses, and a CTA only for person.
  - Block callers:
    - `components/card_grid` (contentlist, tagged_content_list, teaser/grid);
    - `components/hero_collection` (rail; collection/default);
    - `blocks/collection/cards_two_columns`;
    - `blocks/schedule/default`;
    - `blocks/carousel/default` (wide);
    - `blocks/embed` (wide);
    - `embed/_card` (wide).
- Headless `components/blocks/ResolvedContentCard.tsx`:
  - title = the content's **name**;
  - eyebrow `sectionEyebrow.<identifier>`, else the humanised identifier;
  - type icon and accent, default accent `ink`;
  - avatar for person only;
  - snippet = the first `ibexa_text`, else `ibexa_richtext`, at 200 characters;
  - meta = **date only**: `date`, `publish_date`, `posted_on`, then any `ibexa_date`/`ibexa_datetime`, `Intl` `dateStyle: medium`;
  - footer: linked → `CardCta` `landing.explore` (sm on rail, md otherwise); unlinked → `landing.unavailable` muted, wrapper `opacity-60`, no anchor.
  - Used by CollectionBlock (rail and `cards_two_columns`), ContentList, Schedule, Teaser grid and Embed (wide).
- Helse has `landing.explore` and the `card-cta` markup (`components/card.html.twig:61-77`).
- `tests/e2e/pages.mjs:15-25`: the home page limit is `main 0.16` (measured 0.106–0.144) with this as the named cause; the default `main` limit is 0.03.

### C5. Language switcher

- prototype-base `LanguageSwitcherExtension.php:99` builds `'/' . $siteAccessName . getRequestedUriString()`, so a translated alias gives a 404 in the other languages.
- Helse calls `prototype_language_switch({template: '@d/parts/language_switcher.html.twig'})` at `layout/header.html.twig:16`. It renders in the desktop slot (`:53-54`) and the mobile foot (`:92-95`); `parts/language_switcher.html.twig` reads `siteAccessList`.
- Core: `ibexa_route(params: {language: <code>})` plus `ibexa_path`. `LanguageSwitchListener` swaps `language` for `siteaccess = TranslationHelper::getTranslationSiteAccess($language)` and generates the alias in that language.
- v6d: `translation_siteaccesses [fr, de, en]`; languages `en [eng-GB]`, `fr [fre-FR, eng-GB]`, `de [ger-DE, eng-GB]`.
- Headless (`api/switch-locale/route.ts`) redirects to the same path when it resolves in the target locale, else to the target home: never a dead link.

### C6. Phase 1 "polish" backlog, current state

| item | state |
|---|---|
| ghost button dark hover (`_button.scss:59-66`, `--brand-50` in dark) | open |
| raw `rgb()`/em/rem in `_motion`, `_prose`, `_fallback`, `_header` | open |
| static `aria-pressed="false"` (`components/theme_toggle.html.twig:5`) | open |
| font URL hard-coded (`base/_fonts.scss:9`) | open, documented as intentional |
| styleguide route reachable on admin (`config/dist/routes.yaml:3-6`) | open |
| `HELSE_V6D_DIR` silently skips the variables restore (`tests/e2e/support/global-setup.mjs:9-13`) | open |
| Node warning suppression (`package.json:7`) | open |
| logo-cyan, coverage-matrix case note, smoke `/admin` anchoring, temp dirs | fixed |
