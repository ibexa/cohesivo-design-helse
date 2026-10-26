# design-helse Phase 3 (Page Builder) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Every Page Builder layout and every non-commerce block on the Helse site renders through a designed Helse template that matches the headless app. The Helse home page (`/en/`, layout `homepage`) is compared in full against headless. The block-only content view types are deliberately mapped onto Helse cards, so the template gate reports no Page Builder row as `missing`.

**Architecture:**
- **Layouts.** The `@ibexadesign/layouts/*.html.twig` paths that prototype-page configures get Helse templates, built on one shared zone partial. That partial makes the same `BlockController` ESI call as the Phase 1 fallback.
- **Blocks.** Prototype-page's `@ibexadesign/blocks/*` paths also get Helse templates. The core blocks configured with bundle paths (`@IbexaFieldTypePage/blocks/*`, `@IbexaFormBuilder/blocks/form`, the default layout) are repointed to `@ibexadesign/…` in the dist config. Every block template extends one Helse block wrapper, which carries the editor's class and an allow-listed inline style.
- **Referenced content.** Blocks render referenced content through the existing Phase 2 `content_card` / `card/*` / `embed/*` views. Two new components cover the rest: a featured panel and a hero collection lead.
- **Block-only view types** (`card_tall`, `carousel`, `targeting`, …) are aliased by `FallbackLoader` to the Helse card of the same content type. The gate reports them with a new non-failing status, `alias`.

**Tech Stack:** As Phase 2. PHP 8.3+, Symfony 7.4, Ibexa DXP 6.0.x-dev (`ibexa/fieldtype-page`, `ibexa/form-builder`, `ibexa/segmentation`), Twig 3, Encore + Sass, vanilla ES modules, PHPUnit, `node:test` + jsdom, Playwright (`channel: 'chrome'`).

**Spec:** `docs/superpowers/specs/2026-10-23-design-helse-design.md`. Read with:
- `docs/superpowers/handoff/2026-10-26-phase-2-handoff.md` (state after Phase 2, the upstream findings and "What Phase 3 needs");
- `docs/coverage-matrix.md`;
- the Phase 3 inventory, copied to `docs/dev/phase-3-inventory.md` in Task 1. It has every layout, block, attribute, subscriber variable and headless renderer, with paths.

## Global Constraints

The Global Constraints of Phases 1 and 2 still apply in full. That includes Ruling R1 (no raw UI text; keys in all 10 catalogues; headless key names verbatim), the v6d rules (no composer, copy dist config by hand, `cache:clear --env=prod`, `configName=ibexa yarn ibexa:dev`), `git -C <repo>`, the motion values and "headless is the visual truth". Phase 3 adds the following.

- **Editor hooks.**
  - Every zone element carries `data-ibexa-zone-id="{{ zone.id }}"` and the classes `landing-page__zone landing-page__zone--{{ zone.id }}`.
  - Every block element carries `class="landing-page__block block_{{ block.type }}"` and `data-ibexa-block-id="{{ block.id }}"`.
  - Page Builder's editor JS needs exactly these. Remove none of them.
- **Block render call.** It is exactly the one in `_fallback/layout.html.twig`:
  - `render_esi(controller('Ibexa\\Bundle\\FieldTypePage\\Controller\\BlockController::renderAction', {locationId, contentId, blockId, versionNo, languageCode}))`;
  - every context value is read null-safe;
  - `locationId` is `parameters.location.id`, else `contentInfo.mainLocationId`.
- **Zones are addressed by position.** Use `zones[n]`, never the zone id: page zone ids are numeric database ids. A layout must render when the page has fewer zones than the layout names. Guard with `zones[n] is defined`.
- **Empty zones.**
  - On the live site, a zone with no blocks renders no band: no padding and no background.
  - In editorial mode (`parameters.editorial_mode`) it still renders its `data-ibexa-zone-id` element with `min-height: 8rem`, so blocks can be dropped into it.
  - Layouts do not filter blocks by visibility: `ParameterProvider` already does.
- **Block templates** get only their own attribute variables plus `block_id`, `block_name`, `block_class`, `block_style` and the subscriber extras listed in the inventory. They never see the layout's variables.
  - An attribute that names content (`embed`, `locationlist`) may point at deleted, hidden or forbidden content. That item is left out. A block left with nothing to show renders nothing except its wrapper: no empty heading and no exception.
- **Block style.** `block_style` is never printed raw. It goes through `helse_block_style()` (Task 1), the Twig port of headless `BlockView.tsx` `parseBlockStyle`:
  - allowed properties: `background-color border-radius color font-weight letter-spacing margin margin-bottom margin-left margin-right margin-top max-width min-height opacity padding padding-bottom padding-left padding-right padding-top text-align text-transform`;
  - values must match `^[-#a-zA-Z0-9 .,%()/]+$`, be at most 120 characters, and not contain `url(`.

  The result is printed as the wrapper's `style` attribute, autoescaped.
- **Editor-supplied URLs** (`url`, `link`, `video_source`) go through `helpers.safe_href`. `block_class` is printed escaped, as classes.
- **Spacing**, from headless `PageLayout.tsx` and `globals.css`:
  - **Zone band** padding: 4rem, 5rem from 40rem, 7rem from 64rem.
  - **Gap between blocks** (`.landing-page__block + .landing-page__block`): 3rem, 4rem from 40rem, 5rem from 64rem.
  - **Container:** default 72rem, wide 84rem. Gutters 1.25rem, 2rem from 40rem, 3rem from 64rem.

  Use the Phase 1 container. Add a wide modifier only if it is not already there.
