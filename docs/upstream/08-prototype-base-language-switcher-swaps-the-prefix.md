# prototype-base's language switcher swaps the siteaccess prefix instead of linking the translated URL

**Package and version seen:** `ibexa/prototype-base` dev-v6-dev.

## Summary

Each language switcher entry is built as `'/' . <siteaccess> . <current path>`. It replaces the prefix and keeps the requested path. On a content item whose URL alias differs per language, the link for the other language points at an address that does not exist, and the visitor lands on a 404.

## Steps to reproduce

1. Use an install with prototype-base's switcher and content whose URL alias is translated, for example an `fr` alias `about-us/nos-mission` for the English `about-us/our-mission`.
2. Open `http://127.0.0.1:8000/fr/about-us/nos-mission` and follow the switcher's English or German link: it is `/en/about-us/nos-mission` (or `/de/...`).
3. That address answers 404 (checked with curl on the observed install).

## Expected

The link for a language goes to that translation's own URL (the other alias of the same location), or to the siteaccess home if there is none.

## Actual

`/<other siteaccess>/<the current language's alias>`, a 404 for any translated alias.

## Evidence

- `vendor/ibexa/prototype-base/src/bundle/Templating/Twig/LanguageSwitcherExtension.php:83`: `getTranslationSiteAccess($language)` gives only the siteaccess name.
- `vendor/ibexa/prototype-base/src/bundle/Templating/Twig/LanguageSwitcherExtension.php:99`: `'uri' => '/' . $siteAccessName . ($this->globalHelper->getRequestedUriString())`.
- `vendor/ibexa/core/src/lib/MVC/Symfony/Templating/GlobalHelper.php:94-100`: `getRequestedUriString()` returns the request's `semanticPathinfo`, the path in the current language.

## Suggested fix

Generate each link with the router for the current location and the target language (for example `ibexa_path(location, {siteaccess: <name>})` or the `ez_urlalias` generator with the `siteaccess` parameter), and fall back to the other siteaccess's home when the content has no translation there.

## Helse workaround

design-helse's header uses its own switcher (`src/lib/Twig/LanguageSwitcherExtension.php`), which links each translation's own URL. Only sites using prototype-base's template are affected.

Observed on an Ibexa DXP 6.0.x-dev install with design-helse; the stock code path is cited above.
