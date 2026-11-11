# design-helse: Twig template set for the Cohesivo v6 Helse demo

Status: draft for approval, 2026-10-23

## 1. Intent

Cohesivo v6 needs a new server-side (Twig) template set for the Helse demo:
Helse is a fictional Norwegian pharmaceutical company, and its demo content
stays exactly as it was in v5. The v5 template set (Creamy and friends) is
being retired.

`design-helse` must **look exactly like the headless Next.js demo app** we
already built for v6 (`/Users/kamil/Work/Repositories/headless-demo/frontend`).
"Exactly" covers the visuals: tokens, typography, spacing, icons, logo,
layouts, light and dark mode, and motion. The implementation is native Cohesivo
Twig, not a port of the React code.

Purposes, in priority order:

1. **A fantastic product demo for the sales team.** Polish, completeness and
   reliability on demo instances come first.
2. **A reference for partners and the developer community.** People will clone
   the public repository to learn how a proper Cohesivo template set should be
   built. Its structure, conventions and comments are part of the product.

It is distributed in a **public repository** across the partner network and
community, so it must have **no copyright or licensing issues**.

## 2. Goals

- One package, `design-helse`, replaces `prototype-design-base`,
  `prototype-design-creamy` and `prototype-design-creamy-commerce`.
- 1:1 visual parity with the headless app for every surface the headless app
  has.
- Full commerce coverage at parity with what Creamy covered, in the Helse
  visual language: product catalog, product pages, cart, checkout (all steps),
  order confirmation and history, shipments, shopping lists, customer portal /
  corporate account, account, login, registration and password reset.
- The **corporate portal** (`corporate` siteaccess, today design `portal`
  from `prototype-corporate-portal`) and the **Site Factory** designs
  (`site_factory_design_light|dark|color`, today stacked on Creamy) render in
  the Helse design. Both are covered directly in the `helse` theme (see §7).
- Rebranding for a prospect is easy: logo, brand colours and fonts. Template
  changes are made through the Cohesivo design engine (a prospect theme in front
  of `helse`, overriding via `@ibexadesign`).
- The automated demo generator's colour mechanism (`public/variables.scss`)
  keeps working.
- Complete UI translations in 10 languages from day one: en, de, fr, es, da,
  nl, no, sv, pl, it.
- Uses Cohesivo's standard partner toolchain: Webpack Encore, design engine,
  content view config, Page Builder.

## 3. Non-goals

- Changing the Helse content model or the demo content. The package renders
  the existing content from `prototype-content-pharma` /
  `prototype-content-structure` / `prototype-experience` unchanged.
- Re-implementing what `prototype-base` and `prototype-page` already provide
  (menus, breadcrumbs, project information, logo config, query types, block
  definitions, block pre-render subscribers).
- Headless-only features: the Page Builder headless preview bridge, the
  preview toolbar/timeline and the preview segment switcher. Page Builder's
  normal headful preview just renders our templates.
- Supporting Cohesivo editions below Experience.

## 4. Anti-goals: what would make this a failure even if it "works"

Raised by the product owner, each turned into an enforced check (see §11):

- **Missing templates.** Any content type, view type, block or commerce page
  that errors out, renders blank or falls back to an unstyled stock template.
- **Missing translations.** Any hard-coded or untranslated UI string in any of
  the 10 languages.
- **Inconsistent sizes, fonts and paddings.**
- **Inconsistent colours.**
- **Hard-to-read areas or dated, "old style" design.** This is why we port the
  headless design and not adapt Creamy.

Also out of bounds: any code, image, font or icon whose licence does not allow
free public redistribution.

## 5. Constraints and decided facts

**Platform.** Cohesivo v6 (formerly Ibexa DXP) is the **Experience** edition 6.0.x (Symfony
7.4, PHP ≥ 8.3, Twig 3). Storefront (`ibexa/storefront` with cart, checkout and
the rest) is the **only optional** piece. Product catalog, Page Builder, form
builder, segmentation, site factory and corporate account are all part of the
Experience baseline.

