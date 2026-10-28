# Site Factory accepts a host with a port and a path with a leading slash that the matcher never matches

**Package and version seen:** `ibexa/site-factory` 6.0.x-dev.

## Summary

The public access form validates the host with `HostnameWithOptionalPort`, so `host:port` is accepted, and the path field has no constraint, so `/some-path` is accepted. The siteaccess matcher compares the stored host with `Request::getHost()`, which never contains a port, and the stored path with the first path element of the request, which never contains a slash. A site saved with either never matches and its URLs fall through to the default siteaccess.

## Steps to reproduce

1. On an install with Site Factory, create a site and, in its public access, enter host `127.0.0.1:8000` and path `/my-site` (the form accepts both).
2. Request `http://127.0.0.1:8000/my-site/`.
3. Edit the site to host `127.0.0.1` and path `my-site` and request it again.

## Expected

Either the form rejects values the matcher cannot match, or the matcher strips the port and the leading slash.

## Actual

With step 1's values the request is served by the default siteaccess (on the observed install, its 404 page, with the default siteaccess named in the page's `SiteAccess` meta tag). With step 3's values the site answers 200.

## Evidence

- `vendor/ibexa/site-factory/src/bundle/Form/Type/SiteMatcherConfigurationType.php:24-35`: `host` has `NotBlank` and `HostnameWithOptionalPort`; `path` has no constraints.
- `vendor/ibexa/site-factory/src/bundle/Validator/Constraints/HostnameWithOptionalPortValidator.php:26-35`: splits on the first `:` and validates the port.
- `vendor/ibexa/site-factory/src/bundle/Form/DataTransformer/DomainNameTransformer.php:33-35`: only an `http://` / `https://` prefix is removed.
- `vendor/ibexa/site-factory/src/lib/SiteAccessMatcher.php:32-38`: `match()` passes `Request::getHost()` to the handler and compares the stored `site_matcher_path` to the first path element with `===`.
- `vendor/ibexa/site-factory/src/lib/Request/PathinfoExtractor.php:13-22`: the first path element is `explode('/', $pathInfo)[1]`, without a slash.

## Suggested fix

Normalise on save: strip a leading and trailing slash from the path, and either remove the port from the host or make the matcher compare `Request::getHttpHost()`. Add the matching validation message so an unusable value is refused with an explanation.

## Helse workaround

Documented in design-helse's developer notes: enter the host without a port and the path without a slash. The three Helse variant sites on the observed install were corrected that way.

Observed on an Ibexa DXP 6.0.x-dev install with design-helse; the stock code path is cited above.