- **Images in blocks** use `components/image.html.twig` with the Phase 2 variations: `helse_card` 4:3, `helse_hero` wide.
- **Cache tags.** A block template that renders referenced content tags its response like the core block templates do: `ibexa_http_cache_tag_relation_ids(...)` / `ibexa_http_cache_tag_relation_location_ids(...)`.
- **Out of scope.**
  - Commerce blocks (`product_collection`, `catalog`, `product_embed`, the personalization and dashboard blocks), the product view types in block-only views, and the `corporate` / Site Factory designs: Phase 4.
  - R10, placeholders shown to anonymous visitors: Phase 5.
  - Menu sub-request consolidation: deferred.
  - Commerce blocks keep their stock templates. Parity masks the home page's `product_collection` block until Phase 4.
- **Layouts with no headless counterpart** (`*_sidebar*`, `split*`, `three_way*`, `default_contained`) are new designs from the same tokens.
  - Headless stacks every zone as a contained band. Helse uses that stacking below 64rem.
  - From 64rem, Helse shows real columns for the side zones: sidebar 1/3 + 2/3 (left) or 2/3 + 1/3 (right), split 1/2 + 1/2, three_way thirds.
  - The hero zone is always one full-width band; the `_contained` variants contain it.
  - Ruling: an editor who picks "split" expects two columns; no headless page uses these layouts, so parity is unaffected.

## Review Focus

1. **A block whose referenced content is gone.** A collection or teaser item was deleted, hidden or not readable by the visitor, or a CTA or download points at a removed image or file. The item is left out, or the block renders its text without the image. The page never 500s and never shows an empty heading. Pinned in Tasks 4–7 and 9: each block test renders with a missing or null reference.
2. **Editorial mode.** Page Builder's preview needs every zone (empty ones too) and every block to carry their data attributes, with empty zones still droppable. Pinned in Task 2: a layout test in editorial mode with an empty zone, and the same without editorial mode, where the zone has no band.
3. **Hostile editor input.**
   - `block_style` with `</style><script>`, `url(…)`, `position: fixed` or a 500-character value;
   - a `tag` (Code) block containing `<script>`;
   - a CTA `url` of `java\tscript:`.

   Styles are dropped, the code is shown as escaped text, and the URL is not linked. Pinned in Task 1 (`helse_block_style`), Task 3 (code block) and Task 6 (CTA URL).
4. **A page whose zones don't fit its layout.** It has fewer zones than the layout, or its layout id has no Helse template. Every zone that exists renders, and unknown layouts go through `_fallback/layout`. Pinned in Task 2.
5. **No JS or reduced motion.**
   - The carousel shows every slide in a horizontally scrollable track with no autoplay.
   - Under `prefers-reduced-motion` it never autoplays.
   - Without the Clipboard API the copy button is not shown.

   Pinned in Task 8 (carousel JS tests) and Task 3 (copy button tests).

---

## File Structure

Paths under `src/bundle/Resources/` are shortened as in Phase 2.

```
docs/dev/phase-3-inventory.md                          # research input (Task 1)
docs/dev/migrations/helse_block_showcase.yaml          # dev-only showcase page (Task 11)
config/dist/design_helse.yaml                          # + ibexa_fieldtype_page block/layout repoints (Task 1)
src/lib/Twig/PageBuilderExtension.php                  # helse_block_style() (Task 1)
src/lib/Twig/FallbackLoader.php                        # VIEW_TYPE_ALIASES (Task 1)
src/lib/Command/CheckTemplatesCommand.php              # status `alias` (Task 1)
views/themes/helse/
  blocks/_block.html.twig                              # wrapper every block extends (Task 1)
  layouts/_zone.html.twig                              # one zone: band, blocks, editorial empty state (Task 2)
  layouts/{homepage,default,default_contained,left_sidebar,left_sidebar_contained,right_sidebar,
           right_sidebar_contained,split,split_contained,three_way,three_way_contained}.html.twig   # Task 2
  blocks/divider/default.html.twig  blocks/richtext.html.twig  blocks/tag.html.twig  blocks/rss.html.twig   # Task 3
  components/featured_panel.html.twig  components/hero_collection.html.twig                            # Task 4
  blocks/collection/{default,cards_two_columns}.html.twig  blocks/targeting/default.html.twig
  blocks/schedule/default.html.twig                                                                     # Task 4
  blocks/teaser/{grid,fullwidth}.html.twig  blocks/contentlist.html.twig
  blocks/tagged_content_list/default.html.twig  blocks/embed.html.twig  blocks/banner.html.twig         # Task 5
  blocks/cta_external/{image_text_button,image_title_text_button,wallpaper_image_with_cta}.html.twig
  blocks/cta_internal/{image_text_button,image_title_text_button}.html.twig  blocks/download/default.html.twig  # Task 6
  blocks/image/quick_image.html.twig  blocks/video_2/default.html.twig  blocks/video.html.twig
  blocks/gallery.html.twig                                                                              # Task 7
  blocks/carousel/default.html.twig                                                                     # Task 8
  blocks/matrix/two_line/teaser_text_left_right_image_bottom.html.twig
  blocks/matrix/matrix_text_top_image_bottom.html.twig                                                  # Task 9
  blocks/form.html.twig  blocks/user/profile.html.twig  blocks/seenthis/default.html.twig
  blocks/qualifio/default.html.twig (only if Task 10 Step 1 shows it is needed)                         # Task 10
scss/components/{_landing,_block,_featured-panel,_hero-collection,_cta-block,_download,_media-block,
                 _gallery,_carousel,_matrix,_code-block}.scss
js/modules/{copy-button,carousel}.js   js/helse.js
tests/php/Twig/PageBuilderExtensionTest.php
tests/php/Templates/{PageBuilderLayouts,TextBlocks,CollectionBlocks,GridBlocks,CtaBlocks,MediaBlocks,
                     CarouselBlock,MatrixBlocks,FormAndConnectorBlocks}Test.php
tests/js/{copy-button,carousel}.test.mjs
tests/e2e/pages.mjs  parity.spec.mjs (home main, product_collection mask)  smoke/a11y (showcase page)
```

