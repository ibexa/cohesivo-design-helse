# design-helse Phase 2 (Content) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Every non-commerce content item on the Helse site renders through a designed Helse template that matches the headless app: full, line, embed and card views for every content type, field renderers, rich text (embeds, custom tags, custom styles), the search page and ⌘K overlay, Form Builder forms, 404/403/500 pages, the remote-ID folder variants, the FAQ accordion and reveal motion. The Phase 1 backlog items marked "fix early" are closed first.

**Architecture:** Templates go in the `helse` theme and are resolved through `@ibexadesign/…` by the content view config that the prototype packages already ship. Design-helse's own config is limited to field templates, image variations and `content_view_defaults` (so unconfigured content types land on Helse templates instead of `@IbexaCore`). It lives in one dist file, copied by `ibexa.json` like the other prototype packages. All cards go through one shell component (`components/card.html.twig`, a port of headless `CardShell.tsx`), and every view type maps onto one of its variants. Search reuses prototype-base's HTML search controller for the page and adds one small JSON controller for the overlay. JS behaviours are new `data-helse` modules with idempotent `init(root)`.

**Tech Stack:** As Phase 1. PHP 8.3+, Symfony 7.4, Cohesivo 6.0.x-dev, Twig 3 (+ `twig/intl-extra`), Encore + Sass, vanilla ES modules, PHPUnit 9.6, `node:test` + jsdom, Playwright (`channel: 'chrome'`).

**Spec:** `docs/superpowers/specs/2026-10-23-design-helse-design.md`. Read with `docs/superpowers/handoff/2026-10-23-phase-1-handoff.md` (state after Phase 1) and `docs/coverage-matrix.md`.

## Global Constraints

Phase 1's Global Constraints (`docs/superpowers/plans/2026-10-23-design-helse-phase-1-foundation.md`) still apply in full. They include: `@ibexadesign/…` only; no Creamy/Agon/Flaticon/`ids-assets`; no photos; no CDN libraries; no jQuery; tokens only through custom properties; comments explain why; Playwright `channel: 'chrome'`. These Phase 2 rules are added:

- **Ruling R1:** no raw UI text in templates. Every string is a `helse`-domain key present in all 10 catalogues (`en de fr es da nl no sv pl it`). Reuse the headless key name verbatim where it exists in `frontend/lib/i18n/en.ts` (e.g. `search.placeholder`, `eyebrow.article`, `card.byPrefix`). Translate the other 9 locales from the matching headless dictionary. Keys with no headless source are added to `docs/translations-needing-review.md`.
- v6d: never `composer require/update`. Copy dist config and routes into v6d by hand, as Phase 1 did for routes, and record it in `docs/dev-environment.md`. Prod env: `php bin/console cache:clear --env=prod`. Bundle assets: `configName=ibexa yarn ibexa:dev`.
- Git: always `git -C /Users/kamil/Work/Repositories/design-helse …`.
- The headless app is the visual source of truth for every surface it has. Match its markup structure and its classes, translated to Helse BEM-ish class names in the Phase 1 style (`.card`, `.card__title`, `.card--wide`).
- **Motion:**
  - Reveal: IntersectionObserver `threshold: 0.12`, `rootMargin: '0px 0px -8% 0px'`, fires once. `.reveal` starts at `opacity: 0; transform: translateY(18px)` and transitions to visible in `0.6s cubic-bezier(0.16, 1, 0.3, 1)`.
  - Stagger: listing grids use `min(i, 6) * 60ms`; search groups use `min(i, 4) * 80ms`.
  - Under `prefers-reduced-motion`, with no JS, or without IntersectionObserver, all content is visible immediately.
- **Search overlay:** 2-character minimum, 250 ms debounce, 8 results, one `AbortController` per keystroke.
- Reading time: 220 words per minute, rounded up, minimum 1.
- Content views use only the variables the configured controller passes. Listings are a `SearchResult`: iterate `searchHits`, where `hit.valueObject` is a Location. The only Twig-side query is `helse_sibling_locations()` (Task 11), because the prototype config passes no siblings to `person`.
- Deferred from the Phase 1 backlog, on purpose: menu sub-request consolidation (Phase 2 does not touch navigation), the code-block copy button (headless has it only in the Page Builder `CodeBlock`, so Phase 3), and the Phase 5 polish list.
- **Shipped config:**
  - Design-helse config that is not conditional goes in `src/bundle/Resources/config/dist/design_helse.yaml`. `ibexa.json` copies it to `config/packages/prototype_design_helse.yaml`.
  - It is scoped to `site_group`, the same convention as `prototype_design_views.yaml`.
  - Prototype packages' `config/packages/prototype_*.yaml` stay untouched.
- Product content (`IsProduct` matches, `card|line|embed|widget|…/product.html.twig`) is **Phase 4**. Page Builder layouts, blocks, and the block-only view types are **Phase 3**: `card_tall`, `card_dark`, `carousel`, `swiper`, `postcard`, `teaser`, `side_by_side`, `tabs`, `accordion`, `flipbox`, `reference`, `portal_widget`, `collection`, `gallery`, `targeting`, `recommendation`, `block_teaser_image_wide` and `ezplatform_form_builder_content_name`. They keep the styled fallback in Phase 2.

## Review Focus

1. **Optional data absent.** An image field is empty, a rich text field is empty, an author is missing, or a relation points to deleted, hidden or forbidden content. The view leaves that part out (or shows the headless empty-state text) and never throws or prints an empty wrapper. Pinned in Task 6 (fields with empty values, relation to an unavailable item), Task 7 (card with no image) and Tasks 9–11 (each view rendered with only its required fields).
2. **JavaScript disabled.** FAQ answers can be opened (`<details>`), Form Builder forms submit through a native POST, the search trigger is a link to the search page, and reveal content is visible. Pinned in Task 4 (reveal without IntersectionObserver), Task 12, Task 14, Task 15, and the Task 18 nojs spec.
3. **Hostile or odd search input.** An empty query, 1 character, `<script>`, quotes, `*`, a 500-character string, a server error, or a query that is still in flight when the next key is typed. The endpoint answers 200 JSON with escaped text, the overlay shows the hint, empty or error state, and stale responses never overwrite newer ones. Pinned in Task 16 (controller and JS tests).
4. **A content type or view type with no Helse template** (a partner adds `event`, or Cohesivo renders `full` for `image`/`video`). `content_view_defaults` sends it to a Helse default template, never to an unstyled `@IbexaCore` one. Pinned in Task 13 (config test plus a v6d check on a `video` item) and Task 2 (the collector reports `content_view_defaults`).
5. **A Form Builder submission that fails server-side validation** (invalid e-mail, wrong captcha, missing required field). Errors render inline in Helse styling, entered values are kept, and the page stays in the Helse chrome. Pinned in Task 14 (form theme test with a form that has errors, plus a v6d check).

---

## File Structure

New and changed files. Paths under `src/bundle/Resources/` are shortened to `views/` (`views/themes/helse/`), `scss/`, `js/` and `config/`.

```
composer.json                                   # direct deps (Task 1)
ibexa.json                                      # + copy dist/design_helse.yaml (Task 5)
src/bundle/DependencyInjection/IbexaDesignHelseExtension.php   # FileResource, has_seo (Tasks 1, 3)
config/dist/design_helse.yaml                   # image variations, field_templates, content_view_defaults
config/dist/routes.yaml                         # + helse.search_suggest (Task 16)
config/services.yaml
src/lib/Twig/HelseExtension.php                 # helse_siteaccess_path fix (Task 1)
src/lib/Twig/ContentExtension.php               # helse_reading_minutes(), helse_seo_meta() (Tasks 3, 9)
src/lib/Twig/FallbackLoader.php                 # mail basename, ibexa_richtext/ prefix (Task 1)
src/lib/Coverage/TemplateReferenceCollector.php # field_templates, content_view_defaults, richtext tags/styles (Task 2)
src/lib/Command/CheckTemplatesCommand.php       # --only / --except (Task 2)
src/lib/Command/CheckTranslationsCommand.php    # param keys, unknown tags (Task 2)
src/lib/Controller/SearchSuggestController.php  # JSON for the overlay (Task 16)
src/lib/EventSubscriber/EncoreResetSubscriber.php  # only if Task 17 Step 1 shows it is needed
views/themes/helse/
  components/{card,image,tag_list,meta_row,section_heading,empty_state,pagination,listing_grid}.html.twig
  fields/content_fields.html.twig               # field blocks (Task 6)
  fields/ibexa_form_field.html.twig  fields/captcha.html.twig  form/form_theme.html.twig   # Task 14
  form_builder/{form_submit_message,form_submit_redirect}.html.twig
  field_type/ibexa_richtext/custom_tags/{row,card,qualifio}.html.twig
  field_type/ibexa_richtext/custom_styles/{text_heading_inline_1..6,text_body_lead_large,text_body_lead_medium,button_dark,button_gray}.html.twig
  fields/ibexa_richtext/custom_tags/{factbox,call_to_action}.html.twig
  ibexa_richtext/custom_tags/{ezyoutube,eztwitter,ezfacebook}.html.twig
  card/{default,article,blog_post,news,person,job_post,store,pdf,folder,homepage,job_offer,pressrelease}.html.twig
  line/{default,article,blog_post,folder,job_post,news,pdf,person,store,qualifio_campaign}.html.twig
  widget/{default,article,author,blog_post,faq_topic,folder,job_post,news,person}.html.twig
  embed/{default,article,audio,blog_post,chart,folder,form,image,job_post,news,pdf,person,qualifio_campaign,store}.html.twig
  embed_inline/default.html.twig
  full/{default,article,article_with_image_variations,blog_post,news,folder,careers,leadership,stores,blog_folder,
        landing_page,person,job_post,store,faq,faq_topic,form,qualifio_campaign,search}.html.twig
  full/_listing.html.twig  full/_editorial_hero.html.twig     # shared partials
  exceptions/{404,403,general}.html.twig  exceptions/_error_page.html.twig
  layout/search_overlay.html.twig  layout/meta.html.twig (modified)
scss/components/{_card,_tag,_meta-row,_section,_listing,_field,_richtext,_embed,_hero,_person,_job,_store,
                 _faq,_form,_search,_search-overlay,_error-page}.scss
js/modules/{reveal,accordion,form-validation,search-overlay}.js   js/helse.js (initAll)
tests/php/Twig/FakeContent.php                  # content doubles for TemplateTestCase (Task 5)
tests/php/Templates/{Card,Fields,RichText,Embed,EditorialViews,ListingViews,EntityViews,Faq,DefaultViews,Form,
                     Search,ErrorPages}Test.php
tests/js/{reveal,accordion,form-validation,search-overlay,idempotent-init}.test.mjs
tests/e2e/pages.mjs (main region + new pages)
```

