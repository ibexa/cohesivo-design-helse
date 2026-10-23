<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Twig;

use Ibexa\Core\MVC\Symfony\SiteAccess;
use Ibexa\Core\MVC\Symfony\SiteAccess\Matcher\URIElement;
use Ibexa\DesignHelse\Twig\HelseExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\TwigFunction;

final class HelseExtensionTest extends TestCase
{
    public function testFunctionsReturnInjectedValues(): void
    {
        $functions = $this->functions(new HelseExtension(true, false, 'cms'));

        self::assertTrue($functions['helse_has_storefront']());
        self::assertFalse($functions['helse_has_wishlist']());
        self::assertSame('cms', $functions['helse_logo_source']());
    }

    public function testLogoSourceDefaultsToSvg(): void
    {
        $functions = $this->functions(new HelseExtension(false, false));

        self::assertFalse($functions['helse_has_storefront']());
        self::assertSame('svg', $functions['helse_logo_source']());
    }

    private function extensionWithUriSiteAccess(): HelseExtension
    {
        $request = new Request();
        $request->attributes->set('siteaccess', new SiteAccess('en', 'uri:element', new URIElement(1)));
        // URIElement derives its prefix from the analysed URI, as it does when the router matched `/en/...`.
        $request->attributes->get('siteaccess')->matcher->setRequest(new \Ibexa\Core\MVC\Symfony\Routing\SimplifiedRequest('http', 'helse.test', 80, '/en/about'));
        $stack = new RequestStack();
        $stack->push($request);

        return new HelseExtension(false, false, 'svg', $stack);
    }

    public function testSiteAccessPathPrefixesRelativePathsOnly(): void
    {
        $path = $this->functions($this->extensionWithUriSiteAccess())['helse_siteaccess_path'];

        self::assertSame('/en/privacy-policy', $path('/privacy-policy'));
        self::assertSame('https://x.test/p', $path('https://x.test/p'));
        self::assertSame('//cdn.test/p', $path('//cdn.test/p'));
        self::assertSame('', $path(''));
    }

    public function testSiteAccessPathDoesNotDoublePrefix(): void
    {
        $path = $this->functions($this->extensionWithUriSiteAccess())['helse_siteaccess_path'];

        self::assertSame('/en/privacy', $path('/privacy'));
        self::assertSame('/en/privacy', $path('/en/privacy'));
        self::assertSame('/en', $path('/en'));
        // The prefix match is per path segment: `/english-page` only starts with the letters `en`.
        self::assertSame('/en/english-page', $path('/english-page'));
    }

    public function testSiteAccessPathIsUnchangedWithoutARequest(): void
    {
        $path = $this->functions(new HelseExtension(false, false))['helse_siteaccess_path'];

        self::assertSame('/privacy-policy', $path('/privacy-policy'));
    }

    /**
     * @return array<string, callable>
     */
    private function functions(HelseExtension $extension): array
    {
        $map = [];
        foreach ($extension->getFunctions() as $function) {
            self::assertInstanceOf(TwigFunction::class, $function);
            $map[$function->getName()] = $function->getCallable();
        }

        return $map;
    }
}
