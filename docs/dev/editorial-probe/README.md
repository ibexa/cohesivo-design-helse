# Helse editorial probe (development only)

The package shows an "Unsupported block" label for a Page Builder block whose template Helse does not ship, but only
to editors (Page Builder, preview, debug): `_fallback/block.html.twig` is guarded by `helse_is_editorial()`, and a
visitor gets nothing. The block showcase has only supported blocks, so it can never show the label. This probe is a
view of the stock `richtext` block with no Helse template (`helse_unsupported_probe`), on a page of its own, so `tests/e2e/editorial.spec.mjs` can check both sides.

Nothing here is installed by the package. Installing it on an instance is a deliberate step by the instance's owner.

## Based on

- Block config: the `ibexa_fieldtype_page.blocks` entries of the prototype (`config/packages/prototype_page_blocks.yaml`
  on v6d) and `vendor/ibexa/page-builder/src/bundle/Resources/config/blocks.yaml` (v6d).
- Migration: the `content` create step of `vendor/ibexa/migrations`, in the shape of `docs/dev/migrations/helse_block_showcase.yaml`
  (the `page` field value is `layout`, `zones`, `blocks` with `id`, `type`, `name`, `view`, `visible`, `attributes`).
- Preview URL: `ibexa.page_builder.content.preview` (`vendor/ibexa/page-builder/src/bundle/Resources/config/routing_preview.yaml`),
  `/admin/content/preview/{contentId}/{versionNo}/{language}/site_access/{siteAccessName}/{locationId}`. It is the source
  of the Page Builder's preview iframe (`#page-builder-preview` in `page_builder/edit.html.twig`): `PageController::previewAction`
  forwards to `ibexa.version.preview` and returns the rendered page, with the route default `editorial_mode: true`, so
  `helse_is_editorial()` is true there (`HelseExtension::isEditorial`, main request attribute). The test asserts on that page directly.

## Install on a dev instance

1. Copy the block view config (it adds one view to `richtext`; a block type of its own would not be allowed on the
   landing page without changing the content type): `cp docs/dev/editorial-probe/helse_probe_block.yaml <ibexa-dir>/config/packages/`.
2. Copy the migration and run it:
   `cp docs/dev/migrations/helse_editorial_probe.yaml <ibexa-dir>/src/Migrations/Ibexa/migrations/` then
   `php bin/console ibexa:migrations:migrate --file=helse_editorial_probe.yaml`.
3. Clear the cache (`cache:clear` then `cache:warmup`, `--env=prod` on a prod-mode instance).
4. Note the new content's id, version and main location id (back office, or the migration's references), then export
   for the run only (never write logins to a file):

```bash
export HELSE_E2E_EDITOR=<editor login> HELSE_E2E_EDITOR_PASSWORD=<password>   # a user who may edit landing pages
export HELSE_EDITORIAL_PROBE_PATH=/en/forms/helse-editorial-probe
export HELSE_EDITORIAL_PROBE_CONTENT_ID=<content id> HELSE_EDITORIAL_PROBE_LOCATION_ID=<location id>
# optional: HELSE_EDITORIAL_PROBE_VERSION (default 1), HELSE_EDITORIAL_PROBE_SITEACCESS (default en)
npx playwright test --project=editorial
```

On v6d (2026-11-11): content 497, version 1, location 496. While it is installed `helse:check:templates` reports the
probe view as `missing`; remove it, or add `--except='block.richtext.helse_unsupported_probe'`, before a gate run.

## Remove

Delete the "Helse editorial probe" content item in the back office, remove `helse_probe_block.yaml` from
`config/packages/`, delete the migration copy, and clear the cache.
