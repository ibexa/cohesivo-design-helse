<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Twig;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Core\Base\Exceptions\NotFoundException;
use Ibexa\Core\Helper\TranslationHelper;
use Ibexa\Core\MVC\Symfony\Locale\LocaleConverterInterface;
use Ibexa\Core\MVC\Symfony\Routing\Generator\RouteReferenceGeneratorInterface;
use Ibexa\Core\MVC\Symfony\Routing\RouteReference;
use Ibexa\Core\MVC\Symfony\SiteAccess;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Ibexa\Core\Repository\Values\Content\Location;
use Ibexa\Core\Repository\Values\Content\VersionInfo;
use Ibexa\DesignHelse\Twig\LanguageSwitcherExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Cmf\Component\Routing\RouteObjectInterface;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\TwigFunction;

/**
 * Siteaccesses en (eng-GB), fr (fre-FR), de (ger-DE). The content is translated into fre-FR and eng-GB only.
 */
final class LanguageSwitcherExtensionTest extends TestCase
{
    private const SITEACCESS = ['eng-GB' => 'en', 'fre-FR' => 'fr', 'ger-DE' => 'de'];

    public function testTranslatedLanguagesLinkToTheirAliasAndAMissingOneToTheSiteaccessRoot(): void
    {
        $links = $this->extension('fr')->links(self::location());

        self::assertSame(
            [
                ['siteaccess' => 'en', 'language' => 'eng-GB', 'hreflang' => 'en-GB', 'name' => 'en', 'href' => '/en/about-us/our-mission', 'active' => false],
                ['siteaccess' => 'fr', 'language' => 'fre-FR', 'hreflang' => 'fr-FR', 'name' => 'fr', 'href' => '/fr/about-us/nos-mission', 'active' => true],
                ['siteaccess' => 'de', 'language' => 'ger-DE', 'hreflang' => 'de-DE', 'name' => 'de', 'href' => '/de/', 'active' => false],
            ],
            $links,
        );
    }

    public function testWithoutALocationEveryEntryIsTheSiteaccessRoot(): void
    {
        $links = $this->extension('en')->links(null);

        self::assertSame(['/en/', '/fr/', '/de/'], array_column($links, 'href'));
        self::assertSame([true, false, false], array_column($links, 'active'));
    }

    public function testConfiguredSwitcherNameWinsOverTheSiteaccessName(): void
    {
        $links = $this->extension('en', ['fr' => 'Français'])->links(null);

        self::assertSame(['en', 'Français', 'de'], array_column($links, 'name'));
    }

    public function testAnUnreadableVersionFallsBackToTheRoots(): void
    {
        $links = $this->extension('en', [], true)->links(self::location());

        self::assertSame(['/en/', '/fr/', '/de/'], array_column($links, 'href'));
    }

    public function testARouterThatCannotGenerateTheAliasFallsBackToTheRoot(): void
    {
        foreach ([new RouteNotFoundException('none'), new NotFoundException('UrlAlias', 'x')] as $error) {
            $links = $this->extension('en', [], false, $error)->links(self::location());

            self::assertSame(['/en/', '/fr/', '/de/'], array_column($links, 'href'));
        }
    }

    public function testALanguageWithoutASiteaccessIsSkipped(): void
    {
        $links = $this->extension('en', [], false, null, ['eng-GB' => 'en'])->links(null);

        self::assertSame(['en'], array_column($links, 'siteaccess'));
    }

    public function testARouteObjectIsPassedAsTheRouteObjectParameter(): void
    {
        $seen = [];
        $links = $this->extension('en', [], false, null, null, $seen, true)->links(self::location());

        self::assertSame('/en/about-us/our-mission', $links[0]['href']);
        self::assertSame('', $seen[0]['name']);
        self::assertInstanceOf(Location::class, $seen[0]['params'][RouteObjectInterface::ROUTE_OBJECT]);
    }

    public function testANonLocationIsTreatedAsNoLocation(): void
    {
        self::assertSame(['/en/', '/fr/', '/de/'], array_column($this->extension('en')->links(new \stdClass()), 'href'));
    }