---

### Task 1: Phase 1 backlog: package hygiene and loader fixes

**Files:**
- Modify: `composer.json`, `src/bundle/DependencyInjection/IbexaDesignHelseExtension.php`, `src/lib/Twig/HelseExtension.php`, `src/lib/Twig/FallbackLoader.php`, `views/themes/helse/_fallback/layout.html.twig`
- Test: `tests/php/Bundle/DependencyInjection/IbexaDesignHelseExtensionTest.php`, `tests/php/Twig/HelseExtensionTest.php`, `tests/php/Twig/FallbackLoaderTest.php`, `tests/php/Templates/FallbackTemplatesTest.php`

**Interfaces:**
- Produces: `helse_siteaccess_path(path)` is idempotent: a path that already starts with the current siteaccess's URI prefix (`/en/privacy`, `/en`) is returned unchanged.
- Produces: FallbackLoader `PREFIX_MAP` also covers `ibexa_richtext/` (the prefix `ibexa/fieldtype-richtext` uses for `ezyoutube`/`eztwitter`/`ezfacebook`) → `richtext`. A basename `mail.html.twig` or a `mail/` segment under a page prefix → `any`.

- [ ] **Step 1: Write failing tests**
  - `testPrependRegistersPrependFilesAsResources`: after `prepend()`, `$container->getResources()` contains a `FileResource` for the prepend YAML in use.
  - `testSiteAccessPathDoesNotDoublePrefix`: with a `URIElement` matcher on siteaccess `en`, `/privacy` → `/en/privacy`, `/en/privacy` → `/en/privacy`, `/en` → `/en`, and `/english-page` → `/en/english-page` (prefix match is per path segment).
  - `testMailBasenameUnderPagePrefixFallsBackToAny`: `@ibexadesign/user/mail.html.twig` → `_fallback/any`.
  - `testIbexaRichtextCustomTagPassesThrough`: `@ibexadesign/ibexa_richtext/custom_tags/ezyoutube.html.twig` → `_fallback/richtext`.
  - `testLayoutFallbackRendersWithoutOptionalContext`: `_fallback/layout.html.twig` renders with only `zones` (no `parameters`, `contentInfo`, `versionInfo`, `field`) and does not throw under `strict_variables`.
- [ ] **Step 2: Run, expect FAIL** — `vendor/bin/phpunit --filter 'IbexaDesignHelseExtensionTest|HelseExtensionTest|FallbackLoaderTest|FallbackTemplatesTest'`.
- [ ] **Step 3: Implement**
  - `composer.json` `require` gains `symfony/yaml`, `symfony/config`, `symfony/dependency-injection`, `symfony/console`, `symfony/finder`, `symfony/translation`, `symfony/form`, `symfony/http-foundation`, `symfony/routing`, `twig/twig`, `twig/intl-extra`, `psr/log`, each at `^7.4` (Symfony) / `^3.0` (Twig) / `^3.0` (psr/log).
  - `$container->addResource(new FileResource($file))` in `prepend()`.
  - `_fallback/layout.html.twig` reads every context value through `|default`.
  - Run `PHP_CS_FIXER_IGNORE_ENV=1 composer fix-cs` and keep its diffs.
- [ ] **Step 4: Run, expect PASS** — `vendor/bin/phpunit` (whole suite).
- [ ] **Step 5: Commit** `fix: phase 1 backlog (direct deps, prepend resources, siteaccess path, richtext and mail fallbacks)`

---

### Task 2: Gates that see Phase 2 templates

**Files:**
- Modify: `src/lib/Coverage/TemplateReferenceCollector.php`, `src/lib/Command/CheckTemplatesCommand.php`, `src/lib/Command/CheckTranslationsCommand.php`
- Test: `tests/php/Coverage/TemplateReferenceCollectorTest.php`, `tests/php/Command/CheckTemplatesCommandTest.php`, `tests/php/Command/CheckTranslationsCommandTest.php`

**Interfaces:**
- Produces `TemplateReferenceCollector::collect()` with these additional sources:
  - `field_templates.<n>`: every `field_templates[].template` for the siteaccess.
  - `content_view_defaults.<viewType>.<name>`: from `getParameter('content_view_defaults', null, $sa)`.
  - `richtext.custom_tag.<name>` and `richtext.custom_style.<name>`: templates of the custom tags and styles that the siteaccess enables. Read the enabled names from `fieldtypes.ibexa_richtext.custom_tags` / `custom_styles` and their templates from the container parameters `ibexa.field_type.richtext.custom_tags` / `custom_styles`; check the names with `debug:container --parameters --env=dev | grep richtext`.
- Produces `helse:check:templates … [--only=<prefix>,…] [--except=<glob>,…]`. `--only` keeps rows whose `source` starts with one of the prefixes. `--except` drops rows whose `source` matches an `fnmatch` glob. The exit code and `--report` both apply the filter. `--report` without filters stays the full matrix.
- Produces in `helse:check:translations`:
  - keys passed as a named argument whose name ends in `label`, `title`, `text` or `key` (`with { label: 'x.y' }`, `{ title: 'x.y' }`) and later piped through `|trans` inside the included template are extracted. Use a regex over `with {…}` hashes for string literals matching `^[a-z0-9_]+(\.[a-z0-9_]+)+$`.
  - Unknown Twig tags and functions no longer abort extraction. Use an `Environment` whose undefined-function/filter/tag callbacks return no-op definitions.

- [ ] **Step 1: Write failing tests**
  - The collector, with a resolver stub holding one entry for each new source, returns 4 references with sources `field_templates.0`, `content_view_defaults.full.default`, `richtext.custom_tag.ezyoutube` and `richtext.custom_style.button_dark`.
  - The command with `--only=content_view.full --except='*product*'` on fixtures `full/article` (missing) + `full/product` (missing) lists only `full/article` and exits 1. With the article template present it exits 0.
  - The translations check reports `search.placeholder` missing in `pl` when the only use is `{% include 'x' with { label: 'search.placeholder' } %}`.
  - The translations check runs over a template containing `{% ibexa_unknown_tag %}` and reports keys from the rest of the file.
- [ ] **Step 2: Run, expect FAIL** — `vendor/bin/phpunit --filter 'TemplateReferenceCollectorTest|CheckTemplatesCommandTest|CheckTranslationsCommandTest'`.
- [ ] **Step 3: Implement.** Each new source is optional: a missing parameter yields no rows.
- [ ] **Step 4: Run, expect PASS.** Then on v6d run `php bin/console helse:check:templates --siteaccess=en --report=<repo>/docs/coverage-matrix.md`. Expected: new `field_templates`, `content_view_defaults` and `richtext` sections. The `content_view_defaults.*` rows show `bundle` (`@IbexaCore/default/…`), which Tasks 8 and 13 fix. Commit the regenerated matrix.
- [ ] **Step 5: Commit** `feat: coverage gate sees field templates, view defaults and rich text tags; scoped runs`

---

### Task 3: Head metadata: title fallback and SEO

**Files:**
- Create: `src/lib/Twig/ContentExtension.php`
- Modify: `IbexaDesignHelseExtension.php` (parameter `ibexa.design_helse.has_seo`, true when `IbexaSeoBundle` is registered), `config/services.yaml`, `views/themes/helse/layout/meta.html.twig`
- Test: `tests/php/Twig/ContentExtensionTest.php`, `tests/php/Templates/PagelayoutTest.php`

