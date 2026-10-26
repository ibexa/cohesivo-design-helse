<!-- Phase 3 research input, 2026-10-26: read-only inventory of v6d Page Builder config, prototype-page templates and the headless block renderers. -->
# Phase 3 (Page Builder) inventory for design-helse

Read-only research, 2026-10-26. Sources: v6d config + vendor, the live endpoint `GET http://127.0.0.1:8000/api/ibexa/v2/prototype/page-blocks-config` (50 blocks, 22 layouts; raw copy at `.../scratchpad/blocks.json`), v6d DB read via PDO (SELECT only), headless-demo `frontend/`, design-helse repo.

Paths: `V6D=/Users/kamil/Work/PoC/v6d`, `PP=$V6D/vendor/ibexa/prototype-page/src/bundle/Resources/views/themes/base`, `CR=$V6D/vendor/ibexa/prototype-design-creamy/src/bundle/Resources/views/themes/creamy`, `DB=$V6D/vendor/ibexa/prototype-design-base/src/bundle/Resources/views/themes/base`, `HL=/Users/kamil/Work/Repositories/headless-demo/frontend`, `HELSE=/Users/kamil/Work/Repositories/design-helse/src/bundle/Resources/views/themes/helse`.

## 0. The one fact that shapes everything

The Helse design list is `helse: [helse_commerce, helse, storefront, standard]` (`src/bundle/Resources/config/prepend/design_storefront.yaml`; "Deliberately no base/creamy themes"). Every `@ibexadesign/layouts/*`, `blocks/*` (prototype), `zone/zone.html.twig` and block-only view template that lives in prototype-page `base`, prototype-design-base `base` or `creamy` is therefore invisible to Helse. `FallbackLoader` maps `layouts` -> `_fallback/layout.html.twig`, `blocks` -> `_fallback/block.html.twig`, and `carousel/collection/gallery/teaser/card_tall/card_dark/postcard/swiper` -> `_fallback/card.html.twig`; `side_by_side`, `tabs`, `accordion`, `flipbox`, `reference`, `portal_widget`, `recommendation`, `block_teaser_image_wide` are NOT in MAP, so they hit `any` (`_fallback/any.html.twig`). Stock themes that DO resolve (status `stock` in coverage matrix): the commerce/personalization/customer-portal blocks (`product_catalog/page_builder/blocks/*`, `personalization/page_builder/blocks/*`, `page_builder/blocks/orders`, `customer_portal/page_builder/blocks/sales_rep`), `blocks/qualifio/default`, `blocks/seenthis/default`. Bundle (non-theme) templates always resolve: `@IbexaFieldTypePage/blocks/*`, `@IbexaFormBuilder/blocks/form`, `@IbexaPersonalization/blocks/personalized`, `@IbexaFieldTypePage/default_layout.html.twig`.

Today: `full/landing_page.html.twig` just calls `ibexa_render_field(content,'page')`; zones render through `_fallback/layout.html.twig`, blocks through `_fallback/block.html.twig` (verified: `curl /en/` shows `fallback__zone landing-page__zone`, `data-ibexa-zone-id` 20..24, `landing-page__block` / `data-ibexa-block-id` 22..29).

## 1. Layouts

Defined in `V6D/config/packages/prototype_page_layouts.yaml` (identical to vendor `prototype-page/.../config/dist/layouts.yaml`), plus `default` from `vendor/ibexa/fieldtype-page/src/bundle/Resources/config/layouts.yaml`, plus 11 `dashboard_*` layouts (admin design only, irrelevant to Helse). Zone ids in the yaml are `first..fifth`; the page field value's real zone ids are numeric (`20..24` on content 135), so any code must pair zones with the layout by position/name, never by id (headless says the same, `PageLayout.tsx`).

