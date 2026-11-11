<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Twig;

use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Core\Base\Exceptions\NotFoundException;
use Ibexa\Core\Base\Exceptions\UnauthorizedException;
use Ibexa\Core\Helper\TranslationHelper;
use Ibexa\Core\Repository\Values\Content\Location;
use Ibexa\DesignHelse\Twig\SiteRootExtension;
use PHPUnit\Framework\TestCase;
use Twig\TwigFunction;

/**
 * The repository double tracks sudo(): the location service and the translation helper behave like Cohesivo's for a
 * visitor who cannot read the root, so they throw UnauthorizedException unless they are called inside sudo().
 */
final class SiteRootExtensionTest extends TestCase
{
    private bool $inSudo = false;

    private int $loads = 0;

    public function testReadableRootIsReturned(): void
    {
        $root = self::root();

        self::assertSame($root, $this->extension(static fn (int $id): Location => $id === 136 ? $root : throw new \LogicException())->rootLocation());
    }

    public function testRootIsLoadedWithSudoForAVisitorWhoCannotReadIt(): void
    {
        self::assertSame(136, $this->extension(fn (): Location => $this->inSudo ? self::root() : throw new UnauthorizedException('content', 'read'))->rootLocation()?->id);
    }

    public function testUnreadableRootIsNull(): void
    {
        self::assertNull($this->extension(static fn (): never => throw new UnauthorizedException('content', 'read'))->rootLocation());
    }

    public function testMissingRootIsNull(): void
    {
        self::assertNull($this->extension(static fn (): never => throw new NotFoundException('Location', 136))->rootLocation());
    }

    public function testOtherErrorsStillThrow(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->extension(static fn (): never => throw new \RuntimeException('database down'))->rootLocation();
    }

    /**
     * Core's TranslationHelper loads the version info as the current user: outside sudo() this name would throw.
     */
    public function testNameIsResolvedWithSudoForAVisitorWhoCannotReadTheRoot(): void
    {
        $extension = $this->extension(static fn (): Location => self::root(), function (ContentInfo $info): string {
            if (!$this->inSudo) {
                throw new UnauthorizedException('content', 'versionread');
            }

            return 'Helse home (' . $info->id . ')';
        });

        self::assertSame('Helse home (57)', $extension->rootName());
    }

    public function testNameIsNullWithoutARoot(): void
    {
        $extension = $this->extension(static fn (): never => throw new NotFoundException('Location', 136), static fn (): never => throw new \LogicException('not called'));

        self::assertNull($extension->rootName());
    }

    public function testNameIsNullWhenTheVersionIsGone(): void
    {
        $extension = $this->extension(static fn (): Location => self::root(), static fn (): never => throw new NotFoundException('VersionInfo', 57));

        self::assertNull($extension->rootName());
    }

    public function testRootAndNameAreMemoisedUntilReset(): void
    {
        $extension = $this->extension(static fn (): Location => self::root());

        $extension->rootLocation();
        $extension->rootName();
        $extension->rootLocation();
        $extension->rootName();
        self::assertSame(1, $this->loads);

        $extension->reset();
        $extension->rootLocation();
        self::assertSame(2, $this->loads);
    }

    public function testIsExposedAsTwigFunctions(): void
    {
        $names = array_map(static fn (TwigFunction $f): string => $f->getName(), $this->extension(static fn (): Location => self::root())->getFunctions());

        self::assertSame(['helse_root_location', 'helse_root_name'], $names);
    }

    private static function root(): Location
    {
        return new Location(['id' => 136, 'contentInfo' => new ContentInfo(['id' => 57, 'mainLocationId' => 136])]);
    }

    /**
     * @param callable(int): Location $loadLocation
     * @param ?callable(ContentInfo): string $translatedName
     */
    private function extension(callable $loadLocation, ?callable $translatedName = null): SiteRootExtension
    {
        $locationService = $this->createMock(LocationService::class);
        $locationService->method('loadLocation')->willReturnCallback(function (int $id) use ($loadLocation): Location {
            ++$this->loads;

            return $loadLocation($id);
        });

        $repository = $this->createMock(Repository::class);
        $repository->method('sudo')->willReturnCallback(function (callable $callback) use ($repository): mixed {
            $this->inSudo = true;
            try {
                return $callback($repository);
            } finally {
                $this->inSudo = false;
            }
        });
        $repository->method('getLocationService')->willReturn($locationService);

        $configResolver = $this->createMock(ConfigResolverInterface::class);
        $configResolver->method('getParameter')->with('content.tree_root.location_id')->willReturn(136);

        $translationHelper = $this->createMock(TranslationHelper::class);
        $translationHelper->method('getTranslatedContentNameByContentInfo')->willReturnCallback($translatedName ?? static fn (): string => 'Home');

        return new SiteRootExtension($repository, $configResolver, $translationHelper);
    }
}