**Development / verification instance (decided): `/Users/kamil/Work/PoC/v6d`.**
It is the same CMS the headless app reads from, so screenshot parity compares
the same content at the same URLs. It runs Commerce 6.0.x-dev with
`prototype-base`, `prototype-page`, `prototype-corporate-portal`,
`prototype-site-factory`, `prototype-language-{english,french,german}` and the
Creamy packages. The Helse site root is location 136 "Helse Corp.". The product
owner installed a fresh db config there, so the builder must verify the port,
db and site root before relying on older notes (old notes say :8001, db on
:3310). Install `design-helse` as a composer path repository and switch the
siteaccess groups to the new designs. v6d also hosts the headless app's
companion bundle: leave it alone. Do not touch `/Users/kamil/Work/PoC/mcp_test`
(v5) or `/Users/kamil/Work/PoC/v600`.

**`prototype-design-base` stays installed but unused.** `prototype-page`
requires it (`ibexa/prototype-design-base: ~6.0.x-dev`), and its `page.scss`
imports design-base SCSS by relative path. *My call:* `base` is left out of
every Helse design list on purpose, and `design-helse` provides Helse versions
of all of `prototype-page`'s ~69 block and layout templates (enforced by the
coverage gate). Its SCSS is not imported into the Helse Encore entries. When
`prototype-page` is open-sourced, its dependency on design-base should be
dropped (follow-up outside this repo).

**Dependencies decided by the product owner:**

- `ibexa/prototype-base`: keep. It supplies Twig extensions (logo, project
  information, image field helpers, language switcher, breadcrumbs, …),
  controllers (menu, footer, breadcrumb, search, sitemap, …), query types and
  semantic config. It is TTL-2.0 on private GitLab today and **will move to
  GitHub as open source**.
- `ibexa/prototype-page`: keep. It supplies block and layout definitions and
  block pre-render subscribers. It may be open-sourced too. `design-helse` only
  provides templates for its blocks and layouts.
- Depending on these does not copy their code into our repo, so it raises no
  copyright issue for `design-helse` itself.

**Asset pipeline (decided).** Keep **Webpack Encore + Sass**. This is how
partners are expected to use the product. The package registers its entries
through `src/bundle/Resources/encore/ibexa.config.js`, as Creamy did.

**Colour generator (decided).** The demo generator writes
`public/variables.scss` (SCSS variables such as `$prototypePrimaryColor`,
`$prototypeBackgroundPrimaryColor`, `$prototypeFontColor`,
`$prototypeHyperlinkColor`, `$prototypeHoverColor`, …; see
`/Users/kamil/Work/PoC/v5000/public/variables.scss`). Creamy imports it with
`@import '/public/variables.scss';`. We keep this mechanism and may use only a
subset of the variables.

**Languages (decided).** Ship complete UI translations for all 10 languages
from day one. The language switcher only offers languages that the instance
actually serves, and the `prototype-language-*` packages decide which ones
those are. The demo generator can install more of them later. *My call:* detect
this from the configured siteaccesses and languages at runtime, for example
through `prototype-base`'s language switcher helper, not by checking which
composer packages are installed. Render tests cover every language configured
on v6d (en, fr, de today). The remaining translation files are covered by the
missing-key check.

**Demo generator (decided).** The only thing it writes that concerns this
package is `public/variables.scss`. It sets no design names, logo paths or
siteaccess config, so no compatibility aliases for `creamy`/`creamy_commerce`
are needed. The package always honours the file's values. The generator's
default palette will be changed to the Helse values (product owner,
2026-10-23). Until then, dev instances get `docs/dev/helse-variables.scss`
copied in.

## 6. Prior art and what we take from it

**Headless app (the visual source of truth).**

- Tokens live in `frontend/app/globals.css`: raw scales (brand 50–900, accent
  100–700, ink), a semantic layer with dark overrides, a fluid `clamp()` type
  scale, radii, shadows, the 12-column grid, the `.prose` system and keyframes.
- `frontend/docs/design-system/helse-design-system.html` is a plain-CSS mirror
  of the tokens and core components. It is the best starting point for the
  Twig CSS.
- Specs `frontend/docs/specs/2026-07-24-design-system-helse-rebrand.md` and
  the homepage-block polish specs (2026-08-12, 2026-08-13) record design rules,
  for example: cyan is never small text on white, use the `*-on-tint` tokens,
  never hardcode hex, the logo is always the SVG.
- Fonts: Hanken Grotesk (sans, UI/body, wordmark at weight 800) and Fraunces
  (serif, editorial headings). Both are SIL OFL 1.1.
- Icons: hand-drawn inline SVGs (24×24, stroke 1.8), no icon library. The logo
  is our own SVG reconstruction (`components/chrome/Logo.tsx`).