| layout id | template (`@ibexadesign/layouts/...`) exists in | zone names (order) | Twig structure | headless equivalent |
|---|---|---|---|---|
| `homepage` | `layouts/homepage.html.twig` (PP) | Hero zone, Main zone, Secondary zone, Narrow zone, Wide zone | z0 `container-fluid g-0` (full bleed, class `ez_zone--hero`); z1 `section.ez_section > .container > .row > .col`; z2 `section.ez_section` NO container (full width); z3 `container > col` ; z4 full width. `zones[N] is defined` guards for 1-4. Wrapper `div.landing-page__zones.pb-80` | `$HL/components/blocks/PageLayout.tsx` `LAYOUT_ZONE_PRESENTATION.homepage` = [none+tinted, default container(72rem), full, default+muted ground, full]. Section padding `py-16 sm:py-20 lg:py-28`; Container `max-w-[72rem]`(default) / `84rem`(wide), padding `px-5 sm:px-8 lg:px-12` |
| `default` | `@IbexaFieldTypePage/default_layout.html.twig` (bundle, always resolves). PP `layouts/default.html.twig` exists but is NOT referenced by config | `default` (1) | single `div.landing-page__zones > div.landing-page__zone[data-ibexa-zone-id]` with blocks looped inline (render_esi) | generic: every zone = contained band |
| `default_contained` | PP | 3 zones all named "Main zone" | 3 stacked `container p-0 > row no-gutters > col` | generic |
| `left_sidebar`, `left_sidebar_contained` | PP | Hero, Left, Right | hero full row; then `.container > .row > col-sm-4 (zone1) + col-sm-8 (zone2)` (`_contained`: hero is `container p-0` instead of `container-fluid p-0`) | generic (no refinement, no columns) |
| `right_sidebar`, `right_sidebar_contained` | PP | Hero, Left, Right | `col-sm-8 + col-sm-4` | generic |
| `split`, `split_contained` | PP | Hero, Left, Right | `col-sm-6 + col-sm-6` | generic |
| `three_way`, `three_way_contained` | PP | Hero, Left, Middle, Right | `col-sm-4 x3` | generic |
| (not in yaml) `fullwidth.twig`, `fullwidth_fluid.html.twig` | PP files exist, no config entry | n/a | empty-ish | n/a |
| `dashboard_one_column` ... `dashboard_three_rows_three_columns_2` (11) | admin theme | various | back office | n/a |

Headless has NO per-layout column grid. Only `homepage` has a refinement; every other layout (including side-by-side ones) renders each zone as its own stacked contained band. So a 2/3-column Twig layout has no headless visual truth: decide in Phase 3 (recommended: implement real columns from `col-sm-*` ratios, collapsing below `sm`, keeping the hero zone as a band).

Layouts used by real v6d content (DB, current published versions of `ibexa_page`):

| content id | name | content type | layout | notes |
|---|---|---|---|---|
| 135 (location 136, path `node_2/helse_corp`) | Helse Corp. | landing_page | `homepage` | THE Helse home `/en/` (HTTP 200). Zone ids 20..24, last two empty |
| 406 | Home | customer_portal_page | `split` | customer portal siteaccess, design unverified |
| 413 / 415 / 417 | Color / Dark / Light | landing_page | `default` | site-factory pages, zone "default", no blocks |
| 69, 454, 455 | dashboards | dashboard_landing_page | `dashboard_three_rows_two_columns` | back office, ignore |

## 2. Blocks

### 2a. Render context (applies to every block template)

Block templates are rendered by `Ibexa\Bundle\FieldTypePage\Controller\BlockController::renderAction` (one ESI fragment per block). Variables in the block template (from `fieldtype-page/src/lib/FieldType/Page/Block/Event/Listener/TemplateAttributesListener.php`, global pre-render):
- every attribute as a variable named after the attribute (`$parameters[$attribute->getName()] = value`; raw stored value: strings, ints, comma-joined id strings for `locationlist`, XML string for `richtext`);
- `block_id`, `block_name` (the editor-given block name), `block_class` (editor CSS class), `block_style` (compiled CSS string: output as `<style>{{ block_style|raw }}</style>`).
- then per-type pre-render subscribers add extras (below). Subscribers in `prototype-page/src/lib/Event/Subscriber/Block/`; segmentation's `TargetingBlockRenderSubscriber` adds `location`.
- Prototype templates `extend '@ibexadesign/blocks/_block.html.twig'` (PP) which wraps `div.block-{identifier} {{ block_class }}` and a `block_style` `<style>`; `block_content` is the override block. Helse has no `_block` (would need its own).

### 2b. Block table (all 50 block types in the live config)

Views: `view id -> template path`. "src" = where the referenced template exists (PP base / CR creamy / bundle / stock / MISSING = nowhere, even in v6d). Headless renderer = `$HL/components/blocks/<File>.tsx`, dispatched in `BlockView.tsx` `blockRegistry` (keyed by TYPE only; component switches on `block.view` internally; unknown types -> `FallbackBlock`). "Used" = on current v6d pages (count).