**Interfaces:**
- Produces `ContentExtension` with Twig function `helse_seo_meta(?Content $content): string` (HTML-safe). It returns `''` when `has_seo` is false or `$content` is null, and otherwise delegates to `Ibexa\Seo\…\SeoRenderer::renderSeoFields($content)`. Inject it as an optional service (`@?`), and verify the class FQCN in `vendor/ibexa/seo/src/bundle/Templating/Twig/SeoExtension.php`.
- `meta.html.twig` builds `<title>` as `<content name> · <site name>`. Without content it uses `<site name>` alone. The site name comes from `prototype_project_information_param('company')`, falling back to the root location's content name and then to the key `meta.site_name_fallback`. The meta description comes from the content's `seo`/`seo_description`/`intro` (first non-empty), then the project information `description`. `helse_seo_meta(content)` renders after them.

- [ ] **Step 1: Write failing tests:**
  - `helse_seo_meta` returns `''` with SEO disabled.
  - With a stub renderer returning `<meta name="x">`, it returns that markup.
  - `PagelayoutTest::testTitleUsesContentAndSiteName`.
  - `PagelayoutTest::testTitleWithoutContentIsSiteName`.
  - `PagelayoutTest::testTitleFallsBackToKeyWhenNoProjectInformation`.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run, expect PASS.** Then on v6d, `curl -s http://127.0.0.1:8000/en/about-us | grep -o '<title>.*</title>'` shows `About us · <company>`.
- [ ] **Step 5: Commit** `feat: page title and description fallbacks, optional ibexa_seo meta`

---

### Task 4: JS: idempotent init and scroll reveal

**Files:**
- Create: `js/modules/reveal.js`, `tests/js/reveal.test.mjs`, `tests/js/idempotent-init.test.mjs`
- Modify: `js/helse.js`, `js/modules/{theme-toggle,nav-progress,mobile-nav,styleguide}.js`, `scss/base/_motion.scss`, `views/themes/helse/pagelayout.html.twig` (the `<noscript>` style)

**Interfaces:**
- Every module's `init(root)` marks each bound element with `data-helse-bound` (document-level listeners: a module-scoped `WeakSet` of documents) and skips elements that are already marked.
- `helse.js` exports `initAll(root = document)`. Later fragments (search overlay results, Page Builder preview refresh) call it.
- `reveal.js` `init(root)`:
  - observes every `.reveal` element that has no `.reveal-visible`, and adds `.reveal-visible` on intersection (the thresholds from Global Constraints), then unobserves it.
  - With no `IntersectionObserver` or with `prefers-reduced-motion: reduce`, it adds `.reveal-visible` immediately.
  - Templates set the stagger as `style="--reveal-delay: 120ms"`. The CSS reads `transition-delay: var(--reveal-delay, 0ms)`.
- `pagelayout.html.twig` adds `<noscript><style>.reveal{opacity:1;transform:none}</style></noscript>`. This is a raw-CSS exception; mark it with `{# helse:raw-ok #}` and explain why in a comment.

- [ ] **Step 1: Write failing tests:**
  - Calling `initAll(document)` twice and then clicking the theme toggle once flips the theme exactly once.
  - Pressing Escape after a double init focuses the label once (spy on `focus`).
  - reveal: with a fake IntersectionObserver, an intersecting entry gets `.reveal-visible` and is unobserved.
  - reveal: with no IntersectionObserver, all `.reveal` elements are visible.
  - reveal: with `matchMedia('(prefers-reduced-motion: reduce)')` matching, all are visible and no observer is created.
  - reveal: a second `init` does not observe the same element again.
- [ ] **Step 2: Run, expect FAIL** — `npm test`.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run, expect PASS** — `npm test && npm run lint:scss`.
- [ ] **Step 5: Commit** `feat: idempotent module init and scroll reveal`

---

### Task 5: Content test doubles, card shell and shared content components

**Files:**
- Create: `tests/php/Twig/FakeContent.php`, `views/themes/helse/components/{card,image,tag_list,meta_row,section_heading,empty_state,listing_grid,pagination}.html.twig`, `scss/components/{_card,_tag,_meta-row,_section,_listing}.scss`, `config/dist/design_helse.yaml`
- Modify: `tests/php/Twig/TemplateTestCase.php`, `ibexa.json`, `views/themes/helse/styleguide/index.html.twig`, `src/lib/Styleguide/…` if the section list is data-driven
- Test: `tests/php/Templates/CardTest.php`, `tests/php/Templates/StyleguideTest.php`

**Interfaces:**
- `FakeContent::create(string $type, array $fields, array $opts = []): object`
  - `$fields` is `identifier => ['type' => 'ibexa_string', 'value' => mixed, 'html' => ?string, 'empty' => bool]`.
  - `$opts` holds `name`, `id`, `locationId`, `publishedDate`, `typeName`.
  - The object exposes `contentInfo`, `contentType.identifier|name`, `fieldsByLanguage`, `getField()` and `getFieldValue()`, enough for the templates.
- `TemplateTestCase` stubs these functions over `FakeContent`; each returns what a test asserts on:
  - `ibexa_render_field(content, id, params)` returns `field['html'] ?? '<field:'~id~'>'`.
  - `ibexa_field_value` returns `field['value']`.
  - `ibexa_field_is_empty` returns `field['empty'] ?? value is empty`.
  - `ibexa_has_field` returns whether the field exists.
  - `ibexa_content_name` returns the `name` option.
  - `prototype_image_field_value(content, id, alias)` returns `{uri: '/img/'~id~'/'~alias, alternativeText: 'alt', width: 800, height: 600}`.
  - `prototype_content_field_identifier_first_filled_image_or_asset` returns the first non-empty `ibexa_image`/`ibexa_image_asset` field identifier, or null.
  - `ibexa_path(location)` returns `/location/<id>`.
  - The filters `format_date` and `format_datetime` return an ISO date.
- `components/card.html.twig`, the port of headless `CardShell.tsx`:
  - Parameters: `{ href, title, eyebrow, accent: 'brand'|'accent'|'ink', variant: 'default'|'wide'|'rail', image: {content, field}|null, avatar: {content, field}|null, icon: name|null, snippet, meta: [string], footer_cta, tags: [label], hover_lift: true }`.
  - Variant classes: `card--wide`, `card--rail`. The tag cap is 3 for `default` and `wide` and 2 for `rail`. `rail` has no snippet.
  - The whole card is one link (`<a class="card__link">` stretched over the card). The title is an `<h3>`.
- `components/image.html.twig` `{ content, field, alias, class, sizes, loading: 'lazy', fallback_icon: 'image-placeholder' }` renders `<img>` with `width`/`height`/`alt` from `prototype_image_field_value`, or the placeholder icon when the field is null or empty.
- `components/listing_grid.html.twig` `{ items: [html], columns: 3, reveal: true }` gives each item `.reveal` with `--reveal-delay: min(i,6)*60ms`.
- `components/section_heading.html.twig` `{ eyebrow, heading, count, level: 2 }`; `components/empty_state.html.twig` `{ heading, body }`; `components/meta_row.html.twig` `{ items: [string], tone: 'default'|'dark' }`; `components/tag_list.html.twig` `{ tags: [label], max }`.
- `components/pagination.html.twig` `{ pager (Pagerfanta), route_params, page_param }` renders the headless `PaginationBar` structure (`pagination.*` keys).
- `config/dist/design_helse.yaml` (site_group) defines image variations:
  - `helse_card` (960×720)
  - `helse_hero` (2400×1200)
  - `helse_portrait` (720×960)
  - `helse_thumb` (320×320)
  
  Each is `geometry/scaledownonly` with `reference: original`; cropping is done by CSS `object-fit`. `ibexa.json` copies the file to `config/packages/prototype_design_helse.yaml`.

- [ ] **Step 1: Write failing tests (`CardTest`):**
  - the `default` variant renders the image with the `helse_card` alias, eyebrow, `<h3>` title, snippet, at most 3 tags and meta joined by ` · `.
  - `rail` renders no snippet and at most 2 tags.
  - `wide` has class `card--wide`.
  - no image and no avatar → the placeholder icon, no `<img>`.
  - accent `accent` → eyebrow class `card__eyebrow--accent`, which uses `--accent-on-tint` (not `--accent-500`).
  - `listing_grid` gives item 8 `--reveal-delay: 360ms` (capped at 6).
  - `StyleguideTest` has a "Cards" section with all three variants.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.** Port the class list and spacing from `components/cards/CardShell.tsx` (`rounded-xl border bg-surface shadow-sm`, hover `shadow-md` + `border-strong`, image `aspect-[4/3]`, `group-hover:scale-105`). Under reduced motion, there is no image zoom and no lift.
- [ ] **Step 4: Run, expect PASS.** Copy `design_helse.yaml` into v6d `config/packages/prototype_design_helse.yaml`, clear the cache, and run `php bin/console debug:config ibexa --env=dev | grep helse_card` (it shows up).
- [ ] **Step 5: Commit** `feat: card shell, image and listing components, helse image variations`

