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
| `helse` | `helse/` | The Helse design: `pagelayout.html.twig`, `layout/`, `navigation/`, `parts/`, `components/`, the content views (`full/`, `line/`, `card/`, `widget/`, `embed/`, `embed_inline/`), `fields/`, `field_type/` and `ibexa_richtext/` (field renderers, rich text), `form/` and `form_builder/` (Form Builder), `exceptions/` (error pages), `styleguide/`, `_fallback/` |
| `storefront` | (ibexa/storefront) | Stock storefront templates, inherited |
| `standard` | (ibexa/core) | Ibexa's default templates, last resort |

`base`, `creamy` and `creamy_commerce` are deliberately absent: Helse is self-contained and does not depend on another design's markup.

A project adds a prospect theme with the parameter `ibexa.design_helse.prospect_themes: [acme]` and templates in `templates/themes/acme/`; the extension then puts `acme` in front of the lists above. Redefining `design_list.helse` in project config would not work: Ibexa appends it to the prepended list, which leaves the project theme behind `helse`. See the root README.

## What is in `helse/`

- `pagelayout.html.twig` keeps the block names Creamy used (`header_meta`, `header_styles`, `navigation`, `content`, `footer`, `footer_scripts_custom`, ...). Prototype-package and storefront templates extend `@ibexadesign/pagelayout.html.twig` and fill these blocks, so the names must not change.
- `components/` are small reusable pieces taking explicit variables, included with `only`: `logo`, `icon`, `theme_toggle`, the card shell (`card`) and its content mapping (`content_card`), `image`, `listing_grid`, `section_heading`, `meta_row`, `tag_list`, `empty_state`, `pagination`, `qualifio_frame`, the Page Builder pieces (`featured_panel`, `hero_collection`, `card_grid`, `carousel`), and the shared readers in `_macros`.
- `parts/` are templates that prototype-base calls by name (`parts/logo.html.twig` is what `prototype_logo()` renders, `parts/breadcrumbs.html.twig`, `parts/language_switcher.html.twig`).
- `layouts/` and `blocks/` are the Page Builder layouts and blocks (below).
- `_fallback/` is explained further down.

Every template that renders text starts with `{% trans_default_domain 'helse' %}`; no raw UI text (`helse:lint:raw-text` enforces it).

## View types and card variants

Every content-type template of the `line`, `card`, `widget` and `embed` view types is one line: it hands the item to
`components/content_card.html.twig` with a `kind` (article, blog_post, news, person, job_post, store, pdf, author,
default) and a variant of the card shell (`components/card.html.twig`, after headless `CardShell`):

| View type | Card variant | Used by |
|---|---|---|
| `card` | `default` (vertical, image on top), or `wide` when the caller passes `params: {variant: 'wide'}` | listing grids, the blog index lead (wide), related bands |
| `line` | `rail` (dense, one footer line) | prototype lists and rails |
| `widget` | `rail` | sidebars and rails (`widget/store`, `widget/pdf` are Helse entries in `config/dist/design_helse.yaml`) |
| `embed` | `wide` inside `embed/_card.html.twig` (`not-prose`, an editor link wraps the whole card) | rich text embeds; `embed/pdf` is a file row, `embed/image` a figure, `embed/form` the form, `embed/audio` and `embed/chart` their players |
| `embed_inline` | none: a link with the item's name | inline rich text embeds |

A person's card shows the role and the e-mail on two lines (`contact`); on a rail card they share one line.

## Page Builder: layouts, blocks and aliases

