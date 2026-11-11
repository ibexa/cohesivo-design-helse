# design-helse Phase 1 (Foundation, chrome, quality gates) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build an installable `ibexa/design-helse` package. After Phase 1, every page of the Helse site on v6d renders inside the Helse page chrome (head, header, navigation, language switcher, theme toggle, breadcrumbs, footer) with the Helse tokens and fonts. Content areas use styled fallbacks. All quality gates the later phases depend on are in place and running.

**Architecture:** One Symfony bundle that provides two design-engine themes, `helse` and `helse_commerce`. The bundle extension prepends the `helse` design list, and adds the storefront layers only when `IbexaStorefrontBundle` is registered. Styles and JS are Encore entries registered via `Resources/encore/ibexa.config.js`. The demo generator's `public/variables.scss` is pulled in through a webpack alias that falls back to a packaged default. A low-priority Twig loader maps missing `@ibexadesign/<view type>/…` templates to styled fallbacks, so nothing ever errors while coverage grows. The bundle also ships three console checks (template coverage, translations, raw text) and Node tooling (stylelint, Playwright parity, smoke crawl).

**Tech Stack:** PHP 8.3+, Symfony 7.4, Cohesivo Experience/Commerce 6.0.x-dev, Twig 3, Webpack Encore 5 + Sass, vanilla ES modules, PHPUnit 9.6 (matches the prototype packages), Node ≥ 22 with `node:test`, `jsdom`, `sass`, `stylelint`, `@playwright/test`, `pixelmatch`, `@axe-core/playwright`.

**Spec:** `docs/superpowers/specs/2026-10-23-design-helse-design.md`

---

## Roadmap (all phases)

Each later phase gets its own detailed plan, written when the previous phase is done and its coverage report (Task 9) is available.

| Phase | Deliverable | Spec § |
|---|---|---|
| **1. Foundation** (this plan) | Package, design lists, tokens, fonts, icons, logo, pagelayout + chrome, fallbacks, JS core, 10-locale translation scaffold, all quality gates, styleguide | 5, 7, 8, 9 (core), 11, 12, 13 |
| 2. Content | Full/line/embed/card views for every content type, field renderers, rich text (embeds, custom tags, styles), search page + ⌘K overlay, Form Builder forms, 404/error pages, remote-ID folder variants, FAQ accordion, reveal motion | 9, 10 (1, 3, 5) |
| 3. Page Builder | Helse templates for every `prototype-page` block, block view and layout (~69 templates), plus the extra headless block types | 10 (2) |
| 4. Commerce | Product catalog (listing, filters, product page, gallery, variant selector) in `helse`; `helse_commerce` storefront overrides (cart, checkout, orders, shipments, account, login/registration); wish list via `ibexa/shopping-list` with a localStorage fallback; corporate portal (`portal` design) | 2, 7, 9, 10 (4, 6) |
| 5. Site Factory & ship | `site_factory_design_light/dark/color`, rebrand guide verified with a non-Helse generator file, full parity sweep, a11y pass, README/docs polish, native-review list for translations | 2, 8, 11, 13 |

## Global Constraints