---

### Task 6: Field renderers

**Files:**
- Create: `views/themes/helse/fields/content_fields.html.twig`, `scss/components/_field.scss`
- Modify: `config/dist/design_helse.yaml` (`field_templates: [{ template: '@ibexadesign/fields/content_fields.html.twig', priority: 10 }]`)
- Test: `tests/php/Templates/FieldsTest.php`

**Interfaces:**
- One block per field type, named as in `@IbexaCore/content_fields.html.twig` (check the exact block names there, e.g. `ibexa_string_field`). Blocks the Helse file does not define fall through to core.
- Covered types and output (headless `components/fields/*` is the visual source):

| Field type | Output |
|---|---|
| `ibexa_string` | text |
| `ibexa_text` | `<p>` per paragraph (`nl2br` within) |
| `ibexa_richtext` | `<div class="prose">` + converted HTML |
| `ibexa_image` | `<figure class="field-image">` with the `components/image` partial (`alias` param, default `helse_card`) |
| `ibexa_image_asset` | the destination image's `image` field through the same partial |
| `ibexa_object_relation`, `ibexa_object_relation_list` | grid of `card` views (`ibexa_content::viewAction`, viewType `card`); 1/2/3 columns by count; unavailable target → `field.relationUnavailable` |
| `ibexa_taxonomy_entry_assignment` | `components/tag_list` with entry names |
| `ibexa_keyword` | tag chips |
| `ibexa_matrix` | zebra `<table>` with column headers |
| `ibexa_gmap_location` | OpenStreetMap `export/embed.html` iframe (bbox ±0.01, marker) + address caption; `title` = `field.mapTitle`; `loading="lazy"` |
| `ibexa_url` | link; external → `target="_blank" rel="noopener"` |
| `ibexa_email` | `mailto:` link |
| `ibexa_date` | `<time datetime>` with `format_date('long')` |
| `ibexa_datetime` | `<time datetime>` with `format_datetime('long', 'short')` |
| `ibexa_integer`, `ibexa_float` | number with `format_number` |
| `ibexa_selection` | chips with the **option labels** from the field definition (not "Option n") |
| `ibexa_country` | chips with the country names (`country_name` from intl-extra) |
| `ibexa_author` | `name — mailto` per author; no name → `field.unnamedAuthor` |
| `ibexa_binaryfile`, `ibexa_media` | download pill: icon, file name, MIME · size (`format_number` KB/MB), `field.download` |
| `ibexa_boolean` | `field.yes` / `field.no` tag |
| `ibexa_seo` | nothing (it goes in the head) |

Every block renders nothing when the field is empty, unless the caller passes `parameters.show_empty: true`. Then it renders the headless empty-state text (`field.notSet`, `field.imageUnavailable`, `field.noTags`).

- [ ] **Step 1: Write failing tests**, one per row, rendering `{{ block('<name>') }}` through a small harness template that sets `field`, `content`, `fieldSettings` and `parameters`. Plus:
  - empty value → empty string.
  - `show_empty` → the key.
  - selection with options `{0: 'Marketing', 1: 'R&D'}` and value `[1]` → `R&amp;D`.
  - external URL gets `rel="noopener"`; internal does not.
- [ ] **Step 2: Run, expect FAIL.** **Step 3: Implement.** **Step 4: Run, expect PASS.**
- [ ] **Step 5: v6d check.** Copy the dist file and clear the cache. `/en/about-us/our-mission` renders the article image through `field-image` (view source). `helse:check:templates --siteaccess=en --only=field_templates` exits 0.
- [ ] **Step 6: Commit** `feat: helse field renderers`

---

### Task 7: Card, line and widget views

**Files:**
- Create: `views/themes/helse/card/*.html.twig`, `line/*.html.twig`, `widget/*.html.twig` (lists in File Structure)
- Test: `tests/php/Templates/CardViewsTest.php`

**Interfaces:**
- Consumes: `components/card` (Task 5).
- Each view template only maps content to card parameters. The mapping (headless `ContentCard.tsx` `cardRegistry`):

| Type | Accent | Eyebrow | Meta | Image / avatar | Extra |
|---|---|---|---|---|---|
| article | brand | `eyebrow.article` | `card.byPrefix` + author | image | snippet = intro |
| blog_post | accent | `eyebrow.blog` | date · author | image | snippet = intro |
| news | ink | `eyebrow.news` | date | image | snippet = intro |
| person | brand | `eyebrow.team` | position, email | avatar | footer_cta `card.viewProfile` |
| job_post | accent | `eyebrow.careers` | country codes · `card.postedPrefix` posted_on | icon `job` | — |
| store | brand | `eyebrow.store` | city, country code | image | — |
| pdf | ink | `eyebrow.pdf` | file name · size | thumbnail | href = binary download URL (`prototype_get_binary_download_url_by_content`); `card.pdfNoFile` when empty |
| folder, default, homepage, job_offer, pressrelease | brand | content type name | — | first image | snippet = first text/richtext field, stripped, 160 chars |

- Variants by view type: `card/*` → `default`; `line/*` → `rail`; `widget/*` → `rail`. `widget/author` (content type `user`) → avatar + full name (`prototype_get_user_full_name`).
- `line/pdf` exists although v6d's line `pdf` entry matches `[line]` by mistake. Add that to the handoff's upstream findings list in `docs/superpowers/handoff/` as part of Task 18.

- [ ] **Step 1: Write failing tests.** A data provider over every template in the table and view type renders `FakeContent` with all fields, and asserts the eyebrow key, the accent class, the meta strings and the href. A second provider renders each type with only `name`/`title` set and asserts no exception and no empty `<p>`.
- [ ] **Step 2: Run, expect FAIL.** **Step 3: Implement.** **Step 4: Run, expect PASS.**
- [ ] **Step 5:** On v6d, `helse:check:templates --siteaccess=en --only=content_view.card,content_view.line,content_view.widget --except='*product*'` exits 0.
- [ ] **Step 6: Commit** `feat: card, line and widget views`

---

### Task 8: Rich text: prose, custom tags, custom styles, embeds

**Files:**
- Create: the custom tag and style templates in File Structure, `embed/*.html.twig`, `embed_inline/default.html.twig`, `scss/components/{_richtext,_embed}.scss`
- Modify: `scss/base/_prose.scss` (links), `scss/tokens/_derived.scss` + `tests/scss/tokens.test.mjs` (link contrast), `config/dist/design_helse.yaml` (`content_view_defaults` for `embed`, `embed-inline`)
- Test: `tests/php/Templates/RichTextTest.php`, `tests/php/Templates/EmbedTest.php`