    public function testHreflangIsTheBcp47FormOfThePosixLocaleOrNull(): void
    {
        $unused = [];
        $links = $this->extension('en', [], false, null, null, $unused, false, ['eng-GB' => 'en_GB', 'fre-FR' => null])->links(null);

        self::assertSame(['en-GB', null, null], array_column($links, 'hreflang'));
    }

    public function testIsExposedAsATwigFunction(): void
    {
        $names = array_map(static fn (TwigFunction $f): string => $f->getName(), $this->extension('en')->getFunctions());

        self::assertSame(['helse_language_links'], $names);
    }

    public function testAnUnsetSwitcherNameFallsBackToTheSiteaccessName(): void
    {
        // prototype-base defines `base_language_switcher.name: ~` at the default scope, so the parameter always exists.
        $links = $this->extension('en', ['en' => null, 'fr' => '', 'de' => null])->links(null);

        self::assertSame(['en', 'fr', 'de'], array_column($links, 'name'));
    }

    private static function location(): Location
    {
        return new Location(['id' => 77, 'contentInfo' => new ContentInfo(['id' => 5])]);
    }

    /**
     * @param array<string, ?string> $names base_language_switcher.name by siteaccess (null: defined as `~`)
     */
    private function extension(string $current, array $names = [], bool $versionFails = false, ?\Throwable $routerError = null, ?array $siteaccesses = null, array &$seen = [], bool $routeObject = false, ?array $posix = null): LanguageSwitcherExtension
    {
        $contentService = $this->createMock(ContentService::class);
        $contentService->method('loadVersionInfo')->willReturnCallback(
            static fn (): VersionInfo => $versionFails
                ? throw new \RuntimeException('unreadable')
                : new VersionInfo(['languageCodes' => ['fre-FR', 'eng-GB']])
        );
        $repository = $this->createMock(Repository::class);
        $repository->method('sudo')->willReturnCallback(static fn (callable $cb): mixed => $cb($repository));
        $repository->method('getContentService')->willReturn($contentService);

        $translationHelper = $this->createMock(TranslationHelper::class);
        $translationHelper->method('getAvailableLanguages')->willReturn(array_keys(self::SITEACCESS));
        $translationHelper->method('getTranslationSiteAccess')->willReturnCallback(static fn (string $code): ?string => ($siteaccesses ?? self::SITEACCESS)[$code] ?? null);

        $configResolver = $this->createMock(ConfigResolverInterface::class);
        $configResolver->method('hasParameter')->willReturnCallback(static fn (string $n, ?string $ns, ?string $sa): bool => array_key_exists((string) $sa, $names));
        $configResolver->method('getParameter')->willReturnCallback(static fn (string $n, ?string $ns, ?string $sa): ?string => $names[$sa]);

        // The route reference carries the target siteaccess (what core's LanguageSwitchListener does for `language`).
        $routeReferences = $this->createMock(RouteReferenceGeneratorInterface::class);
        $routeReferences->method('generate')->willReturnCallback(
            static fn (object $location, array $params): RouteReference => new RouteReference($routeObject ? $location : 'ibexa.url.alias', ['siteaccess' => self::SITEACCESS[$params['language']]])
        );
        $router = $this->createMock(UrlGeneratorInterface::class);
        $router->method('generate')->willReturnCallback(static function (string $name, array $params) use ($routerError, &$seen): string {
            $seen[] = ['name' => $name, 'params' => $params];
            if ($routerError !== null) {
                throw $routerError;
            }

            return match ($params['siteaccess']) {
                'en' => '/en/about-us/our-mission',
                'fr' => '/fr/about-us/nos-mission',
                default => '/de/about-us/unser-auftrag',
            };
        });

        $siteAccesses = $this->createMock(SiteAccessServiceInterface::class);
        $siteAccesses->method('getCurrent')->willReturnCallback(static fn (): SiteAccess => new SiteAccess($current));

        $converter = $this->createMock(LocaleConverterInterface::class);
        $converter->method('convertToPOSIX')->willReturnCallback(static fn (string $code): ?string => ($posix ?? ['eng-GB' => 'en_GB', 'fre-FR' => 'fr_FR', 'ger-DE' => 'de_DE'])[$code] ?? null);

        return new LanguageSwitcherExtension($repository, $translationHelper, $configResolver, $routeReferences, $router, $siteAccesses, $converter);
    }
}