---

### Task 1: Page Builder plumbing: block wrapper, block style, repoints, view-type aliases

**Files:**
- Create: `docs/dev/phase-3-inventory.md`. Copy it from the controller's scratchpad file `phase3-inventory.md`, whose path is given in the dispatch. Keep it verbatim, except for a header line that gives its date and source.
- Create: `src/lib/Twig/PageBuilderExtension.php`, `views/themes/helse/blocks/_block.html.twig`, `scss/components/_block.scss`
- Modify: `config/dist/design_helse.yaml`, `config/services.yaml`, `src/lib/Twig/FallbackLoader.php`, `src/lib/Command/CheckTemplatesCommand.php`, `README.md` (shipped configuration)
- Test: `tests/php/Twig/PageBuilderExtensionTest.php`, `tests/php/Twig/FallbackLoaderTest.php`, `tests/php/Command/CheckTemplatesCommandTest.php`, `tests/php/Config/DistConfigTest.php`, `tests/php/Templates/BlockWrapperTest.php`

**Interfaces:**
- Produces `helse_block_style(?string $css): string`. It parses the declarations in every rule body of the compiled CSS (and a bare declaration list) and keeps the allowed ones (Global Constraints). It returns `prop: value; prop: value` for the allowed declarations, or `''`.
- Produces `@ibexadesign/blocks/_block.html.twig`, which every block template extends.
  - It renders `<div class="block block--{{ block_type }} {{ block_class }}" id="block-{{ block_id }}" style="…">` around `{% block block_content %}`.
  - The style attribute is only printed when non-empty.
  - Child templates set `block_type` (a string) before `parent()`.
- Produces `FallbackLoader::VIEW_TYPE_ALIASES`, view type → Helse view directory:
  - to `card`: `card_tall card_dark postcard teaser carousel collection gallery swiper side_by_side flipbox reference portal_widget recommendation tabs accordion targeting`;
  - to `embed`: `block_teaser_image_wide`.

  For `@ibexadesign/<aliased>/<name>.html.twig` it resolves `@ibexadesign/<target>/<name>.html.twig` when that exists in the Helse themes, else `@ibexadesign/<target>/default.html.twig`.
- Produces gate status `alias`, which is non-failing. The row's resolved column shows the target template.
- Produces dist config `ibexa_fieldtype_page` view templates for:
  - `banner`, `contentlist`, `embed`, `gallery`, `richtext`, `rss`, `tag`, `video` → `@ibexadesign/blocks/<type>.html.twig`;
  - `form` → `@ibexadesign/blocks/form.html.twig`;
  - layout `default` → `@ibexadesign/layouts/default.html.twig`.

- [ ] **Step 1: Verify the config merge before writing it.**
  - On v6d, run `php bin/console debug:config ibexa_fieldtype_page --env=dev`. Record which file defines `blocks.<type>.views` for the 9 bundle blocks and the `default` layout.
  - `config/packages/prototype_design_helse.yaml` loads before `prototype_page_*.yaml` (alphabetical order), so a key that prototype-page also sets would be overwritten.
  - If any of the 10 keys is set in a `config/packages/prototype_page_*.yaml`, move the repoint for that key into the bundle extension's `prepend()` instead, and document it in the README.
  - Record the outcome in `docs/dev-environment.md`.
- [ ] **Step 2: Write failing tests.**
  - `PageBuilderExtensionTest`:
    - `#block-22 { padding: 2rem; color: #fff; position: fixed }` → `padding: 2rem; color: #fff`;
    - `color: red; background-image: url(x)` → `color: red`;
    - `</style><script>alert(1)</script>` → `''`;
    - a 121-character value is dropped;
    - `null` → `''`.
  - `BlockWrapperTest`: a child template with `block_type: 'double_line_text'`, `block_class: 'my-class'`, `block_style: 'margin-top: 1rem; z-index: 9'` renders `class="block block--double_line_text my-class"` and `style="margin-top: 1rem"`. With an empty `block_style` there is no `style` attribute.
  - `FallbackLoaderTest`:
    - `@ibexadesign/card_tall/article.html.twig` resolves to `card/article`;
    - `@ibexadesign/targeting/qualifio_campaign.html.twig` resolves to `card/default`, because Helse has no `card/qualifio_campaign`;
    - `@ibexadesign/block_teaser_image_wide/image.html.twig` resolves to `embed/image`.
  - `CheckTemplatesCommandTest`: an aliased row has status `alias` and the command exits 0.
  - `DistConfigTest`: the 10 repoints exist, and each named template is either shipped by Helse or listed in a `pending` array that Tasks 2–10 empty. Task 11 asserts that array is empty.
