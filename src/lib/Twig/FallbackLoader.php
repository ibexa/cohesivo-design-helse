<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Twig;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Twig\Error\LoaderError;
use Twig\Loader\LoaderInterface;
use Twig\Source;

/**
 * Last loader in Twig's chain: serves a styled `_fallback/` template for any `@ibexadesign/` name that no real
 * template answers, so a content type, view type or Page Builder block without a Helse template yet renders
 * inside the Helse chrome instead of failing with a 500.
 *
 * Cohesivo's view configuration (prototype packages, project config) points at many `@ibexadesign/...` templates
 * that a design may not ship. Because this loader sits after the design-engine loader in the chain, it is only
 * asked about names the real themes cannot resolve.
 *
 * Block-only view types that Helse draws with another view's template (`card_tall`, `carousel`, `targeting`, …) are
 * answered first, with that template (VIEW_TYPE_ALIASES, PATH_ALIASES), not with a placeholder.
 *
 * The fallback is looked up through the design-engine loader itself, so it follows the active design: in a
 * siteaccess whose design does not include the Helse theme (the back office) the fallback does not exist and
 * this loader stays silent.
 */
final class FallbackLoader implements LoaderInterface
{
    public const string LOG_MESSAGE = 'helse.fallback: no template for "{template}", rendering "{fallback}"';

    private const string NAMESPACE = '@ibexadesign/';
    private const string FALLBACK_DIRECTORY = '_fallback';
    private const string EXTENSION = '.html.twig';

    /**
     * Block-only view types (rendered by Page Builder blocks, not by content type rules) => the Helse view directory
     * that renders the same content. The prototype packages configure `@ibexadesign/<view type>/<content type>.html.twig`
     * for them; Helse draws every one of those as a card (or, for the wide image teaser, as an embed), so they alias
     * to the shipped template instead of each needing a copy. This is a design decision, not a missing template: the
     * gate reports it as `alias` and it does not fail.
     */
    public const array VIEW_TYPE_ALIASES = [
        'card_tall' => 'card',
        'card_dark' => 'card',
        'postcard' => 'card',
        'teaser' => 'card',
        'carousel' => 'card',
        'collection' => 'card',
        'gallery' => 'card',
        'swiper' => 'card',
        'side_by_side' => 'card',
        'flipbox' => 'card',
        'reference' => 'card',
        'portal_widget' => 'card',
        'recommendation' => 'card',
        'tabs' => 'card',
        'accordion' => 'card',
        'targeting' => 'card',
        'block_teaser_image_wide' => 'embed',
    ];

    /**
     * Template path (without `.html.twig`) => Helse template path, for a configured path that does not start with
     * its view type's name or names a template no design has. Checked before VIEW_TYPE_ALIASES; while the target does
     * not exist the view type alias applies as if the path were not listed.
     * - prototype-page configures the `block_teaser_image_wide` view type for images as `teaser/image/wide.html.twig`, a
     *   path that the view type alias cannot reach (and `teaser` aliases to card).
     * - prototype-design-base's `recommendation.product` view names `recommendation/product_from_catalog.html.twig`,
     *   which exists in no design (not even Creamy); it is a product card.
     */
    public const array PATH_ALIASES = [
        'teaser/image/wide' => 'embed/image',
        'recommendation/product_from_catalog' => 'card/product',
    ];

    /** First path segment after `@ibexadesign/` => fallback template. */
    private const array MAP = [
        'full' => 'full',
        'line' => 'line',
        'embed' => 'embed',
        'embed_inline' => 'embed',
        'card' => 'card',
        'blocks' => 'block',
        'layouts' => 'layout',
        // Whole pages that Cohesivo core, ibexa/user, prototype-base and storefront render directly from a controller
        // or a siteaccess setting (login, registration, password forms, error pages, search): the partial `any`
        // note would be the entire response, without doctype, styles or navigation.
        'security' => 'page',
        'user' => 'page',
        'account' => 'page',
        // Phase 5: the corporate portal's pages and the admin-theme pages its controllers render.
        'customer_portal' => 'page',
        'corporate_account' => 'page',
        'exceptions' => 'page',
        'errors' => 'page',
        'search' => 'page',
    ];

    /** Top-level page layouts other than Helse's own (Creamy's `security_pagelayout.html.twig`): children extend them. */
    private const string PAGE_LAYOUT_PATTERN = '#^[a-z0-9_]*pagelayout\.html\.twig$#';

    /** E-mail bodies may sit under a page prefix (`user/…/mail/…`); they must never get the site chrome. */
    private const string MAIL_SEGMENT = '/mail/';
    private const string MAIL_BASENAME = 'mail.html.twig';

    /**
     * Rich text custom tag and custom style templates get the already-rendered inner text as `content`; the generic
     * `any` note would replace an editor's paragraph, so they pass that text through instead.
     */
    private const array PREFIX_MAP = [
        'field_type/ibexa_richtext/' => 'richtext',
        'fields/ibexa_richtext/' => 'richtext',
        // The prefix `ibexa/fieldtype-richtext` uses for `ezyoutube`, `eztwitter` and `ezfacebook`.
        'ibexa_richtext/' => 'richtext',
    ];

