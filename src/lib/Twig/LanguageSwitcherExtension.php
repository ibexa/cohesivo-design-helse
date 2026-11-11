<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Twig;

use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\Location;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Core\Helper\TranslationHelper;
use Ibexa\Core\MVC\Symfony\Locale\LocaleConverterInterface;
use Ibexa\Core\MVC\Symfony\Routing\Generator\RouteReferenceGeneratorInterface;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Symfony\Cmf\Component\Routing\RouteObjectInterface;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `helse_language_links(location)`: the language switcher's entries, one per language the installation offers.
 *
 * Replaces prototype-base's `prototype_language_switch()` data. Upstream builds each link as `/<siteaccess>` plus the
 * current request path, so a translated URL alias gives a 404 in the other languages (fix belongs upstream in
 * prototype-base's LanguageSwitcherExtension). Here a link is the content's own alias in that language when the content
 * has the translation (the `language` route parameter makes core's LanguageSwitchListener swap the siteaccess), and
 * otherwise the root of that siteaccess, as the headless front does: never a dead link. Pages without a content
 * location (controller pages) link to the siteaccess roots.
 *
 * The translation check runs with sudo(): which languages exist is site chrome, not content, and the result must not
 * depend on the visitor (cacheable HTML).
 */
final class LanguageSwitcherExtension extends AbstractExtension
{
    public function __construct(
        private readonly Repository $repository,
        private readonly TranslationHelper $translationHelper,
        private readonly ConfigResolverInterface $configResolver,
        private readonly RouteReferenceGeneratorInterface $routeReferenceGenerator,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly SiteAccessServiceInterface $siteAccessService,
        private readonly LocaleConverterInterface $localeConverter,
    ) {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('helse_language_links', $this->links(...))];
    }

    /**
     * @return list<array{siteaccess: string, language: string, hreflang: ?string, name: string, href: string, active: bool}>
     */
    public function links(?object $location): array
    {
        $location = $location instanceof Location ? $location : null;
        $translated = $location === null ? [] : $this->languageCodes($location);
        $current = $this->siteAccessService->getCurrent()?->name;

        $links = [];
        foreach ($this->translationHelper->getAvailableLanguages() as $language) {
            $siteAccess = $this->translationHelper->getTranslationSiteAccess($language);
            if ($siteAccess === null) {
                continue;
            }

            $links[] = [
                'siteaccess' => $siteAccess,
                'language' => $language,
                'hreflang' => $this->hreflang($language),
                'name' => $this->name($siteAccess),
                'href' => ($location !== null && in_array($language, $translated, true) ? $this->aliasIn($location, $language) : '')
                    ?: '/' . $siteAccess . '/',
                'active' => $siteAccess === $current,
            ];
        }

        return $links;
    }

    /**
     * @return list<string>
     */
    private function languageCodes(Location $location): array
    {
        try {
            return array_values($this->repository->sudo(
                static fn (Repository $repository) => $repository->getContentService()->loadVersionInfo($location->getContentInfo())->languageCodes
            ));
        } catch (\Throwable) {
            return [];
        }
    }

    /** The alias in that language, or '' when the router has none (core's `ibexa_path` also answers '' for NotFoundException). */
    private function aliasIn(Location $location, string $language): string
    {
        try {
            return $this->generateAlias($location, $language);
        } catch (RouteNotFoundException|NotFoundException) {
            return '';
        }
    }

    private function generateAlias(Location $location, string $language): string
    {
        $reference = $this->routeReferenceGenerator->generate($location, ['language' => $language]);
        $route = $reference->getRoute();
        $parameters = $reference->getParams();
        if (is_object($route)) {
            $parameters[RouteObjectInterface::ROUTE_OBJECT] = $route;
            $route = '';
        }

        return $this->urlGenerator->generate($route, $parameters);
    }

    /** BCP 47 tag (fr-FR) from the Cohesivo language code (fre-FR) through core's POSIX conversion; null when it has none. */
    private function hreflang(string $language): ?string
    {
        $posix = $this->localeConverter->convertToPOSIX($language);

        return is_string($posix) && $posix !== '' ? str_replace('_', '-', $posix) : null;
    }

    /**
     * `base_language_switcher.name` (prototype-base's setting) when configured, else the siteaccess name. prototype-base
     * defines the setting as `~` at the default scope, so it always exists: null or empty means "not configured".
     */
    private function name(string $siteAccess): string
    {
        $name = $this->configResolver->hasParameter('base_language_switcher.name', null, $siteAccess)
            ? $this->configResolver->getParameter('base_language_switcher.name', null, $siteAccess)
            : null;

        return is_string($name) && trim($name) !== '' ? $name : $siteAccess;
    }
}