| block type (name) | views -> template (src) | attributes (name:type) | extra template vars from subscriber | headless renderer + visual | used on v6d |
|---|---|---|---|---|---|
| `double_line_text` (Double Headline) | `default` -> `blocks/divider/default.html.twig` (CR) | heading:text, line:text | none | `DoubleLineTextBlock.tsx`: 12-col grid, heading in 5 cols under a short accent rule (h2), paragraph (text-lead, muted) in 7 cols; stacks below `lg`; returns null if both empty | home x3 |
| `collection` (Collection) | `default` -> `blocks/collection/default.html.twig` (CR); `cards_two_columns` -> `blocks/collection/cards_two_columns.html.twig` (CR) | locationlist:locationlist | `locationlist` (list keyed by locationId, items have `.locationId`; CR iterates `locationId, value in locationlist`) (from template usage, no subscriber found) | `CollectionBlock.tsx`: `default` = HeroCollection: Container wide, 12-col grid, lead item (16:10 image, panel overlapping image bottom, h1 at h2 scale, snippet, CTA) in 7 cols + remaining items as `rail` cards in 5 cols; `cards_two_columns` = `grid sm:grid-cols-2 gap-6` of ResolvedContentCard; unresolved items dropped | home x1 default, x1 cards_two_columns; portal x2 cards_two_columns |
| `targeting` (Targeting) | `default` -> `blocks/targeting/default.html.twig` (CR) | default_content_id:embed, content_map:segment_content_map | `location` (segmentation `TargetingBlockRenderSubscriber`, `$parameters=['location'=>Location]`) | `TargetingBlock.tsx` -> `FeaturedRefPanel.tsx`: full-width single item, image left (4:3, half width from `lg`), eyebrow/name/snippet/tags/CTA right. First `content_map` entry whose segmentId visitor holds, else default. Needs segment cookie (`segmentIds`) | home x1 |
| `product_collection` | `default` -> `@ibexadesign/product_catalog/page_builder/blocks/product_collection.html.twig` (stock; `CR product_catalog/...` also; uses viewType `card`) | products:product_list | stock subscriber | `ProductCollectionBlock.tsx`: grid of `components/cards/ProductCard` | home x1 (renders `block-product-collection` today) |
| `seenthis` (SeenThis) | `teaser` -> `@ibexadesign/blocks/seenthis/default.html.twig` (stock, connector-seenthis) | video_id:string, tracker_id:string, big_play_button/autoplay/muted/play_button/mute_button/loop/include_audio:select, loop_count:integer | none | `SeenthisBlock.tsx` + client `SeenthisEmbed.tsx`: loads `https://video.seenthis.se/v2/player/92/player.js`, `new SeenthisPlayer('#seenthis-player-<id>', videoId, trackerId, opts)`; dashed placeholder panel when script unavailable | home x1 |
| `richtext` (Text) | `default` -> `@IbexaFieldTypePage/blocks/richtext.html.twig` (bundle) | content:richtext | `document` (DOMDocument; template does `{{ document\|ibexa_richtext_to_html5 }}`) | `RichTextBlock.tsx`: pre-rendered HTML via `Prose` | portal x3 |
| `embed` (Embed) | `default` -> `@IbexaFieldTypePage/blocks/embed.html.twig` (bundle; does `render(controller('ibexa_content::viewAction', {contentId, locationId, viewType:'embed'}))`) | contentId:embed | `contentId`, `locationId` | `EmbedBlock.tsx`: `ResolvedContentCard` variant `wide` (horizontal card) | portal x1 |
| `user` (User) | `profile` -> `blocks/user/profile.html.twig` (PP) | none | (PP template; not inspected) | NO renderer (-> FallbackBlock) | portal x1 |
| `teaser` (Teaser) | `fullwidth` -> `blocks/teaser/fullwidth.html.twig` (PP; CR has `teaser/default`); `grid` -> `blocks/teaser/grid.html.twig` (MISSING) | teaser_location:locationlist | `TeaserBlockSubscriber`: `location` = first of `teaser_location` | `TeaserBlock.tsx`: `grid` = 3-col ResolvedContentCard grid; `fullwidth` = alternating image/text rows (`sm:grid-cols-2`, mirrored every 2nd, `divide-y`) | no |
| `call_to_action_external` | `image_text_button` -> `blocks/cta_external/image_text_button.html.twig` (PP); `image_title_text_button` -> `.../image_title_text_button.html.twig` (PP); `image_title_text_button_overlay` -> `blocks/cta_external/wallpaper_image_with_cta.html.twig` (CR; background-image `breadcrumbs_header` variation, `.cta-external-wallpaper-teaser`) | image:embed, title:string, text:text, url:string, button_text:string | `image` replaced by loaded Content (`CTAExternalBlockSubscriber`) | `CallToActionExternalBlock.tsx`: split card (`sm:grid-cols-2`, image 4:3 left, copy right, border/rounded-2xl/shadow-sm); overlay view = 16:9 (21:9 sm) image with bottom gradient and on-dark copy; `safeHref` on url | no |
| `call_to_action_internal` | `image_text_button`, `image_title_text_button` -> `blocks/cta_internal/*.html.twig` (PP) | image:embed, location:embed (a CONTENT id, not location), title:string, text:text, button_text:string | `image` -> Content (`CTAInternalBlockSubscriber`) | `CallToActionInternalBlock.tsx`: same split card; title shown only in `image_title_text_button` | no |
| `download` | `default` -> `blocks/download/default.html.twig` (MISSING everywhere) | location:embed, align:select(left/center/right), button_size:select(sm/regular/xl), button_style:select(solid/bordered/transparent), button_color:select(primary/dark-grey) | `content` = loaded Content (`DownloadBlockSubscriber`) | `DownloadBlock.tsx`: card with file icon, eyebrow, h3, snippet, button anchor (size/style/colour/alignment maps) | no |
| `video_2` (Prototype Video) | `default` -> `blocks/video_2/default.html.twig` (PP); config template admin | thumbnail:embed, video_source:string | `content.image` (thumbnail Content) (`VideoBlockSubscriber`) | `Video2Block.tsx`: aspect-video rounded box; YouTube URL -> `youtube-nocookie.com/embed/<id>` iframe; other URL -> native `<video controls preload=none poster=thumb>` | no |
| `carousel` | `default` -> `blocks/carousel/default.html.twig` (PP: `.carousel[data-autoplay]` with `.carousel__slides/__prev/__next/__dots`, uses viewType `carousel`; CR variant: swiper) | location_list:locationlist, show_controls:select, show_indicators:select, autoplay:select, autoplay_interval:integer(4000) | `locations` = LocationList (`CarouselBlockSubscriber`) | NO renderer (-> FallbackBlock) | no |
| `quick_image` (Image) | `default` -> `blocks/image/quick_image.html.twig` (PP) | image:embed (must be image), quickstyle:select multi (`responsive`=`img-fluid w-100`, `thumbnail`=`img-thumbnail`) | `image` -> Content (`QuickImageSubscriber`) | `QuickImageBlock.tsx`: image, `thumbnail` style = bordered rounded max-w-sm frame; else full width rounded-xl | no |
| `teaser_text_left_right_image_bottom` (Side by Side Text & Image) | `teaser` -> `blocks/matrix/two_line/teaser_text_left_right_image_bottom.html.twig` (PP) | text_left:richtext, text_right:richtext, image:embed, subtitle:string, label:string, link:string | `document_left`, `document_right` (DOMDocument or null) | `TeaserTextLeftRightImageBottomBlock.tsx` (file in repo: `TeaserTextLeftRightImageBottomBlock.tsx`): centred eyebrow, two-column prose, wide 21:9 image, optional CTA | no |
| `matrix_image_bottom` (Teaser Block) | `image_bottom` -> `blocks/matrix/matrix_text_top_image_bottom.html.twig` (PP; images rendered with viewType `block_teaser_image_wide`) | text_row_1:richtext, image_row_1:embed, text_row_2:richtext, image_row_2:embed, text_free:richtext, link:string | `document_row1`, `document_row2`, `text_free_row3` (DOMDocument or null; note the PHP guards `text_free` with `!empty($xmlTextRow2)`, a bug) (`MatrixBlockSubscriber`) | `MatrixImageBottomBlock.tsx`: two text-over-image rows (`sm:grid-cols-2`, 4:3 images), centred free-text zone with top border, optional CTA | no |
| `tagged_content_list` | `default` -> `blocks/tagged_content_list/default.html.twig` (PP + CR; CR renders `card` view) | content_types_identifiers:contenttypelist, tag:string, limit:integer | `locations` = Location[] found by keyword tag (`TaggedContentListBlockSubscriber`) | NO renderer | no |
| `tag` (Code) | `default` -> `@IbexaFieldTypePage/blocks/tag.html.twig` (bundle: `{{ content\|raw }}` inside `div#ibexa-page-block-{{block_id}}`) | content:text | none | `CodeBlock.tsx` (registry key `tag`) + client `CopyButton.tsx`: shows the text in a `<pre>` code box with copy button. DIVERGES from Twig which emits the value as raw HTML | no |
| `banner` | `default` -> `@IbexaFieldTypePage/blocks/banner.html.twig` (bundle) | contentId:embed (image), url:string | `content` (Content) | `BannerBlock.tsx`: horizontal band: image left, h2 + snippet + CTA right; link = safe `url` else the ref href | no |
| `contentlist` | bundle `contentlist.html.twig` | contentId:embed, limit:integer, contentType:contenttypelist | `parentName`, `contentArray` (items with `.content`, `.location`) | `ContentListBlock.tsx`: optional h2 + 3-col card grid of children | no |
| `gallery` | bundle `gallery.html.twig` | contentId:embed (folder) | `location`, `folder`, `contentArray` (images) (`GalleryBlockListener`) | `GalleryBlock.tsx`: all-landscape set -> uniform grid (shared tile ratio 1.2-2.0, complete rows of 3 only, max 10); otherwise CSS-columns masonry; lazy images, no lightbox | no |
| `video` | bundle `video.html.twig` (embed view of the video content) | contentId:embedvideo | `contentId`, `locationId` | `VideoBlock.tsx`: aspect-video rounded box with native `<video controls>`, poster from content | no |
| `form` | `@IbexaFormBuilder/blocks/form.html.twig` (bundle) | contentId:embedform | (form-builder) | `FormBlock.tsx` (client): `max-w-xl` panel with the form, posts to `/api/forms` | no |
| `schedule` (Content Scheduler) | `default` -> `blocks/schedule/default.html.twig` (CR; renders `card` view, up to 4 slots) | limit:integer, events/snapshots/initial_items/slots/loaded_snapshot (schedule_* types) | `items` (ScheduleBlockListener) | `ScheduleBlock.tsx`: 1 item -> FeaturedRefPanel, else 3-col card grid, from `slots` | no |
| `rss` | bundle `rss.html.twig` | url:string, limit:integer(10), offset:integer(0) | `title`, `link`, `feeds` | NO renderer | no |
| `catalog` | `@ibexadesign/product_catalog/page_builder/blocks/catalog.html.twig` (stock) | default_catalog:catalog_list, catalog_map:targeted_catalog_customer_group_map_attribute, limit:integer | stock | `CatalogBlock.tsx`: 3-col ProductCard grid | no |
| `product_embed` | `.../product_embed.html.twig` (stock) | product:product_embed | stock | `ProductEmbedBlock.tsx`: single ProductCard | no |
| `qualifio` (Campaign) | `default` -> `@ibexadesign/blocks/qualifio/default.html.twig` (stock) | campaign:qualifiochannellist, width, height | stock | `QualifioBlock.tsx`: placeholder (honest limit, comment says playing needs `/prototype/qualifio/campaign-url`) | no |
| `personalized`, `dynamic_targeting`, `last_viewed`, `last_purchased`, `bestsellers`, `recently_added` (visible=false in this instance) | `default` -> bundle/stock `personalization/page_builder/blocks/*` | scenario/output/limit etc. | stock | none | no |
| `orders`, `sales_rep`, `recent_orders`, `orders_by_status`, `top_clicked_items`, `products_with_lowest_stock`, `products_by_categories` | stock/admin | various | stock | none | dashboards only |
| dashboard blocks `prototype_help`, `quick_actions`, `my_content`, `common_content`, `review_queue`, `ibexa_news`, `ibexa_activity_log_list` | admin | | | none | dashboards only |
| `ibexa_connect_block` (visible=false, no views) | none | url:url, ... | | none | no |

