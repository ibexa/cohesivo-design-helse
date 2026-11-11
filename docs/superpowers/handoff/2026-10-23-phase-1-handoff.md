# design-helse — Phase 1 handoff (for writing the Phase 2 plan)

Date: 2026-10-23 · Branch: `main` (Phase 1 merged, 29 commits, final whole-branch review clean)

## Read first
- Spec (binding): `docs/superpowers/specs/2026-10-23-design-helse-design.md`
- Phase 1 plan + roadmap of Phases 2–5: `docs/superpowers/plans/2026-10-23-design-helse-phase-1-foundation.md`
- Coverage checklist for Phases 2–4: `docs/coverage-matrix.md` (regenerate with `helse:check:templates`)
- Partner docs: `README.md`, `src/bundle/Resources/views/themes/README.md`, `src/bundle/Resources/public/README.md`, `docs/dev-environment.md`
- Strings awaiting native review: `docs/translations-needing-review.md`

## What Phase 1 delivered
- Bundle `Ibexa\Bundle\DesignHelse\IbexaDesignHelseBundle`; lib `Ibexa\DesignHelse\` (src/lib); tests `Ibexa\Tests\DesignHelse\` (tests/php).
- Design list `helse` = `[<prospect_themes…>, helse, standard]`, or `[<prospect_themes…>, helse_commerce, helse, storefront, standard]` when `IbexaStorefrontBundle` is registered. `base`/`creamy*` never appear.
- Container parameters (project value wins): `ibexa.design_helse.has_storefront`, `.has_wishlist` (`IbexaShoppingListBundle`), `.logo_source` (`svg`|`cms`), `.fallback_enabled`, `.prospect_themes`.
- Twig functions: `helse_has_storefront()`, `helse_has_wishlist()`, `helse_logo_source()`, `helse_siteaccess_path(path)`, `helse_project_information()`.
- Encore entries `helse-styles`, `helse-js` via `src/bundle/Resources/encore/ibexa.config.js`; alias `helse-generator-variables` → project `public/variables.scss` if present, else packaged defaults. Generator mapping: primary→brand, backgroundPrimary→accent, font→ink, hyperlink→link, hover→link-hover; scales derived (OKLCH) when non-Helse; contrast-checked `--primary-foreground`, `--accent-foreground`, `--primary-text`, `--muted-foreground-on-muted`.
- Tokens verbatim from headless `globals.css` (`scss/tokens/`); fonts Hanken Grotesk + Fraunces self-hosted (OFL), served from `/bundles/ibexadesignhelse/fonts` (needs `assets:install`).
- Components: `components/{icon,logo,theme_toggle}.html.twig`; `parts/{logo,breadcrumbs,_breadcrumbs_trail,language_switcher}.html.twig` (templates prototype-base renders); `navigation/{top,sub,mobile_top,mobile_sub,footer,footer_sub}.html.twig` (prototype-base MenuController).
- Pagelayout keeps all Creamy block names. Header extension point: override `layout/header_actions.html.twig` by path (helse_commerce: cart/wish list; Phase 2: search overlay trigger).
- Fallback loader (`src/lib/Twig/FallbackLoader.php`, appended to `twig.loader.chain` by `FallbackLoaderPass`): missing `@ibexadesign/…` → `_fallback/{full,line,embed,card,block,layout,richtext,page,any}`; page prefixes (security/, user/, account/, exceptions/, errors/, search/, *pagelayout) → `page` (keeps chrome). Logs `helse.fallback` warnings. Inside Helse siteaccesses every `@ibexadesign` name "exists".
- JS modules (`public/js/modules/`, `init(root)`, `data-helse="…"` hooks): theme-toggle (`helse-theme` localStorage), nav-progress (180 ms delay), mobile-nav (Escape), styleguide swatches.
- Gates: `helse:check:templates` (helse/stock/bundle/missing; `--strict`, `--report`; back-office dashboard blocks excluded; app-level `templates/themes/helse*` + prospect themes count as helse), `helse:check:translations`, `helse:lint:raw-text` (`{# helse:raw-ok #}`), `npm test`, `npm run lint:scss`, `npm run test:e2e` (parity/smoke/nojs/a11y + teal-palette a11y; needs v6d + headless running and `HELSE_V6D_DIR`).
- 10 locales × all keys (`src/bundle/Resources/translations/helse.<locale>.xlf`); nb_NO falls back to `no` via Symfony.
- Styleguide: `/{siteaccess}/_helse/styleguide` (route copied from `config/dist/routes.yaml`).

## State on the dev instance (v6d)
- http://127.0.0.1:8000, `APP_ENV=prod` → `php bin/console cache:clear --env=prod`; `debug:config` only with `--env=dev`.
- Bundle assets: `configName=ibexa yarn ibexa:dev` (plain `yarn encore dev` builds only the app config); `php bin/console assets:install --env=prod`.
- Package installed by hand-editing composer.lock + `composer install --no-scripts --ignore-platform-req=php` (CLI PHP 8.5; web PHP 8.3). Never `composer require/update` there.
- `public/variables.scss` holds Helse values (copy of `docs/dev/helse-variables.scss`); the generator default is backed up as `variables.scss.generator-default`. The generator will be changed to emit Helse values.
- Coverage on `en`: helse 1 · stock 16 · bundle 13 · missing 158.
- Known gap: `/products` → `/product-catalog` renders the storefront's own layout (Phase 4). ~6 stray checkout sessions in the v6d DB from early smoke runs.
- Headless app for parity: `cd <headless-dir>/frontend && CMS_BASE_URL=http://127.0.0.1:8000 NEXT_PUBLIC_PB_ORIGIN=http://127.0.0.1:8000 npm run dev` (port 5173).

## Decisions still open (product owner)
1. Public-repo hygiene before publishing: keep, scrub (local paths, internal notes) or drop `docs/superpowers/` from the public tree; private `gitlab.com/ibexa-sa` VCS repositories in `composer.json`.
2. Ruling R10: whether anonymous visitors should see "Unsupported block"/"Not designed yet" placeholders (decide by Phase 5).
3. Native review of ~70 non-English strings.

## Upstream findings for prototype-base (before open-sourcing)
- `prototype_project_information_param('socialLinks')` returns a `SocialLinks` object (violates `array|string`, TypeError); `_exists` always true.
- `ContentItemProjectInformationProvider` matches `ezemail` (not `ibexa_email`) and can't read relation fields on DXP 6 → design-helse ships `helse_project_information()`.
- Default Instagram social link points at LinkedIn.
- `SearchController` (route `base.search`) extends the AdminUi `Controller`, whose `performAccessCheck()` demands `IS_AUTHENTICATED_REMEMBERED`, so anonymous visitors are redirected from `/search` to the login page and the public search page is unusable logged out. Fix: override `performAccessCheck()` as a no-op (or extend `AbstractController`). Details in `docs/dev-environment.md`.
- `prototype-page` requires `prototype-design-base` (unused by Helse) — drop when open-sourcing.

## Phase 2 scope (from the roadmap)
Full/line/embed/card views for every content type, field renderers, rich text (embeds, custom tags, custom styles), search page + ⌘K overlay (via `header_actions` partial), Form Builder forms, 404/error pages (`exceptions/*` — currently the page fallback), remote-ID folder variants (Careers, Our team, Stores), FAQ accordion, reveal motion. Visual source: headless `components/views`, `components/cards`, `components/fields`, `components/richtext`, `components/chrome/SearchOverlay.tsx`.

## Backlog to fold into the Phase 2 plan (triaged by the final review)
Fix early in Phase 2:
- Declare direct deps in composer.json `require`: symfony/yaml, config, dependency-injection, console, finder, translation, twig/twig, psr/log.
- `$container->addResource(new FileResource(...))` for the prepend YAML files.
- `helse_siteaccess_path` double-prefixes already-prefixed values (`/en/privacy` → `/en/en/privacy`).
- FallbackLoader `MAIL_SEGMENT` misses `…/mail.html.twig` basenames under page prefixes (add one test).
- Custom tags with attributes only (YouTube, Twitter, CTA, Qualifio) vanish through the richtext passthrough — real rich-text rendering must cover them.
- `_fallback/layout.html.twig` reads context without defaults.
- Make every JS module `init()` idempotent (root guard) + test — needed once fragments are re-initialised.
- Translation keys passed as params (`icon label:`) are invisible to both translation gates; `check:translations` fails on unknown custom Twig tags.
- `--link` / hover colours not contrast-checked for arbitrary generator palettes (prose links arrive in Phase 2).
- Wire `ibexa_seo` into the head (optional dependency).
- Menu sub-requests: 3 + 3N inline `render(controller())` per page; consolidate (MenuController groups by parent) when touching navigation.
- `meta.html.twig` title / project description fallback; `<title>` on v6d currently shows "Cohesivo" (instance content).
- Page fallback shows "Not designed yet" on 404/403/500 until real `exceptions/*` templates exist.
- php-cs-fixer suggests 5 non-header style diffs (not applied); run `PHP_CS_FIXER_IGNORE_ENV=1 composer fix-cs` on PHP 8.5.

Phase 3 precondition: `helse:check:templates` must collect `field_templates` (and ideally include/controller-hardcoded names) before "gate green" is meaningful; 13 `bundle` rows (core Page Builder blocks, `layout.default`, FormBuilder, Personalization, `@IbexaUser/user_settings/list`, `security/login`) must be repointed to `@ibexadesign/…`.

Later / Phase 5 polish: ghost-button dark hover contrast; raw rgb()/em/rem values in `_motion.scss`, `_prose.scss`, `_fallback.scss`, `_header.scss`; logo-cyan keyed on brand instead of accent; static `aria-pressed` before JS; nav-progress untested paths; font URL hard-coded (`/bundles/ibexadesignhelse/fonts`, breaks with CDN/sub-path); styleguide route registered for admin siteaccess too; coverage-matrix case-insensitivity note is hand-added (lost on regeneration); test-harness nits (temp dirs, indentation-sensitive regexes, Node warning suppression, smoke crawl `/admin` anchoring, `HELSE_V6D_DIR` dependency of globalSetup restore).

## How Phase 1 was run (reuse for Phase 2)
superpowers:writing-plans → superpowers:subagent-driven-development: fresh implementer per task (sonnet for mechanical, opus for design-heavy), task review after each, fix rounds, final whole-branch review on opus. Briefs always carried: global constraints, ruling R1 (no raw UI text, keys in all 10 catalogues), the v6d no-composer-require rule, `git -C <repo>` only, Playwright `--channel chrome`.