- [ ] **Step 3: Run, expect FAIL.** Run `vendor/bin/phpunit --filter 'PageBuilderExtensionTest|BlockWrapperTest|FallbackLoaderTest|CheckTemplatesCommandTest|DistConfigTest'`.
- [ ] **Step 4: Implement.**
  - Register the extension in `services.yaml`.
  - `_block.scss` holds only the wrapper, which has no spacing of its own.
  - `ezplatform_form_builder_content_name` is a back-office view. Classify it `library` and note why in the command.
- [ ] **Step 5: Run, expect PASS.** Run `vendor/bin/phpunit`, then copy the dist config to v6d and clear the cache. Then run the v6d `helse:check:templates --siteaccess=en --only=content_view,block,layout`. The block-only view types show `alias` and the repointed blocks show `missing` until their tasks land.
- [ ] **Step 6: Commit** with the message `feat: page builder plumbing (block wrapper, block style allow-list, bundle block repoints, view-type aliases)`.

---

### Task 2: Layouts

**Files:**
- Create: `views/themes/helse/layouts/_zone.html.twig`, the 11 layouts listed in File Structure, `scss/components/_landing.scss`
- Modify: `views/themes/helse/full/landing_page.html.twig` (the comment only: zones are now designed)
- Test: `tests/php/Templates/PageBuilderLayoutsTest.php`

**Interfaces:**
- Consumes the block render call and the editor hooks (Global Constraints).
- Produces `@ibexadesign/layouts/_zone.html.twig` with `{zone, presentation, editorial}`:
  - `presentation` is one of `band` (contained, the default), `band-wide`, `full` (no container), `hero` (full bleed on `--surface-tint`) or `muted` (contained on `--surface-muted`);
  - `editorial` is a bool.
  - It renders the zone element and its blocks, or nothing on the live site when `zone.blocks` is empty.
- Produces each layout's zone presentations, which are what the parity check compares:
  - `homepage`: [`hero`, `band`, `full`, `muted`, `full`] (headless `LAYOUT_ZONE_PRESENTATION.homepage`);
  - `default`, `default_contained`: every zone `band`;
  - sidebar, split and three_way layouts: zone 0 is `full` (`band` in `_contained`), and zones 1–n share one `band` with a `.landing__columns--{left-sidebar|right-sidebar|split|three}` grid.

- [ ] **Step 1: Write failing tests** in `PageBuilderLayoutsTest`.
  - `homepage` with 5 zones, 2 of them empty and not in editorial mode:
    - 3 zone elements with their `data-ibexa-zone-id`;
    - the first has class `landing__zone--hero`;
    - each block div has `landing-page__block block_<type>` and `data-ibexa-block-id`;
    - `render_esi` is called with `blockId`, `locationId` from `parameters.location` and `languageCode`.
  - The same page in editorial mode has 5 zone elements, and the empty ones have class `landing__zone--empty`.
  - `split` with only 2 zones renders both and does not throw (`strict_variables`).
  - `three_way` puts zones 1–3 in one `.landing__columns--three`.
  - `default` with no `parameters` uses `contentInfo.mainLocationId`.
  - Every layout id from `docs/dev/phase-3-inventory.md` section 1 (except `dashboard_*`) has a template file.
- [ ] **Step 2: Run, expect FAIL.** Run `vendor/bin/phpunit --filter PageBuilderLayoutsTest`.
- [ ] **Step 3: Implement** the templates and `_landing.scss`.
  - Use the spacing values from Global Constraints.
  - Columns start at 64rem.
  - `.landing__zone--empty` has `min-height: 8rem` and the dashed `--border` outline, but only under `[data-ibexa-zone-id]` in editorial mode.
- [ ] **Step 4: Run, expect PASS.** Then on v6d:
  - `curl -s http://127.0.0.1:8000/en/` shows `landing__zone--hero` and no `fallback--layout`;
  - the Light page (content 417, layout `default`) answers 200.
- [ ] **Step 5: Commit** with the message `feat: helse page builder layouts`.

---

### Task 3: Text blocks: double headline, rich text, code, RSS

**Files:**
- Create: `blocks/divider/default.html.twig`, `blocks/richtext.html.twig`, `blocks/tag.html.twig`, `blocks/rss.html.twig`, `js/modules/copy-button.js`, `scss/components/_code-block.scss`
- Modify: `js/helse.js` (register `copy-button`), `scss/helse.scss`, the translation catalogues, `views/themes/helse/styleguide/index.html.twig` (code block sample)
- Test: `tests/php/Templates/TextBlocksTest.php`, `tests/js/copy-button.test.mjs`, `tests/js/idempotent-init.test.mjs`