Headless-only Page Builder block files (no matching v6d block type): none beyond `CodeBlock` (which is the v6d `tag` block, label "Code"). `FallbackBlock.tsx` handles the ~29 of 50 types with no component (placeholder; preview-only attribute debug table). Registry keys that exist in headless but are not in this instance: none found (all registry keys appear in the live config).

Block types with a headless renderer but NO Twig template available to Helse today (all `missing` in coverage matrix): double_line_text, collection x2, targeting, teaser x2, cta_* x5, download, video_2, carousel, quick_image, teaser_text_left_right_image_bottom, matrix_image_bottom, schedule, tagged_content_list, user (`block.*` rows 23-41 of `docs/coverage-matrix.md`).

Important caveat on existing templates as design reference: v6d "block-only" view templates (CR) are Bootstrap/Swiper "creamy" markup, not Helse; the visual target is the headless component, not the Twig.

## 3. Block-only content view types

Defined in `V6D/config/packages/prototype_page_views.yaml` (PP; duplicated in vendor `.../dist/views.yaml`), `prototype_design_views.yaml` (design-base; `recommendation`, `targeting`, `card`, `postcard`, `carousel`, `collection`, `gallery`), `prototype_creamy_views.yaml` (`swiper`, `teaser`), `vendor/ibexa/form-builder/src/bundle/Resources/config/views.yaml` (`ezplatform_form_builder_content_name`). All are `content_view` entries under `site_group`, matcher = `Identifier\ContentType` unless noted.

