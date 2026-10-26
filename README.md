# design-helse

A Twig design for [Ibexa DXP 6](https://www.ibexa.co): the **Helse** look (a fictional pharma company) as a self-contained design package.

It has two jobs:

- **Sales demo.** Sales engineers install it on a demo instance, regenerate the brand colours and, if needed, add a thin prospect theme with the prospect's logo and fonts.
- **Reference.** Partner developers can read it to see how a Cohesivo-style template set is built: design list, theme layers, tokens, fallbacks, quality gates.

The visual language is the same as the headless demo (same tokens, fonts and components), so a Twig site and a headless site look alike.

## Status

| Phase | Scope | State |
|---|---|---|
| 1 | Foundation: design list, tokens, fonts, page layout, header, footer, navigation, breadcrumbs, logo, theme toggle, language switcher, fallback templates, styleguide, translations, quality gates | done |
| 2 | Content views (landing page, articles, news, search) | coming |
| 3 | Page Builder blocks | coming |
| 4 | Storefront (`helse_commerce`) | coming |
| 5 | Settings views and polish | coming |

Until Phase 2-5 ship, views without a Helse template render a styled placeholder (see [Fallback loader](#fallback-loader)). `docs/coverage-matrix.md` lists what is still open.

## Requirements

- Ibexa Experience 6.0.x (`ibexa/core`, `ibexa/prototype-base`, `ibexa/prototype-page`), PHP 8.3 or 8.4.
- `ibexa/storefront` is optional. When it is installed the `helse_commerce` theme layer is added to the design.
- Node 22 or newer, only for the dev tooling (tests, stylelint). Using the package needs only the Encore build your project already has.

## Install

The package is not on Packagist yet. Add it to your project as a path or VCS repository, then require it:

```bash
composer config repositories.design-helse vcs <repository-url>   # placeholder; or: composer config repositories.design-helse path /path/to/design-helse
composer require ibexa/design-helse:@dev
```

`ibexa.json` marks the package as a (singular) Ibexa *design*. With Flex it copies `src/bundle/Resources/config/dist/routes.yaml` to `config/routes/prototype_design_helse.yaml`, which adds the styleguide route and the search suggestion endpoint of the ⌘K overlay. Without Flex, copy that file yourself and register `Ibexa\Bundle\DesignHelse\IbexaDesignHelseBundle` in `config/bundles.php`.

## Assign the design

An Ibexa *design* is a named, ordered list of *themes*. The engine resolves `@ibexadesign/foo.html.twig` by looking in each theme of the active design in turn, so a theme only has to ship what differs from the next one.

Helse registers the design list itself:

| Storefront installed | `helse` design list |
|---|---|
| no | `[helse, standard]` |
| yes | `[helse_commerce, helse, storefront, standard]` |

This is the "conditional `helse_commerce`": the bundle looks at the installed bundles when the container is built (`IbexaDesignHelseExtension::prepend()`), so no configuration is needed. Twig can ask the same through `helse_has_storefront()` and `helse_has_wishlist()`. There is deliberately no `base`, `creamy` or `creamy_commerce` in the list.

Then point your siteaccesses at it, for example in `config/packages/prototype_design_configuration.yaml`:

```yaml
ibexa:
    system:
        site_group:
            design: helse
```

Check the result with `php bin/console debug:config ibexa_design_engine design_list`.

## Build the assets

The bundle adds two Encore entries (`helse-styles`, `helse-js`) to Ibexa's bundle config. On a project:

```bash
php bin/console assets:install      # copies the self-hosted fonts to public/bundles/
configName=ibexa yarn ibexa:dev     # builds the bundle entries
```

- Plain `yarn encore dev` builds only the application config, not the bundle entries. Use `configName=ibexa yarn ibexa:dev` (or `ibexa:build` for production).
- The `helse-generator-variables` alias (see below) is resolved when Encore starts. If you run `encore --watch` and the generator file appears or changes afterwards, restart the watcher.
- Rebuild after any SCSS or JS change, then clear the cache.

## Brand colours: the generator file

Ibexa's prototype generator writes the brand values to `public/variables.scss` in the project. Helse reads that file: when it exists it wins, otherwise the bundled defaults (`_generator-defaults.scss`, which is empty and means "Helse values") are used. Only five of the generator's variables drive the theme:

| Generator variable | Helse role | Token |
|---|---|---|
| `$prototypePrimaryColor` | brand | `--brand-*` scale |
| `$prototypeBackgroundPrimaryColor` | accent | `--accent-*` scale |
| `$prototypeFontColor` | ink (text) | `--ink-*` scale, `--foreground` |
| `$prototypeHyperlinkColor` | link | `--link` |
| `$prototypeHoverColor` | link hover | `--link-hover` |

The other generator variables (secondary, tertiary, quaternary) are ignored.

Helse defaults: brand `#1c75bc`, accent `#00aeef`, ink `#101828`, link `#1c75bc`, hover `#154e80`. A copy of the full Helse file is in `docs/dev/helse-variables.scss`.

- **Derived scales.** If a colour equals the Helse default the hand-tuned headless scale is used (the default demo is pixel-identical to headless). Any other colour gets a 50-900 scale computed in the browser with `color-mix()` in OKLCH, so hue is kept and lightness steps evenly.
- **Contrast-checked foregrounds.** Text on a filled surface cannot be chosen by CSS, so Sass picks it at build time: `--primary-foreground` and `--accent-foreground` are white or a dark brand ink, whichever has the better contrast on the new colour. A rebrand to a pale colour therefore keeps readable buttons.
- Every other colour, spacing, radius, shadow and font size is a CSS custom property in `src/bundle/Resources/public/scss/tokens/`; components use only those.

## Rebrand for a prospect

1. **Regenerate `public/variables.scss`** with the prospect's colours (prototype generator) and rebuild: `configName=ibexa yarn ibexa:dev`, `php bin/console cache:clear`.
2. **Logo.** Either:
   - use the CMS logo: set the parameter `ibexa.design_helse.logo_source: cms` (in `config/services.yaml` under `parameters:`) and configure prototype-base's `base_logo` for the siteaccess (`location_id`, `remote_location_id` or `filepath`). Helse then calls `prototype_logo()`; or
   - add a prospect theme (below) containing `components/logo.html.twig`.
3. **Fonts.** In a prospect theme stylesheet declare your `@font-face` and set `--font-sans` and `--font-serif` on `:root`. Helse's own fonts (Hanken Grotesk, Fraunces) are only the default values of those tokens.
4. **Texts.** `logo.alt` and `logo.title` in the `helse` translation domain say "Helse". Override them in your project's `translations/helse.<locale>.xlf`, or the logo's alt text stays "Helse".
5. **Prospect theme, if you need one.** Put templates in `templates/themes/acme/` in your project (Ibexa finds themes there) and list the theme in a container parameter:

   ```yaml
   # config/services.yaml
   parameters:
       ibexa.design_helse.prospect_themes: [acme]
   ```

   Helse puts those themes in front of its own, so the `helse` design becomes `[acme, helse_commerce, helse, storefront, standard]` (without storefront: `[acme, helse, standard]`). Anything in `templates/themes/acme/` (for example `components/logo.html.twig`) wins over the Helse file of the same path. Do not redefine `ibexa_design_engine.design_list.helse` yourself: Ibexa appends a project's list to the one the bundle prepends, so your theme would end up behind `helse` and never win. Confirm with `php bin/console debug:config ibexa_design_engine design_list`.
6. Rebuild and clear the cache.

## Fallback loader

Ibexa's view configuration (prototype packages, project config) points at many `@ibexadesign/...` templates that a design may not ship yet. Normally that is a 500. `Ibexa\DesignHelse\Twig\FallbackLoader` is the last loader in Twig's chain: when nothing in the design list answers an `@ibexadesign/...` name, it serves a styled placeholder from `_fallback/` (`full`, `line`, `embed`, `card`, `block`, `layout`, `richtext`, `page`, `any`), chosen from the first path segment. The page keeps the Helse header and footer, and shows "This section has no Helse template yet."

- Every use is logged once per template and request as a warning on the `helse` Monolog channel, message `helse.fallback: no template for ...`. Grep the log to find gaps while clicking through a demo.
- Switch it off with the parameter `ibexa.design_helse.fallback_enabled: false` (in `config/services.yaml`) to get the real error.
- It only answers inside siteaccesses whose design contains Helse; the back office is untouched.
- **Caveat:** inside a Helse siteaccess every `@ibexadesign/...` name "exists", because the fallback answers it. Custom code that probes with `exists()`/`ignore missing`, or builds an include list from the first existing template, will always take the first candidate. Probe with the checker below, or test against a path under `_fallback/` explicitly.

### Finding gaps

```bash
php bin/console helse:check:templates --siteaccess=en            # exit 1 if anything is missing
php bin/console helse:check:templates --siteaccess=en --strict   # also fail on templates inherited from another theme
php bin/console helse:check:templates --siteaccess=en --report=docs/coverage-matrix.md
```

It resolves every template that the siteaccess' view configuration, block definitions and layouts reference, with the fallback switched off, and gives each a status:

| Status | Meaning |
|---|---|
| `helse` | a Helse theme ships it |
| `stock` | another theme of the list answers (storefront, standard) |
| `bundle` | a bundle template outside any theme: unstyled markup inside a Helse page; fails like `missing` |
| `missing` | nothing answers it; at runtime the fallback renders |

Run it on a siteaccess with a Helse design. `--strict` is for when you want to own every template.

## Styleguide

`/<siteaccess>/_helse/styleguide` (for example `/en/_helse/styleguide`) shows the tokens, type scale, buttons, logo and prose in the active theme. It needs the route file from `src/bundle/Resources/config/dist/routes.yaml` (copied by Flex). Use it to check a rebrand at a glance, light and dark.

## Translations

All text is in the `helse` domain, in `src/bundle/Resources/translations/helse.<locale>.xlf` (XLIFF 1.2) for ten locales: `en de fr es da nl no sv pl it`. `en` is the source catalogue. Templates never contain raw UI text. Strings that need a native speaker's review are listed in `docs/translations-needing-review.md`.

Two gates keep this honest:

```bash
php bin/console helse:check:translations   # every key used in templates exists in all 10 catalogues, and en keys exist in the other 9
php bin/console helse:lint:raw-text        # no literal UI text in templates
```

Brand words that should stay literal (the HELSE wordmark) are exempted per line with `{# helse:raw-ok #}`. `--path` limits the lint to given files.

## Known limits

- Listing views (folder, careers, our team, stores, blog index) show every hit their query returns. Ibexa's core
  query types cap a result at 25 items, while the headless app pages 12 at a time. The demo folders hold nine items
  or fewer, so there is no pager; a larger folder would show its first 25 items only.

## Quality checks (dev tooling)

Run from the repository root after `composer install` and `npm install`:

| Command | What |
|---|---|
| `vendor/bin/phpunit` | PHP unit tests: extension, loader, commands, templates rendered in isolation |
| `npm test` | Node tests (needs Node >= 22): tokens, Encore config, JS modules. Use the npm script, not `node --test <dir>` |
| `npm run lint:scss` | stylelint over `src/**/*.scss` |
| `npm run test:e2e` | Playwright against a running instance, see below |

The end-to-end suite (`tests/e2e/`) compares the Twig header and footer with the headless app by screenshot, crawls each siteaccess for errors, tests the no-JS menu and theme, and runs axe accessibility checks (also on the generator's default teal palette). It needs a running Ibexa site, the headless app, and the system Chrome. `HELSE_V6D_DIR` must point to the Ibexa install for the teal run, which swaps `public/variables.scss` and rebuilds. See [`docs/dev-environment.md`](docs/dev-environment.md) for variables, URLs and how to start everything.

## Repository layout

```
src/bundle/   Symfony bundle: DI extension, Encore config, translations, themes, SCSS, JS, fonts
src/lib/      Twig extensions, fallback loader, console commands, styleguide controller
tests/        php (phpunit), js and scss (node), e2e (playwright)
docs/         dev-environment.md, coverage-matrix.md, translations-needing-review.md
```

Notes for partners: [`src/bundle/Resources/views/themes/README.md`](src/bundle/Resources/views/themes/README.md) (theme layering) and [`src/bundle/Resources/public/README.md`](src/bundle/Resources/public/README.md) (SCSS, tokens, JS, fonts).

## Licence

MIT, see `LICENSE`. Copyright (c) 2026 Ibexa AS. The bundled fonts (Hanken Grotesk, Fraunces) are SIL OFL 1.1; see `THIRD_PARTY.md`. The repository contains no photographs and loads nothing from a CDN.
