<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Twig;

use Ibexa\DesignHelse\Twig\HelseExtension;
use PHPUnit\Framework\TestCase;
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