| view type | config file | content types -> template (src theme) | which block renders content in this view type | Helse status |
|---|---|---|---|---|
| `targeting` | prototype_design_views | news, blog_post, article, product(+storefront), form, store, qualifio_campaign, default(match all) -> `targeting/<type>.html.twig` (CR; `targeting/qualifio_campaign` also DB) | block `targeting` (CR `blocks/targeting/default`: `viewType 'targeting'` on `location.id`). Stock segmentation template instead uses viewType `embed`. Home page targets blog_post 369 | missing |
| `carousel` | design_views + page_views | article, image, form, blog_post, product(+storefront), product_folder (page_views only), default -> `carousel/<type>` (PP/DB; `carousel/product`, `carousel/default` only CR/DB; `carousel/product.html.twig` MISSING) | block `carousel` (both PP and CR template, per location) | missing |
| `swiper` | prototype_creamy_views | news, blog_post, article, person, job_post, default -> `swiper/<type>` (CR; `swiper/job_post`, `swiper/default` MISSING) | no block; used by creamy `full/folder`, `full/blog_folder`, `full/leadership` (and portal `full/folder`) | missing |
| `side_by_side` | page_views | product, form, image, article -> `side_by_side/<type>` (PP/DB) | no configured block renders it (`blocks/collection/side_by_side.html.twig` in PP is a "@TODO implement template" stub, no yaml references it) | missing |
| `card_tall` | page_views | article, product, blog_post (PP/DB) | none (no block template uses it; unverified for third-party bundles: searched all of `vendor/ibexa`) | missing |
| `card_dark` | page_views | article, product, blog_post (PP/DB) | none | missing |
| `teaser` | prototype_creamy_views | product -> `teaser/product` (CR), default -> `@ibexa/teaser/default.html.twig` (sic, path looks wrong; unverified) | none directly; only referenced from creamy `targeting/product.html.twig`. Block `teaser` uses viewType `embed` (CR) | missing |
| `recommendation` | design_views | product (IsProduct, controller Storefront) -> `recommendation/product_from_catalog`, blog_post -> `recommendation/blog_post` (both templates MISSING in all themes) | personalization blocks (stock) not themed; unverified | missing |
| `postcard` | design_views | product -> `postcard/product`, default -> `postcard/content` (DB) | none | missing |
| `flipbox` | page_views | folder, article -> `flipbox/<type>` (PP) | none (`blocks/collection/flipbox_light/dark` PP stubs unreferenced) | missing |
| `tabs` | page_views | article -> `tabs/article` (DB) | block `tabcordion` (subscriber exists, `TabcordionBlockSubscriber`, but block is NOT registered in the live config) | missing |
| `accordion` | page_views | article -> `accordion/article` (DB) | same, `tabcordion` not registered | missing |
| `reference` | page_views | folder -> `reference/folder` (PP) | none (`blocks/collection/references` stub) | missing |
| `portal_widget` | page_views | product -> `portal_widget/product` (MISSING in all themes) | none | missing |
| `gallery` | design_views | default -> `gallery/default` (CR) | block `collection` (CR default view, items 2..n, inside a Swiper, shown only `d-none d-lg-flex`) | missing |
| `collection` | design_views | default -> `collection/default` (CR) | block `collection` (CR default view, FIRST item only, hero) | missing |
| `block_teaser_image_wide` | page_views | image -> `teaser/image/wide` (DB) | block `matrix_image_bottom` (PP template, per row image) | missing |
| `ezplatform_form_builder_content_name` | form-builder `views.yaml` | any (`match: {}`) -> `@ibexadesign/content/content_name.html.twig` (form-builder admin theme only) | form-builder back-office content-name rendering, not a Page Builder block | n/a (not a frontend view) |

