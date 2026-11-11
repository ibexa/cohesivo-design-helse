# design-helse — Phase 2 handoff (for writing the Phase 3 plan)

Date: 2026-10-26 · Branch: `feat/phase-2-content` (from `main` c093efe; 18 tasks, each reviewed; final whole-branch review pending)

## Read first
- Spec (binding): `docs/superpowers/specs/2026-10-23-design-helse-design.md`
- Phase 2 plan: `docs/superpowers/plans/2026-10-23-design-helse-phase-2-content.md`; Phase 1 handoff: `docs/superpowers/handoff/2026-10-23-phase-1-handoff.md`
- Coverage checklist for Phases 3–4: `docs/coverage-matrix.md` (regenerated in Task 18; regenerate with `helse:check:templates --report`)
- Partner docs: `README.md` (shipped configuration, search, forms, error pages, known limits), `src/bundle/Resources/views/themes/README.md` (view type → card variant map, remote-ID folder views), `src/bundle/Resources/public/README.md` (JS modules), `docs/dev-environment.md`
- Strings awaiting native review: `docs/translations-needing-review.md`
- e2e page list, per-page thresholds and their causes: `tests/e2e/pages.mjs`

## What Phase 2 delivered
- **Gates.** `helse:check:templates` collects `field_templates`, `content_view_defaults` and rich text custom tags/styles; new non-failing status `library` (other bundles' field template libraries, and the `text_linked`, `asset_image`, `content_query_field` defaults kept on purpose); `--only` matches whole dotted segments (`content_view.card` ≠ `card_dark`). `helse:check:translations` sees keys passed as parameters.
- **Head.** Page title and description fallbacks (`layout/meta.html.twig`, optional `page_title`), optional `ibexa_seo` meta (the editor's SEO description wins; one description tag).
- **JS.** Idempotent `init(root)` for every module; `reveal` (IntersectionObserver 0.12 / −8 %, stagger), `accordion`, `form-validation`, `form-redirect`, `search-overlay`.
- **Components.** Card shell (`components/card`, variants default / wide / rail, person `contact`), `content_card` (content → card mapping), `image`, `listing_grid`, `section_heading`, `meta_row`, `tag_list`, `empty_state`, `pagination`, `qualifio_frame`, `_macros` (readers, `safe_href`, `file_size`, `link_attrs`).
- **Field renderers** (`fields/content_fields.html.twig`, priority 100) for every core field type, empty states, relations through card views (hidden/forbidden targets left out).
- **Views.** card/line/widget/embed/embed_inline for article, blog_post, news, person, job_post, store, pdf, author, qualifio_campaign, folder and a default; full views for article (+ image variations), blog_post, news, folder, careers, leadership (Our team), stores, blog index, landing page shell, person, job_post, store, faq, faq_topic, form, qualifio_campaign, default; `content_view_defaults` send unmatched types to Helse defaults.
- **Rich text.** Custom tags (factbox, call_to_action, card, row, ezyoutube, eztwitter, ezfacebook, qualifio), the ten custom styles, embeds (card, pdf file row, image, form, audio, chart, inline) and the four `*_denied` templates.
- **Form Builder** through the Helse form theme by template name (no config); native POST, server errors inline, client validation in the same markup; success/redirect pages, fragments when embedded.
- **Search page** (`full/search.html.twig` for `base.search`, grouped per page) and the **⌘K overlay** with the anonymous `helse.search_suggest` JSON endpoint.
- **Error pages** `exceptions/404`, `403`, `general` (prod only, via prototype-base's ExceptionSubscriber).
- **Config** in `config/dist/design_helse.yaml` → `config/packages/prototype_design_helse.yaml` (site_group): image variations, field templates, `content_view_defaults`, `*_denied` embeds, `helse_faq_topic` full, `helse_store`/`helse_pdf` widgets, `helse_news`/`helse_person` cards.
- **Styleguide** sections: cards, field renderers, rich text (every tag and style), embeds, FAQ, form controls and errors, open search overlay, error page.
- **e2e.** Parity compares 16 pages (14 run, 2 skipped with reasons), `main` on all but home; smoke fails on Phase 2 fallbacks inside `<main>`; nojs covers FAQ, forms, search link, reveal; a11y covers article, contact form, 404, styleguide with the overlay open, light/dark and teal.

## Task 18 fixes found by the new e2e checks
- Editorial body (article, blog post, news) used `max-width: none` on `.prose`; headless keeps 68ch (its unlayered `.prose` outranks `max-w-none`). Job and person bodies centre the 68ch measure (`prose--centred`).
- Empty `editorial__tags` wrapper on every article/blog post/news/person: an assignment field with no entries is not "empty" to Cohesivo but renders nothing; the wrapper now depends on the rendered output (test added).
- Root breadcrumb read "Helse Corp." (root content name); headless labels it `nav.home`.
- News and person cards on v6d were the generic `card/default`: prototype-design-base's match-all `card.default` merges before prototype-page's `card.news`/`card.person`. Added `helse_news`/`helse_person` card rules (DistConfigTest).
- Folder listing header: `eyebrow.section` kicker when the folder has no own `short_name` (headless FolderView; also for stores and Our team, which headless renders with FolderView); eyebrow → title gap 12px (headless `Heading` `gap-3`); listing band `sm:py-20`.
- Person card meta: role and e-mail on two lines with a mail glyph (headless PersonCard); person hero lead at `--text-lead`.
- Job post: byline `mt-6` and body `py-12/16` (headless JobPostView).
- Error page section padding `py-16 / sm:py-20 / lg:py-28` (headless `Section`).
- Unavailable-embed note margins follow the prose rhythm; lists inside `.not-prose` (a card's tag list in an embed) no longer get prose bullets.
- Blog index cards sit on the page background with no top border (headless BlogFolderView), not on the muted FolderView band.
- Accessibility (axe on the new styleguide sections): the PDF embed row lost its `aria-label` (it did not contain the visible text, WCAG 2.5.3) and its Download pill is no longer hidden from assistive tech, at `--brand-on-tint`; `.field-empty` uses `--muted-foreground` (headless ink-400 is 2.6:1); the rich text card's CTA uses `--brand-on-tint` on the tinted surfaces (headless `text-primary` is under 4.5:1). These three knowingly differ from headless.
- Parity harness: `settle()` waited forever for a lazy image inside `display: none` (the blog index's compact lead card on wide screens), so the blog index had never been compared; it now waits for rendered images only.

## State on the dev instance (v6d)
- http://127.0.0.1:8000, `APP_ENV=prod` → `php bin/console cache:clear --env=prod`; `debug:config` only with `--env=dev`. Bundle assets: `configName=ibexa yarn ibexa:dev`.
- `config/packages/prototype_design_helse.yaml` refreshed from `config/dist/design_helse.yaml` in Task 18 (`/bin/cp -f`); `config/routes/prototype_design_helse.yaml` from Task 16.
- `templates/themes/helse_commerce/` must exist (empty is fine) — see upstream findings.
- Form submissions: Task 14 created and deleted ids 1–6; Task 18 created and deleted ids 7–8 (an empty Contact Us submission is valid — the form has no required field). `ibexa_form_submission` is empty.
- Headless app for parity: `cd <headless-dir>/frontend && CMS_BASE_URL=http://127.0.0.1:8000 NEXT_PUBLIC_PB_ORIGIN=http://127.0.0.1:8000 npm run dev` (port 5173). Task 18 started and stopped it; v6d was already running and was left running.

## Upstream findings (prototype packages, instance data)
1. **Search access check (prototype-base).** `SearchController` (route `base.search`) extends `Ibexa\Contracts\AdminUi\Controller\Controller`, whose `performAccessCheck()` demands `IS_AUTHENTICATED_REMEMBERED`; anonymous `/en/search` redirects to `/en/login`. Fix: override `performAccessCheck()` as a no-op or extend `AbstractController`. Until then the search page, the overlay's "View all" link and the no-JS search link only work logged in; the search parity and a11y entries are skipped (kept in `pages.mjs`). Details: `docs/dev-environment.md`.
2. **`line/pdf` matcher (prototype-design-base views).** `content_view.line.pdf` points at `@ibexadesign/line/pdf.html.twig` but matches `Identifier\ContentType: [ line ]` instead of `[ pdf ]` (`prototype_design_views.yaml`, line ~202 on v6d), so a real pdf item never gets its line view (it falls to `content_view_defaults.line` → Helse's `line/default`). Helse ships `line/pdf.html.twig` for when the matcher is fixed. Same file, related: the match-all `card.default` (prototype-design-base) is merged before prototype-page's `card.news`, `card.person`, `card.job_offer`, `card.homepage`, `card.pressrelease`, which therefore never match (Cohesivo takes the first matching rule); Helse adds `helse_news`/`helse_person` (job_offer, homepage, pressrelease have no Helse card and keep the default card). No `widget` rule for `store`/`pdf` and no `full` rule for `faq_topic` either (Helse adds `helse_*` rules). Check the merged order with `debug:config ibexa system.site_group.content_view --env=dev` whenever a prototype rule seems ignored.
3. **v6d Form Builder data.** Contact Us and Apply to a job text fields carry `min_length 0` / `max_length 0` validators, which Form Builder turns into "exactly 0 characters": any Name submission fails server-side. E-mail fields have no e-mail validator on the server. Contact Us has no required field (an empty submission is stored).
4. **v6d SEO default description.** With an empty SEO field the instance's SEO default renders `Website section about " - ".` and wins over the intro fallback (instance SEO config, not Helse).
5. **Image asset 157** (`luke-chesser-rCOWMC8qf8A-unsplash.jpg`) has an image field without a file (`id`, `uri`, `width` null). Blog post 369 uses it; core's variation path generator threw a `TypeError` (HTTP 500, hidden by an Encore error on the error page). `helse_image_value()` treats it as no image. Re-upload the file to fix the data.
6. **Empty `templates/themes/helse_commerce/`.** The `helse` design lists `helse_commerce` when the storefront is installed; Twig's filesystem loader refuses a missing app-level theme directory when the container is built, so every page becomes a Symfony 500. Documented in the README; consider having the bundle register the path only when it exists.
7. Still open from Phase 1: `prototype_project_information_param('socialLinks')` TypeError; `ContentItemProjectInformationProvider` on DXP 6; default Instagram link points at LinkedIn; `prototype-page` requires `prototype-design-base`.
8. **Headless (for parity, not a Helse issue).** Headless renders Careers, Our team and Stores with its generic FolderView (CareersView/StoresView/LeadershipView are not registered), has no factbox renderer (prints the bare paragraph), drops rich text alignment, prints an empty padded band for an empty folder description, and cannot reach the forms folder (location 55 is outside its site root).

## Rows still missing (coverage matrix, `--siteaccess=en`, Task 18)
Totals: helse 89 · stock 25 · bundle 13 · library 8 · missing 100. The Phase 2 gate (below) exits 0.

- **Phase 3 — Page Builder.** `layout.*` (20 layouts, `layout.default` is `bundle` `@IbexaFieldTypePage/default_layout.html.twig`); `block.*` missing (call_to_action_external ×3, call_to_action_internal ×2, teaser ×2, collection ×2, carousel, double_line_text, download, matrix_image_bottom, quick_image, schedule, tagged_content_list, targeting, teaser_text_left_right_image_bottom, user, video_2) and `bundle` (banner, contentlist, embed, form (`@IbexaFormBuilder`), gallery, personalized (`@IbexaPersonalization`), richtext, rss, tag, video); block-only view types `content_view.{targeting ×9, carousel ×8, swiper ×6, side_by_side ×4, card_tall ×3, card_dark ×3, teaser ×2, recommendation ×2, postcard ×2, flipbox ×2, tabs, reference, portal_widget, gallery, collection, block_teaser_image_wide, accordion, ezplatform_form_builder_content_name}`.
- **Phase 4 — commerce, security, user settings.** `content_view.{card,line,embed,widget}.product` and `.product_storefront` (8 rows); `security.login_template` (`bundle` on macOS through a case-insensitive match), `user_settings.templates.list` (`@IbexaUser`, bundle), `user_registration.templates.form`, `user_change_password.templates.form` (missing); the storefront theme templates.
- **Out of scope / kept.** `library` rows: `field_templates.{0,3,10,12,13}` (core, Page Builder, query, rich text, HTTP cache field libraries) and the three kept defaults. `stock`: other bundles' field templates in their own themes (address, taxonomy, product catalog, measurement, seo, matrix, ezdam), `richtext.custom_tag.seenthis` (prototype-page's own Seenthis player).

## What Phase 3 needs
- Page Builder layouts (`layouts/*`, the homepage layout first: `/en/` is a landing page and parity compares only its chrome until then) and blocks, repointing the 10 `bundle` block templates to `@ibexadesign/blocks/…`; the block-only view types above (they keep the styled fallback and are exempt in the smoke check: `fallbackExemptions` in `pages.mjs` — shrink that list as they land).
- Re-enable home `main` parity in `pages.mjs` and drop its comment.
- The code-block copy button (headless Page Builder `CodeBlock`), deferred to Phase 3 on purpose.
- `embed/qualifio/default` also restyles the Qualifio connector's Page Builder block (Task 8 note) — check once blocks are designed.
- Menu sub-request consolidation remains deferred (touch only with navigation work).
- Decide whether the search grouping should move to a Helse controller (all results grouped, as headless) once prototype-base's access check is fixed.

## Step 5 verification (Task 18)

Run on 2026-10-26 after the last change; v6d at http://127.0.0.1:8000 (prod), headless at http://localhost:5173.

**`vendor/bin/phpunit`** (exit 0)
```
Time: 00:01.812, Memory: 58.00 MB

OK (725 tests, 2917 assertions)
```

**`npm test`** (exit 0)
```
ℹ tests 125
ℹ suites 0
ℹ pass 125
ℹ fail 0
ℹ cancelled 0
ℹ skipped 0
ℹ todo 0
ℹ duration_ms 3214.981125
```

**`npm run lint:scss`** (exit 0, no findings)
```
> lint:scss
> stylelint "src/**/*.scss"
```

**v6d `php bin/console helse:check:translations --env=prod`** (exit 0; the three unused-key warnings are keys passed through variables, `count_key`/`empty_key`, and the image-unavailable text — pre-existing)
```
Helse translations
==================

 256 keys used in templates, 307 keys in en, 10 locales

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

 [OK] No literal UI text in 148 templates.
```

**v6d scoped `helse:check:templates`** (exit 0). Command:
`php bin/console helse:check:templates --siteaccess=en --only=content_view.full,content_view.line,content_view.embed,content_view.card,content_view.widget,content_view_defaults,field_templates,richtext --except='*product*,*catalog*'`.
Every other row of the table is `helse`; the non-`helse` rows and the summary:
```
  content_view_defaults.asset_image.default           @IbexaCore/default/content/asset_image.html.twig                                       library
  content_view_defaults.content_query_field.default   @IbexaFieldTypeQuery/content/contentquery.html.twig                                    library
  content_view_defaults.text_linked.default           @ibexadesign/default/content/text_linked.html.twig                                     library
  field_templates.0                                   @ibexadesign/content_fields.html.twig                                                  library
  field_templates.1                                   @ibexadesign/address/field_type/content_fields.html.twig                               stock
  field_templates.10                                  @IbexaFieldTypeQuery/fieldtype/field_view.html.twig                                    library
  field_templates.11                                  @ibexadesign/matrix_fieldtype/content_fields.html.twig                                 stock
  field_templates.12                                  @IbexaFieldTypeRichText/RichText/content_fields.html.twig                              library
  field_templates.13                                  @IbexaHttpCache/fields/content_fields.html.twig                                        library
  field_templates.3                                   @IbexaFieldTypePage/fields/ibexa_landing_page.html.twig                                library
  field_templates.4                                   @ibexadesign/ibexa/taxonomy/fieldtypes.html.twig                                       stock
  field_templates.5                                   @ibexadesign/product_catalog/field_type/product.html.twig                              stock
  field_templates.6                                   @ibexadesign/product_catalog/field_type/customer_group.html.twig                       stock
  field_templates.7                                   @ibexadesign/measurement/field_type/content_fields.html.twig                           stock
  field_templates.8                                   @ibexadesign/ibexa/seo/field_type/content_fields.html.twig                             stock
  field_templates.9                                   @ibexadesign/ui/field_type/preview/ezdam.html.twig                                     stock
  richtext.custom_tag.seenthis                        @ibexadesign/field_type/ezrichtext/custom_tags/seenthis.html.twig                      stock

helse: 88, stock: 9, bundle: 0, library: 8, missing: 0
```

**`HELSE_V6D_DIR=<v6d> npm run test:e2e`** (exit 0; the teal run restored `public/variables.scss`, identical to `docs/dev/helse-variables.scss` afterwards). Skipped tests and the crawl line:
```
  -   53 [parity] › tests/e2e/parity.spec.mjs:134:13 › form 390x844 light
  -   54 [parity] › tests/e2e/parity.spec.mjs:134:13 › form 390x844 dark
  -   55 [parity] › tests/e2e/parity.spec.mjs:134:13 › form 1440x900 light
  -   56 [parity] › tests/e2e/parity.spec.mjs:134:13 › form 1440x900 dark
  -   57 [parity] › tests/e2e/parity.spec.mjs:134:13 › search 390x844 light
  -   58 [parity] › tests/e2e/parity.spec.mjs:134:13 › search 390x844 dark
  -   59 [parity] › tests/e2e/parity.spec.mjs:134:13 › search 1440x900 light
  -   60 [parity] › tests/e2e/parity.spec.mjs:134:13 › search 1440x900 dark
  -   80 [a11y] › tests/e2e/a11y.spec.mjs:66:9 › search-results light has no serious or critical violations
  -   81 [a11y] › tests/e2e/a11y.spec.mjs:66:9 › search-results dark has no serious or critical violations
[smoke] crawled 200 URLs (280 discovered) from 3 siteaccess homes
  -   94 [a11y-teal] › tests/e2e/a11y.spec.mjs:89:13 › teal palette @teal › search-results light (teal) has no serious or critical violations @teal
  -   95 [a11y-teal] › tests/e2e/a11y.spec.mjs:89:13 › teal palette @teal › search-results dark (teal) has no serious or critical violations @teal

  12 skipped
  89 passed (2.3m)
```
Per project: parity 56 passed / 8 skipped (form, search), smoke 3, nojs 6, a11y 12 / 2 skipped (search results), a11y-teal 12 / 2 skipped.

Largest diff ratio per page and region over the four viewport × theme runs (thresholds: header/footer 0.02, main 0.03 unless `pages.mjs` says otherwise):

| page | header | footer | main |
|---|---|---|---|
| about-us | 0.0000 | 0.0140 | 0.4221 (limit 0.45) |
| article | 0.0000 | 0.0000 | 0.0011 |
| blog | 0.0000 | 0.0000 | 0.0057 |
| blog-post | 0.0000 | 0.0092 | 0.1943 (limit 0.21) |
| careers | 0.0000 | 0.0024 | 0.2943 (limit 0.31) |
| home | 0.0000 | 0.0050 | not compared (Phase 3) |
| job-post | 0.0000 | 0.0000 | 0.0111 |
| news | 0.0000 | 0.0000 | 0.0027 |
| news-article | 0.0000 | 0.0000 | 0.0071 |
| not-found | 0.0000 | 0.0000 | 0.0009 |
| person | 0.0000 | 0.0000 | 0.0012 |
| store | 0.0000 | 0.0000 | 0.0196 |
| stores | 0.0000 | 0.0000 | 0.0011 |
| team | 0.0000 | 0.0000 | 0.0015 |

## Phase 2 backlog (every `minor (deferred)` from the SDD ledger, grouped)

### Gates and tooling
- `check:translations` `with{}` key regex stops at nested hashes; single-quoted keys only (CheckTranslationsCommand). (T2)
- Ignoring all undefined Twig tags hides misspelled core tags; narrow to `ibexa_*`/`ez*`. (T2)
- `IgnoredTagTokenParser` lives in the Command namespace; the case-insensitivity note in the matrix is heuristic. (T2)
- No RED run recorded for Tasks 2 and 13 (implementation before tests). (T2, T13)
- ~~coverage-matrix.md not regenerated after the collector change~~ — regenerated in Task 18. (T8)
- Commit trailers mix "Claude Sonnet 5.5" and "Claude Opus 5.5" (cosmetic). (T4)
- `check:translations` does not see keys selected by ternaries or passed as variables, so the gate prints 3 false-positive "unused key" warnings: `field.imageUnavailable` (a ternary in `fields/content_fields`), `empty.blogPosts` and `count.postsNewest` (passed as `empty_key`/`count_key`). (T18)

### Layout, head and fallbacks
- `_fallback/layout` passes null ids to `render_esi` without context; skip the block render when `version_info` is null. (T1)
- Extension FileResource test covers `design.yaml` only, not `design_storefront.yaml`. (T1)
- Fix dropped the zone-id assertion in the no-context layout test (covered elsewhere). (T1)
- Meta description not length-limited (~160 chars). (T3)
- `plainText` rich text branch and the missing `ibexa.rootLocation` case untested. (T3)
- v6d SEO default description wins over intro and renders junk (instance config; see upstream 4). (T3)
- The SEO guard regex assumes name-first attribute order (holds for `ibexa_seo` today). (T3)
- `name` field rendered again under the sr-only h2 in `full/default`. (T13)

### JS
- `reveal` creates an IntersectionObserver per `init` call (a shared observer is tidier); `matchMedia` returning undefined would throw. (T4)
- pagelayout `<noscript>` comment misattributes the lint exemption; no double-init tests for nav-progress/styleguide. (T4)
- FAQ: a closed item stays focusable if `transitionend` never fires; add `inert` or a timeout fallback. (T12)
- Overlay: status region silent when results arrive (matches headless); raw rem skeleton/key-cap sizes, not tokens. (T16)
- ~~Overlay: the client query cap uses `String.slice`, a lone surrogate at 200 makes `encodeURIComponent` throw~~ — fixed in the final-review round: the cap counts code points, and a query that cannot be encoded shows the error state. (T16)
- Overlay: self-closing `ezconfig` regex edge in the snippet. (T16)
- `form-redirect.js` does not follow `mailto:`/`tel:` in an embed (link fallback). (T14)

### Cards and components
- `card--accent-{tone}` modifier has no CSS rule (dead hook). (T5)
- A card with an empty href still gets the hover lift. (T5)
- `ibexa_image` width/height are the original's, not the variation's (aspect ratio holds) — add a comment. (T5)
- `section_heading` level not clamped; `empty_state` puts `aria-hidden` on the svg, not the wrapper. (T5)
- byPrefix/postedPrefix tests don't verify `%name%`/`%date%` reach the translator. (T7)
- Plain `ibexa_text` snippet escaped, not stripped; snippet length counts entities; rail pdf card drops `card.pdfNoFile`. (T7)
- Taxonomy getter regression test passes pre-fix too (harness falls back to the getter); the block was confirmed live in Task 18 (an empty assignment renders nothing). (T7)
- `content_card` size reads "5.0 MB" (`fraction_digit`) — matches headless. (T8)
- `selection_labels` macro duplicates the multilingual option resolution of `fields/content_fields`. (T11)
- `field-map--fill` (in `_field.scss`) couples to heights in `_store.scss`; `job_post` header comment wrap mangled. (T11)
- No render tests for `widget/store`, `widget/pdf`; DistConfigTest does not check `content_view_defaults` template existence. (T13)

### Fields and URLs
- ~~URL scheme blocklist bypassable (`java\tscript:`, `//host` treated as internal); `safe_href` also accepts protocol-relative `//host` (shared macro)~~ — fixed in the final-review round: the URL field goes through the `safe_href` allow-list, which now also refuses control characters and protocol-relative `//host` / `/\host`. (T6, T14)
- Untested `selection` `multilingualOptions` and taxonomy `names[lang]`; the asset test duplicates the image test. (T6)
- Mono font stack raw value duplicated (`_field.scss` and `_prose.scss`) — add a `--font-mono` token. (T6)
- Image asset resolved twice per render; a failed card sub-request leaves an empty relations item. (T6)
- `helse_visible_content_ids` makes 2 repository calls per target. (T6)
- `helse_image_value` `TypeError` catch wraps the whole `getImageFieldValue` — narrow it; stale docblock line. (T9)

### Rich text and embeds
- `call_to_action`: duplicate `class` attribute when the editor link has a class. (T8)
- `is_inline: false` test covers a branch Cohesivo never takes — add a comment. (T8)
- `embed/qualifio/default` also restyles the connector's Page Builder block (Phase 3). (T8)
- Dist yaml names `@@IbexaFieldTypeQuery` — inert if the bundle is absent; add a comment. (T8)
- `*_denied` tests written after the templates. (T8)
- `.rt-video-link` has no CSS. (T8)
- card/factbox tag tests content untrimmed — whitespace-only content prints an empty wrapper. (T8)

### Editorial, listing and entity views
- Reading-time word split around inline tags overcounts slightly; a title-only item shows "1 min read" (brief minimum 1). (T9)
- A sibling card render exception would take the whole blog post down. (T9)
- ~~Folder without `short_name` has no kicker (headless `eyebrow.section`)~~ — fixed in Task 18. (T10)
- No real card render test with variant wide; stagger cap > 7 untested; careers kicker assertion loose. (T10)
- FaqTest chevron assertion vacuous; translations-needing-review count said 11 not 8. (T12)

### Forms
- `field.select` option duplicated if a Symfony placeholder is set; the preferred-choices separator is dropped. (T14)
- Captcha row prints label/required marker when `is_human` (no widget). (T14)
- Captcha inner `form_widget` fallback and the wrong-code error unexercised — v6d has no captcha form, still open after Task 18. (T14)
- sr-only required suffix reuses the error wording "This field is required." (brief-mandated headless key) — flag for a human. (T14)
- `form_submit_redirect` content block lacks `parent()` → no breadcrumbs, unlike the message page. (T14)

### Search and error pages
- Headless Home/Search breadcrumb omitted; count line glues keys; `nbResults` may exceed the cards shown; the test form is simplified vs AdminUi `createSearchForm`. (T15)
- Encore reset relies on equal-priority listener registration order (unpinned); Task 18's smoke asserts `helse-styles` on the 404, not on a 500. (T17)
- The general error page always shows the "500" numeral; eyebrow span display. (T17)
- ~~`helse_commerce` empty directory requirement → setup docs~~ — README "Install" in Task 18. (T17)

## How Phase 2 was run (reuse for Phase 3)
superpowers:writing-plans → superpowers:subagent-driven-development with an SDD ledger (`.superpowers/sdd/<plan>/progress.md`): pre-flight scan of task pairs, a fresh implementer per task (sonnet for mechanical, opus for design-heavy), task review after each, fix rounds, controller rulings recorded in the ledger with a "cost if wrong", deferred minors collected per task (grouped above). Briefs carried the global constraints, ruling R1 (no raw UI text, keys in all 10 catalogues, headless key names verbatim), the v6d no-composer rule, `git -C <repo>` only, Playwright `channel: 'chrome'`.
