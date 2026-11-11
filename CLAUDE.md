# CLAUDE.md — design-helse

Rules for any engineer or Claude session working in this repository. Read this first, then the current handover
(`docs/superpowers/handoff/2026-11-11-handover.md`), which says where the work stands and what is open.

## What this is

`ibexa/design-helse`: a Symfony bundle with a Twig template set for **Cohesivo 6** (the new name of Ibexa DXP,
https://cohesivo.com), rendering the fictional Norwegian pharma company **Helse**. It replaces the retired Creamy
designs (`prototype-design-base`, `-creamy`, `-creamy-commerce`).

Purposes, in this order:
1. **A sales demo** that is polished, complete and reliable on demo instances.
2. **A public reference** for partners and the community. Structure, conventions and comments are part of the product.

**The design is its own now (product owner, 2026-11-11).** It started as a native Twig port of the headless Next.js
demo (`headless-demo/frontend`): tokens, type, spacing, icons, logo, layouts, light/dark and motion. Matching headless
was the goal of Phases 1–6 and is no longer one: design-helse evolves on its own, and there is no parity check. Keep the
Helse design system consistent (the same tokens and components everywhere) rather than following headless. Comments
that say "after headless X" record where a piece came from.

Spec: `docs/superpowers/specs/2026-10-23-design-helse-design.md`, extended by
`docs/superpowers/specs/2026-10-28-design-helse-phase-6-design.md` (which wins on the account area and wish list). Both
are binding except where they require parity with headless, which this file overrides.

## Naming: Cohesivo

- In prose, comments, docs, UI strings and commit messages, the product is **Cohesivo** (there are no Headless, Experience or Commerce
  editions any more, it is just Cohesivo; Engage is now Qualifio), never "Ibexa DXP". Link https://cohesivo.com.
- **Never rename technical identifiers:** the `Ibexa\` PHP namespaces, the `ibexa/*` Composer packages,
  `updates.ibexa.co`, `ibexa.*` config, route and service ids, `ibexa_*` Twig functions, `@ibexadesign`, `ibexa.json`,
  the `http://ibexa.co/xmlns/...` rich text namespace, and the copyright holder **Ibexa AS**.

## Hard rules (each one is enforced by a check or was a product-owner decision)

**Anti-goals.** These make the work a failure even when it "works": a missing template (an error, a blank page or an
unstyled stock fallback), a missing or untranslated string in any of the 10 languages, inconsistent sizes, fonts,
paddings or colours, and hard-to-read or dated design.

**Licensing (public repo, MIT).**
- Nothing from Creamy, Agon (ThemeForest), Flaticon or Ibexa's `ids-assets` sprite: no SCSS, markup, images or icons.
- No photos in the repo. Placeholders are CSS or SVG. No CDN-loaded libraries. No jQuery. No UI or animation
  libraries.
- Fonts are self-hosted Hanken Grotesk and Fraunces (OFL 1.1, licences under `public/fonts/`). Any new third-party
  asset goes in `THIRD_PARTY.md`.
- PHP file header: `@copyright Copyright (C) Ibexa AS` / `@license MIT, see LICENSE` (php-cs-fixer enforces it).

**Templates.**
- Two themes: `helse` (everything that runs without the storefront) and `helse_commerce` (storefront-only overrides). They live in
  `src/bundle/Resources/views/themes/<theme>/`.
- Reference templates only as `@ibexadesign/…`, never by bundle path. No `extends` across bundle paths.
- `base`, `creamy` and `creamy_commerce` must never appear in a Helse design list. `prototype-design-base` stays
  installed (prototype-page needs it) but unused.
- Design lists: `helse: [helse_commerce, helse, storefront, standard]` with the storefront, `[helse, standard]`
  without it. `portal` and `site_factory_design_light|dark|color` are redefined by `DesignListPass`.
- Storefront-only behaviour is decided by a Twig feature check (`helse_has_storefront()`,
  `helse_has_account_wishlist()`, `helse_route_exists()`), never by a hard bundle path.
- Every template that renders text starts with `{% trans_default_domain 'helse' %}`. **No raw UI text**: the lint
  fails on it. Exempt a brand word per line with `{# helse:raw-ok #}`.
- Keep the Creamy pagelayout block names (`header_meta`, `header_styles`, … `footer_scripts_custom`). Prototype and
  storefront templates fill them.
- Views matched on remote IDs are allowed. Each such match gets a comment naming the content it targets.
- Don't duplicate `prototype-base` or `prototype-page` (menus, breadcrumbs, query types, blocks) without a written
  reason. The `config/packages/prototype_*.yaml` files of other packages are not ours to change.
- Caching: nothing user-specific goes into cacheable HTML. Per-visitor values go through the uncached ESI fragment
  (`helse_commerce/layout/visitor_meta.html.twig`). Flash messages render only on controller pages.

**Translations.** XLIFF 1.2, domain `helse`, `src/bundle/Resources/translations/helse.<locale>.xlf` for exactly
`en de fr es da nl no sv pl it`. `en` is the source. Every new key goes into all 10 files in the same change, with
plural forms where the language needs them (Polish has 3). List new non-English strings in
`docs/translations-needing-review.md` for native review.

**Styling.** Hand-written SCSS with custom properties, nesting and cascade layers. No Tailwind, no framework.
Colours, spacing, radii, shadows and font sizes come only from the tokens in `src/bundle/Resources/public/scss/tokens/`
(stylelint rejects raw hex and px elsewhere). The token values came from headless `frontend/app/globals.css`; change them
in the token files, as Helse's own.
Classes are kebab-case BEM. The theme key in localStorage is `helse-theme`, and `<html data-theme="light|dark">`.
`public/variables.scss` (the demo generator's colours) must keep working, and contrast must stay WCAG AA with an
arbitrary generated palette (the teal a11y run checks this).

**JavaScript.** Small vanilla ES modules in `src/bundle/Resources/public/js/modules/`, wired from `js/helse.js` and bound
by `data-helse="…"` attributes. Init must be idempotent. Respect `prefers-reduced-motion`. Content, navigation,
forms, filters and variant links work without JS; only enhancements need it (the `nojs` e2e project checks it).

**Comments** explain *why* (the Cohesivo concept, the trade-off) for partner readers. No narration of what the code
does. Match the surrounding density and tone.

## Layout

```
src/bundle/   bundle: DI extension and compiler passes, config (dist/ = files projects copy; prepend/), Encore config,
              translations, themes, SCSS, JS, fonts
src/lib/      Twig extensions, FallbackLoader, controllers, console commands (gate, translations, raw-text lint),
              Catalog, Account, Event subscribers, Coverage
tests/php     PHPUnit (templates rendered in isolation through TemplateTestCase, with no kernel)
tests/js, tests/scss   node:test
tests/e2e     Playwright: smoke, nojs, a11y, a11y-teal, commerce, accounts, portal, editorial
docs/         dev-environment.md, coverage-matrix.md, translations-needing-review.md, upstream/ (issue files for
              other packages), dev/ (inventories, migrations), superpowers/ (specs, plans, handoffs)
```

Partner-facing notes: `src/bundle/Resources/views/themes/README.md` and `src/bundle/Resources/public/README.md`.

## Commands

From the repo root (after `composer install` and `npm install`; Node ≥ 22):

```bash
vendor/bin/phpunit                 # PHP unit and template tests
npm test                           # node tests (use the npm script, not `node --test <dir>`)
npm run lint:scss                  # stylelint, token discipline
composer fix-cs                    # php-cs-fixer (Ibexa code style + MIT header)
```

In the dev Cohesivo instance (`php bin/console …`), after building the assets and clearing the cache:

```bash
helse:check:translations           # every key in all 10 catalogues
helse:lint:raw-text                # no literal UI text in templates
helse:check:templates --siteaccesses=en,site,corporate --strict --except='dashboard*,richtext.custom_tag.seenthis'
helse:check:templates --siteaccesses=<sf-light-id>,<sf-dark-id>,<sf-color-id> --strict --except='dashboard*,richtext.custom_tag.seenthis'
helse:check:templates --siteaccesses=en,site,corporate --report=docs/coverage-matrix.md
```

e2e (needs the Twig site on :8000 and the system Chrome):
`HELSE_V6D_DIR=<ibexa-dir> npm run test:e2e`. Playwright **must** use `channel: 'chrome'`; never run
`npx playwright install`. All variables, logins and quirks are in `docs/dev-environment.md`.

## Dev instance and environment

- Dev and verification instance: a Cohesivo 6.0.x-dev install with the storefront (on the original machine
  `/Users/kamil/Work/PoC/v6d`, http://127.0.0.1:8000, `APP_ENV=prod`, Helse site root location 136). The package is installed there as a symlinked
  Composer path repository. Leave the headless companion bundle alone. **Never touch** `/Users/kamil/Work/PoC/mcp_test`
  (v5) or `/Users/kamil/Work/PoC/v600`.
- After changing SCSS or JS: `configName=ibexa yarn ibexa:dev` in the instance. Plain `yarn encore dev` builds only
  the app config. After changing templates or config: `php bin/console cache:clear --env=prod`. After changing block
  definitions, also `cache:pool:clear cache.tagaware.filesystem cache.app --env=prod`. Warm the cache with a few
  sequential requests before e2e.
- After changing `src/bundle/Resources/config/dist/*.yaml`, copy them into the instance again (`/bin/cp -f`; there is
  no Flex recipe). `debug:config` works only with `--env=dev`.
- If CLI PHP is newer than the web server's, `composer install` in the instance may need
  `--ignore-platform-req=php --no-scripts`.
- Instance changes (roles, migrations, content, config) are the owner's call. Read-only checks are fine. Never patch
  `vendor/`. Upstream defects get a file under `docs/upstream/` and a workaround in Helse.

## Secrets

Demo logins come from vendor migrations (see `docs/dev-environment.md`). Export them in the shell for one run only.
**Never write a login, password or token to any file in this repository**, or to a ledger or handoff.

## How work is run here

- Each phase: a spec (`docs/superpowers/specs/`), then a plan (`docs/superpowers/plans/`), then execution with
  superpowers subagent-driven development: one implementer per task, a review after each, and controller "rulings"
  that record the **cost if wrong**. Each phase closes with a handoff (`docs/superpowers/handoff/`) that repeats every
  ruling (the SDD ledger in `.superpowers/` is git-ignored) and records exact verification output.
- Test first (PHPUnit or node:test) for every behaviour. A template change gets a template test.
- Claim nothing as done without running the checks and quoting their output. Say which checks were skipped and why
  (typically: no logins).
- Commits: conventional prefixes (`feat:`, `fix:`, `docs:`, `test:`, `refactor:`), and the summary states the
  behaviour ("the orders page keeps the invoice link"). Phases were worked on a `phase-N-…` branch and merged into
  `main` without merge commits. Merging and pushing are the owner's call. There is no remote yet.
- The README is partner documentation. Update it (install, shipped configuration, known limits) whenever behaviour,
  configuration or a route changes, and say when projects must re-copy the dist files.