    /**
     * Two-segment page prefixes under a directory that is not a page directory as a whole (`storefront/` also holds
     * the cart partials): the storefront's login, registration, password and user settings pages. Mail names inside
     * them keep `any`, like every page prefix.
     */
    private const array PAGE_PREFIXES = [
        'storefront/security/',
        'storefront/user',
    ];

    private const string DEFAULT_FALLBACK = 'any';

    /** @var array<string, true> */
    private array $logged = [];

    public function __construct(
        private readonly LoaderInterface $designLoader,
        private readonly ?LoggerInterface $logger = new NullLogger(),
        private bool $enabled = true,
    ) {
    }

    /**
     * `helse:check:templates` turns fallbacks off to see which templates are really missing.
     *
     * Twig's ChainLoader memoises `exists()` per name, so switch before the first template is resolved.
     */
    public function setEnabled(bool $enabled): void
    {
        $this->enabled = $enabled;
    }

    /**
     * The Helse template that stands in for `$name` when it is an aliased block-only view (see VIEW_TYPE_ALIASES), or
     * null. Independent of {@see setEnabled()}: `helse:check:templates` asks it with the fallbacks off.
     *
     * An aliased view type resolves to the same-named template of its target directory, else the target's `default`.
     */
    public function aliasTarget(string $name): ?string
    {
        if (!str_starts_with($name, self::NAMESPACE) || !str_ends_with($name, self::EXTENSION)) {
            return null;
        }

        $path = substr($name, strlen(self::NAMESPACE), -strlen(self::EXTENSION));
        if (isset(self::PATH_ALIASES[$path])) {
            $target = self::NAMESPACE . self::PATH_ALIASES[$path] . self::EXTENSION;
            if ($this->designLoader->exists($target)) {
                return $target;
            }
        }

        if (!str_contains($path, '/')) {
            return null;
        }
        [$directory, $rest] = explode('/', $path, 2);
        if (!isset(self::VIEW_TYPE_ALIASES[$directory])) {
            return null;
        }

        $targetDirectory = self::NAMESPACE . self::VIEW_TYPE_ALIASES[$directory] . '/';
        foreach ([$rest, 'default'] as $candidate) {
            if ($this->designLoader->exists($targetDirectory . $candidate . self::EXTENSION)) {
                return $targetDirectory . $candidate . self::EXTENSION;
            }
        }

        return null;
    }

    public function exists(string $name): bool
    {
        return $this->resolve($name) !== null;
    }

    public function getSourceContext(string $name): Source
    {
        $fallback = $this->resolveOrFail($name);
        $source = $this->designLoader->getSourceContext($fallback);

        // Keep the requested name: `_self` and Twig's error messages then point at the missing template.
        return new Source($source->getCode(), $name, $source->getPath());
    }

    public function getCacheKey(string $name): string
    {
        // Per requested name, because the compiled class embeds the template name returned above.
        return $this->designLoader->getCacheKey($this->resolveOrFail($name)) . '#' . $name;
    }

    public function isFresh(string $name, int $time): bool
    {
        return $this->designLoader->isFresh($this->resolveOrFail($name), $time);
    }

    private function fallbackFor(string $path, string $directory): string
    {
        foreach (self::PREFIX_MAP as $prefix => $fallback) {
            if (str_starts_with($path, $prefix)) {
                return $fallback;
            }
        }

        if ($directory === '' && preg_match(self::PAGE_LAYOUT_PATTERN, $path) === 1) {
            return 'page';
        }

        $fallback = self::MAP[$directory] ?? self::DEFAULT_FALLBACK;
        foreach (self::PAGE_PREFIXES as $prefix) {
            if (str_starts_with($path, $prefix)) {
                $fallback = 'page';
            }
        }

        return $fallback === 'page' && $this->isMail($path) ? self::DEFAULT_FALLBACK : $fallback;
    }

    private function isMail(string $path): bool
    {
        return str_contains($path, self::MAIL_SEGMENT) || basename($path) === self::MAIL_BASENAME;
    }

    private function resolveOrFail(string $name): string
    {
        return $this->resolve($name) ?? throw new LoaderError(sprintf('Template "%s" has no Helse fallback.', $name));
    }

    private function resolve(string $name): ?string
    {
        if (!$this->enabled || !str_starts_with($name, self::NAMESPACE)) {
            return null;
        }

        $path = substr($name, strlen(self::NAMESPACE));
        $directory = str_contains($path, '/') ? strstr($path, '/', true) : '';
        // A missing fallback must surface as a real error, not be mapped onto another fallback.
        if ($directory === self::FALLBACK_DIRECTORY) {
            return null;
        }

        $alias = $this->aliasTarget($name);
        if ($alias !== null) {
            return $alias;
        }

        $fallback = self::NAMESPACE . self::FALLBACK_DIRECTORY . '/' . $this->fallbackFor($path, $directory) . '.html.twig';
        if (!$this->designLoader->exists($fallback)) {
            return null;
        }

        if (!isset($this->logged[$name])) {
            $this->logged[$name] = true;
            $this->logger?->warning(self::LOG_MESSAGE, ['template' => $name, 'fallback' => $fallback]);
        }

        return $fallback;
    }
}