- Composer name `ibexa/design-helse`. Licence **MIT** (`LICENSE`: "Copyright (c) 2026 Ibexa AS"). PHP file header: `@copyright Copyright (C) Ibexa AS` / `@license MIT, see LICENSE`.
- PHP namespaces: `Ibexa\Bundle\DesignHelse\` → `src/bundle/`, `Ibexa\DesignHelse\` → `src/lib/`, `Ibexa\Tests\DesignHelse\` → `tests/php/`. Bundle class `IbexaDesignHelseBundle`.
- Theme names: `helse`, `helse_commerce`. Templates live in `src/bundle/Resources/views/themes/<theme>/` and are referenced **only** as `@ibexadesign/…`, never by bundle path.
- `base`, `creamy`, `creamy_commerce` must never appear in a Helse design list.
- Nothing copied from Creamy/Agon/Flaticon/`ids-assets`. No photos in the repo. No CDN-loaded libraries. No jQuery.
- Every template starts with `{% trans_default_domain 'helse' %}` when it renders text. No raw UI text in templates.
- Translation files: XLIFF 1.2, `src/bundle/Resources/translations/helse.<locale>.xlf` for exactly `en de fr es da nl no sv pl it`. `en` is the source catalogue.
- Colours, spacing, radii, shadows and font sizes are used only through CSS custom properties defined in `src/bundle/Resources/public/scss/tokens/`.
- Token values are copied verbatim from the headless `frontend/app/globals.css` (raw scales, semantic light layer, dark overrides, type scale, radii, shadows).
- Fonts: Hanken Grotesk (`--font-sans`) and Fraunces (`--font-serif`), self-hosted woff2 variable fonts, OFL 1.1, licence texts in `src/bundle/Resources/public/fonts/LICENSE-*.txt`.
- Theme preference key in localStorage: `helse-theme` (same as headless). The `<html>` attribute is `data-theme="light|dark"`.
- Keep the pagelayout block names Creamy used (`header_meta`, `header_styles`, `header_styles_custom`, `header_scripts`, `header_scripts_custom`, `navigation`, `content_header`, `content`, `breadcrumbs`, `content_footer`, `footer`, `footer_styles`, `footer_styles_custom`, `footer_scripts`, `footer_scripts_custom`). Prototype-package and storefront templates extend `@ibexadesign/pagelayout.html.twig` and fill these blocks.
- Dev instance: `/Users/kamil/Work/PoC/v6d` only. Never touch `mcp_test` or `v600`. Headless app: `/Users/kamil/Work/Repositories/headless-demo/frontend` (port 5173).
- Playwright on this machine must use `channel: 'chrome'`.
- Comments explain **why** (Cohesivo concept, trade-off) for partner readers; no narration.

## Review Focus

1. **A generator file with arbitrary colours** (e.g. v5's teal `#288790` / orange `#f15a10` / font `#000`) must still give readable UI in light and dark mode. Pinned in Task 3 (derived-scale test) and Task 12 (axe colour-contrast run against a build using the teal fixture).
2. **`public/variables.scss` missing** must still build with Helse defaults. Pinned in Task 3 (compile test without the file) and Task 2 (alias resolution test).
3. **Storefront not installed.** No `helse_commerce` in the design list, and no `helse` template may reference a storefront template or route without the `helse_has_storefront()` guard. Pinned in Task 1 (extension test) and Task 5 (header render test with storefront off, plus a grep test).
4. **JavaScript disabled.** The mobile nav still opens and closes, the theme follows `prefers-color-scheme`, and the language switcher and links work. Pinned in Task 12 (Playwright project with `javaScriptEnabled: false`).
5. **Locale variants** (`en_GB`, `fr_FR`, `de_DE`, `no_NO`, `nb_NO` from Cohesivo's locale conversion) must resolve to the 2-letter catalogue and never display raw keys. Pinned in Task 10 (translator fallback test).

---

## File Structure

```
design-helse/
  composer.json  ibexa.json  LICENSE  THIRD_PARTY.md  README.md  .gitignore
  package.json  stylelint.config.mjs  playwright.config.mjs   # dev tooling only
  phpunit.xml.dist  .php-cs-fixer.php
  docs/
    dev-environment.md                       # how v6d + headless are run for checks
    coverage-matrix.md                       # generated by helse:check:templates --report
    dev/helse-variables.scss                 # Helse values for public/variables.scss
  src/bundle/
    IbexaDesignHelseBundle.php
    DependencyInjection/IbexaDesignHelseExtension.php
    DependencyInjection/Compiler/FallbackLoaderPass.php
    Resources/config/services.yaml
    Resources/config/prepend/design.yaml            # helse design list (no storefront)
    Resources/config/prepend/design_storefront.yaml # helse design list (storefront)
    Resources/config/dist/routes.yaml               # copied → config/routes/prototype_design_helse.yaml
    Resources/encore/ibexa.config.js
    Resources/public/scss/helse.scss                # entry
    Resources/public/scss/_generator.scss           # imports alias + !default mapping
    Resources/public/scss/_generator-defaults.scss  # fallback target of the alias (empty)
    Resources/public/scss/tokens/_raw.scss  _semantic.scss  _dark.scss  _type.scss  _derived.scss
    Resources/public/scss/base/_reset.scss  _fonts.scss  _prose.scss  _motion.scss  _grid.scss
    Resources/public/scss/components/_button.scss  _header.scss  _footer.scss  _breadcrumbs.scss
                                         _language-switcher.scss  _theme-toggle.scss  _nav-progress.scss
                                         _fallback.scss  _styleguide.scss
    Resources/public/js/helse.js                     # entry: imports + init()
    Resources/public/js/modules/theme-toggle.js  nav-progress.js  mobile-nav.js
    Resources/public/fonts/*.woff2  LICENSE-*.txt
    Resources/translations/helse.{en,de,fr,es,da,nl,no,sv,pl,it}.xlf
    Resources/views/themes/helse/
      pagelayout.html.twig
      layout/{meta,header,footer,skip_link,_no_fouc_script}.html.twig
      navigation/{top,sub,mobile_top,mobile_sub}.html.twig   # templates for prototype-base MenuController
      parts/{logo,breadcrumbs,language_switcher}.html.twig    # templates prototype-base renders
      components/{icon,logo,button,theme_toggle}.html.twig
      _fallback/{full,line,embed,card,block,layout,any}.html.twig
      styleguide/index.html.twig
    Resources/views/themes/helse_commerce/.gitkeep
  src/lib/
    Twig/HelseExtension.php                          # helse_has_storefront(), helse_has_wishlist(), helse_logo_source()
    Twig/FallbackLoader.php
    Controller/StyleguideController.php
    Command/CheckTemplatesCommand.php                # helse:check:templates
    Command/CheckTranslationsCommand.php             # helse:check:translations
    Command/LintRawTextCommand.php                   # helse:lint:raw-text
    Coverage/TemplateReferenceCollector.php          # gathers template refs from config
  tests/php/…   tests/js/…   tests/scss/…   tests/e2e/{parity,smoke,nojs,a11y}.spec.mjs
```

---

### Task 1: Package skeleton, bundle, conditional design lists, installed on v6d

**Files:**
- Create: `composer.json`, `ibexa.json`, `LICENSE`, `.gitignore`, `phpunit.xml.dist`, `.php-cs-fixer.php`, `src/bundle/IbexaDesignHelseBundle.php`, `src/bundle/DependencyInjection/IbexaDesignHelseExtension.php`, `src/bundle/Resources/config/{services.yaml,prepend/design.yaml,prepend/design_storefront.yaml}`, `src/lib/Twig/HelseExtension.php`, `src/bundle/Resources/views/themes/helse_commerce/.gitkeep`, `docs/dev-environment.md`, `docs/dev/helse-variables.scss`
- Test: `tests/php/Bundle/DependencyInjection/IbexaDesignHelseExtensionTest.php`, `tests/php/Twig/HelseExtensionTest.php`
- Modify (v6d instance): `composer.json` (path repo), `config/bundles.php`, `config/packages/prototype_design_configuration.yaml`, `public/variables.scss`

**Interfaces:**
- Produces: container parameters `ibexa.design_helse.has_storefront` (bool), `ibexa.design_helse.has_wishlist` (bool, true when `IbexaShoppingListBundle` is registered), `ibexa.design_helse.logo_source` (`'svg'|'cms'`, default `'svg'`). Twig functions `helse_has_storefront(): bool`, `helse_has_wishlist(): bool`, `helse_logo_source(): string`.
- Produces: design list `helse`, equal to `[helse, standard]`, or `[helse_commerce, helse, storefront, standard]` when storefront is present.

- [ ] **Step 1: Write the failing extension test**

```php
public function testDesignListWithoutStorefront(): void
{
    $container = $this->containerWithBundles(['IbexaDesignHelseBundle' => IbexaDesignHelseBundle::class]);
    (new IbexaDesignHelseExtension())->prepend($container);
    self::assertSame(['helse', 'standard'], $this->designList($container, 'helse'));
    self::assertFalse($container->getParameter('ibexa.design_helse.has_storefront'));
}

public function testDesignListWithStorefront(): void
{
    $container = $this->containerWithBundles([
        'IbexaDesignHelseBundle' => IbexaDesignHelseBundle::class,
        'IbexaStorefrontBundle' => 'Ibexa\Bundle\Storefront\IbexaStorefrontBundle',
        'IbexaShoppingListBundle' => 'Ibexa\Bundle\ShoppingList\IbexaShoppingListBundle',
    ]);
    (new IbexaDesignHelseExtension())->prepend($container);
    self::assertSame(['helse_commerce', 'helse', 'storefront', 'standard'], $this->designList($container, 'helse'));
    self::assertTrue($container->getParameter('ibexa.design_helse.has_storefront'));
    self::assertTrue($container->getParameter('ibexa.design_helse.has_wishlist'));
}

public function testNoPrototypeLegacyThemeInAnyList(): void  // base/creamy/creamy_commerce never present, both variants
```

`designList()` reads `$container->getExtensionConfig('ibexa_design_engine')` and returns `design_list[$name]` from the merged prepended configs. `HelseExtensionTest` asserts the three Twig functions return the injected parameter values.

- [ ] **Step 2: Run, expect FAIL** — `vendor/bin/phpunit --filter IbexaDesignHelseExtensionTest` → class not found.

- [ ] **Step 3: Implement.** `IbexaDesignHelseExtension implements PrependExtensionInterface`. `prepend()` reads `kernel.bundles`, loads `prepend/design_storefront.yaml` or `prepend/design.yaml` with `YamlFileLoader` semantics through `$container->prependExtensionConfig('ibexa_design_engine', …)`, and registers the bundle's theme dirs via `ibexa_design_engine.templates_theme_paths` only if the bundle-convention path discovery doesn't already pick up `Resources/views/themes/*` (check with `debug:config`; prototype packages rely on convention). It sets the three parameters. `load()` loads `services.yaml`. `composer.json` follows `prototype-design-creamy-commerce/composer.json` (path in v6d vendor) with: name, `"license": "MIT"`, `require` `php ^8.3 || ^8.4`, `ibexa/core ~6.0.x-dev`, `ibexa/prototype-base ~6.0.x-dev`, `ibexa/prototype-page ~6.0.x-dev`, and `"suggest"` `ibexa/storefront`. `ibexa.json`: `"classification": "design"`, `"singular": true`, `copy-file` of `src/bundle/Resources/config/dist/routes.yaml` → `config/routes/prototype_design_helse.yaml` (the file is created in Task 11; create an empty placeholder now).

- [ ] **Step 4: Run, expect PASS** — same command.

- [ ] **Step 5: Install on v6d and verify.**
  1. Add `{"type":"path","url":"/Users/kamil/Work/Repositories/design-helse","options":{"symlink":true}}` to v6d's `composer.json` repositories, and `composer require ibexa/design-helse:@dev`.
  2. Register the bundle in `config/bundles.php` if Flex did not.
  3. Back up `public/variables.scss` to `public/variables.scss.generator-default`, then copy `docs/dev/helse-variables.scss` over it. The Helse values are: `$prototypePrimaryColor: #1c75bc; $prototypeBackgroundPrimaryColor: #00aeef; $prototypeFontColor: #101828; $prototypeHyperlinkColor: #1c75bc; $prototypeHoverColor: #154e80;`.
  4. Set `site_group.design: helse` in `config/packages/prototype_design_configuration.yaml`.
  5. Start the server with `symfony server:start -d --no-tls`, record the port and site URL in `docs/dev-environment.md`, and clear the cache with `php bin/console cache:clear --env=prod` (`.env.local` sets `APP_ENV=prod`).
  
  Run `php bin/console debug:config ibexa_design_engine design_list`. Expected: `helse: [helse_commerce, helse, storefront, standard]`.

- [ ] **Step 6: Commit** (first commit; include the spec and this plan) — `git add -A && git commit -m "feat: package skeleton with conditional helse design list"`.

---

### Task 2: Encore entries and the generator alias

**Files:**
- Create: `src/bundle/Resources/encore/ibexa.config.js`, `src/bundle/Resources/public/scss/{helse.scss,_generator.scss,_generator-defaults.scss}`, `src/bundle/Resources/public/js/helse.js`, `package.json`
- Test: `tests/js/encore-config.test.mjs`

**Interfaces:**
- Produces: Encore entries `helse-styles` and `helse-js` in the `ibexa` build. Twig loads them with `encore_entry_link_tags('helse-styles', null, 'ibexa')` and `encore_entry_script_tags('helse-js', null, 'ibexa')`.
- Produces: webpack alias `helse-generator-variables` → `<project>/public/variables.scss` if that file exists, else `_generator-defaults.scss`. SCSS imports it as `@import '~helse-generator-variables';`.
- Produces: `resolveGeneratorVariables(projectDir: string): string` exported from `ibexa.config.js` (module property) for testing.

- [ ] **Step 1: Failing test.** `resolveGeneratorVariables(tmpDirWithFile)` returns `<tmp>/public/variables.scss`. `resolveGeneratorVariables(tmpDirWithout)` returns a path ending in `_generator-defaults.scss`. Calling the default export with a fake Encore records `addEntry('helse-styles', …)`, `addEntry('helse-js', …)` and `addAliases({ 'helse-generator-variables': … })`.
- [ ] **Step 2:** `node --test tests/js` → FAIL.
- [ ] **Step 3: Implement.** `projectDir` = `process.cwd()` (Encore runs from the project root). Keep the module CommonJS like the prototype packages.
- [ ] **Step 4:** `node --test tests/js` → PASS. Then in v6d run `yarn encore dev`. Expected: the build succeeds and `public/assets/ibexa/build/helse-styles.css` exists.
- [ ] **Step 5: Commit** `feat: encore entries with generator variables alias`.

---

### Task 3: Token system, generator mapping, fonts, base styles, stylelint

**Files:**
- Create: `scss/tokens/{_raw,_semantic,_dark,_type,_derived}.scss`, `scss/base/{_reset,_fonts,_prose,_motion,_grid}.scss`, `scss/components/_button.scss`, `public/fonts/*`, `stylelint.config.mjs`, `THIRD_PARTY.md`
- Modify: `scss/_generator.scss`, `scss/helse.scss`
- Test: `tests/scss/tokens.test.mjs` (compiles with the `sass` JS API and an importer that maps `~helse-generator-variables` to a fixture), fixtures `tests/scss/fixtures/{helse,teal,empty}.scss` (`teal` = v5000's file verbatim)

**Interfaces:**
- Produces CSS custom properties (names identical to headless `globals.css` minus the Tailwind `--color-` prefix where applicable):
  - `--brand-50…900`, `--accent-100…700`, `--ink-200…900`
  - `--logo-cyan`, `--logo-blue`, `--logo-wordmark`
  - semantic: `--background --foreground --surface --surface-muted --surface-dark --on-dark --muted-foreground --border --border-strong --primary --primary-hover --primary-foreground --accent --ring --success-500 --success-100 --danger-500 --danger-100 --quote-foreground --surface-highlight --accent-on-tint --brand-on-tint --ink-on-tint --link --link-hover`
  - type: `--text-display --text-h1 --text-h2 --text-h3 --text-lead --text-body --text-small --text-eyebrow` with matching `--leading-*` / `--tracking-*`
  - `--radius-xs…2xl --radius-full`, `--shadow-sm --shadow-md --shadow-lg --shadow-glow`
  - `--font-sans --font-serif`
- Produces classes: `.btn` with `.btn--primary|--secondary|--ghost` and `.btn--sm|--md|--lg`, `.prose` (+ `.prose-lead`, `.prose-dropcap`), `.grid-12`, `.container`, `.reveal`, `.page-transition`, `.sr-only`, `.skeleton-shimmer`.

- [ ] **Step 1: Failing tests:**
  - `helse` fixture → compiled CSS contains `--brand-500: #1c75bc`, `--brand-50: #eff6fc` and `--accent-500: #00aeef` (hand-tuned scale).
  - `empty` fixture → identical token output to `helse`.
  - `teal` fixture → `--brand-500: #288790`, and `--brand-50` is a `color-mix(in oklch, …)` expression, not a hex value.
  - `teal` fixture → `--accent-500: #f15a10`, `--link: #333333`, `--link-hover: #ff0000`, `--foreground` derives from `#000000`.
  - Dark block (`:root[data-theme="dark"]` and the `prefers-color-scheme` block guarded by `:root:not([data-theme="light"])`) exists in all three outputs.
  - `stylelint "src/**/*.scss"` exits 0.
- [ ] **Step 2:** `node --test tests/scss` → FAIL.
- [ ] **Step 3: Implement.**
  - `_generator.scss` imports the alias, then declares `!default` for the five mapped variables with the Helse values.
  - `_derived.scss` chooses per scale: if the base equals the Helse default, emit the verbatim hex scale; otherwise emit `color-mix(in oklch, var(--brand-500) N%, white|black)` steps.
  - Dark-mode semantic overrides for a non-Helse palette derive from the same scales (mirror the headless mapping, e.g. dark `--primary` = 300 step).
  - Accent is never used for small text: `--accent-on-tint` = 700 step (light) / 300 step (dark).
  - stylelint config: `color-no-hex` and `declaration-property-value-disallowed-list` for raw `px` on `margin|padding|gap|font-size`. Allowed only inside `tokens/**` (overrides block).
  - Fonts: download the variable woff2 files for Hanken Grotesk and Fraunces from the google/fonts GitHub repo (OFL), plus their `OFL.txt`. Use `@font-face` with `font-display: swap`. Record them in `THIRD_PARTY.md`.
- [ ] **Step 4:** `node --test tests/scss && npx stylelint "src/**/*.scss"` → PASS.
- [ ] **Step 5: Commit** `feat: helse tokens, generator colour mapping, fonts`.

---

### Task 4: Icons and logo components, prototype-base logo bridge

**Files:**
- Create: `views/themes/helse/components/{icon,logo}.html.twig`, `views/themes/helse/parts/logo.html.twig`
- Test: `tests/php/Twig/TemplateTestCase.php` (shared harness), `tests/php/Templates/IconAndLogoTest.php`

**Interfaces:**
- Produces `TemplateTestCase::render(string $template, array $context = [], array $functions = []): string`. It builds a Twig `Environment` with a `FilesystemLoader` on `views/themes/helse_commerce` then `views/themes/helse` under namespace `ibexadesign` (same fallback order as the design list). It registers `TranslationExtension` with an `IdentityTranslator` and stubs `path`, `url`, `ibexa_url`, `ibexa_path`, `encore_entry_link_tags`, `encore_entry_script_tags`, `asset`, `render`, `controller`, `prototype_*` and `helse_*`, each overridable via `$functions`. Every later template test extends it.
- Produces `{% include '@ibexadesign/components/icon.html.twig' with { name: 'search', class: '', label: null } %}`. Names: `search chevron-down chevron-right menu close sun moon bookmark linkedin instagram facebook x article blog news person mail job store product pdf default image-placeholder download`. Unknown name → renders `default`. `label` null → `aria-hidden="true"`, otherwise `role="img"` + `<title>`.
- Produces `{% include '@ibexadesign/components/logo.html.twig' with { variant: 'full'|'mark', tone: 'auto'|'on_dark' } %}`. When `helse_logo_source() == 'cms'` it renders `prototype_logo('helse-logo')`; otherwise it renders the inline SVG.
- Produces `parts/logo.html.twig`, the template prototype-base renders with `{location, uri, class}`. It emits a linked `<img>` with alt = site name.

- [ ] **Step 1: Failing tests:**
  - every icon name renders an `<svg viewBox="0 0 24 24"`
  - stroke icons have `stroke="currentColor"` and `stroke-width="1.8"`
  - an unknown name renders the default icon
  - logo `full` contains the wordmark text `HELSE` and uses `var(--logo-cyan)`
  - `tone: on_dark` adds the class `logo--on-dark`
  - with `helse_logo_source` stubbed to `'cms'`, the output equals the stubbed `prototype_logo` output
- [ ] **Step 2:** `vendor/bin/phpunit --filter IconAndLogoTest` → FAIL.
- [ ] **Step 3: Implement.** Port the SVG path data from headless `components/chrome/icons.tsx`, `components/cards/icons.tsx`, the download icon in `components/fields/SimpleFields.tsx`, and `components/chrome/Logo.tsx` (our own artwork). Make clipPath ids unique per render (`random()` suffix).
- [ ] **Step 4:** PASS.
- [ ] **Step 5: Commit** `feat: icon and logo components`.

---

### Task 5: Pagelayout, head, header, navigation, language switcher, theme toggle

**Files:**
- Create: `views/themes/helse/pagelayout.html.twig`, `layout/{meta,header,skip_link}.html.twig`, `navigation/{top,sub,mobile_top,mobile_sub}.html.twig`, `parts/language_switcher.html.twig`, `components/theme_toggle.html.twig`, `layout/_no_fouc_script.html.twig`, `scss/components/{_header,_language-switcher,_theme-toggle}.scss`, `scss/base/_page.scss`
- Test: `tests/php/Templates/PagelayoutTest.php`, `tests/php/Templates/HeaderTest.php`, `tests/php/Templates/NoStorefrontReferencesTest.php`

**Interfaces:**
- Consumes: Task 3 classes and tokens, Task 4 components, `prototype_param('base_menu.content_type_identifiers')`, `MenuController::getChildNodesAction` (FQCN `Ibexa\Prototype\Bundle\Base\Controller\MenuController`, same parameters Creamy's `layout/navigation.html.twig` passes; templates receive `menuItems.topMenu`), `prototype_language_switch({template: '@ibexadesign/parts/language_switcher.html.twig'})` (receives `siteAccessList: [{name, uri, active}]`), `prototype_project_information_param[_exists]('company'|'description'|'favicon')`.
- Produces: the pagelayout with the block names from Global Constraints, plus an empty `{% block header_actions %}` inside the header (Phase 2 search overlay and Phase 4 cart/wish list hook in there).
- `<html lang>` comes from `app.request.locale`. `<body>` has the class `page-transition`.

- [ ] **Step 1: Failing tests:**
  - `PagelayoutTest`:
    - a child template extending `@ibexadesign/pagelayout.html.twig` and filling `content` is rendered
    - the inline no-FOUC script comes **before** the `helse-styles` link
    - every Creamy block name is overridable (one test per name, via a data provider)
    - the skip link targets `#main`, which exists
  - `HeaderTest`:
    - `menuItems.topMenu` with one item that has children renders a dropdown `<li>` with `aria-haspopup`
    - the mobile toggle is an `sr-only` checkbox `#mobile-nav-toggle` with `<label for>` open and close controls
    - the language switcher marks the active siteaccess with `aria-current="true"`
    - the switcher renders nothing when `siteAccessList` has fewer than 2 entries (the languages come from installed `prototype-language-*` packages)
    - the theme toggle has both sun and moon icons and an `aria-label` translation key
  - `NoStorefrontReferencesTest` greps `views/themes/helse/**` for `@ibexadesign/storefront/`, `@ibexadesign/cart/`, `ibexa.cart`, `ibexa.checkout`, `ibexa.shopping_list`. Each hit must be enclosed in `{% if helse_has_storefront() %}` or `{% if helse_has_wishlist() %}` (checked by a regex on the enclosing block).
- [ ] **Step 2:** FAIL.
- [ ] **Step 3: Implement.** Port the markup and behaviour from headless `components/chrome/Header.tsx`, `LanguageSwitcher.tsx` and `ThemeToggle.tsx`, and the head script from `app/layout.tsx`. The CSS-only mobile slide-over keeps the backdrop and panel as siblings of `<header>` (reason in the Header.tsx comment). Put the no-FOUC script in `layout/_no_fouc_script.html.twig` as an inline `<script>`. It has to be inline and render-blocking, which is why it is not an Encore entry; say so in a comment. The search trigger is a plain link to the search page for now; Phase 2 upgrades it.
- [ ] **Step 4:** PASS. (Visual check on v6d happens at the end of Task 7, because pages whose content templates don't exist yet return errors until the fallback loader is in place.)
- [ ] **Step 5: Commit** `feat: pagelayout, header, navigation, language switcher, theme toggle`.

---

### Task 6: Footer and breadcrumbs

**Files:**
- Create: `layout/footer.html.twig`, `parts/breadcrumbs.html.twig`, `scss/components/{_footer,_breadcrumbs}.scss`
- Test: `tests/php/Templates/FooterAndBreadcrumbsTest.php`

**Interfaces:**
- Consumes: `prototype_project_information_param[_exists]('company'|'address'|'email'|'phone')`, social links from the same source (verify the key names in `prototype-base` `ProjectInformation*`), `prototype_render_breadcrumbs(location, true)` (renders `@ibexadesign/parts/breadcrumbs.html.twig` with `contentObjects`), and the Task 4 logo with `tone: on_dark`.
- Produces: the `breadcrumbs` block content used by the pagelayout when a `location` is in context. It renders nothing on the site root.

- [ ] **Step 1: Failing tests:**
  - the footer omits each project-information row whose `_exists` returns false
  - the footer renders the on-dark logo and social icons with translated `aria-label`s
  - breadcrumbs with 3 `contentObjects` render `<nav aria-label>` + `<ol>` with 3 items; the last one has `aria-current="page"` and no link
  - breadcrumbs with 1 item render nothing
- [ ] **Step 2:** FAIL.
- [ ] **Step 3: Implement.** Port from headless `Footer.tsx` and `Breadcrumbs.tsx`.
- [ ] **Step 4:** PASS. Check the visuals on v6d: footer and breadcrumbs on `/en/about-us` (or the equivalent path recorded in `docs/dev-environment.md`).
- [ ] **Step 5: Commit** `feat: footer and breadcrumbs`.

---

### Task 7: Fallback loader and styled fallback templates

**Files:**
- Create: `src/lib/Twig/FallbackLoader.php`, `src/bundle/DependencyInjection/Compiler/FallbackLoaderPass.php`, `views/themes/helse/_fallback/{full,line,embed,card,block,layout,any}.html.twig`, `scss/components/_fallback.scss`
- Test: `tests/php/Twig/FallbackLoaderTest.php`, `tests/php/Templates/FallbackTemplatesTest.php`

**Interfaces:**
- Produces `FallbackLoader implements \Twig\Loader\LoaderInterface`. For a name matching `@ibexadesign/<dir>/…` that no other loader resolves, it maps:
  - `full/` → `_fallback/full`
  - `line/` → `_fallback/line`
  - `embed/`, `embed_inline/` → `_fallback/embed`
  - `card/`, `card_tall/`, `card_dark/`, `postcard/`, `teaser/`, `carousel/`, `collection/`, `gallery/`, `swiper/` → `_fallback/card`
  - `blocks/` → `_fallback/block`
  - `layouts/` → `_fallback/layout`
  - anything else under `@ibexadesign/` → `_fallback/any`
  
  Each mapping logs one `warning` (`helse.fallback`, with the requested name). It never handles non-`@ibexadesign` names. It is registered after the design-engine loader through `FallbackLoaderPass`, appended to the `twig.loader.chain`. Verify the service id with `debug:container twig.loader`.
- Produces: container parameter `ibexa.design_helse.fallback_enabled` (default `true`). `helse:check:templates` (Task 9) disables it to see real gaps.
- Fallback templates render the standard view context (`content`, `location`; blocks get `block`/`parameters`; layouts get `zones`) using the content name, the first image field via `prototype_content_field_identifier_first_filled_image_or_asset`, and `ibexa_render_field` for text. Layouts render zones stacked full-width with `{{ ibexa_page_builder_render_zone? }}`: copy the zone-rendering call used in `prototype-page` `views/themes/base/layouts/*.html.twig`.

- [ ] **Step 1: Failing tests:**
  - each mapping row resolves through `getSourceContext()` to the expected fallback path
  - `exists('@AnythingElse/x.html.twig')` is false
  - a warning is logged once per name
  - the fallback full template renders an `<h1>` with the content name in a `.fallback` wrapper
- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS. Then on v6d: `cache:clear --env=prod`, `yarn encore dev`, and open the home page and every main-menu page. Each renders the Helse header, navigation, language switcher, breadcrumbs and footer, with fallback content and no 500 errors.
- [ ] **Step 5: Commit** `feat: styled fallbacks for templates not yet designed`.

---

### Task 8: Core JS modules (theme toggle, navigation progress, mobile nav Escape)

**Files:**
- Create: `public/js/modules/{theme-toggle,nav-progress,mobile-nav}.js`, `scss/components/_nav-progress.scss`
- Modify: `public/js/helse.js`, `views/themes/helse/layout/header.html.twig` (data attributes)
- Test: `tests/js/{theme-toggle,nav-progress,mobile-nav}.test.mjs` (jsdom)

**Interfaces:**
- Each module exports `init(root: Document | Element): void`. Modules bind to `data-helse="theme-toggle"`, `data-helse="nav-progress"` and `data-helse="mobile-nav"`. `helse.js` calls every `init(document)` on `DOMContentLoaded`.
- theme-toggle: a click flips `document.documentElement.dataset.theme` between `light` and `dark` (starting from the effective theme, which honours `prefers-color-scheme`), stores it in `localStorage['helse-theme']`, and updates `aria-pressed`. A storage exception does not break toggling.
- nav-progress: a same-origin, left-click, unmodified link click without `target` sets `data-stage="showing"`; `pageshow` → `complete` then `fading`. It ignores `#hash` links, downloads and modified clicks. It honours reduced motion (no trickle).
- mobile-nav: Escape unchecks `#mobile-nav-toggle` and returns focus to the open label.

- [ ] **Step 1: Failing tests** for each bullet above, including "storage throws → still toggles" and "ctrl-click → no progress".
- [ ] **Step 2:** `node --test tests/js` → FAIL. **Step 3:** Implement, porting the logic from headless `ThemeToggle.tsx` and `NavigationProgress.tsx`. **Step 4:** PASS.
- [ ] **Step 5: Commit** `feat: theme toggle, navigation progress, mobile nav escape`.

---

### Task 9: Template coverage check and coverage matrix

**Files:**
- Create: `src/lib/Coverage/TemplateReferenceCollector.php`, `src/lib/Command/CheckTemplatesCommand.php`, `docs/coverage-matrix.md` (generated)
- Test: `tests/php/Coverage/TemplateReferenceCollectorTest.php`, `tests/php/Command/CheckTemplatesCommandTest.php`

**Interfaces:**
- `TemplateReferenceCollector::collect(string $siteAccess): list<TemplateReference>`. `TemplateReference` is `{ string $template, string $source }`, where source is e.g. `content_view.full.article`, `block.collection.default`, `layout.homepage` or `pagelayout`. It gathers references from:
  - `ConfigResolverInterface::getParameter('content_view'|'location_view', null, $sa)` (every `template` key)
  - `pagelayout` and `page_layout`
  - the Page Builder block definitions (`BlockDefinitionFactoryInterface`: every `getViews()` template)
  - the layout definitions (`LayoutDefinitionRegistry`: every `getTemplate()`)
  - the storefront view config when present
- `helse:check:templates --siteaccess=<sa> [--report=docs/coverage-matrix.md] [--strict]`: resolves each reference with the fallback loader disabled and classifies it as:
  - `helse`: resolves inside `views/themes/helse*`
  - `stock`: resolves into `storefront`/`standard`
  - `missing`
  
  It prints a table. Exit code 1 when `missing` > 0 (or with `--strict`, also when `stock` > 0). `--report` writes markdown grouped by source, which is the coverage matrix the later phases tick off.
- The command also appends a static section listing every template path in the Creamy and `creamy_commerce` themes (read from `vendor/ibexa/prototype-design-creamy*` when present), each marked present or absent in helse.

- [ ] **Step 1: Failing tests:**
  - with a stubbed config resolver holding one `full/article` and one `blocks/x/default` reference, `collect()` returns both with the right `source`
  - the command exits 1 and lists `missing` when the template doesn't exist
  - the command exits 0 when it does
  - `--report` writes a file containing the `| source | template | status |` header
- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS.
- [ ] **Step 5:** On v6d, run `php bin/console helse:check:templates --siteaccess=en --report=<repo>/docs/coverage-matrix.md`. Expected: it runs, and reports pagelayout and chrome as `helse` and most content, block and storefront views as `missing`. Commit the generated matrix, which is the input for the Phase 2–4 plans.
- [ ] **Step 6: Commit** `feat: helse:check:templates and initial coverage matrix`.

---

### Task 10: Translations (10 locales) and the two translation gates

**Files:**
- Create: `translations/helse.{en,de,fr,es,da,nl,no,sv,pl,it}.xlf`, `src/lib/Command/CheckTranslationsCommand.php`, `src/lib/Command/LintRawTextCommand.php`
- Test: `tests/php/Command/CheckTranslationsCommandTest.php`, `tests/php/Command/LintRawTextCommandTest.php`, `tests/php/Translation/LocaleFallbackTest.php`

**Interfaces:**
- Key naming: `<area>.<element>[.<detail>]`, e.g. `header.menu.open`, `header.search`, `theme.toggle.to_dark`, `footer.follow_us`, `breadcrumbs.label`, `language_switcher.label`, `fallback.untitled`. `en` values come from headless `lib/i18n/en.ts`, matched by meaning; the other 9 come from the matching headless dictionaries. Keys with no headless source are written for all 10 languages and listed in `docs/translations-needing-review.md`.
- `helse:check:translations`: extracts keys from `views/themes/**` with Symfony's `TwigExtractor` (domain `helse`) and loads the 10 catalogues. It fails when any key is used but missing in a locale, or present in `en` but missing in another locale. It warns on keys in `en` that are never used.
- `helse:lint:raw-text [--path=…]`: lexes each template with the Twig lexer and reports `TEXT` tokens that contain letters after stripping tags, plus `aria-label|title|alt|placeholder` attribute values with letters and no `{{`. A line containing `{# helse:raw-ok #}` is exempt (for brand words like `HELSE` in the logo).

- [ ] **Step 1: Failing tests:**
  - the translations check flags a key missing from `pl`, and passes when it's added
  - the lint flags `<span>Search</span>` and `aria-label="Close"`, and passes `{{ 'header.search'|trans }}` and an exempted line
  - `LocaleFallbackTest`: a Symfony `Translator` with the 10 files and fallback `en` returns the `fr` string for locale `fr_FR`, the `no` string for `no_NO` and for `nb_NO` (verify Cohesivo's `nor-NO` mapping in `ibexa.locale.conversion_map`; if it yields `nb_NO`, add `helse.nb.xlf` as a copy of `no`, or a fallback config), and the `en` string for `en_GB` and for an unknown `xx_XX`
- [ ] **Step 2:** FAIL. **Step 3:** Implement, and convert all strings in Tasks 4–7 templates to keys. **Step 4:** PASS, plus on v6d run `php bin/console helse:check:translations && php bin/console helse:lint:raw-text` → exit 0.
- [ ] **Step 5: Commit** `feat: helse translations for 10 locales with translation and raw-text gates`.

---

### Task 11: Styleguide page

**Files:**
- Create: `src/lib/Controller/StyleguideController.php`, `src/bundle/Resources/config/dist/routes.yaml` (route `helse.styleguide`, path `/_helse/styleguide`), `views/themes/helse/styleguide/index.html.twig`, `scss/components/_styleguide.scss`
- Test: `tests/php/Templates/StyleguideTest.php`

**Interfaces:**
- The styleguide extends the pagelayout and shows:
  - every colour token as a swatch with its variable name, read live via `getComputedStyle`; no hex in Twig
  - the type scale
  - radii and shadows
  - buttons in every variant and size
  - every icon name from Task 4
  - logo variants and tones
  - prose sample, breadcrumbs, language switcher and the fallback card
  
  Later phases append their components here. Mirror the sections of headless `app/styleguide/page.tsx`.

- [ ] **Step 1: Failing test:** the rendered page contains one swatch per token name in the Task 3 list and one icon per Task 4 name.
- [ ] **Step 2:** FAIL. **Step 3:** Implement, then copy the route file into v6d through `ibexa.json` (re-run the prototype install step or copy it by hand, and document which in `docs/dev-environment.md`). **Step 4:** PASS, and `GET /en/_helse/styleguide` on v6d returns 200 (check whether the siteaccess prefix is needed and record it).
- [ ] **Step 5: Commit** `feat: styleguide page`.

---

### Task 12: Parity, smoke, no-JS and accessibility harness

**Files:**
- Create: `playwright.config.mjs`, `tests/e2e/pages.mjs`, `tests/e2e/{parity,smoke,nojs,a11y}.spec.mjs`, `tests/e2e/fixtures/teal-variables.scss`
- Modify: `package.json` scripts `test:e2e`, `test:parity`; `docs/dev-environment.md`

**Interfaces:**
- `pages.mjs` exports `[{ id, twigPath, headlessPath, regions: ['header','footer','main'] }]`. In Phase 1, `regions` is `['header','footer']` for: home, about-us, a news article, products listing and search. Each later phase adds `main` and more pages.
- Environment variables: `HELSE_TWIG_URL` (v6d) and `HELSE_HEADLESS_URL` (default `http://localhost:5173`). The headless app runs with `CMS_BASE_URL` and `NEXT_PUBLIC_PB_ORIGIN` set to v6d's URL; document the exact commands in `docs/dev-environment.md`.
- parity: for each page × viewport (`390×844`, `1440×900`) × theme (`light`, `dark`, set via the `helse-theme` localStorage key before navigation) × region, it screenshots the region element (`header`, `footer[role=contentinfo]`) in both apps, compares them with pixelmatch, and writes `tests/e2e/output/<id>-<vp>-<theme>-<region>-{twig,headless,diff}.png`. It fails when the diff ratio > `0.02` (Phase 1 starting threshold, tuned per region later). Wait for fonts (`document.fonts.ready`) and disable animations (`reducedMotion: 'reduce'`).
- smoke: crawls same-origin links from the home page of each siteaccess in the language switcher, up to 200 URLs, and fails on HTTP ≥ 400 (except intentional 404 tests) or on a body containing `Twig\Error` / `An exception occurred`.
- nojs: with `javaScriptEnabled: false`, the mobile menu opens and closes via its labels, a menu link navigates, and `prefers-color-scheme: dark` yields a dark background.
- a11y: axe on home and styleguide, in light and dark, fails on serious or critical violations. It runs a second time after building v6d with `fixtures/teal-variables.scss` as `public/variables.scss` (the script swaps the file, rebuilds, runs, and restores it).

- [ ] **Step 1:** Write the specs (they are the tests). **Step 2:** Run `npx playwright test` against v6d and the headless app. Expect parity failures to show up as diff images, which drives Step 3.
- [ ] **Step 3:** Fix header and footer CSS until parity passes at the threshold for all Phase 1 pages, both viewports and both themes. Fix any smoke, no-JS or a11y failures in the owning templates or styles.
- [ ] **Step 4:** `npm run test:e2e` → all PASS. Attach the run summary to `docs/dev-environment.md` (date + counts).
- [ ] **Step 5: Commit** `test: parity, smoke, no-js and a11y harness`.

---

### Task 13: README, partner docs, Phase 1 verification

**Files:**
- Create/Modify: `README.md`, `THIRD_PARTY.md`, `src/bundle/Resources/views/themes/README.md`, `src/bundle/Resources/public/README.md`

**Interfaces:**
- The README covers:
  - what it is (sales demo + reference)
  - requirements (Experience 6.0.x; Storefront optional)
  - install via path repo or VCS and `ibexa.json`
  - assigning `design: helse`
  - how the conditional `helse_commerce` works
  - Encore build
  - the generator file and the colour mapping table (Task 3)
  - the prospect rebrand recipe: regenerate `variables.scss` → optional prospect theme in front of `helse` for fonts, logo and templates → rebuild → clear cache
  - the fallback loader and how to find gaps (`helse:check:templates`)
  - translations and the two gates
  - running the Node/Playwright checks
  - licence
- The theme README explains the design-engine fallback with the actual Helse lists.

- [ ] **Step 1:** Write the docs.
- [ ] **Step 2: Full Phase 1 verification.** Run, and paste the outputs into the PR or ledger:
  - `vendor/bin/phpunit`
  - `node --test tests`
  - `npx stylelint "src/**/*.scss"`
  - on v6d: `helse:check:translations`, `helse:lint:raw-text`, `helse:check:templates --siteaccess=en` (expected exit 1 with only content/block/storefront `missing` entries, no chrome entries)
  - `npm run test:e2e`
- [ ] **Step 3: Commit** `docs: readme, rebrand guide, partner notes`.
