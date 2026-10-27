<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Twig;

use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Core\Base\Exceptions\NotFoundException;
use Ibexa\Core\Base\Exceptions\UnauthorizedException;
use Ibexa\Core\Repository\Values\Content\Location;
use Ibexa\DesignHelse\Twig\SiteRootExtension;
use PHPUnit\Framework\TestCase;
use Twig\TwigFunction;

final class SiteRootExtensionTest extends TestCase
{
    public function testReadableRootIsReturned(): void
    {
        $root = new Location(['id' => 136]);

        self::assertSame($root, $this->rootLocation(static fn (int $id): Location => $id === 136 ? $root : throw new \LogicException()));
    }

    public function testRootIsLoadedWithSudo(): void
    {
        $locationService = $this->createMock(LocationService::class);
        $locationService->method('loadLocation')->willReturn(new Location(['id' => 136]));
        $repository = $this->createMock(Repository::class);
        $repository->expects(self::once())->method('sudo')->willReturnCallback(static fn (callable $callback) => $callback($repository));
        $repository->method('getLocationService')->willReturn($locationService);

        self::assertNotNull((new SiteRootExtension($repository, $this->configResolver()))->rootLocation());
    }

    public function testUnreadableRootIsNull(): void
    {
        self::assertNull($this->rootLocation(static fn (): never => throw new UnauthorizedException('content', 'read')));
    }

    public function testMissingRootIsNull(): void
    {
        self::assertNull($this->rootLocation(static fn (): never => throw new NotFoundException('Location', 136)));
    }

    public function testOtherErrorsStillThrow(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->rootLocation(static fn (): never => throw new \RuntimeException('database down'));
    }

    public function testIsExposedAsTwigFunction(): void
    {
        $extension = new SiteRootExtension($this->createMock(Repository::class), $this->configResolver());
        $names = array_map(static fn (TwigFunction $f): string => $f->getName(), $extension->getFunctions());

        self::assertSame(['helse_root_location'], $names);
    }

    /**
     * @param callable(int): Location $loadLocation
     */
    private function rootLocation(callable $loadLocation): ?Location
    {
        $locationService = $this->createMock(LocationService::class);
        $locationService->method('loadLocation')->willReturnCallback($loadLocation);

        $repository = $this->createMock(Repository::class);
        $repository->method('sudo')->willReturnCallback(static fn (callable $callback) => $callback($repository));
        $repository->method('getLocationService')->willReturn($locationService);

        $location = (new SiteRootExtension($repository, $this->configResolver()))->rootLocation();
        self::assertTrue($location === null || $location instanceof Location);

        return $location;
    }

    private function configResolver(): ConfigResolverInterface
    {
        $configResolver = $this->createMock(ConfigResolverInterface::class);
        $configResolver->method('getParameter')->with('content.tree_root.location_id')->willReturn(136);

        return $configResolver;
    }
}