- All npm dependencies are MIT, and there are no UI or animation libraries.
- Component inventory: chrome (header, footer, breadcrumbs, language switcher,
  logo, ⌘K search overlay, theme toggle, navigation progress bar), full views
  per content type, card families, field renderers for every field type in use,
  rich text including embeds and custom tags, about 25 Page Builder block
  renderers, product catalog with filters, gallery, variant selector and
  availability badge, saved list, search page, Form Builder forms, and 404 and
  error pages. A live `/styleguide` route shows them.

**Creamy (v5) — what it teaches, not what it gives.**

- It is derived from a paid ThemeForest template ("Agon" by alithemes), ships
  that template's demo images, vendors the Flaticon UIcons font (attribution
  required) and loads about 18 jQuery and CDN libraries. **Nothing from Creamy
  may be copied** into `design-helse`: no SCSS, markup, images or icons.
- It is still the **checklist of coverage**: every template path Creamy and
  `creamy_commerce` provide, every view in the instance's view config, and
  every storefront template Creamy overrode must have a Helse equivalent. This
  includes the 24 paths that v5 config referenced but never shipped.
- Structural problems not to repeat: four packages contributing to the same
  theme with 33+ overlapping paths, hard-coded `@IbexaPrototypeDesignCreamy/…`
  extends, the dead `base_theme` entry, views coupled to remote IDs, two CSS
  frameworks at once. (The ~25 copied `config/packages/prototype_*.yaml`
  files are out of scope here; they stay as they are, see §7.)

## 7. Package shape