**Interfaces:**
- `double_line_text` uses the variables `heading` and `line`. The markup follows headless `DoubleLineTextBlock.tsx`: a 12-column grid with the `h2` under a short accent rule in 5 columns and the lead paragraph in 7, stacked below 64rem. The block renders nothing when both are empty.
- `richtext` uses `document`, rendered with `ibexa_richtext_to_html5` inside `helpers.prose()`.
- `tag` (Code) uses `content`. Following headless `CodeBlock.tsx`, it is **escaped** text in `<pre><code>` with a copy button. Ruling: the core template prints `content|raw`; Helse follows headless, which is safer.
- `rss` uses `title`, `link` and `feeds`. There is no headless renderer, so it is a new design: a section heading plus a list of feed items. Each item has its title linked through `safe_href`, a date and a snippet, using the Phase 2 `meta_row` and `section_heading`. Its empty state uses the `empty_state` component.
- `copy-button.js` exports `init(root)` and binds `[data-helse="copy-button"]`.
  - It copies the text of the `<code>` named by `data-copy-target`.
  - The label changes to the copied key for 2000 ms.
  - The button stays `hidden` unless `navigator.clipboard?.writeText` exists.
  - A rejected write is a silent no-op.
  - Labels reuse headless keys verbatim; look them up in `frontend/lib/i18n/en.ts` next to `CopyButton.tsx`.

- [ ] **Step 1: Write failing tests.**
  - Double headline:
    - both values present → `h2` and `p`;
    - heading only → no `p`;
    - both empty → wrapper only.
  - A `tag` block with `<script>x</script>` prints it escaped inside `<code>`.
  - A `richtext` block with a null `document` prints no `.prose`.
  - RSS with `feeds: []` shows the empty state, and a feed link of `javascript:x` is not linked.
  - In `copy-button.test.mjs`:
    - the button is hidden without the clipboard;
    - a click writes the code text and swaps the label, which reverts after 2000 ms (fake timers);
    - a rejected write leaves the label unchanged;
    - `init` twice binds once.
- [ ] **Step 2: Run, expect FAIL.** Run `vendor/bin/phpunit --filter TextBlocksTest && npm test`.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run, expect PASS**, including `npm run lint:scss`. On v6d, the home page's three double headlines render without the fallback.
- [ ] **Step 5: Commit** with the message `feat: double headline, rich text, code (copy button) and rss blocks`.

---

### Task 4: Home page blocks: collection, targeting, schedule

**Files:**
- Create: `components/featured_panel.html.twig`, `components/hero_collection.html.twig`, `blocks/collection/default.html.twig`, `blocks/collection/cards_two_columns.html.twig`, `blocks/targeting/default.html.twig`, `blocks/schedule/default.html.twig`, `scss/components/_featured-panel.scss`, `scss/components/_hero-collection.scss`
- Test: `tests/php/Templates/CollectionBlocksTest.php`

**Interfaces:**
- Consumes Phase 2 `components/content_card.html.twig` with `{content, location, variant}`, and `components/listing_grid.html.twig`.
- Produces `components/featured_panel.html.twig` with `{content, location}`, following headless `FeaturedRefPanel.tsx`:
  - a full-width panel with a 4:3 image on the left, half width from 64rem;
  - on the right: eyebrow (content type), `h2` name, snippet, tags and a CTA;
  - renders nothing when `content` is null.
- Produces `components/hero_collection.html.twig` with `{items}`, a list of `{content, location}`, following headless `CollectionBlock.tsx` `HeroCollection`:
  - a wide container on a 12-column grid;
  - the lead item takes 7 columns, with a 16:10 image and a panel overlapping its bottom. Its title is an **`h2`**, not headless's `h1`, because the landing page already has its `h1`.
  - the remaining items are `rail` cards in 5 columns.
- `collection` reads the `locationlist` subscriber variable (an iterable keyed by location id; confirm its shape on v6d first, see the inventory section 7). Hidden or unreadable items are dropped.
  - `default` uses `hero_collection`.
  - `cards_two_columns` is a 2-column `listing_grid` of `content_card` variant `default`.
- `targeting` reads `location` (segmentation subscriber) and renders `featured_panel`. With no `location` it renders nothing.
- `schedule` reads `items`. One item uses `featured_panel`; more use a 3-column `listing_grid` of cards, after headless `ScheduleBlock.tsx`.

- [ ] **Step 1: Write failing tests.**
  - A hero collection of 3 → one lead with an `h2` and the `--lead` class, and 2 rail cards.
  - A hero collection of 1 → lead only and no rail list.
  - A collection whose second location is unreadable (a `FakeContent` stub that throws `UnauthorizedException`) renders 2 items.
  - `cards_two_columns` → `listing-grid--2`.
  - `targeting` with a null location → wrapper only.
  - `schedule` with 1 item → `featured-panel`; with 4 items → 4 cards.
- [ ] **Step 2: Run, expect FAIL.** Run `vendor/bin/phpunit --filter CollectionBlocksTest`.
- [ ] **Step 3: Implement.** Cache tags follow Global Constraints.
- [ ] **Step 4: Run, expect PASS.** On v6d, `/en/` has no `fallback--block` outside the `product_collection` and `seenthis` blocks.
- [ ] **Step 5: Commit** with the message `feat: collection, targeting and schedule blocks`.

---

### Task 5: Card-grid blocks: teaser, content list, tagged content, embed, banner

**Files:**
- Create: `blocks/teaser/grid.html.twig`, `blocks/teaser/fullwidth.html.twig`, `blocks/contentlist.html.twig`, `blocks/tagged_content_list/default.html.twig`, `blocks/embed.html.twig`, `blocks/banner.html.twig`, `scss/components/_landing.scss` (teaser rows, banner)
- Test: `tests/php/Templates/GridBlocksTest.php`

