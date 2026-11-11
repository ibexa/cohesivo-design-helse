# design-helse — Phase 3 handoff (for writing the Phase 4 plan)

Date: 2026-10-26 · Branch: `feat/phase-3-page-builder` (from `main` 78ba75b; 11 tasks, each reviewed; final whole-branch review pending)

## Read first
- Spec (binding): `docs/superpowers/specs/2026-10-23-design-helse-design.md`
- Phase 3 plan: `docs/superpowers/plans/2026-10-26-design-helse-phase-3-page-builder.md`; inventory: `docs/dev/phase-3-inventory.md`; Phase 2 handoff: `docs/superpowers/handoff/2026-10-26-phase-2-handoff.md`
- Coverage checklist for Phases 4–5: `docs/coverage-matrix.md` (regenerated in Task 11 with `helse:check:templates --siteaccess=en --report=docs/coverage-matrix.md`)
- Partner docs: `README.md` (status, gates, known limits), `src/bundle/Resources/views/themes/README.md` (new "Page Builder: layouts, blocks and aliases" section), `docs/dev-environment.md` (block showcase, e2e)
- SDD ledger with rulings R1–R9: `.superpowers/sdd/2026-10-26-design-helse-phase-3-page-builder/progress.md`
- Strings awaiting native review: `docs/translations-needing-review.md`

