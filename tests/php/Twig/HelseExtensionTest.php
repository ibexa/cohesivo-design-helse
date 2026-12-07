<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Twig;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Contracts\ProductCatalog\Permission\Policy\PolicyInterface;
use Ibexa\Contracts\ProductCatalog\PermissionResolverInterface;
use Ibexa\Core\Helper\ContentPreviewHelper;
use Ibexa\Core\MVC\Symfony\SiteAccess;
use Ibexa\Core\MVC\Symfony\SiteAccess\Matcher\URIElement;
use Ibexa\DesignHelse\Account\AccountWishlist;
use Ibexa\DesignHelse\Twig\HelseExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Twig\TwigFunction;

require_once __DIR__ . '/../Account/Stub/ShoppingListPolicy.php';

final class HelseExtensionTest extends TestCase
{
    public function testFunctionsReturnInjectedValues(): void
    {
        $functions = $this->functions(new HelseExtension(true, false, 'cms'));

        self::assertTrue($functions['helse_has_storefront']());
        self::assertFalse($functions['helse_has_wishlist']());
        self::assertSame('cms', $functions['helse_logo_source']());
    }

    public function testTheWishListNeedsTheStorefrontToo(): void
    {
        self::assertFalse($this->functions(new HelseExtension(false, true))['helse_has_wishlist']());
        self::assertFalse($this->functions(new HelseExtension(true, false))['helse_has_wishlist']());
        self::assertTrue($this->functions(new HelseExtension(true, true))['helse_has_wishlist']());
    }

    public function testWithoutTheWishlistServiceThereIsNoAccountWishlist(): void
    {
        self::assertFalse($this->functions(new HelseExtension(true, true))['helse_has_account_wishlist']());
    }

    public function testTheAccountWishlistNeedsTheStorefrontTheWishlistAndTheService(): void
    {
        $available = $this->accountWishlist(true);
        $unavailable = $this->accountWishlist(false);

        self::assertTrue($this->functions($this->extension(true, true, $available))['helse_has_account_wishlist']());
        self::assertFalse($this->functions($this->extension(true, true, $unavailable))['helse_has_account_wishlist']());
        self::assertFalse($this->functions($this->extension(false, true, $available))['helse_has_account_wishlist']());
        self::assertFalse($this->functions($this->extension(true, false, $available))['helse_has_account_wishlist']());
    }

    public function testLogoSourceDefaultsToSvg(): void
    {
        $functions = $this->functions(new HelseExtension(false, false));

        self::assertFalse($functions['helse_has_storefront']());
        self::assertSame('svg', $functions['helse_logo_source']());
    }