**Interfaces:**
- Custom tags. Templates receive `params` (the attributes) and `content` (inner HTML):
  - `ezyoutube` `{video_url, autoplay}`: `youtube-nocookie.com/embed/<id>` iframe, 16:9, `title` = `richtext.videoTitle`. Accept `watch?v=`, `youtu.be/` and `shorts/` URLs. If no ID can be parsed, render a link to `video_url`.
  - `eztwitter` `{tweet_url}`, `ezfacebook` `{post_url}`: a link card (no third-party script), `richtext.viewPost`.
  - `qualifio` `{campaign, width, height}`: an iframe of the campaign URL (resolve as the connector's own template does; read `vendor/ibexa/connector-qualifio` `custom_tags/qualifio.html.twig` for the variable name). A missing campaign gives a dashed placeholder with `richtext.campaignUnavailable`.
  - `row` `{id}`: flex row (`.rt-row`), wraps on mobile.
  - `card` `{name, button_text, button_link, icon, background}`: a surface card. The backgrounds collapse to tokens: gray/sand → `--surface-muted`; rose_light/rose/purple_light/purple → `--surface-highlight`; green/turquoise → `--success-100`; blue → `--brand-100`.
  - `factbox` `{title}`: an aside with an accent rule.
  - `call_to_action` `{style: primary|secondary}`: wraps the inner link as `.btn--primary|--secondary`.
- Custom styles: `text_heading_inline_1..6` → `<span class="rt-heading rt-heading--N">`; `text_body_lead_large|medium` → `<span class="prose-lead…">`; `button_dark|gray` → `.btn` styled spans. Inline vs block follows the `is_inline` variable Cohesivo passes.
- Embeds (headless `RichText` embed rules):
  - `embed/image` → `<figure>` with the `helse_hero` alias and the caption field.
  - `embed/pdf` → an attachment row (thumbnail, eyebrow, title, size, download pill).
  - `embed/audio` → title + `<audio controls preload="none">`.
  - `embed/chart` → title + the `data` matrix as an accessible table, with `label_series_*` as column headers.
  - `embed/form` → the form (Task 14 completes it; until then, include the field).
  - every other type → `card` with `variant: 'wide'` in `.not-prose`.
  - `embed_inline/default` → a link with the content name.
  
  All embed templates honour Cohesivo's `embedParams` (`link`, `config`). When a `link` param is present it wraps the card.
- `content_view_defaults` in the dist file is a **parameter** (`ibexa.site_access.config.site_group.content_view_defaults`), and parameters replace rather than merge. Copy the core hash from `vendor/ibexa/core/src/bundle/Core/Resources/config/default_settings.yml` and repoint only `embed.default` → `@ibexadesign/embed/default.html.twig`, `embed.image` → `@ibexadesign/embed/image.html.twig`, and `embed-inline.default` → `@ibexadesign/embed_inline/default.html.twig`. Task 13 repoints `line` and `full`.
- **Link contrast:** `--link`/`--link-hover` from a generator palette are checked against `--background` (light) and `--surface` (dark). When the ratio is below 4.5, they fall back to the derived `--brand-on-tint`. Use the same mechanism as Phase 1's contrast-checked foregrounds in `_derived.scss`.

- [ ] **Step 1: Write failing tests**
  - Each custom tag renders from fixed params. `ezyoutube` with `https://youtu.be/abc123XYZ_-` → iframe src `https://www.youtube-nocookie.com/embed/abc123XYZ_-`. `ezyoutube` with `javascript:alert(1)` → no iframe, no `javascript:` href.
  - Each custom style renders its class around `content`.
  - Each embed template renders `FakeContent` of its type.
  - `embed/default` renders `card--wide`.
  - Token test: the `bright` fixture with `$prototypeHyperlinkColor: #ffff00` compiles `--link` to the on-tint fallback, not `#ffff00`.
- [ ] **Step 2: Run, expect FAIL** — `vendor/bin/phpunit --filter 'RichTextTest|EmbedTest' && npm test`.
- [ ] **Step 3: Implement.** Port the visuals from headless `components/richtext/*` and `lib/richtext/render.tsx`.
- [ ] **Step 4: Run, expect PASS.** On v6d: copy the dist file, rebuild assets and clear the cache. `/en/content-types-by-group` and the article bodies render without `fallback` markers (`curl … | grep -c data-fallback-template` → 0 inside `.prose`). Then `helse:check:templates --siteaccess=en --only=richtext,content_view.embed,content_view_defaults.embed --except='*product*'` exits 0.
- [ ] **Step 5: Commit** `feat: rich text custom tags, styles and embeds`

---

### Task 9: Editorial full views: article, blog post, news

**Files:**
- Create: `full/{article,article_with_image_variations,blog_post,news}.html.twig`, `full/_editorial_hero.html.twig`, `scss/components/_hero.scss`
- Modify: `src/lib/Twig/ContentExtension.php`
- Test: `tests/php/Twig/ContentExtensionTest.php`, `tests/php/Templates/EditorialViewsTest.php`

**Interfaces:**
- Produces `helse_reading_minutes(Content $content, array $fieldIdentifiers): int`. It counts the words of the listed richtext/text fields (richtext: `strip_tags` of the XML), divides by 220, rounds up, and returns at least 1.
- `full/_editorial_hero.html.twig` `{ content, eyebrow, kicker_field, title_field, intro_field, image_field, meta: [string], tone: 'light'|'dark' }` renders the article and blog_post hero; the news `dark` tone uses `--surface-dark` and the `brand-900` gradient.
- **article** (`ArticleView.tsx`):
  - kicker from `short_title`, `title`.
  - intro as `prose prose-lead` serif, then the accent rule.
  - meta = author · `editorial.minRead`.
  - full-bleed image (`helse_hero`, 16:9, 21:9 from `sm`, max 34rem).
  - body as `prose prose-dropcap`, then tags.
- **article_with_image_variations:** includes `full/article.html.twig`. Its comment notes that remote ID `440efcafc359069266d72f29eea21e55` has no content on v6d.
- **blog_post** (`BlogPostView.tsx`): body field `description`, meta adds `author_title` and `publish_date`. A "More stories" band (`eyebrow.keepReading`, `heading.moreStories`) shows up to 3 `siblings` hits other than the current one, as `card`s on `--surface-muted`.
- **news** (`NewsView.tsx`):
  - dark hero, kicker pill, date · reading time.
  - body, tags.
  - `press_contact` relation band (`eyebrow.mediaEnquiries`, `heading.pressContact`) and `attachments` band (`eyebrow.downloads`, `heading.attachments`). Each band is only shown when its field is non-empty.
- Every view sets `{% block content %}` inside `@ibexadesign/pagelayout.html.twig` and honours `no_layout` like `_fallback/full`.

- [ ] **Step 1: Write failing tests**
  - `helse_reading_minutes` returns 1 for 0 words, 1 for 220 words and 2 for 221 words.
  - Article: renders the h1 title, the intro with `prose-lead`, the body with `prose-dropcap`, and `editorial.minRead`.
  - Article without an image: no `<img>` and no empty figure.
  - Blog post with 4 sibling hits (one is the current item) renders 3 cards.
  - Blog post with no siblings: no band.
  - News: renders `surface-dark` hero.
  - News: the press contact band is only shown when `press_contact` is non-empty.
- [ ] **Step 2: FAIL. Step 3: Implement. Step 4: PASS.**
- [ ] **Step 5: Commit** `feat: article, blog post and news full views`

---

### Task 10: Listing full views: folder, remote-ID folders, blog, landing page

**Files:**
- Create: `full/{folder,careers,leadership,stores,blog_folder,landing_page}.html.twig`, `full/_listing.html.twig`
- Test: `tests/php/Templates/ListingViewsTest.php`

**Interfaces:**
- `full/_listing.html.twig` `{ content, items (list of Location), eyebrow, heading, count_key, empty_key, featured: Location|null }`:
  - header: kicker `short_name`, h1 name, lead `short_description`.
  - description beside the image (7/5 columns), or full width without an image.
  - `section_heading` with the count (`count.items`).
  - `listing_grid` of `card` views (`ibexa_content::viewAction`, viewType `card`, by `locationId`).
  - `empty_state` when there are no items.
- Controller variables (from `prototype_design_views.yaml`; each template opens with a comment naming the match):
  - **folder:** `children`. If every item is a `person`, the header is `eyebrow.people` + `heading.meetTeam`; otherwise it is `eyebrow.explore` + `heading.inThisSection`.
  - **careers** (`content__careers`, the Careers folder): `jobPosts`, the `eyebrow.careers` listing.
  - **leadership** (`content__our_team`, the Our team folder): `children`, the people variant.
  - **stores** (`content__stores`, the Stores folder): `stores`, a standard listing. The headless app renders this folder with the generic `FolderView`; match that.
  - **blog_folder** (content type `blog`): `children`, already sorted by date. The first item renders as `card` with `variant: 'wide'` from `sm` up and as a default card on mobile (two elements, toggled by CSS). The rest form the grid. Keys: `eyebrow.blog`, `count.postsNewest`, `empty.blogPosts`.
  - **landing_page:** renders the `page` field (Phase 3 layouts) with an sr-only h1. An empty page shows `landing.emptyLead` + a `landing.explore` link to the root.
- The listings show every hit the query returns. The core query types cap at 25, while the headless app paginates 12 per page. Demo folders hold ≤ 9 items, so this is noted in the template comment and in the README "known limits", not built.

- [ ] **Step 1: Write failing tests**
  - Folder with 3 article hits → 3 card renders (assert the `controller` stub params `viewType: card`) and `heading.inThisSection`.
  - Folder with 2 person hits → `heading.meetTeam`.
  - Folder with 0 hits → `empty.section`.
  - Careers reads `jobPosts`; stores reads `stores`; leadership reads `children`.
  - Blog with 4 hits → one wide-variant render + 3 grid items, plus the mobile duplicate of the first item.
  - Landing page with an empty `page` → `landing.emptyLead`.
- [ ] **Step 2: FAIL. Step 3: Implement. Step 4: PASS.**
- [ ] **Step 5: v6d check.** `/en/about-us`, `/en/careers`, `/en/about-us/our-teams`, `/en/about-us/stores`, `/en/news` and `/en/stories` render 200 with no `data-fallback-template` in `<main>`.
- [ ] **Step 6: Commit** `feat: folder, careers, team, stores, blog and landing page views`

---

### Task 11: Entity full views: person, job post, store

**Files:**
- Create: `full/{person,job_post,store}.html.twig`, `scss/components/{_person,_job,_store}.scss`
- Modify: `src/lib/Twig/ContentExtension.php`
- Test: `tests/php/Templates/EntityViewsTest.php`, `tests/php/Twig/ContentExtensionTest.php`

**Interfaces:**
- **person** (`PersonView.tsx`):
  - 3:4 portrait (`helse_portrait`, 4 columns), first + last name, position.
  - `mailto:`/`tel:` pills; the phone link strips spaces.
  - bio lead, then the bio band.
  - "Other team members" (`heading.otherTeamMembers`): up to 3 `card` views of `helse_sibling_locations(location, 'person', 3)`.
- Produces `helse_sibling_locations(Location $location, string $contentTypeIdentifier, int $limit): list<Location>` in `ContentExtension`. It runs `SearchService::findLocations` with `ParentLocationId(parent)`, `ContentTypeIdentifier`, `Visibility(VISIBLE)` and `LogicalNot(LocationId(self))`, sorted by location priority. Search errors return `[]`. It exists because the prototype view config passes no siblings to `person`.
- **job_post** (`JobPostView.tsx`):
  - `MetaRow`: country names, the type and category selection **labels** from the field definition, `card.postedPrefix` posted_on, `job.refPrefix` offer_id.
  - description.
  - apply band (`job.ctaHeading`, `job.ctaBody`, `job.applyButton` → `mailto:` the project information e-mail with subject `job.emailSubject` + title; `job.viewAllRoles` → the Careers folder via `prototype_get_path_by_location_remote_id('content__careers')`).
  - `related_jobs` band (`eyebrow.relatedRoles`).
- **store** (`StoreView.tsx`):
  - name, pin icon + `<address>` (address, zip city, country name).
  - phone/e-mail buttons, description.
  - image + map band (`ibexa_gmap_location` block, fill mode, `h-72 sm:h-80 lg:h-[26rem]` as tokens).
  - stat trio for consultants, products (suffix `+`) and b2b_coordinators (`store.*`), each shown only when non-zero.
- Headless hard-coded `careers@helse.co`; Helse uses the project information e-mail (`helse_project_information().email`), and hides the apply button when it is null.

- [ ] **Step 1: Write failing tests**
  - `helse_sibling_locations` builds the criteria above (stubbed `SearchService`), excludes self, and returns `[]` on an exception.
  - Person: renders `tel:+4712345678` from `+47 123 45 678`.
  - Person without an image: placeholder, no `<img>`.
  - Job post: renders the `R&D` label for selection value `[1]`.
  - Job post with no project e-mail: no apply button, but still the view-all link.
  - Store: products `120` → `120+`; consultants `0` → that stat is not rendered.
- [ ] **Step 2: FAIL. Step 3: Implement. Step 4: PASS.**
- [ ] **Step 5: v6d check.** `/en/about-us/our-teams/theodore-olson`, `/en/careers/data-scientist` and `/en/about-us/stores/helse-paris` render 200 with no fallback marker.
- [ ] **Step 6: Commit** `feat: person, job post and store views`

---

### Task 12: FAQ and FAQ topic with an accordion that works without JS

**Files:**
- Create: `full/{faq,faq_topic}.html.twig`, `scss/components/_faq.scss`, `js/modules/accordion.js`, `tests/js/accordion.test.mjs`
- Modify: `js/helse.js`
- Test: `tests/php/Templates/FaqTest.php`

**Interfaces:**
- **faq:** header (`eyebrow.faq`, name, short_description), then one `<details class="faq__item" data-helse="accordion-item">` per `children` hit:
  - `<summary>` holds an `<h3>` with the question and a chevron.
  - The panel holds an optional image (`helse_card`, `sm:w-40`, 4:3) and the answer (`answer`, else `short_answer`, else `empty.faqAnswer`).
  - Several items can be open at once.
  - No items → `empty.faq`.
  
  The container is `divide-y rounded-2xl border bg-surface shadow-sm` in tokens.
- **faq_topic:** question as the h1, 16:9 image, answer.
- `accordion.js` `init(root)` enhances each `[data-helse="accordion-item"]`. On summary click it prevents the default, animates the panel with the grid-rows trick (`0fr` ↔ `1fr`, 300 ms ease-out), toggles `open` when the opening animation starts and after the closing one ends, and rotates the chevron 180°. Under reduced motion it does not intercept the click at all.
- There is no FAQ content on v6d. Add a "FAQ" section to the styleguide that renders the accordion with three items from the `styleguide.faq.*` keys, so parity and nojs can check it.

- [ ] **Step 1: Write failing tests**
  - PHP: 2 topic hits → 2 `<details>` elements with the question in `<summary>`.
  - PHP: a topic without `answer` uses `short_answer`.
  - PHP: 0 hits → `empty.faq`.
  - JS: a click opens and sets `open`.
  - JS: a second click closes after `transitionend`.
  - JS: with reduced motion the click is not prevented.
  - JS: double init binds once.
- [ ] **Step 2: FAIL. Step 3: Implement. Step 4: PASS.**
- [ ] **Step 5: Commit** `feat: faq views with progressive accordion`

---

### Task 13: Default full and line views and media content types

**Files:**
- Create: `full/{default,qualifio_campaign}.html.twig`, `components/qualifio_frame.html.twig` (the iframe markup moved out of the Task 8 `qualifio` tag, which then includes it)
- Modify: `config/dist/design_helse.yaml` (`content_view_defaults.full.default` → `@ibexadesign/full/default.html.twig`, `line.default` → `@ibexadesign/line/default.html.twig`)
- Test: `tests/php/Templates/DefaultViewsTest.php`, `tests/php/Bundle/DistConfigTest.php`

**Interfaces:**
- **full/default** (`GenericContentView.tsx`, styled):
  - content type tag, h1.
  - first image at `helse_hero`.
  - then every remaining non-empty field except `ibexa_seo`, `ibexa_landing_page` and the image already shown, in definition order, each through `ibexa_render_field`, under a visually hidden `<h2>` with the field name (no `identifier (type)` debug labels).
  
  This covers the configured-but-unthemed types (`audio`, `video` with its `Video` field, `chart`, `pdf`, `image`, `tag`) and any partner content type.
- **full/qualifio_campaign:** name + the campaign iframe (same markup as the `qualifio` custom tag; share it through `components/qualifio_frame.html.twig`).
- `link` and `manifest` have controllers that do not render templates (redirect and JSON). They need nothing; note this in `views/themes/README.md`.
- `DistConfigTest` parses `config/dist/design_helse.yaml`. It asserts:
  - the `content_view_defaults` hash keeps every key of the core hash (`full line text_linked embed embed-inline asset_image`).
  - every template under it starts with `@ibexadesign/` except `text_linked` and `asset_image`, which keep their core values.

- [ ] **Step 1: Write failing tests**
  - `full/default` with an `ibexa_binaryfile` + `ibexa_richtext` + `ibexa_seo` fake renders the first two and not the SEO field.
  - `full/default` with only a name renders the h1 and no empty field list.
  - `DistConfigTest` passes.
- [ ] **Step 2: FAIL. Step 3: Implement. Step 4: PASS.**
- [ ] **Step 5: v6d check.** Copy the dist file and clear the cache. A content item of type `image` (from the media tree, `/media/…` via its location ID, `/en/view/content/<id>/full/1/<locationId>`) renders in the Helse chrome, and `grep -c IbexaCore` on the response is 0. `helse:check:templates --siteaccess=en --only=content_view_defaults` exits 0.
- [ ] **Step 6: Commit** `feat: helse defaults for unconfigured content types`

---

### Task 14: Form Builder forms

**Files:**
- Create: `full/form.html.twig`, `embed/form.html.twig` (replaces the Task 8 placeholder), `fields/ibexa_form_field.html.twig`, `fields/captcha.html.twig`, `form/form_theme.html.twig`, `form_builder/{form_submit_message,form_submit_redirect}.html.twig`, `scss/components/_form.scss`, `js/modules/form-validation.js`, `tests/js/form-validation.test.mjs`
- Test: `tests/php/Templates/FormTest.php`

**Interfaces:**
- `fields/ibexa_form_field.html.twig` defines block `ibexa_form_field`. It applies `{% form_theme form '@ibexadesign/form/form_theme.html.twig' %}` and renders `form(form, {attr: {novalidate: 'novalidate', 'data-helse': 'form', class: 'helse-form'}})`. The form posts natively, so it works without JS.
- `form/form_theme.html.twig` extends `form_div_layout.html.twig` and overrides `form_row`, `form_label` (required `*` marked `aria-hidden` + an sr-only `form.required`), `form_errors` (`<p class="helse-form__error" role="alert">`), `form_widget_simple`, `textarea_widget`, `choice_widget_collapsed` (placeholder `field.select`), `choice_widget_expanded`, `checkbox_widget` and `submit_widget` (pill `btn btn--primary`). It sets `aria-invalid` and `aria-describedby` on fields with errors. Visuals come from headless `FormField.tsx`.
- `fields/captcha.html.twig` keeps Gregwar's block `ajax_captcha_widget` and its markup contract (read `@GregwarCaptcha/captcha.html.twig`). It is restyled, with a reload button labelled `form.captchaReload`.
- **full/form:**
  - `form.eyebrow`, `title`, `sub_title`, `short_description`.
  - a `max-w-xl` card holding `ibexa_render_field(content, 'form')`.
  - `description` below.
- `form_builder/form_submit_message.html.twig` (variables `submit_message`) extends the pagelayout. It renders the headless success panel: `role="status"`, the circle pop and the drawn check (`form-success-in` 320 ms, `form-success-circle-in` 360 ms `cubic-bezier(.34,1.56,.64,1)`, check stroke-dashoffset 24→0 over 400 ms with a 250 ms delay; reduced motion shows the final state). The heading is `form.successHeading` and the body is `submit_message`. `form_submit_redirect.html.twig` (`redirect_url`) renders a meta refresh + a link (`form.redirecting`).
- `form-validation.js` `init(root)` on `[data-helse="form"]`:
  - validates `required` and `type=email` (`/^[^\s@]+@[^\s@]+\.[^\s@]+$/`) on submit for all fields, and on blur/change once a field has been touched.
  - writes the error into the same `<p role="alert">` structure the theme uses (`form.required`, `form.invalidEmail` from `data-` attributes the theme prints, so JS carries no strings).
  - adds `.form-field-shake` for 400 ms to each newly invalid field.
  - blocks submit while there are errors.
  
  The headless shake rule is broken (class added, no animation applied); Helse applies `animation: form-shake 400ms` under `prefers-reduced-motion: no-preference`, as the spec asks.

- [ ] **Step 1: Write failing tests**
  - PHP: the form theme renders a `FormView` from a real Symfony `FormFactory` (`Forms::createFormFactoryBuilder()` with the Twig form renderer) with a required text field, an email field, a select and a checkbox. Assert the labels, the required marker, the select placeholder key and the submit pill.
  - PHP: the same form after `submit([])` renders `aria-invalid="true"` and a `role="alert"` error, and keeps the entered values.
  - PHP: `form_submit_message` renders `role="status"` with the message.
  - JS: submitting with an empty required field prevents the submit, shows the error and adds the shake class.
  - JS: a valid form submits.
  - JS: an invalid e-mail shows the email error on blur after touch.
- [ ] **Step 2: FAIL. Step 3: Implement. Step 4: PASS.**
- [ ] **Step 5: v6d check, without JS too.**
  - `/en/forms/contact-us` renders in Helse. Submitting empty with JS disabled (`curl -X POST` with the CSRF token scraped, or the Task 18 nojs spec) re-renders with inline errors.
  - A valid submission shows the success panel.
  - Delete the test submissions afterwards in the back office (Forms → Submissions) and note it in `docs/dev-environment.md`.
- [ ] **Step 6: Commit** `feat: form builder forms with native submit, client validation and success state`

---

### Task 15: Search page

**Files:**
- Create: `full/search.html.twig`, `scss/components/_search.scss`
- Test: `tests/php/Templates/SearchTest.php`

**Interfaces:**
- Consumes prototype-base `SearchController::search`, which renders `@ibexadesign/full/search.html.twig` with:
  - `form` (FormView `search[query]`, `search[page]`, `search[limit]`, GET).
  - `results` (list of Content).
  - `pager` (Pagerfanta, 10 per page).
  
  Without a query, only `form` is passed.
- Layout (headless `app/[locale]/search/page.tsx`):
  - hero with `search.eyebrow` and h1 `search.h1Prefix` + the query (or `search.h1Fallback`).
  - `<form role="search" method="get">` rendering `form` through the Helse form theme (input `minlength="2"`, `search.submit`).
  - `count.results`.
  - results grouped by content type on the current page: groups ordered by size, then type identifier. Each has a `section_heading` (`sectionEyebrow.<type>`, `section.<type>`) and a `listing_grid` of `card` views; each group is a `.reveal` with `--reveal-delay: min(i,4)*80ms`.
  - `components/pagination` with `search[query]` kept.
  
  The states no query, no results and error all use `empty_state` with the `search.noQuery*`, `search.noResults` and `search.error*` keys. Provide `section.<type>` and `sectionEyebrow.<type>` keys for every type in `base_search.content_type_identifiers` plus `default`.
- Grouping is per page (prototype-base pages at 10). The headless app groups 200 results in one page. This is recorded in the template comment.

- [ ] **Step 1: Investigate the Phase 1 finding** that `/en/search` redirects anonymous visitors to `/en/login` on v6d. Run `curl -sI 'http://127.0.0.1:8000/en/search?search%5Bquery%5D=helse'` and find the cause (anonymous role policies, a firewall `access_control`, or the controller). Fix it on the instance if it is instance config, and record the fix in `docs/dev-environment.md` and in the README's install notes. If the cause is in prototype-base, add it to the handoff's upstream findings and stop to report before working around it.
- [ ] **Step 2: Write failing tests**
  - No `results` → the `search.noQueryHeading` empty state and the form.
  - 3 articles + 1 person → the article group first with 3 cards, then the person group.
  - Reveal delays are 0 ms and 80 ms.
  - The query is HTML-escaped in the h1 (`<script>` → `&lt;script&gt;`).
  - Pagination links keep `search[query]`.
- [ ] **Step 3: FAIL. Step 4: Implement. Step 5: PASS.** On v6d, `/en/search?search[query]=helse` renders 200 in Helse for an anonymous visitor.
- [ ] **Step 6: Commit** `feat: helse search page`

---

### Task 16: ⌘K search overlay and suggest endpoint

**Files:**
- Create: `src/lib/Controller/SearchSuggestController.php`, `views/themes/helse/layout/search_overlay.html.twig`, `scss/components/_search-overlay.scss`, `js/modules/search-overlay.js`, `tests/js/search-overlay.test.mjs`
- Modify: `config/dist/routes.yaml`, `config/services.yaml`, `views/themes/helse/layout/header.html.twig` (the trigger gets `data-helse="search-open"` and an `aria-keyshortcuts="Meta+K Control+K"` attribute), `pagelayout.html.twig` (include the overlay before `footer_scripts`), `views/themes/README.md` (`helse_commerce` overriding `header_actions` does not affect search)
- Test: `tests/php/Controller/SearchSuggestControllerTest.php`, `tests/php/Templates/HeaderTest.php`

**Interfaces:**
- Route `helse.search_suggest`, `GET /_helse/search/suggest`, query `q`. It answers 200 `application/json` with `Cache-Control: private, no-store`:
  - `{ "hits": [{ "id": int, "name": string, "typeLabel": string, "snippet": string|null, "href": string }], "totalCount": int }`.
  - `q` shorter than 2 characters (after trim) → `{hits: [], totalCount: 0}` with no search call.
  - A search exception → `{hits: [], totalCount: 0, error: true}`, logged on channel `helse`.
- `SearchSuggestController::__invoke(Request $request): JsonResponse`, built on `SearchService::findContent`:
  - `Criterion\LogicalAnd` of `FullText(q)`, `ContentTypeIdentifier(<types>)`, `Subtree(<tree root path string>)` and `Visibility(VISIBLE)`.
  - limit 8, using the siteaccess `languages` as the language filter with `useAlwaysAvailable`.
  - `<types>` is the same list the search page uses (`base_search.content_type_identifiers`; read it the way prototype-base's `SearchController` does).
  - `typeLabel` is the content type name in the current language.
  - `snippet` is the first non-empty `ibexa_text` or richtext field, tags stripped, whitespace collapsed, cut to 160 characters on a word boundary with `…`.
  - `href` is generated with `ibexa.url.alias` for the main location.
  - Names and snippets are plain text; the JS inserts them with `textContent`.
- `layout/search_overlay.html.twig` is a `<dialog class="search-overlay" data-helse="search-overlay" aria-labelledby>` containing:
  - the title `search.dialogTitle` (sr-only).
  - an `<input role="combobox" aria-expanded aria-controls aria-activedescendant aria-autocomplete="list">` labelled `search.queryLabel`, placeholder `search.placeholder`.
  - a `<ul role="listbox">`.
  - a status region (`aria-live="polite"`).
  - a "view all" link template.
  - a footer of key hints (`search.navigate`, `search.open`, `search.kbdClose`).
  - a close button `search.close`.
  
  Every translated string is printed into `data-` attributes so the JS holds no copy (`search.hint`, `search.empty` with a `%query%` placeholder, `search.error`, `search.viewAll` with `%count%`). The suggest URL comes from `path('helse.search_suggest')` and the full search URL from `path('base.search')`.
- `search-overlay.js` `init(root)`:
  - **Opening and closing:** a click on `[data-helse="search-open"]` calls `preventDefault()` and `showModal()`. ⌘K/Ctrl+K toggles it from anywhere. Esc closes it (native `cancel`) and restores focus to the trigger. Clicking the backdrop closes it.
  - **Focus:** Tab and Shift+Tab wrap inside the dialog. While the dialog is open, body scroll is locked (`overflow: hidden` on `<html>`).
  - **Querying:** input is debounced 250 ms. Below 2 characters the overlay shows the hint. While a request is pending it shows 4 skeleton rows. Each keystroke aborts the previous fetch, and a response for a query that is no longer current is ignored.
  - **Results:** ↑/↓ move `aria-activedescendant` (wrapping). Enter navigates to the active `href`. Hover sets the active row. When `totalCount > hits.length`, a "view all" link appears with `?search[query]=…`.
  - Without JS the trigger stays a link to the search page.
- Visuals (headless `SearchOverlay.tsx`): backdrop `ink-900` at 55% with `backdrop-filter: blur`; panel `max-w-xl`, `max-h: 76vh`, `rounded-2xl`, translucent surface; `search-backdrop-in` 180 ms and `search-panel-in` 200 ms (scale .97, -8px). Under reduced motion there is no animation.

- [ ] **Step 1: Write failing tests**
  - PHP, with a stubbed `SearchService`, `ContentTypeService` and router:
    - `q=a` → no search call, empty hits.
    - `q=helse` → criteria include `Subtree` and `Visibility`, limit 8, and the hit shape is correct.
    - A snippet from a 300-character richtext is ≤ 161 characters and ends with `…`.
    - A thrown exception → `error: true`, status 200.
    - The `Cache-Control` header is `private, no-store`.
  - JS (jsdom, fake timers, stubbed `fetch`, `HTMLDialogElement.showModal` polyfilled in the helper):
    - Ctrl+K opens and focuses the input.
    - Typing `h` shows the hint and makes no fetch.
    - Typing `he` fetches once after 250 ms.
    - Typing `hel` before the `he` response arrives aborts the `he` fetch, and the late `he` response does not render.
    - ArrowDown twice sets `aria-activedescendant` to the second option.
    - Enter navigates (stub `location.assign`).
    - `{hits: [], totalCount: 0}` renders the empty text with the query as text, not HTML (`<img onerror>` stays literal).
    - `error: true` renders the error text.
    - Escape closes and focuses the trigger.
    - Double init opens once per shortcut.
  - `HeaderTest`: the trigger is an `<a href>` to `base.search` with `data-helse="search-open"`.
- [ ] **Step 2: FAIL. Step 3: Implement. Step 4: PASS** — `vendor/bin/phpunit --filter SearchSuggest && npm test`.
- [ ] **Step 5: v6d check.** Copy the route file again. `curl 'http://127.0.0.1:8000/en/_helse/search/suggest?q=helse'` returns JSON with ≤ 8 hits whose `href` starts with `/en/`. In the browser, ⌘K opens the overlay and Enter on a result navigates.
- [ ] **Step 6: Commit** `feat: search overlay with suggest endpoint`

---

### Task 17: Error pages (404, 403, 500)

**Files:**
- Create: `exceptions/{404,403,general}.html.twig`, `exceptions/_error_page.html.twig`, `scss/components/_error-page.scss`
- Maybe create: `src/lib/EventSubscriber/EncoreResetSubscriber.php` (Step 1 decides)
- Test: `tests/php/Templates/ErrorPagesTest.php`

**Interfaces:**
- prototype-base `ExceptionSubscriber` (prod only) renders these templates with **no variables**. They extend the pagelayout and must render with an empty context (no `content`, `location` or `exception`).
- `_error_page.html.twig` `{ code_label, eyebrow, heading, message, primary: {href, label}, secondary: {href, label}|null, tone: 'brand'|'danger' }` ports `NotFoundContent.tsx`:
  - two blurred token-coloured blobs (`--brand-100`, `--accent-200`; `danger` tone uses `--danger-100`).
  - a giant serif code (`6rem`, from `sm` `8.5rem`, `--brand-500` at 90%) that is `aria-hidden`.
  - h1, lead, accent rule, two buttons.
- The pages:
  - **404:** keys `notFound.eyebrow|heading|message|home|search`. Primary goes to the site root (`path(ibexa.rootLocation)`), secondary to the search page.
  - **403:** keys `forbidden.eyebrow|heading|message|home|login` (new keys, add them to the review list). Secondary goes to the login route.
  - **general (500):** `error.generic.*`, a primary "try again" link to `app.request.uri` (`error.retry`), and a secondary home link (`error.home`).
- Each sets `<meta name="robots" content="noindex">` through the `header_meta` block.

- [ ] **Step 1: Check the Encore reset.** Read `vendor/ibexa/prototype-base/src/lib/EventSubscriber/ExceptionSubscriber.php`. If it only resets the `ezplatform` entrypoint lookup, a Twig runtime error mid-page can leave the `ibexa` build's entrypoint lookup marked as already rendered, and the error page then loses `helse-styles`. Reproduce on v6d: add a prospect theme template `full/article.html.twig` containing `{{ undefined_function() }}`, request an article, and check whether the 500 response contains `helse-styles`. If it does not, add `EncoreResetSubscriber` (same event, priority just above prototype-base's) that resets the `ibexa` entrypoint lookup, with a unit test. Remove the broken template afterwards.
- [ ] **Step 2: Write failing tests**
  - Each page renders with an empty context under `strict_variables`.
  - 404 has 2 buttons, `notFound.heading` and `aria-hidden` on the code.
  - The robots noindex meta is present.
  - general links to the request URI.
- [ ] **Step 3: FAIL. Step 4: Implement. Step 5: PASS.** On v6d: `/en/does-not-exist` → 404 with the Helse 404 (status 404, no `data-fallback-template`). `/en/admin-only-path` (or a hidden location) → 403 page. The Step 1 reproduction → 500 page with styles.
- [ ] **Step 6: Commit** `feat: helse error pages`

---

### Task 18: Parity, smoke, accessibility, coverage and docs

**Files:**
- Modify: `tests/e2e/pages.mjs`, `tests/e2e/{parity,smoke,nojs,a11y}.spec.mjs`, `docs/coverage-matrix.md` (regenerated), `docs/translations-needing-review.md`, `docs/dev-environment.md`, `README.md`, `views/themes/README.md`, `src/bundle/Resources/public/README.md`, `views/themes/helse/styleguide/index.html.twig`, `docs/superpowers/handoff/` (new Phase 2 handoff)

**Interfaces:**
- `pages.mjs` adds `main` to `regions` for every page and adds these pages (Twig path / headless path; verify each headless path in the running app, because `our-teams` vs `our-team` and the form URL differ between the surveys):
  - article `/en/about-us/our-mission`
  - blog folder `/en/stories`
  - blog post `/en/stories/how-helse-is-supporting-leaders-in-mental-health`
  - news folder and news item (already present)
  - person `/en/about-us/our-teams/theodore-olson`
  - job post `/en/careers/data-scientist`
  - careers `/en/careers`
  - team `/en/about-us/our-teams`
  - stores `/en/about-us/stores`
  - store `/en/about-us/stores/helse-paris`
  - form `/en/forms/contact-us` (headless reaches it at `/en/-/l/412`)
  - search with a query (`/en/search?search[query]=helse` vs `/en/search?q=helse`)
  - 404 `/en/does-not-exist`
  
  Main-region threshold: start at `0.03`. Raise it for a single page only with a comment that names the cause: the search page groups per page of 10, and the listing count text differs.
- nojs spec adds:
  - the styleguide FAQ item opens through `<summary>`.
  - the contact form submits empty and shows inline errors.
  - the search trigger navigates to the search page.
  - `.reveal` content is visible on `/en/news`.
- a11y spec adds axe on the article, the search results page, the contact form, the 404 page and the styleguide (with the overlay open). It runs in light and dark, and again with the teal palette.
- smoke additionally fails on any `data-fallback-template` inside `<main>` for content whose type Phase 2 covers. Exempt product and landing-page block markers (Phase 3/4), using a list in `pages.mjs`.
- The styleguide gains these sections: card variants, field renderers, rich text (every custom tag and style), embeds, FAQ, form controls and errors, search overlay (an open static instance), and error page.

- [ ] **Step 1:** Extend the specs and pages. Start v6d and the headless app (commands in `docs/dev-environment.md`). Run `npm run test:e2e`.
- [ ] **Step 2:** Fix the parity, smoke, nojs and a11y failures in the owning templates and styles until everything passes. Record any per-page threshold change, with its reason, in `pages.mjs`.
- [ ] **Step 3: Coverage.** On v6d run `helse:check:templates --siteaccess=en --report=<repo>/docs/coverage-matrix.md`, then `helse:check:templates --siteaccess=en --only=content_view.full,content_view.line,content_view.embed,content_view.card,content_view.widget,content_view_defaults,field_templates,richtext --except='*product*,*catalog*'`. Expected: exit 0. Rows still `missing` are Phase 3 (blocks, layouts, block-only view types), Phase 4 (product, storefront, security, user settings) or out of scope; list them in the handoff.
- [ ] **Step 4: Docs.**
  - README: the field templates and `content_view_defaults` config split, the dist file and how to copy it, the search overlay endpoint, the error pages, the Form Builder theme, and the known limits (listings show up to 25 items; search groups per page).
  - Theme README: the view-type → card-variant map and the remote-ID folder templates.
  - `docs/translations-needing-review.md`: every new key without a headless source.
  - A Phase 2 handoff in the Phase 1 format, including upstream findings (`line/pdf` matcher, any search access finding) and what Phase 3 needs.
- [ ] **Step 5: Full verification.** Run all of these and paste their outputs into the handoff:
  - `vendor/bin/phpunit`
  - `npm test`
  - `npm run lint:scss`
  - on v6d: `helse:check:translations`, `helse:lint:raw-text`, and the scoped `helse:check:templates` from Step 3
  - `npm run test:e2e`
- [ ] **Step 6: Commit** `test: phase 2 parity, smoke, nojs and a11y coverage; docs and handoff`