**Interfaces:**
- `teaser` loads the content behind `teaser_location`, a comma-joined id string. The subscriber's `location` is only the first id; the grid needs all of them. Ruling: add `helse_locations_from_ids(string|array|null): Location[]` to `PageBuilderExtension`. It drops hidden or unreadable locations, and every multi-location block uses it.
  - `grid` is a 3-column `listing_grid`.
  - `fullwidth` is the alternating rows of headless `TeaserBlock.tsx`: `sm` 2 columns, mirrored every second row, `divide-y`.
- `contentlist` reads `parentName` and `contentArray`, each item `{content, location}`. It renders an optional `section_heading` and a 3-column grid.
- `tagged_content_list` reads `locations` and renders a 3-column grid. There is no headless renderer, so it uses the same shape as `contentlist`.
- `embed` reads `contentId` and `locationId` and renders `content_card` variant `wide`. Ruling: this replaces the core `render(controller(… viewType: 'embed'))`, because headless `EmbedBlock.tsx` shows the wide card.
- `banner` reads `content` and `url`, after headless `BannerBlock.tsx`: image left, then `h2`, snippet and a CTA on the right. The link is `safe_href(url)`, else the content's path.

- [ ] **Step 1: Write failing tests.**
  - `helse_locations_from_ids('12,x,13')` returns 2 locations, and a stub throwing `NotFoundException` drops one.
  - Teaser grid of 3 → 3 cards.
  - Teaser fullwidth of 2 → the second row has `teaser-row--mirrored`.
  - `contentlist` with an empty `contentArray` → wrapper only.
  - `embed` with a null content → wrapper only.
  - `banner` with `url: 'java\tscript:x'` → links to the content path instead.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run, expect PASS.**
- [ ] **Step 5: Commit** with the message `feat: teaser, content list, tagged content, embed and banner blocks`.

---

### Task 6: Call to action and download blocks

**Files:**
- Create: the 5 `blocks/cta_*` templates, `blocks/download/default.html.twig`, `scss/components/_cta-block.scss`, `scss/components/_download.scss`
- Test: `tests/php/Templates/CtaBlocksTest.php`

**Interfaces:**
- CTA external uses `image` (a Content object or null), `title`, `text`, `url` and `button_text`. CTA internal uses `image`, `location` (a **content** id), `title`, `text` and `button_text`.
- One shared partial, `blocks/cta_external/_split.html.twig`, follows headless `CallToActionExternalBlock.tsx` and `CallToActionInternalBlock.tsx`:
  - a split card at `sm` 2 columns, with a 4:3 image left and the copy right;
  - `rounded-2xl` border and `shadow-sm`.

  The two `image_*_button` views of both blocks include it. The title is only shown in `image_title_text_button`.
- `wallpaper_image_with_cta` is the overlay view: a 16:9 image (21:9 from `sm`) with a bottom gradient and copy in on-dark tokens.
- `download` uses `content`, `align`, `button_size`, `button_style` and `button_color`, after headless `DownloadBlock.tsx`:
  - a card with a file icon, eyebrow, `h3`, snippet and a button anchor to the file;
  - the file size uses the Phase 2 `helpers.file_size`;
  - the selects map to the Phase 1 button modifiers: sm/regular/xl → `btn--sm|md|lg`, solid/bordered/transparent → `btn--primary|secondary|ghost`.

- [ ] **Step 1: Write failing tests.**
  - The title is shown in `image_title_text_button` only.
  - An external `url` of `java\tscript:x` renders the button as non-link text.
  - A null `image` renders the copy full width with no `img`.
  - The internal CTA links to the content's main location.
  - `download` with `content` null → wrapper only.
  - Every select value maps to the class above.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run, expect PASS.**
- [ ] **Step 5: Commit** with the message `feat: call to action and download blocks`.

---

### Task 7: Media blocks: image, video, gallery

**Files:**
- Create: `blocks/image/quick_image.html.twig`, `blocks/video_2/default.html.twig`, `blocks/video.html.twig`, `blocks/gallery.html.twig`, `scss/components/_media-block.scss`, `scss/components/_gallery.scss`
- Modify: `src/lib/Twig/PageBuilderExtension.php` (`helse_youtube_id()`, `helse_gallery_layout()`)
- Test: `tests/php/Templates/MediaBlocksTest.php`, `tests/php/Twig/PageBuilderExtensionTest.php`

**Interfaces:**
- `quick_image` uses `image` (Content) and `quickstyle`, a string that contains `img-thumbnail` or `img-fluid`. Containing `img-thumbnail` gives the bordered, rounded frame at most 24rem wide; otherwise the image is full width with the `rounded-xl` radius.
- `video_2` uses `content` (the thumbnail) and `video_source`.
  - `helse_youtube_id(?string): ?string` accepts the `youtube.com/watch?v=`, `youtu.be/`, `/embed/` and `/shorts/` forms, with an 11-character `[\w-]` id.
  - A YouTube source becomes a `https://www.youtube-nocookie.com/embed/<id>` iframe with a `title`.
  - Any other source that passes `safe_href` becomes `<video controls preload="none" poster=…>`.
  - Anything else renders nothing.
- `video` uses `contentId` and renders the video content's file through a native `<video controls>`. The poster comes from the content's image, after headless `VideoBlock.tsx`.
- `helse_gallery_layout(images: list<{width:int,height:int}>): array{mode: 'grid'|'masonry', ratio: ?float, count: int}` ports headless `GalleryBlock.tsx`:
  - when every image is landscape, the mode is `grid`, with a shared tile ratio clamped to 1.2–2.0, complete rows of 3 only, and at most 10 images;
  - otherwise the mode is `masonry`, with CSS columns.
  - Read the exact rules in `GalleryBlock.tsx` and keep them.