Also block-driven but NOT in your list: `card` (blocks `collection.cards_two_columns`, `schedule`, `tagged_content_list`, `product_collection`, `catalog`; Helse already ships card/* views), `embed` (blocks `embed`, `video`, CR `teaser`, segmentation `targeting`; Helse ships embed/*).

Headless has no equivalent per-view-type templates: every block renders referenced content through the single `ResolvedContentCard` / `FeaturedRefPanel` / hero lead. So for Phase 3, the block templates (not the view-type templates) should carry the design; each block view type listed above can reasonably reuse existing Helse `card/*` (variant default/rail/wide) and `embed/*` views.

## 4. Headless-only components and behaviours inside blocks (JS needed)

| thing | where | behaviour / JS needed in Twig |
|---|---|---|
| Copy to clipboard | `CodeBlock.tsx` + `CopyButton.tsx` (client) | button copies `<pre>` text, label swaps to "copied" for ~2 s; silently no-ops if clipboard denied. Block type `tag`. Twig's own template renders raw HTML instead: decide (Helse: render as code with copy, escape value) |
| Carousel | none (no renderer; falls to FallbackBlock) | PP template expects `data-autoplay` + `.carousel__prev/__next/__dots`; attributes show_controls, show_indicators, autoplay, autoplay_interval. Helse would need new JS (no headless truth) |
| Tabs / accordion | none for blocks. `components/views/FaqAccordion.tsx` (client) only for the FAQ page views | already ported in Phase 2 presumably (FAQ) |
| Video | `Video2Block` (iframe youtube-nocookie or native `<video controls preload=none>`), `VideoBlock` (native `<video controls>`) | no custom JS; native controls |
| SeenThis | `SeenthisEmbed.tsx` (client) | injects third-party script once, constructs `SeenthisPlayer`; Twig stock template does the same with inline `<script>` (works as-is) |
| Form | `FormBlock.tsx` (client) | submit to `/api/forms`; Twig uses `@IbexaFormBuilder/blocks/form` + helse `form_builder/*` templates |
| Scroll reveal | `components/motion/Reveal.tsx` (client), used by listing grids | Helse already has `.reveal` / `listing_grid` |
| Editor-only chrome (preview): `ScheduledBlockNotice`, `SegmentSwitcher`, `PreviewChrome`, `FallbackBlock` debug table, `BlockErrorBoundary` | `components/blocks/*` | not needed in Twig (Page Builder provides its own editor chrome) |
| Block `class` / `style` | `BlockView.tsx` | headless wraps each block in `div.{block.class} style=parsed` with a property allow-list (colours, margins, padding, text-align, ...; no `url(`). Twig gets `block_class` and `block_style` (raw compiled CSS). Helse should keep an allow-list or at least not output `block_style|raw` unfiltered (security decision) |
| Between-block spacing | `app/globals.css` `.landing-page__block + .landing-page__block` | margin-top 3rem / 4rem (>=40rem) / 5rem (>=64rem); zone band padding `py-16 sm:py-20 lg:py-28`. Empty-zone drop target `min-height: 8rem` in preview only |
| Block visibility | `visibleZones()` in `PageLayout.tsx` | Twig side: `ParameterProvider` already removes invisible blocks (unless editorial mode); layouts should not filter again |
| Empty zones | `PageLayout` `showEmptyZones=false` live | skip a zone's band when `zone.blocks` is empty (live), keep it in editorial mode (`parameters.editorial_mode`) so it stays droppable |

## 5. Page Builder Twig gotchas

1. How the layout is invoked: `@IbexaFieldTypePage/fields/ibexa_landing_page.html.twig` block `ibexa_landing_page_field` does `{% include ibexa_page_layout(page) with {'zones': page.zones} %}` (context is inherited, `only` is not used). Variables available inside a layout template: `zones` (array of Zone: `.id`, `.name`, `.blocks`; Block: `.id`, `.type`, `.view`, `.name`, ...), `field` (`field.languageCode`), `contentInfo`, `versionInfo`, `parameters` (from `ParameterProvider`: `parameters.location` (Location or null), `parameters.editorial_mode` (bool), `parameters.reference_date_time`), plus the usual `content`/`location` of the view. Locate id as `parameters.location is not null ? parameters.location.id : contentInfo.mainLocationId`.
2. Rendering of blocks: each block is an ESI fragment: `render_esi(controller('Ibexa\\Bundle\\FieldTypePage\\Controller\\BlockController::renderAction', {locationId, contentId: contentInfo.id, blockId: block.id, versionNo: versionInfo.versionNo, languageCode: field.languageCode}))`, wrapped in `div.landing-page__block[data-ibexa-block-id="{{ block.id }}"]`. Helse's `_fallback/layout.html.twig` already does exactly this and null-guards each variable. There is no `ibexa_render_block` function. Because each block is a separate sub-request, block templates do NOT see the layout's variables (only the attribute variables above).
3. Required hooks for the editor: zone element needs `data-ibexa-zone-id="{{ zone.id }}"` (page-builder JS `SELECTOR_ZONE = '[data-ibexa-zone-id]'`, drag/drop and the iframe stylesheet `iframe-editor-ui.scss` also style `[data-ibexa-zone-id]` and `[data-ibexa-block-id]:not(.droppable-placeholder)`); block element needs `data-ibexa-block-id` and, because fieldtype-page's editorial JS in `ibexa_landing_page.html.twig` looks for `.landing-page__block[data-ibexa-block-id="..."]` to dim hidden blocks, the class `landing-page__block` is mandatory. PB's test layout also uses class `block_{{ block.type }}` and `landing-page__zone landing-page__zone--{{ zone.id }}`; keep those. Editor CSS gives blocks a `margin: 16px 16px 0` (same cascade issue headless documents): do not rely on block margins from layout CSS inside the editor iframe.
4. Empty zones must still render their `data-ibexa-zone-id` element in editorial mode (otherwise nothing can be dropped); live may hide them.
5. Zone ids in a page value are numeric DB ids (20..24), unrelated to the yaml keys (`first..fifth`); zones[] order = layout order. Never key styling by zone id, use the index (as the stock layouts and `PageLayout.tsx` do; stock ones guard `zones[N] is defined`).
6. Layout templates use class names `landing-page__zones`, `ez_section`, `ez_zone--hero`, Bootstrap grid (`container`, `row`, `col-sm-*`): Helse has no Bootstrap, port the structure to its own utility classes; Helse CSS must still provide `landing-page__block` spacing.
7. `block_style` is the compiled editor CSS (e.g. padding/colours); stock templates emit it raw in a `<style>`. `block_class` is arbitrary editor classes.
8. Attribute value shapes: `locationlist` and `embed`-list values arrive as comma-joined id strings in the raw attribute variable (subscribers `explode(',')`); some subscribers REPLACE the attribute variable by an object (CTA `image` becomes Content; `download` adds `content`; `teaser`/`hero` add `location`/`content.image`). A `richtext` attribute is DocBook XML; only subscribers that build `document*` variables can be rendered with `ibexa_richtext_to_html5`. `quick_image.quickstyle` is a multi-select, value arrives as a string like `img-fluid w-100`.
9. Helse design list excludes `base`/`creamy`; `FallbackLoader::MAP` sends `layouts/*` and `blocks/*` to the fallbacks, so a missing block can be shipped one view at a time without 500s. The `block.html.twig` fallback reads `block_name`.
10. `FallbackLoader` does not map `side_by_side`, `tabs`, `accordion`, `flipbox`, `reference`, `portal_widget`, `recommendation`, `block_teaser_image_wide`, `targeting`, `swiper`: they use the `any` fallback (a generic note) if ever rendered; relevant if a block view starts using them.
11. Cache: prototype subscribers add `relation-<id>` tags to the block response (AbstractBlockEvent `processResponse`); a Helse block template that renders referenced content should also emit `ibexa_http_cache_tag_relation_ids(content.id)` / `ibexa_http_cache_tag_relation_location_ids(...)` like the core block templates do.
12. Preview/live: the editor also loads the page via `?page_preview` params; `parameters.editorial_mode` is true there and `ParameterProvider` keeps invisible blocks.
13. Landing page full view (`full/landing_page.html.twig`) already has `h1.sr-only` and the empty-page state; the layout can skip adding its own h1. Headless `CollectionBlock` hero lead renders an `<h1>`: avoid a second h1.

### Representative stock layout (PP `layouts/split.html.twig`, 27 lines, verbatim)

```twig
<div class="landing-page__zones">
    <div class="container-fluid p-0">
        <div class="row no-gutters">
            <div class="col">
                <div class="landing-page__zone ez_zone--hero landing-page__zone--{{ zones[0].id }}" data-ibexa-zone-id="{{ zones[0].id }}">
                    {% if zones[0].blocks %}
                        {% include '@ibexadesign/zone/zone.html.twig' with {'blocks': zones[0].blocks} %}
                    {% endif %}
                </div>
            </div>
        </div>
    </div>
    <section class="ez_section">
        <div class="container">
            <div class="row">
                <div class="col-sm-6">
                    <div class="landing-page__zone ez_zone--left landing-page__zone--{{ zones[1].id }}" data-ibexa-zone-id="{{ zones[1].id }}">
                        {% if zones[1].blocks %}{% include '@ibexadesign/zone/zone.html.twig' with {'blocks': zones[1].blocks} %}{% endif %}
                    </div>
                </div>
                <div class="col-sm-6"> ...same with zones[2]... </div>
            </div>
        </div>
    </section>
</div>
```
and `zone/zone.html.twig` (the shared per-zone loop; Helse's `_fallback/layout.html.twig` inlines the same):
```twig
{% set locationId = parameters.location is not null ? parameters.location.id : contentInfo.mainLocationId %}
{% for block in blocks %}
    <div class="landing-page__block" data-ibexa-block-id="{{ block.id }}">
        {{ render_esi(controller('Ibexa\\Bundle\\FieldTypePage\\Controller\\BlockController::renderAction', {
            'locationId': locationId, 'contentId': contentInfo.id, 'blockId': block.id,
            'versionNo': versionInfo.versionNo, 'languageCode': field.languageCode })) }}
    </div>
{% endfor %}
```
(Note: stock layouts assume `zones[0..N]` exist and will error on a layout with fewer zones; guard with `is defined`/`zones|default([])` as Helse's fallback does.)

## 6. Existing Helse pieces to build on

`components/card` (variants default|wide|rail; accent; image/avatar; tags; footer_cta), `components/content_card` (content + kind -> card; used by card/, line/, widget/), `components/listing_grid` (1/2/3 cols with reveal), `components/section_heading` (eyebrow + serif title), `components/image` (variation helper, placeholder), `components/_macros` (`safe_href`, `link_attrs`, `file_size`, `field_text`, `prose`, ...), `_fallback/{layout,block,page,...}`, `full/landing_page.html.twig`, `card/*`, `embed/*`. Image variations in `config/packages/prototype_design_helse.yaml`: `helse_card` (960x720), `helse_hero` (2400x1200), `helse_portrait`, `helse_thumb`. Mappings with headless: collection hero = `card` variants (wide/rail) + a new hero lead template; targeting/schedule single = new "featured panel" (not a card variant); two-column collections = `listing_grid` columns 2; teaser grid/contentlist/schedule/tagged_content_list/catalog = `listing_grid` columns 3.

## 7. Not verified

- Customer portal siteaccess design for content 406 (`split` layout, blocks `user.profile`, richtext, embed).
- Contents of PP `blocks/user/profile.html.twig`, `blocks/video_2`, `blocks/image/quick_image`, `blocks/cta_*` markup beyond headless descriptions.
- Pre-render variable names for `collection` (taken from templates; no subscriber found in prototype-page) and for stock commerce/personalization blocks.
- Whether `tabcordion`, `hero`, `teaser_2`, `multiple_parent_content_list` (subscribers exist, `prototype-page/src/lib/Event/Subscriber/Block/`) are defined anywhere: they are NOT in the live 50-block config, so they are dead code on v6d.
- `teaser/default.html.twig` path `@ibexa/teaser/default.html.twig` in `prototype_creamy_views.yaml` looks like a typo (not resolved).
- I did not run any `bin/console` command (prod env spews deprecation noise); config came from yaml files plus the public REST config endpoint.
