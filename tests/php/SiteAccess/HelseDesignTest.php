<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\SiteAccess;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\DesignHelse\SiteAccess\HelseDesign;
use PHPUnit\Framework\TestCase;

final class HelseDesignTest extends TestCase
{
    public const array DESIGNS = [
        'helse' => ['helse_commerce', 'helse', 'standard'],
        'portal' => ['helse', 'standard'],
        'admin' => ['admin'],
    ];

    public static function resolver(string $design): ConfigResolverInterface
    {
        return new class($design) implements ConfigResolverInterface {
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
    }

    public function testADesignWithHelseThemesIsActive(): void
    {
        self::assertTrue((new HelseDesign(self::resolver('helse'), self::DESIGNS))->isActive());
    }

    public function testAPortalDesignRewrittenToHelseIsActive(): void
    {
        self::assertTrue((new HelseDesign(self::resolver('portal'), self::DESIGNS))->isActive());
    }

    public function testADesignWithoutAHelseThemeIsNotActive(): void
    {
        self::assertFalse((new HelseDesign(self::resolver('admin'), self::DESIGNS))->isActive());
    }

    public function testWithoutAResolverItIsNotActive(): void
    {
        self::assertFalse((new HelseDesign(null, self::DESIGNS))->isActive());
    }

    public function testAnUnknownDesignIsNotActive(): void
    {
        self::assertFalse((new HelseDesign(self::resolver('other'), self::DESIGNS))->isActive());
    }
}