- `gallery` reads `contentArray` and lazy-loads its images. There is no lightbox (headless has none).

- [ ] **Step 1: Write failing tests.**
  - `helse_youtube_id` covers the 4 URL forms, `https://evil.com/watch?v=abcdefghijk` → null, and a 10-character id → null.
  - `helse_gallery_layout`:
    - 7 landscape images → grid, count 6;
    - 4 landscape and 1 portrait → masonry;
    - a ratio of 3.0 is clamped to 2.0.
  - `video_2`:
    - a YouTube source → iframe on the nocookie host;
    - `java\tscript:x` → nothing;
    - an `.mp4` → `video` with `preload="none"`.
  - `quick_image` with `img-thumbnail` → `media-block--thumbnail`.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run, expect PASS.**
- [ ] **Step 5: Commit** with the message `feat: image, video and gallery blocks`.

---

### Task 8: Carousel block

**Files:**
- Create: `blocks/carousel/default.html.twig`, `js/modules/carousel.js`, `scss/components/_carousel.scss`
- Modify: `js/helse.js`, the translation catalogues
- Test: `tests/php/Templates/CarouselBlockTest.php`, `tests/js/carousel.test.mjs`

**Interfaces:**
- The template uses `locations`, `show_controls`, `show_indicators`, `autoplay` and `autoplay_interval` (default 4000). Slides are `content_card` variant `wide`.
- There is no headless renderer, so it is a new design.
  - Without JS it is a horizontal `scroll-snap` track that shows every slide. The previous and next buttons and the dots are rendered `hidden` and revealed by JS.
  - It follows the WAI-ARIA carousel pattern: a `section` with `aria-roledescription="carousel"`, slides with `role="group"` and `aria-roledescription="slide"`, and a pause button whenever autoplay is on.
- `carousel.js`:
  - `init(root)` binds `[data-helse="carousel"]`.
  - Previous and next move by one slide and wrap around. ArrowLeft and ArrowRight work while focus is inside.
  - Dots are buttons with `aria-current` on the active one.
  - Autoplay runs only when `data-autoplay="true"` and `prefers-reduced-motion` is not `reduce`. It pauses on hover, on focus inside and with the pause button, which toggles its `aria-pressed`.
  - Each instance has its own timer and the module is idempotent.

- [ ] **Step 1: Write failing tests.**
  - PHP: 3 locations render 3 slides; with `show_controls: false` there are no buttons; zero locations render the wrapper only.
  - JS:
    - next from the last slide goes to the first;
    - a dot click sets `aria-current`;
    - autoplay advances after 4000 ms (fake timers);
    - no autoplay under a `matchMedia` reduce stub;
    - focusin pauses autoplay and the pause button toggles it;
    - `init` twice gives one timer.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run, expect PASS.**
- [ ] **Step 5: Commit** with the message `feat: carousel block`.

---

### Task 9: Matrix blocks

**Files:**
- Create: `blocks/matrix/two_line/teaser_text_left_right_image_bottom.html.twig`, `blocks/matrix/matrix_text_top_image_bottom.html.twig`, `scss/components/_matrix.scss`
- Test: `tests/php/Templates/MatrixBlocksTest.php`

**Interfaces:**
- `teaser_text_left_right_image_bottom` uses `document_left`, `document_right`, `image`, `subtitle`, `label` and `link`, after headless `TeaserTextLeftRightImageBottomBlock.tsx`: a centred eyebrow (`label`) and title (`subtitle`), two-column prose, a 21:9 image, and an optional CTA through `safe_href`.
- `matrix_text_top_image_bottom` uses `document_row1`, `document_row2`, `text_free_row3`, `image_row_1`, `image_row_2` and `link`, after headless `MatrixImageBottomBlock.tsx`: two text-over-image columns (`sm` 2 columns, 4:3 images), a centred free-text area with a top border, and an optional CTA.
  - The `text_free_row3` subscriber bug (inventory section 2b) means it can be null even when it was filled. Render what arrives and leave a comment.
- Prose goes through `ibexa_richtext_to_html5` inside `helpers.prose()`. A null document leaves its column out.

- [ ] **Step 1: Write failing tests.**
  - Both documents null and only an image → image only, no empty `.prose`.
  - A `link` of `//evil` → no CTA.
  - A null `image_row_2` → the second column has text only.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run, expect PASS.**
- [ ] **Step 5: Commit** with the message `feat: matrix blocks`.

---

### Task 10: Form, user profile and connector blocks

**Files:**
- Create: `blocks/form.html.twig`, `blocks/user/profile.html.twig`, `blocks/seenthis/default.html.twig`
- Modify (only if Step 1 says so): `embed/qualifio/default.html.twig`, or create `blocks/qualifio/default.html.twig`
- Test: `tests/php/Templates/FormAndConnectorBlocksTest.php`

**Interfaces:**
- Step 1 reads the core `@IbexaFormBuilder/blocks/form.html.twig` and copies its controller call (the form content rendered in its `embed` view).
  - `form` wraps that call in a panel at most 36rem wide, after headless `FormBlock.tsx`. The Phase 2 Helse form theme and `form_builder/*` templates then do the rest.
  - The form stays a native POST. The Phase 2 fragment rule for success pages applies (`no_layout`).