**Layouts** (`layouts/`). Every layout includes `layouts/_zone.html.twig`, which renders one zone and its blocks: the
zone element carries `data-ibexa-zone-id` and `landing-page__zone landing-page__zone--<id>`, each block
`landing-page__block block_<type>` and `data-ibexa-block-id` (Page Builder's editor looks for these), and each block is
its own ESI fragment (`BlockController::renderAction`). Zones are taken by position, never by id, and a page with fewer
zones than its layout still renders. On the live site an empty zone renders nothing; in the editor it stays as a drop
target. A zone has a presentation: `band` (contained, 72rem), `band-wide` (84rem), `full` (edge to edge, gutters kept),
`hero` (tinted ground, no container: its blocks bring their own), `muted` (contained on the muted surface) or `column`.

| Layout | Zones |
|---|---|
| `default`, `default_contained` | every zone a contained band, stacked |
| `homepage` | hero, band, full, muted, full (headless `PageLayout` homepage refinement) |
| `left_sidebar`, `right_sidebar`, `split`, `three_way` (`layouts/_columns.html.twig`) | a full-width hero, then the other zones side by side from 64rem (1/3 + 2/3, 2/3 + 1/3, halves, thirds), stacked below; each column zone is a size container (`landing-column`) |
| the `_contained` variants | the same, with the hero zone contained |

Headless has no column layouts (it stacks every zone), so the columns are a Helse design from the same tokens.

**Blocks** (`blocks/`). Every block template extends `blocks/_block.html.twig`: a `div.block.block--<type>` wrapper with
the editor's `block_class` (escaped) and `block_style` filtered through `helse_block_style()` (an allow-list of
properties and values). Attributes that name content go through `helse_content_from_id()` / `helse_locations_from_ids()`,
which leave out deleted, hidden and unreadable items; a block left with nothing renders only its wrapper. Editor URLs
go through `safe_href`. Helse ships a template for every non-commerce block view on Ibexa 6.0 with the prototype
packages: double headline, rich text, code (`tag`), RSS, collection (hero and two columns), targeting, scheduler,
teaser (grid and full width), content list, tagged content list, embed, banner, the five call-to-action views, download,
image, video, prototype video, gallery, carousel, the two matrix blocks, form, user profile, SeenThis and Qualifio.
The nine bundle blocks and the `default` layout are repointed to them in `config/dist/design_helse.yaml`; the rest are
answered by name. Commerce, personalization and dashboard blocks keep their stock templates (Phase 4 / back office).
Shared pieces: `components/featured_panel`, `hero_collection`, `card_grid`, `carousel` (the slider shell).

**Block-only view types** (`FallbackLoader::VIEW_TYPE_ALIASES`). The prototype configuration defines view types that
only Page Builder blocks ask for. Helse draws them with an existing view of the same content type instead of shipping
copies; `helse:check:templates` reports them as `alias`:

| View type | Drawn with |
|---|---|
| `card_tall`, `card_dark`, `postcard`, `teaser`, `carousel`, `collection`, `gallery`, `swiper`, `side_by_side`, `flipbox`, `reference`, `portal_widget`, `recommendation`, `tabs`, `accordion`, `targeting` | `card/<type>` |
| `block_teaser_image_wide` | `embed/<type>`; its configured path `teaser/image/wide` maps to `embed/image` (`PATH_ALIASES`) |

`content_view.teaser.default` in prototype-design-creamy points at `@ibexa/teaser/default.html.twig`, a path outside the
design namespace that resolves nowhere; it is a known upstream defect (reported `library`), not a Helse gap.

## Remote-ID folder views

Three folders of the demo content get their own full view, matched by the folder's remote id in the prototype view
configuration (`prototype_design_views.yaml`), not by content type:

| Remote id | View (prototype key) | Template | Items |
|---|---|---|---|
| `content__careers` | `careers_folder` | `full/careers.html.twig` | job posts (`jobPosts`, subtree depth 2), CAREERS kicker, no section heading |
| `content__our_team` | `leadership_folder` | `full/leadership.html.twig` | people (`children`), "Meet our team" |
| `content__stores` | `stores_folder` | `full/stores.html.twig` | stores (`stores`) |

All three, the generic `full/folder.html.twig` and `full/blog_folder.html.twig` share `full/_listing.html.twig`
(header, description beside the folder image, card grid). A folder without its own `short_name` kicker shows
"Section", as headless FolderView does.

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