    public function testRouteExistsAsksTheRouter(): void
    {
        $router = new class() implements \Symfony\Component\Routing\Generator\UrlGeneratorInterface {
            public function setContext(\Symfony\Component\Routing\RequestContext $context): void
            {
            }

            public function getContext(): \Symfony\Component\Routing\RequestContext
            {
                return new \Symfony\Component\Routing\RequestContext();
            }

            public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
            {
                return match ($name) {
                    'there' => '/there',
                    'needs_params' => throw new \Symfony\Component\Routing\Exception\MissingMandatoryParametersException('id'),
                    default => throw new \Symfony\Component\Routing\Exception\RouteNotFoundException($name),
                };
            }
        };
        $exists = $this->functions(new HelseExtension(false, false, 'svg', null, null, false, null, $router))['helse_route_exists'];

        self::assertTrue($exists('there'));
        self::assertTrue($exists('needs_params'));
        self::assertFalse($exists('gone'));
        self::assertFalse($this->functions(new HelseExtension(false, false))['helse_route_exists']('there'));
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

    public function testIsPortalFollowsTheDesign(): void
    {
        self::assertTrue($this->functions($this->withDesign('portal'))['helse_is_portal']());
        self::assertFalse($this->functions($this->withDesign('helse'))['helse_is_portal']());
        self::assertFalse($this->functions(new HelseExtension(false, false))['helse_is_portal']());
    }

    public function testIsEditorialLooksAtTheMainRequestOnly(): void
    {
        $main = new Request();
        $main->attributes->set('editorial_mode', true);
        $stack = new RequestStack();
        $stack->push($main);
        self::assertTrue($this->functions($this->withStack($stack))['helse_is_editorial']());

        $plainMain = new Request();
        $sub = new Request();
        $sub->attributes->set('editorial_mode', true);
        $stack = new RequestStack();
        $stack->push($plainMain);
        $stack->push($sub);
        self::assertFalse($this->functions($this->withStack($stack))['helse_is_editorial']());
    }

    public function testSettingValueIsTheDefinitionsDisplayValueOrNullWhenItThrows(): void
    {
        $extension = new HelseExtension(false, false);
        $shows = new class() {
            public function getDisplayValue(string $value): string
            {
                return 'shown:' . $value;
            }
        };
        $denied = new class() {
            public function getDisplayValue(string $value): string
            {
                throw new \Ibexa\Core\Base\Exceptions\UnauthorizedException('content', 'read', ['locationId' => 70]);
            }
        };
        $bug = new class() {
            public function getDisplayValue(string $value): string
            {
                throw new \RuntimeException('a bug in the definition');
            }
        };

        self::assertSame('shown:x', $extension->settingValue($shows, 'x'));
        self::assertNull($extension->settingValue($denied, 'x'));
        self::assertNull($extension->settingValue(null, 'x'));
        $this->expectException(\RuntimeException::class);
        $extension->settingValue($bug, 'x');
    }

    public function testSettingValueIsAFunction(): void
    {
        self::assertArrayHasKey('helse_setting_value', $this->functions(new HelseExtension(false, false)));
    }

    public function testIsEditorialInPreviewOrDebug(): void
    {
        $stack = new RequestStack();
        $stack->push(new Request());
        $preview = $this->createStub(ContentPreviewHelper::class);
        $preview->method('isPreviewActive')->willReturn(true);
        self::assertTrue($this->functions($this->withStack($stack, $preview))['helse_is_editorial']());

        $off = $this->createStub(ContentPreviewHelper::class);
        $off->method('isPreviewActive')->willReturn(false);
        self::assertFalse($this->functions($this->withStack($stack, $off))['helse_is_editorial']());
        self::assertTrue($this->functions($this->withStack($stack, $off, true))['helse_is_editorial']());
        self::assertFalse($this->functions(new HelseExtension(false, false))['helse_is_editorial']());
    }

    private function withDesign(string $design): HelseExtension
    {
        $resolver = new class($design) implements ConfigResolverInterface {
            public function __construct(private readonly string $design)
            {
            }

            public function getParameter(string $paramName, ?string $namespace = null, ?string $scope = null): mixed
            {
                return $this->design;
            }

            public function hasParameter(string $paramName, ?string $namespace = null, ?string $scope = null): bool
            {
                return $paramName === 'design';
            }

            public function setDefaultNamespace(string $defaultNamespace): void
            {
            }

            public function getDefaultNamespace(): string
            {
                return 'ibexa.site_access.config';
            }
        };

        return new HelseExtension(false, false, 'svg', null, null, false, $resolver);
    }

    private function withStack(RequestStack $stack, ?ContentPreviewHelper $preview = null, bool $debug = false): HelseExtension
    {
        return new HelseExtension(false, false, 'svg', $stack, $preview, $debug);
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

    private function extension(bool $storefront, bool $wishlist, AccountWishlist $accountWishlist): HelseExtension
    {
        return new HelseExtension($storefront, $wishlist, 'svg', null, null, false, null, null, $accountWishlist);
    }

    private function accountWishlist(bool $available): AccountWishlist
    {
        $checker = new class($available) implements AuthorizationCheckerInterface {
            public function __construct(private readonly bool $available)
            {
            }

            public function isGranted(mixed $attribute, mixed $subject = null, ?\Symfony\Component\Security\Core\Authorization\AccessDecision $accessDecision = null): bool
            {
                return $this->available;
            }
        };
        $resolver = new class() implements PermissionResolverInterface {
            public function canUser(PolicyInterface $policy): bool
            {
                return true;
            }

            public function assertPolicy(PolicyInterface $policy): void
            {
            }
        };

        return new AccountWishlist($checker, $resolver);
    }
}