## What Phase 3 delivered
- **Plumbing (T1).** `blocks/_block.html.twig` wrapper (`block block--<type>`, escaped `block_class`, `block_style` only through `helse_block_style()`, the port of headless `parseBlockStyle`'s allow-list); the nine bundle blocks and the `default` layout repointed in `config/dist/design_helse.yaml`; `FallbackLoader::VIEW_TYPE_ALIASES`/`PATH_ALIASES` draw the block-only view types with `card/*` and `embed/*`; gate status `alias`.
- **Layouts (T2).** All 11 front-end layouts through `layouts/_zone.html.twig` (editor hooks, ESI render call, empty zones droppable in the editor and absent live, zones by position); presentations band / band-wide / full / hero / muted; real columns from 64rem for sidebar, split and three-way (a new design: headless stacks every zone).
- **Blocks (T3–T10).** Double headline, rich text, code (escaped, copy button), RSS; collection (hero and two columns), targeting, scheduler; teaser (grid, full width), content list, tagged content list, embed, banner; five call-to-action views, download; image, video, prototype video, gallery; carousel (WAI-ARIA, no-JS scroll-snap, reduced motion); the two matrix blocks; form, user profile, SeenThis, Qualifio. `helse_content_from_id()` / `helse_locations_from_ids()` leave out deleted, hidden and unreadable references (R2, R3). `PrivateUserBlockSubscriber` makes `user` block responses private (R7).
- **Task 11.** Block showcase migration (dev data); home `main` parity; showcase in smoke and a11y; `fallbackExemptions` reduced to commerce; styleguide Page Builder section; DistConfigTest asserts every repoint is shipped (the `PENDING` list is gone); coverage matrix regenerated; scoped Phase 3 gate green.

## Fixed along the way (Task 11, found on the showcase and by the e2e checks)
- **Featured panel in a layout column** (targeting / single-item scheduler): in a split column the side-by-side panel left ~250px for an h2 title, which overflowed and was clipped ("A Commitment to a Sustainable Future"). Column zones are now size containers (`landing-column`), and the panel stacks below 48rem of column width. The home page (full width) keeps the side-by-side panel.
- **Double headline title** was the sans body face; headless renders it with `Heading` (serif, semibold). Fixed; it was part of the home `main` diff.
- **Code block copy button** failed axe colour contrast (serious) in light: `--muted-foreground` on `--surface-muted`. Headless has the same; Helse gives the button the `--surface` ground (a knowing difference, commented).
- **RSS block data shape.** Core's `RssBlockListener` builds arrays from ezcFeed items (`title`, `description`, `links`), not Laminas entries; it passes no date. The template's dead `dateModified` branch and wrong comment were removed and the test uses the real shape.
- **Carousel shell** extracted to `components/carousel.html.twig` (used by the block and the styleguide's static sample; block tests unchanged and green).
- **Gate.** Dashboard *layouts* are now left out of the collector like dashboard blocks were (back office only; the plan's `--except='dashboard*'` never matched `layout.dashboard_*` sources); the upstream `content_view.teaser.default` typo is classified `library` through `CheckTemplatesCommand::UPSTREAM_DEFECTS` (source and template must both match; Ruling R4). Tests added for both.
- **e2e.** Parity hides the home page's Product collection block in both apps (see below); smoke crawls the Twig-only pages first and reports, without failing, a 404 that only a language switcher links to (upstream finding 1); 404s are partitioned after the queue drains (`partitionNotFound`), so a URL that any crawled page links to outside a switcher fails whatever the crawl order (unit test pinned, fix round 1); the a11y SeenThis exclusion now targets Helse's player frame (`.seenthis__frame`) instead of the stock class that no longer exists.

## Showcase verification (things earlier tasks could only unit-test)
Showcase: content **480**, location **481**, `/en/forms/helse-block-showcase` (under the Forms folder; under the root, `base_menu` would have listed it). 29 blocks, HTTP 200, no `data-fallback-template` marker. Header parity after the migration: 0.0000 on all 56 header comparisons, identical to the baseline taken before it.
- **`video` block**: the field identifier `Video` is right (v6d content type `video`, binary file field `Video`). `prototype_get_binary_download_url_by_content` gives `/en/content/download/486/Video/landscape.webm`: 200 `video/webm`, `Accept-Ranges: bytes`, and a `Range: bytes=0-1023` request answers 206 with `Content-Range`. In Chrome the player reached `readyState` 4, duration 4 s, no media error.
- **Gallery visibility**: the showcase gallery folder holds three images and one hidden image (location hidden); the block rendered exactly the three visible ones (alt texts checked, cache tags r482–r484, no r485), all three loaded (naturalWidth 960) after scrolling.
- **RSS with a real feed** (`https://github.com/ibexa/core/releases.atom`, limit 3): the heading is the feed title, three linked items (`v5.0.10`, `v4.6.32`, `v5.0.9`). The feed objects are ezcFeed-derived arrays, not Laminas entries (fixed above).
- **`ibexa_path(Content)` in the internal CTA**: content 360 → `/en/about-us/our-mission`, content 366 → `/en/about-us/message-from-ceo`.
- **Carousel in Chrome**: controls revealed (`hidden` removed), track `scroll-snap-type: x mandatory`, `overflow-x: auto`; Next scrolled one slide (0 → 1360px) and moved `aria-current` to dot 2; dot 4 scrolled to 4080px and took `aria-current`; no console errors; no horizontal page overflow at 390px.
- **`user` block private**: the block is not allowed on `landing_page` (only `customer_portal_page`), so it is not on the showcase. Checked on the customer portal home (content 406, block 32) by rendering `BlockController::renderAction` on the prod kernel: `Cache-Control: max-age=0, must-revalidate, private`; a banner block from the showcase for comparison: `public, s-maxage=86400`. On v6d there is no ESI-capable cache in front, so `render_esi` renders inline and the *page* keeps its own public headers (see Known limits in the README).
- **Not placed**: `qualifio` (Engage not configured on v6d: the connector's subscriber throws a missing-configuration exception before any template runs).

## State on the dev instance (v6d)
- http://127.0.0.1:8000, `APP_ENV=prod` → `php bin/console cache:clear --env=prod`; block definitions also need `cache:pool:clear cache.tagaware.filesystem cache.app --env=prod`. Bundle assets rebuilt with `configName=ibexa yarn ibexa:dev` after the Task 11 SCSS changes.
- Showcase migration copied to `src/Migrations/Ibexa/migrations/helse_block_showcase.yaml` and executed (content 480–486). Undo: delete content 480. The migration had to run with `DATABASE_URL` overridden on the command line (`serverVersion=mariadb-10.11.0`): `.env.local` says `serverVersion=8` while the server is MariaDB 13, and the migrations metadata check fails on that. `--disable-locking` because the first failed run left the lock. No instance file was changed for it.
- `public/variables.scss` is the Helse file after the teal a11y run (identical to `docs/dev/helse-variables.scss`).
- Headless app started for the e2e run with `CMS_BASE_URL=http://127.0.0.1:8000 NEXT_PUBLIC_PB_ORIGIN=http://127.0.0.1:8000 npm run dev` (port 5173); left running for the controller to stop.

## Upstream findings (prototype packages, connectors, instance data)
1. **Language switcher links (prototype-base `LanguageSwitcherExtension`).** Each entry's `uri` is `'/' . siteAccessName . requestedUriString`: the current path with the prefix swapped, not the item's alias in the other language. On a translated alias (`/fr/about-us/nos-mission`) the EN and DE links 404. Found by the smoke crawl in Task 11 (the crawl reaches that page now). Fix upstream with Cohesivo's translation-aware route (`ibexa_route(params: {language: …})`) or in Helse's header when navigation is next touched; until then smoke reports such switcher-only 404s without failing.
2. **`content_view.teaser.default` (prototype-design-creamy `prototype_creamy_views.yaml`)** points at `@ibexa/teaser/default.html.twig`: not the design namespace, and no bundle has it. Nothing a Helse page renders asks for it. Classified `library` in the gate (Ruling R4).
3. **Banner block (fieldtype-page `BannerBlockListener`)** `loadContent()` throws for deleted or forbidden content before the template runs, so Helse cannot leave the block out gracefully. (Task 5)
4. **`user` profile block (prototype-page stock `blocks/user/profile`)** renders user data in a block fragment that fieldtype-page's `SetCacheHeadersResponseSubscriber` makes public (`Vary` by user-context hash = role set). Helse's `PrivateUserBlockSubscriber` fixes it for Helse sites; the stock design has the leak. (Task 10, Ruling R7)
5. **Qualifio block (connector-qualifio)**: with Engage unconfigured the block subscriber throws (`getChannel()`), so a page carrying the block cannot render it at all.
6. **v6d `DATABASE_URL`** names MySQL 8 for a MariaDB 13 server; `ibexa:migrations:migrate` refuses to run (metadata storage "not up to date").
7. **Gallery listener** searches content with `Subtree` + `Visibility::VISIBLE`; with the showcase data the hidden image was correctly left out. Not checked: an image whose only location in the gallery is hidden but which has another visible location elsewhere (a content-level visibility criterion would let it through).
8. Still open from Phase 2: anonymous `base.search` redirect to login (prototype-base access check); `line/pdf` matcher and `card.default` merge order (prototype-design-base); Form Builder data and SEO default description on v6d; image asset 157 without a file; `templates/themes/helse_commerce/` must exist; Phase 1 items (`socialLinks` TypeError, project-information provider, Instagram link, prototype-page → prototype-design-base dependency). Headless still has no factbox renderer and no Careers/Stores/Leadership views, and cannot reach the Forms folder.

## Rows still missing (coverage matrix, `--siteaccess=en`, Task 11)
Totals: helse 131 · stock 23 · bundle 3 · library 10 · alias 47 · missing 10. The full run exits 1 on these (expected); the scoped Phase 3 gate exits 0.
- **Phase 4 — commerce.** `content_view.{card,line,embed,widget}.product` and `.product_storefront` (8 missing; their block-only views `carousel/postcard/recommendation/card_tall/card_dark/…` product rows are `alias` and will follow `card/product` once it exists). Commerce blocks keep their stock templates (`stock`): `product_collection`, `catalog`, `product_embed`; personalization blocks `bestsellers`, `dynamic_targeting`, `last_purchased`, `last_viewed`, `recently_added` (`stock`) and `personalized` (`bundle`, `@IbexaPersonalization`); `orders`, `sales_rep`.
- **Phase 4/5 — security and user settings.** `security.login_template` (`bundle` on macOS through a case-insensitive match), `user_settings.templates.list` (`bundle`, `@IbexaUser`), `user_registration.templates.form`, `user_change_password.templates.form` (missing).
- **Kept.** `library`: field template libraries, the three kept defaults, Form Builder's back-office content name, the upstream teaser typo. `stock`: other bundles' field templates, `richtext.custom_tag.seenthis`.

## What Phase 4 needs
- Product views (`card/line/embed/widget` product) and product cards; then restyle or replace the commerce blocks (`product_collection` first: the home page's block is hidden in parity until then — un-hide it in `parity.spec.mjs` KNOWN_DIFFERENCES, both apps) and the personalization blocks.
- **Block cards vs headless `ResolvedContentCard`** (the remaining home `main` diff, limit raised to 0.16 with the measured cause in `pages.mjs`): blocks render references through Helse's content-type card mapping (short name, byline or store address), headless through `ResolvedContentCard` (full name, date, "Explore" button). A `resolved` mode of `components/content_card` for block contexts would bring the home page close to 0.03.
- `fallbackExemptions` (smoke) is commerce only: shrink it to nothing as product views land.
- Language switcher (upstream 1) if navigation is touched.

## Step 5 verification (Task 11)

Run on 2026-10-26 after the last change; v6d at http://127.0.0.1:8000 (prod), headless at http://localhost:5173.

**`vendor/bin/phpunit`** (exit 0)
```
Time: 00:01.279, Memory: 64.00 MB

OK (958 tests, 3971 assertions)
```

**`npm test`** (exit 0)
```
ℹ tests 149
ℹ suites 0
ℹ pass 149
ℹ fail 0
ℹ cancelled 0
ℹ skipped 0
ℹ todo 0
ℹ duration_ms 2969.426416
```

**`npm run lint:scss`** (exit 0, no findings)
```

> lint:scss
> stylelint "src/**/*.scss"
```

**v6d `php bin/console helse:check:translations --env=prod`** (exit 0; the three unused-key warnings are the pre-existing false positives listed in the backlog)
```

Helse translations
==================

 290 keys used in templates, 341 keys in en, 10 locales

 [WARNING] Keys in en that no template uses:

           field.imageUnavailable

           empty.blogPosts

           count.postsNewest

 [OK] Every key exists in all locales.
```

**v6d `php bin/console helse:lint:raw-text --env=prod`** (exit 0)
```

Helse raw text
==============

 [OK] No literal UI text in 199 templates.
```

**v6d scoped `helse:check:templates`** (exit 0). Command:
`php bin/console helse:check:templates --siteaccess=en --only=content_view,block,layout,field_templates,richtext --except='*product*,*catalog*,*personaliz*,dashboard*,*orders*,*sales_rep*'`.
Every other row is `helse` (every block view and every layout); the non-`helse` rows (all 35 block-only view type rows are `alias`) and the summary:
```
  block.bestsellers.default                                        @ibexadesign/personalization/page_builder/blocks/bestsellers.html.twig                 stock
  block.dynamic_targeting.default                                  @ibexadesign/personalization/page_builder/blocks/dynamic_targeting.html.twig           stock
  block.last_purchased.default                                     @ibexadesign/personalization/page_builder/blocks/last_purchased.html.twig              stock
  block.last_viewed.default                                        @ibexadesign/personalization/page_builder/blocks/last_viewed.html.twig                 stock
  block.recently_added.default                                     @ibexadesign/personalization/page_builder/blocks/recently_added.html.twig              stock
  content_view.accordion.article                                   @ibexadesign/accordion/article.html.twig                                               alias     @ibexadesign/card/article.html.twig
  content_view.block_teaser_image_wide.image                       @ibexadesign/teaser/image/wide.html.twig                                               alias     @ibexadesign/embed/image.html.twig
  content_view.card_dark.article                                   @ibexadesign/card_dark/article.html.twig                                               alias     @ibexadesign/card/article.html.twig
  content_view.card_dark.blog_post                                 @ibexadesign/card_dark/blog_post.html.twig                                             alias     @ibexadesign/card/blog_post.html.twig
  content_view.card_tall.article                                   @ibexadesign/card_tall/article.html.twig                                               alias     @ibexadesign/card/article.html.twig
  content_view.card_tall.blog_post                                 @ibexadesign/card_tall/blog_post.html.twig                                             alias     @ibexadesign/card/blog_post.html.twig
  content_view.carousel.article                                    @ibexadesign/carousel/article.html.twig                                                alias     @ibexadesign/card/article.html.twig
  content_view.carousel.blog_post                                  @ibexadesign/carousel/blog_post.html.twig                                              alias     @ibexadesign/card/blog_post.html.twig
  content_view.carousel.default                                    @ibexadesign/carousel/default.html.twig                                                alias     @ibexadesign/card/default.html.twig
  content_view.carousel.form                                       @ibexadesign/carousel/form.html.twig                                                   alias     @ibexadesign/card/default.html.twig
  content_view.carousel.image                                      @ibexadesign/carousel/image.html.twig                                                  alias     @ibexadesign/card/default.html.twig
  content_view.collection.default                                  @ibexadesign/collection/default.html.twig                                              alias     @ibexadesign/card/default.html.twig
  content_view.ezplatform_form_builder_content_name.content_name   @ibexadesign/content/content_name.html.twig                                            library
  content_view.flipbox.article                                     @ibexadesign/flipbox/article.html.twig                                                 alias     @ibexadesign/card/article.html.twig
  content_view.flipbox.folder                                      @ibexadesign/flipbox/folder.html.twig                                                  alias     @ibexadesign/card/folder.html.twig
  content_view.gallery.default                                     @ibexadesign/gallery/default.html.twig                                                 alias     @ibexadesign/card/default.html.twig
  content_view.postcard.default                                    @ibexadesign/postcard/content.html.twig                                                alias     @ibexadesign/card/default.html.twig
  content_view.recommendation.blog_post                            @ibexadesign/recommendation/blog_post.html.twig                                        alias     @ibexadesign/card/blog_post.html.twig
  content_view.reference.folder                                    @ibexadesign/reference/folder.html.twig                                                alias     @ibexadesign/card/folder.html.twig
  content_view.side_by_side.article                                @ibexadesign/side_by_side/article.html.twig                                            alias     @ibexadesign/card/article.html.twig
  content_view.side_by_side.form                                   @ibexadesign/side_by_side/form.html.twig                                               alias     @ibexadesign/card/default.html.twig
  content_view.side_by_side.image                                  @ibexadesign/side_by_side/image.html.twig                                              alias     @ibexadesign/card/default.html.twig
  content_view.swiper.article                                      @ibexadesign/swiper/article.html.twig                                                  alias     @ibexadesign/card/article.html.twig
  content_view.swiper.blog_post                                    @ibexadesign/swiper/blog_post.html.twig                                                alias     @ibexadesign/card/blog_post.html.twig
  content_view.swiper.default                                      @ibexadesign/swiper/default.html.twig                                                  alias     @ibexadesign/card/default.html.twig
  content_view.swiper.job_post                                     @ibexadesign/swiper/job_post.html.twig                                                 alias     @ibexadesign/card/job_post.html.twig
  content_view.swiper.news                                         @ibexadesign/swiper/news.html.twig                                                     alias     @ibexadesign/card/news.html.twig
  content_view.swiper.person                                       @ibexadesign/swiper/person.html.twig                                                   alias     @ibexadesign/card/person.html.twig
  content_view.tabs.article                                        @ibexadesign/tabs/article.html.twig                                                    alias     @ibexadesign/card/article.html.twig
  content_view.targeting.article                                   @ibexadesign/targeting/article.html.twig                                               alias     @ibexadesign/card/article.html.twig
  content_view.targeting.blog_post                                 @ibexadesign/targeting/blog_post.html.twig                                             alias     @ibexadesign/card/blog_post.html.twig
  content_view.targeting.default                                   @ibexadesign/targeting/default.html.twig                                               alias     @ibexadesign/card/default.html.twig
  content_view.targeting.form                                      @ibexadesign/targeting/form.html.twig                                                  alias     @ibexadesign/card/default.html.twig
  content_view.targeting.news                                      @ibexadesign/targeting/news.html.twig                                                  alias     @ibexadesign/card/news.html.twig
  content_view.targeting.qualifio_campaign                         @ibexadesign/targeting/qualifio_campaign.html.twig                                     alias     @ibexadesign/card/default.html.twig
  content_view.targeting.store                                     @ibexadesign/targeting/store.html.twig                                                 alias     @ibexadesign/card/store.html.twig
  content_view.teaser.default                                      @ibexa/teaser/default.html.twig                                                        library
  field_templates.0                                                @ibexadesign/content_fields.html.twig                                                  library
  field_templates.1                                                @ibexadesign/address/field_type/content_fields.html.twig                               stock
  field_templates.10                                               @IbexaFieldTypeQuery/fieldtype/field_view.html.twig                                    library
  field_templates.11                                               @ibexadesign/matrix_fieldtype/content_fields.html.twig                                 stock
  field_templates.12                                               @IbexaFieldTypeRichText/RichText/content_fields.html.twig                              library
  field_templates.13                                               @IbexaHttpCache/fields/content_fields.html.twig                                        library
  field_templates.3                                                @IbexaFieldTypePage/fields/ibexa_landing_page.html.twig                                library
  field_templates.4                                                @ibexadesign/ibexa/taxonomy/fieldtypes.html.twig                                       stock
  field_templates.5                                                @ibexadesign/product_catalog/field_type/product.html.twig                              stock
  field_templates.6                                                @ibexadesign/product_catalog/field_type/customer_group.html.twig                       stock
  field_templates.7                                                @ibexadesign/measurement/field_type/content_fields.html.twig                           stock
  field_templates.8                                                @ibexadesign/ibexa/seo/field_type/content_fields.html.twig                             stock
  field_templates.9                                                @ibexadesign/ui/field_type/preview/ezdam.html.twig                                     stock
  richtext.custom_tag.seenthis                                     @ibexadesign/field_type/ezrichtext/custom_tags/seenthis.html.twig                      stock

helse: 125, stock: 14, bundle: 0, library: 7, alias: 35, missing: 0
```

**`HELSE_V6D_DIR=/Users/kamil/Work/PoC/v6d npm run test:e2e`** (exit 0; the teal run restored `public/variables.scss`). Skipped tests, the smoke lines and the summary:
```
  -   53 [parity] › tests/e2e/parity.spec.mjs:140:13 › form 390x844 light
  -   54 [parity] › tests/e2e/parity.spec.mjs:140:13 › form 390x844 dark
  -   55 [parity] › tests/e2e/parity.spec.mjs:140:13 › form 1440x900 light
  -   56 [parity] › tests/e2e/parity.spec.mjs:140:13 › form 1440x900 dark
  -   57 [parity] › tests/e2e/parity.spec.mjs:140:13 › search 390x844 light
  -   58 [parity] › tests/e2e/parity.spec.mjs:140:13 › search 390x844 dark
  -   59 [parity] › tests/e2e/parity.spec.mjs:140:13 › search 1440x900 light
  -   60 [parity] › tests/e2e/parity.spec.mjs:140:13 › search 1440x900 dark
  -   80 [a11y] › tests/e2e/a11y.spec.mjs:69:9 › search-results light has no serious or critical violations
  -   81 [a11y] › tests/e2e/a11y.spec.mjs:69:9 › search-results dark has no serious or critical violations
[smoke] upstream language switcher 404s (not failed):
  http://127.0.0.1:8000/en/about-us/nos-mission (language switcher of http://127.0.0.1:8000/fr/about-us/nos-mission)
  http://127.0.0.1:8000/de/about-us/nos-mission (language switcher of http://127.0.0.1:8000/fr/about-us/nos-mission)
[smoke] crawled 200 URLs (286 discovered) from 3 siteaccess homes
  -   96 [a11y-teal] › tests/e2e/a11y.spec.mjs:92:13 › teal palette @teal › search-results light (teal) has no serious or critical violations @teal
  -   97 [a11y-teal] › tests/e2e/a11y.spec.mjs:92:13 › teal palette @teal › search-results dark (teal) has no serious or critical violations @teal

  12 skipped
  93 passed (2.4m)
```
Per project: parity 56 passed / 8 skipped (form, search), smoke 3 (4 after fix round 1, which added the order-independence unit test; smoke re-run: 4 passed), nojs 6, a11y 14 / 2 skipped (search results), a11y-teal 14 / 2 skipped.

Largest diff ratio per page and region over the four viewport × theme runs (thresholds: header/footer 0.02, main 0.03 unless `pages.mjs` says otherwise):

| page | header | footer | main |
|---|---|---|---|
| about-us | 0.0000 | 0.0140 | 0.4221 (limit 0.45) |
| article | 0.0000 | 0.0000 | 0.0011 |
| blog | 0.0000 | 0.0000 | 0.0057 |
| blog-post | 0.0000 | 0.0092 | 0.1943 (limit 0.21) |
| careers | 0.0000 | 0.0024 | 0.2943 (limit 0.31) |
| home | 0.0000 | 0.0004 | 0.1480 (limit 0.16, block cards; product collection hidden) |
| job-post | 0.0000 | 0.0000 | 0.0111 |
| news | 0.0000 | 0.0000 | 0.0028 |
| news-article | 0.0000 | 0.0000 | 0.0071 |
| not-found | 0.0000 | 0.0000 | 0.0009 |
| person | 0.0000 | 0.0000 | 0.0012 |
| store | 0.0000 | 0.0000 | 0.0249 |
| stores | 0.0000 | 0.0000 | 0.0011 |
| team | 0.0000 | 0.0000 | 0.0015 |

How the home threshold was reached: with the Product collection block only masked (painted over, layout kept) the home `main` measured 0.41–0.47, because the stock block is much shorter than headless's product grid and everything below shifted; hiding it in both apps brought it to 0.125–0.148, the remainder being the block-card difference above.

## Phase 3 backlog (every `minor (deferred)` from the SDD ledger, grouped)

### Plumbing, gate and tests
- ~~DistConfigTest `PENDING`/`BLOCK_REPOINTS` untyped consts~~ — typed in Task 11 (and `PENDING` removed: the test now asserts every repointed template is shipped). (T1)
- Aliased view types are no longer in `FallbackLoader::MAP`: if an alias target is missing, the name falls to the `any` fallback instead of the card placeholder. (T1)
- `_block.html.twig` `block_type|default('generic')` untested. (T1)
- No RED run recorded in Tasks 1 and 2; ~~coverage matrix not regenerated~~ — regenerated in Task 11. (T1, T2)
- `testEveryInventoryLayoutHasATemplate` only proves the ids are mentioned. (T2)
- `CollectionBlocksTest` stubs the drop logic; no template-level test wiring the real extension with a throwing LocationService. (T4)
- `<img>` absence checks in the CTA tests are string-based. (T6)
- No tests for a hidden `image_row_2` or an unsafe `text_free_row3` in the matrix block. (T9)
- No tests for carousel `aria-live` switching or focusout outside (scroll sync is covered since the final wave). (T8)

### Layouts and spacing
- `_landing.scss` repeats the 4/5/7rem padding ladder for `.landing__zone` and `.landing__band`. (T2)
- `_zone` `container_class` hash lookup (null for hero/column) needs a comment. (T2)
- The Light page (417) is outside the Helse siteaccess tree and was never HTTP-checked. (T2)

### Cache tags
Verified against v6d vendor (`fieldtype-page` `TagBlockResponseSubscriber::addTags`, `CollectRelationsSubscriber` and the `relation.yaml` extractors; `http-cache` `AbstractSubscriber::getContentTags` and the Hide/Reveal subscribers): core already tags every block response with `r<contentId>` for each `embed`, `embedvideo` and `locationlist` attribute (and rich text links), whether or not the item resolved when rendering, and http-cache purges `r<id>` when that content is hidden, revealed or changed. So un-hiding a referenced item does purge the block; the earlier "tags only for resolved references" worry does not apply. The template-level tag calls (`ibexa_http_cache_tag_relation_*`) are a harmless duplicate of that.

What core does not cover, and Helse shares with the stock blocks, are the query-driven cases, where the block shows items it did not reference by id:
- a new child published under a location a content list reads (the list tags its items, not the parent location);
- new items matching a tag in a tagged list or gallery;
- hiding or un-hiding an ancestor of a referenced location.

Those wait for the TTL (or a manual purge), exactly as they do with the core block templates.
- Prototype video resolves and tags the poster thumbnail even for YouTube sources. (T7)

### Blocks
- Code block: the copy label swap is not announced (`aria-live`); the focusable scroll container has no accessible name; `id="code-<block_id>"` could collide if a block rendered twice; literal monospace stack (no `--font-mono` token). (T3)
- `content_card` `kind` content-type list duplicates the `card/*` mapping (drift risk); see also "Block cards vs ResolvedContentCard" above. (T4)
- `hero_collection` always loads its lead image eagerly. (T4)
- Teaser full width: the eyebrow is the raw content type name, not `content_card`'s translated `eyebrow.*` keys. (T5)
- Visibility check duplicated in `contentFromId`/`locationsFromIds` (extract `isVisible`). (T5)
- `.teaser-row:hover` uses raw `--brand-300` (no dark remap). (T5)
- CTA label fallback expression repeated across five views (small macro). (T6)
- Gallery: the `is_int` guard silently falls back to masonry for non-int dimensions. (T7)
- Video block hard-codes the `['Video', 'video']` field names — verified correct on v6d in Task 11, still not configurable. (T7)
- Carousel: the focus flag sticks after a mouse click and a touch `mouseenter` may pause forever; reduced motion is read once and the timer runs off-screen; the focusable track has no role/name. (T8)
- Matrix passes an unused `matrix__prose` modifier; `_matrix.scss` header names the block, not the template file. (T9)
- SeenThis emits the player `<script>` once per block (duplicate loads; stock does the same). (T10)
- `user/profile` reads `ibexa_current_user()` without a null guard. (T10)

## How Phase 3 was run (reuse for Phase 4)
Same as Phase 2: superpowers:writing-plans → superpowers:subagent-driven-development with the SDD ledger (`.superpowers/sdd/<plan>/progress.md`), a pre-flight scan of task pairs, one implementer per task (sonnet for template tasks, opus for the integration task), a task review after each, fix rounds, controller rulings with a "cost if wrong" (R1–R9 this phase), deferred minors collected per task (above). Briefs carried the global constraints of Phases 1–3, Ruling R1 (no raw UI text, keys in all 10 catalogues), the v6d rules, `git -C <repo>`, Playwright `channel: 'chrome'`, headless as the visual truth.
