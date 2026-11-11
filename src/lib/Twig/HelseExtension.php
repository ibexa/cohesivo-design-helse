<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Twig;

use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\Exceptions\UnauthorizedException;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Core\Helper\ContentPreviewHelper;
use Ibexa\Core\MVC\Symfony\SiteAccess;
use Ibexa\Core\MVC\Symfony\SiteAccess\URILexer;
use Ibexa\DesignHelse\Account\AccountWishlist;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Exposes install-time capabilities so templates can degrade gracefully when optional bundles are absent.
 */
final class HelseExtension extends AbstractExtension
{
    public function __construct(
        private readonly bool $hasStorefront,
        private readonly bool $hasWishlist,
        private readonly string $logoSource = 'svg',
        private readonly ?RequestStack $requestStack = null,
        private readonly ?ContentPreviewHelper $previewHelper = null,
        private readonly bool $debug = false,
        private readonly ?ConfigResolverInterface $configResolver = null,
        private readonly ?UrlGeneratorInterface $urlGenerator = null,
        private readonly ?AccountWishlist $accountWishlist = null,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('helse_has_storefront', fn (): bool => $this->hasStorefront),
            new TwigFunction('helse_has_wishlist', fn (): bool => $this->hasStorefront && $this->hasWishlist),
            new TwigFunction('helse_has_account_wishlist', fn (): bool => $this->hasStorefront && $this->hasWishlist && $this->accountWishlist?->isAvailable() === true),
            new TwigFunction('helse_logo_source', fn (): string => $this->logoSource),
            new TwigFunction('helse_is_portal', $this->isPortal(...)),
            new TwigFunction('helse_is_editorial', $this->isEditorial(...)),
            new TwigFunction('helse_route_exists', $this->routeExists(...)),
            new TwigFunction('helse_siteaccess_path', $this->siteAccessPath(...)),
            new TwigFunction('helse_setting_value', $this->settingValue(...)),
        ];
    }

    /**
     * The display value of a user setting (`$definition->getDisplayValue($value)`, the markup the definition formats), or
     * null when the definition cannot show it. Some definitions look the value up in the repository (the dashboard
     * setting loads the dashboard's location), and that throws for a visitor who may not read it: the settings page
     * shows a dash for that row instead of answering 500, as it should for any user who reaches `/user/settings`.
     */
    public function settingValue(?object $definition, string $value): ?string
    {
        if ($definition === null) {
            return null;
        }

        // The repository's permission and lookup failures only (v6d: UnauthorizedException from LocationService for the
        // dashboard setting); a TypeError or any other exception is a bug and is not hidden.
        try {
            return $definition->getDisplayValue($value);
        } catch (UnauthorizedException | NotFoundException) {
            return null;
        }
    }

    /**
     * Whether a route is defined, so a template can link to a page that only some installs have (`path()` throws for a
     * route that is missing). A route that needs parameters exists.
     */
    public function routeExists(string $name): bool
    {
        if ($this->urlGenerator === null) {
            return false;
        }

        try {
            $this->urlGenerator->generate($name);
        } catch (RouteNotFoundException) {
            return false;
        } catch (RoutingException) {
            return true;
        }

        return true;
    }

    /**
     * True on the corporate customer portal: the siteaccess' design is `portal`.
     */
    public function isPortal(): bool
    {
        return $this->configResolver?->hasParameter('design') === true && $this->configResolver->getParameter('design') === 'portal';
    }

    /**
     * Editorial context (ruling R10): a visitor sees nothing where a block is missing, an editor sees a label.
     * The main request is asked because blocks render in sub-requests, which do not carry the attribute.
     */
    public function isEditorial(): bool
    {
        return (bool)$this->requestStack?->getMainRequest()?->attributes->get('editorial_mode')
            || $this->previewHelper?->isPreviewActive() === true
            || $this->debug;
    }

    /**
     * Makes a site-relative path (e.g. the project-information `privacy` value `/privacy-policy`) follow the current
     * language. With URI-matched siteaccesses (`URIElement: 1`) `/privacy-policy` would leave `/en/...`, so the
     * matcher's own link rewriting (URILexer::analyseLink, what Cohesivo's routers use) adds the prefix. Absolute URLs,
     * protocol-relative URLs, paths that already start with the prefix and paths with no URI-based siteaccess are
     * returned unchanged.
     */
    public function siteAccessPath(string $path): string
    {
        if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//')) {
            return $path;
        }

        $siteAccess = $this->requestStack?->getCurrentRequest()?->attributes->get('siteaccess');
        $matcher = $siteAccess instanceof SiteAccess ? $siteAccess->matcher : null;

        if (!$matcher instanceof URILexer) {
            return $path;
        }

        // Idempotent: a path that already carries the siteaccess prefix (`/en/privacy`, `/en`) must not get it twice.
        // The prefix is asked from the matcher itself, then compared per path segment (`/english` is not under `/en`).
        $prefix = rtrim($matcher->analyseLink('/'), '/');
        if ($prefix !== '' && ($path === $prefix || str_starts_with($path, $prefix . '/'))) {
            return $path;
        }

        return $matcher->analyseLink($path);
    }
}