- Composer name: `ibexa/design-helse`, *my call*. One Symfony bundle (namespace
  is the builder's choice) with a prepend-style extension.
- **Two themes in one bundle:**
  - `helse` covers everything that runs on Experience: pagelayout and chrome,
    content views, cards, fields, rich text, Page Builder blocks and layouts,
    forms, search, errors, the product catalog (listing and product page) and
    user/security pages.
  - `helse_commerce` covers storefront-only overrides: cart, checkout, orders,
    shipments, shopping lists, customer portal and storefront components.
- **Conditional commerce.** At container build time the extension checks
  whether the storefront bundle is registered (via `kernel.bundles`):
  - If it is, it prepends the design list
    `helse: [helse_commerce, helse, storefront, standard]` plus the storefront
    view config.
  - If it isn't, it prepends `helse: [helse, standard]`, and nothing from
    `helse_commerce` is ever loaded or referenced.
  - Shared templates that show storefront-only actions (add to cart, mini cart)
    use a Twig feature check, for example `helse_has_storefront()`, never a
    hard bundle path.
- **Corporate portal and Site Factory (decided: covered in the `helse`
  theme).**
  - The bundle redefines the `portal` design list without Creamy. *My call:*
    `[helse_commerce, helse, corporate, admin, storefront, standard]`, keeping
    the `corporate`/`admin` themes `prototype-corporate-portal` relies on;
    the builder verifies the exact list. Portal pages (dashboard, members,
    orders, invoices, addresses, …) are templates in `helse` /
    `helse_commerce`, the storefront-dependent ones in `helse_commerce`.
  - The bundle also redefines `site_factory_design_light`, `_dark` and
    `_color` on top of `helse`. *My call:* light = Helse in light mode, dark =
    Helse with dark mode as the default, color = Helse with a stronger
    brand-tinted surface variant. Each is a thin theme that only sets tokens.
  - Because other packages define these same design names, the builder must
    make sure `design-helse`'s definitions win, and document how.
- **The prototype packages keep their config (decided).** The
  `config/packages/prototype_*.yaml` files that other prototype packages
  install stay exactly as they are, including content view config, block and
  layout definitions, image variations and project information. That
  ecosystem is being moved to GitHub and open-sourced gradually, and any
  consolidation is a later, separate decision. `design-helse` mostly
  **supplies Helse templates for the views those packages already configure**,
  resolved through `@ibexadesign` once the siteaccess uses a Helse design.
- `design-helse` only ships config that is truly its own: the Helse design
  lists, any views or image variations the Helse design adds, and its Encore
  entries. *My call:* follow the same `ibexa.json` copy-config convention as
  the other prototype packages for consistency. The exception is config that
  has to depend on what is installed (the storefront parts of the design list
  and storefront views, the wish-list switch), which the bundle extension
  prepends conditionally. The README explains this split.
- No `extends` across bundle paths. Everything resolves through
  `@ibexadesign/…`.
- **Views matched on remote IDs are allowed (decided).** Remote IDs are the
  most stable identifier available today. Folder variants such as Careers,
  Our team and Stores keep matching on remote ID. Each such match gets a
  comment naming the content it targets.

## 8. Styling and branding

- **CSS architecture.** Hand-written, modern CSS in `.scss` files: custom
  properties, nesting and cascade layers. Component classes are ported from the
  headless design system. No Tailwind and no CSS framework. Sass is used
  minimally: importing the generator file, mapping variables to custom
  properties, and splitting files.
- **Token layering** mirrors the headless app: raw scales → semantic tokens
  (light) → dark overrides. Dark mode works both through
  `prefers-color-scheme` and through `[data-theme]` on `<html>`, set early by a
  small inline no-FOUC script and toggled by the theme switch, persisted in
  localStorage.
- **Generator mapping**, *my call* (exact mapping is the builder's to refine):
  - `$prototypePrimaryColor` → brand base (Helse default `#1c75bc`)
  - `$prototypeBackgroundPrimaryColor` → accent base (default `#00aeef`)
  - `$prototypeFontColor` → ink base
  - `$prototypeHyperlinkColor` → link colour
  - `$prototypeHoverColor` → link hover colour
  
  Every value has a Helse `!default`, so the build succeeds when
  `public/variables.scss` is absent. The headless hand-tuned hex values are the
  defaults. The full scales and dark-mode variants are **derived** from the
  base colours (`color-mix()` / OKLCH) when a generator file overrides them.
  It must still read well and meet WCAG AA contrast with arbitrary generated
  colours (the v5 sample is teal/orange/grey). The derivation must protect the
  "never small accent text on white" rule through on-tint tokens.
- **Fonts:** self-hosted woff2 for Hanken Grotesk and Fraunces (OFL; licence
  file shipped). Two variables, `--font-sans` and `--font-serif`. A prospect
  theme swaps them by overriding `@font-face` and the variables.
- **Logo:** the Helse SVG (from `Logo.tsx`) is the default, rendered inline so
  it can follow light and dark mode. When `prototype-base`'s logo config
  points at a logo image, use that instead. *Builder's call* on the exact
  precedence.
- **Prospect rebrand path**, documented step by step in the README:
  1. Regenerate `public/variables.scss`.
  2. Optionally create a prospect theme in front of `helse` with font, logo and
     template overrides.
  3. Rebuild Encore and clear the cache.

## 9. Behaviour (JS)

Small vanilla ES modules bundled by Encore as one `helse-js` entry. No jQuery
and no third-party UI libraries. *My call:* Stimulus is optional and only
worth using if it is already in the v6 skeleton. Prefer plain modules attached
via `data-` attributes.

Behaviours to reproduce:

- **Theme toggle**, with the no-FOUC head script.
- **⌘K / Ctrl+K search overlay**: a focus-trapped dialog with live results from
  a JSON endpoint. *Builder's call:* `prototype-base`'s search controller if it
  fits, otherwise a small controller in `design-helse`. It degrades to a link
  to the search page.
- **Navigation progress bar**, shown on link clicks.
- **Header**: a CSS-only mobile slide-over (checkbox), dropdowns via
  hover/focus-within.
- **FAQ accordion.**
- **Product gallery and lightbox**: arrow keys, Esc, focus trap, scroll lock.
- **Variant selector.**
- **Product filters**: collapse state and price range.
- **Form Builder** client validation, shake and success animation.
- **Code-block copy button.**
- **Scroll reveal** with stagger.
- **Page fade-in.**
- **Wish list (decided).** When commerce is installed, use the wish list
  capability Cohesivo commerce ships, styled in the Helse design. Only when it is
  not installed does the package fall back to the headless app's
  localStorage "saved list", including its share, print and CSV export. The
  switch is detected at container build time. *Builder's call:* check for the
  bundle that provides the wish list rather than for storefront in general.

All motion respects `prefers-reduced-motion`. Everything works without JS
where the headless app also works without it.

## 10. Coverage (the "no missing templates" list)

The builder produces a **coverage matrix** before writing templates. It is the
union of:

1. every content type × view type in the v6d view config (`full`, `line`,
   `embed`, `card`, `card_tall`, `carousel`, `collection`, `gallery`,
   `teaser`, `postcard`, …), including content types without demo content
   (audio, chart, video, pdf, link, manifest, qualifio_campaign, and the
   product types blood_gas_system, self_care_medicine, skin_care_product,
   vitamins, coaching);
2. every block and block view in `prototype_page_blocks.yaml` and every layout
   in `prototype_page_layouts.yaml` (v6d), plus the extra block types the
   headless app renders (`product_collection`, `catalog`, `form`,
   `contentlist`, `gallery`, `embed`, `richtext`, `banner`, `seenthis`,
   `qualifio`, …);
3. every field type in use and every rich text embed, custom tag and custom
   style;
4. every template path in Creamy and `creamy_commerce`, and every storefront
   template path reachable in the storefront flows;
5. user and security pages, form builder pages, search, sitemap, 404 and other
   error pages;
6. every template the `corporate` siteaccess renders through the `portal`
   design, and every Site Factory design.

Rules:

- Each item is either designed or deliberately mapped to a styled generic
  fallback. Unknown content types and block types always render through a
  styled fallback, never an error.
- Surfaces with a headless counterpart **match it**.
- Commerce and user surfaces with no headless counterpart are **new designs**
  built strictly from the same tokens and components, in the same spirit as
  the headless product pages.

## 11. Quality gates (automated, in CI and locally)

- **Template resolution check.** A console command or test walks the content
  view, block view and layout config for the `helse` design, with and without
  storefront, and fails on any template that does not resolve.
- **Render smoke test.** It requests every location in the Helse demo tree,
  every product, and the main storefront pages (cart, checkout steps with a
  seeded cart, account, order history), in every configured language, and
  fails on any 4xx/5xx or Twig error.
- **Translations.** All UI strings use the `helse` translation domain (XLIFF or
  YAML; *builder's call*). A check fails on missing keys in any of the 10
  locales, and a Twig lint fails on raw text nodes. Headless strings are reused
  from `frontend/lib/i18n/*.ts`. New commerce strings are written for all 10
  languages and flagged for native review.
- **Token discipline.** Stylelint rules reject raw colour values, raw px
  spacing and font sizes outside the token files.
- **Visual parity.** Playwright screenshot comparison against the running
  headless app for a fixed list of pages (home, article, blog post, news,
  person, job post, store, FAQ, folders, product list, product detail, search,
  form, 404), at mobile and desktop widths, in light and dark mode. Thresholds
  are the *builder's call*. Note: on this machine Playwright needs
  `--channel chrome`.
- **Styleguide page.** A Twig equivalent of the headless `/styleguide` that
  shows every token and component. It is a reference for sales and partners.
- **Accessibility.** WCAG AA contrast and an axe check on the key pages,
  including with a non-Helse generated palette.

## 12. Licensing

- Repository licence: **MIT** (decided by the product owner, "for now").
- `THIRD_PARTY.md` lists the bundled fonts (OFL 1.1, with licence texts) and
  any other third-party asset.
- Only original work and permissively licensed (MIT/OFL/Apache) assets go in
  the repo. The logo and icons come from our own headless app.
- **No photos in the repo.** Demo imagery belongs to the content packages. Any
  placeholder imagery is CSS/SVG-generated.
- Nothing from Creamy, Agon, Flaticon or the Cohesivo admin `ids-assets` sprite.
- No hard reliance on CDN-hosted libraries.

## 13. Repository and docs

- Destination repo: `/Users/kamil/Work/Repositories/design-helse` (empty git
  repo).
- README: what it is, install (composer and path repo), how to assign the
  design, Encore build, the rebrand guide (§8), how to override templates via a
  prospect theme, and the theme/template map.
- Template code is commented for partners: why, not what. Each top-level
  directory has a short README explaining the Cohesivo concept it demonstrates
  (content view, design engine fallback, block templates, storefront
  overrides).

## 14. Left to the builder

Bundle namespace, directory layout inside the themes, the Twig component
strategy (Symfony UX Twig Components is installed in the v6 skeleton; using it for
cards/buttons is encouraged if it keeps templates readable), translation file
format, screenshot thresholds, the order of work, and whether a feature is
built from a `prototype-base` helper or a small local one, provided nothing
duplicates `prototype-base` / `prototype-page` without a written reason.