- `user/profile`: read prototype-page's `blocks/user/profile.html.twig` for its variables. There is no headless renderer, so it is a new design: the current user's name and e-mail on a card with an avatar initial, for logged-in visitors only. Anonymous visitors get nothing (wrapper only).
- `seenthis` keeps the connector's player bootstrap. Read the stock template and keep its script URL and constructor call, inside Helse markup after headless `SeenthisBlock.tsx`: a rounded 16:9 frame, and the dashed placeholder panel (headless copy keys) until the script has built the player.
- Qualifio:
  - Phase 2 noted that `embed/qualifio/default` also styles the connector's block.
  - Check on v6d by putting a campaign block on the showcase page (Task 11), or by reading the stock block template.
  - Keep it if the result is the Helse panel. Otherwise add `blocks/qualifio/default.html.twig` around the Phase 2 `qualifio_frame`.

- [ ] **Step 1: Read** the four stock templates named above and note their variables in the test file header.
- [ ] **Step 2: Write failing tests.**
  - `form` with a stubbed controller output → it sits inside `.form-block`.
  - `user/profile` with no user → wrapper only; with a user → the name.
  - `seenthis` → the placeholder panel and a `data-video-id` attribute; with an empty `video_id` → wrapper only.
- [ ] **Step 3: Run, expect FAIL.**
- [ ] **Step 4: Implement.**
- [ ] **Step 5: Run, expect PASS.** On v6d, the home page's seenthis block shows the Helse frame.
- [ ] **Step 6: Commit** with the message `feat: form, user profile and connector blocks`.

---

### Task 11: Showcase page, styleguide, e2e, gate and handoff

**Files:**
- Create: `docs/dev/migrations/helse_block_showcase.yaml`
- Modify:
  - `tests/e2e/pages.mjs`, `tests/e2e/parity.spec.mjs`, `tests/e2e/smoke.spec.mjs` (`fallbackExemptions`), `tests/e2e/a11y.spec.mjs`;
  - `views/themes/helse/styleguide/index.html.twig` (a Page Builder section);
  - `tests/php/Config/DistConfigTest.php` (`pending` is empty);
  - `docs/coverage-matrix.md`, `docs/dev-environment.md`, `README.md`, `src/bundle/Resources/views/themes/README.md` (layouts, blocks, aliases), `docs/translations-needing-review.md`.
- Create: `docs/superpowers/handoff/<date>-phase-3-handoff.md`

**Interfaces:**
- The showcase is an Ibexa migration (`ibexa:migrations`) that creates one landing page, "Helse block showcase", under location 136.
  - Its layout is `split`, so the columns are exercised.
  - It has one block of every non-commerce type, in every view of Tasks 3–10, referencing existing demo content (ids from the inventory).
  - It must not change the site chrome: after running the migration, the header parity on every page stays at its old value. If the main menu lists the new page, move it under location 55 (the Forms folder, outside the headless site root) and check again. It is dev data only, and the README says so.
  - Run it on v6d with `php bin/console ibexa:migrations:migrate --file=helse_block_showcase.yaml` after copying it to `src/Migrations/Ibexa/migrations/`. Record the content id in `docs/dev-environment.md`.
  - It is reversible: delete the content item.

- [ ] **Step 1: Showcase.** Write the migration, run it on v6d, and check that the page answers 200 with no `fallback--block` (except commerce blocks, if any were placed).
- [ ] **Step 2: e2e.**
  - Home parity:
    - Add `main` to the home regions and drop its comment.
    - Mask the `product_collection` block (`.block_product_collection`) in `KNOWN_DIFFERENCES` with the reason "product cards: Phase 4".
    - Start at the default threshold. Raise it only with a measured, named cause.
  - Add the showcase to smoke and to a11y in light, dark and teal. It is not in parity, because headless has no such page.
  - Remove the Page Builder entries from `fallbackExemptions`; keep commerce only.
- [ ] **Step 3: Styleguide.** Add a "Page Builder" section with the zone presentations, the code block, the double headline, a CTA split card and the carousel with static slides. These blocks need no repository. The section links to the showcase page for the rest. The styleguide test covers the section's ids.
- [ ] **Step 4: Gate.** Regenerate `docs/coverage-matrix.md`. Then run the scoped v6d gate with `--only=content_view,block,layout,field_templates,richtext --except='*product*,*catalog*,*personaliz*,dashboard*,*orders*,*sales_rep*'`. It exits 0, with every block-only view type `alias` and no `missing` row.
- [ ] **Step 5: Full verification.** Run all of these and paste the outputs into the handoff:
  - `vendor/bin/phpunit`, `npm test`, `npm run lint:scss`;
  - on v6d, `helse:check:translations`, `helse:lint:raw-text`, and the scoped `helse:check:templates`;
  - `HELSE_V6D_DIR=… npm run test:e2e`, with the headless app running as in `docs/dev-environment.md`.
- [ ] **Step 6: Handoff** for Phase 4, in the Phase 2 handoff's shape:
  - what was delivered and what was fixed along the way;
  - the state of v6d and the showcase id;
  - upstream findings;
  - the rows still missing (commerce);
  - a "Phase 3 backlog" built from the SDD ledger's deferred minors.
- [ ] **Step 7: Commit** with the message `test: phase 3 parity, smoke and a11y for page builder; showcase page, docs and handoff`.
