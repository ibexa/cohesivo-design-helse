# Themes

Ibexa resolves a template name written as `@ibexadesign/<path>` against the **design list** of the current siteaccess: it looks for `<path>` in each theme directory in order and takes the first hit. That is why every Helse template refers to others only as `@ibexadesign/...` and never by bundle path: a project theme placed earlier in the list can then replace any one file.

## The Helse lists

Chosen at container build time (`IbexaDesignHelseExtension::prepend()`):

```
without ibexa/storefront:  helse: [helse, standard]
with ibexa/storefront:     helse: [helse_commerce, helse, storefront, standard]
```

| Theme | Directory | Role |
|---|---|---|
| `helse_commerce` | `helse_commerce/` | Overrides for storefront templates. Empty in Phase 1; storefront views arrive in Phase 4 |
| `helse` | `helse/` | The Helse design: `pagelayout.html.twig`, `layout/`, `navigation/`, `parts/`, `components/`, `styleguide/`, `_fallback/` |
| `storefront` | (ibexa/storefront) | Stock storefront templates, inherited |
| `standard` | (ibexa/core) | Ibexa's default templates, last resort |

`base`, `creamy` and `creamy_commerce` are deliberately absent: Helse is self-contained and does not depend on another design's markup.

A project adds a prospect theme with the parameter `ibexa.design_helse.prospect_themes: [acme]` and templates in `templates/themes/acme/`; the extension then puts `acme` in front of the lists above. Redefining `design_list.helse` in project config would not work: Ibexa appends it to the prepended list, which leaves the project theme behind `helse`. See the root README.

## What is in `helse/`

- `pagelayout.html.twig` keeps the block names Creamy used (`header_meta`, `header_styles`, `navigation`, `content`, `footer`, `footer_scripts_custom`, ...). Prototype-package and storefront templates extend `@ibexadesign/pagelayout.html.twig` and fill these blocks, so the names must not change.
- `components/` are small reusable pieces (`logo`, `icon`, `theme_toggle`) taking explicit variables, included with `only`.
- `parts/` are templates that prototype-base calls by name (`parts/logo.html.twig` is what `prototype_logo()` renders, `parts/breadcrumbs.html.twig`, `parts/language_switcher.html.twig`).
- `_fallback/` is explained next.

Every template that renders text starts with `{% trans_default_domain 'helse' %}`; no raw UI text (`helse:lint:raw-text` enforces it).

## Search

The header's search icon (`layout/header.html.twig`) is a link to prototype-base's search page (`base.search`) with `data-helse="search-open"`; `modules/search-overlay.js` turns a plain click on it, or ⌘K / Ctrl+K anywhere, into the overlay in `layout/search_overlay.html.twig`, which `pagelayout.html.twig` includes outside every block. The overlay asks `helse.search_suggest` (`/<siteaccess>/_helse/search/suggest?q=…`, `SearchSuggestController`) for up to 8 suggestions. Neither the trigger nor the overlay is part of `layout/header_actions.html.twig`, so `helse_commerce` (or a project theme) overriding `header_actions` adds its own controls without affecting search.

## Fallback

When no theme answers an `@ibexadesign/...` name, the `FallbackLoader` (the last loader in Twig's chain) serves one of the templates in `helse/_fallback/`, chosen from the first path segment:

| Requested under `@ibexadesign/` | Fallback |
|---|---|
| `full/` | `_fallback/full.html.twig` |
| `line/` | `line` |
| `embed/`, `embed_inline/` | `embed` |
| `card/`, `card_tall/`, `card_dark/`, `postcard/`, `teaser/`, `carousel/`, `collection/`, `gallery/`, `swiper/` | `card` |
| `blocks/` | `block` |
| `layouts/` | `layout` |
| `field_type/ibexa_richtext/`, `fields/ibexa_richtext/` (custom tags and styles) | `richtext` (passes the rendered inner text through) |
| `security/`, `user/`, `account/`, `exceptions/`, `errors/`, `search/`, top-level `*pagelayout.html.twig` (whole pages Ibexa renders directly: login, registration, passwords, error pages) | `page` (extends the pagelayout; names with a `/mail/` segment stay `any`) |
| anything else (partials) | `any` |

`_item.html.twig` is a shared partial of these. Names under `_fallback/` itself are never rewritten: a missing fallback is a real error. The loader logs `helse.fallback` once per template on the `helse` channel and can be disabled with `ibexa.design_helse.fallback_enabled: false`.

To replace a fallback with a real template, add the file at the requested path inside `helse/`; the design engine then finds it first. `php bin/console helse:check:templates --siteaccess=en` lists what is still open (`docs/coverage-matrix.md` is its last report).

Because the fallback answers every `@ibexadesign/` name, `exists()` and `ignore missing` checks in custom code always succeed in a Helse siteaccess.

## Default views and content types without a template

`content_view_defaults` (`config/dist/design_helse.yaml`) points `full` at `full/default.html.twig` and `line` at `line/default.html.twig`, so a content type with no `content_view` rule (`audio`, `video`, `chart`, `pdf`, `image`, `tag`, or a partner's own type) is shown in the Helse chrome: content type tag, name, first image, then every filled field under a visually hidden heading. Only `text_linked`, `asset_image` and `content_query_field` keep core or field-type-bundle values; none of them is a page.

`link` and `manifest` need no template: their controllers redirect (`LinkController::follow`) and answer JSON (`ManifestController::view`) and never render Twig.
