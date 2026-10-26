<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Twig;

use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Values\Content\Location;
use Ibexa\Core\Base\Exceptions\NotFoundException;
use Ibexa\Core\Base\Exceptions\UnauthorizedException;
use Ibexa\DesignHelse\Twig\PageBuilderExtension;
use PHPUnit\Framework\TestCase;

final class PageBuilderExtensionTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, string}>
     */
    public static function styles(): iterable
    {
        yield 'compiled rule keeps allowed, drops position' => ['#block-22 { padding: 2rem; color: #fff; position: fixed }', 'padding: 2rem; color: #fff'];
        yield 'url() value dropped' => ['color: red; background-image: url(x)', 'color: red'];
        yield 'url() in an allowed property dropped' => ['background-color: URL(javascript:x)', ''];
        yield 'style break-out' => ['</style><script>alert(1)</script>', ''];
        yield 'style break-out inside a value' => ['#block-1 { color: red</style><script>alert(1)</script> }', ''];
        yield 'null' => [null, ''];
        yield 'empty' => ['', ''];
        yield 'blank' => ["  \n ", ''];
        yield 'value of 120 characters is kept' => ['max-width: ' . str_repeat('1', 120), 'max-width: ' . str_repeat('1', 120)];
        yield 'value of 121 characters is dropped' => ['max-width: ' . str_repeat('1', 121) . '; color: red', 'color: red'];
        yield 'several rules' => ['#a { margin-top: 1rem } #b { margin-bottom: 2rem; z-index: 9 }', 'margin-top: 1rem; margin-bottom: 2rem'];
        yield 'property case and spacing are normalised' => ['  COLOR :  red ;TEXT-ALIGN:center', 'color: red; text-align: center'];
        yield 'characters outside the allow-list' => ['color: red !important; padding: 1rem; margin: 1px\\9; opacity: 0.5', 'padding: 1rem; opacity: 0.5'];
        yield 'trailing newline in a value' => ["color: red\n", 'color: red'];
        yield 'a later duplicate wins' => ['color: red; color: blue', 'color: blue'];
        yield 'declaration without a property' => [': red; color: green', 'color: green'];
        yield 'calc and colour functions' => ['padding: calc(1rem + 2px); background-color: rgb(0, 0, 0)', 'background-color: rgb(0, 0, 0)'];
    }

    /**
     * @dataProvider styles
     */
    public function testBlockStyle(?string $css, string $expected): void
    {
        self::assertSame($expected, (new PageBuilderExtension())->blockStyle($css));
    }

    public function testRegistersTheTwigFunction(): void
    {
        $names = array_map(static fn ($function): string => $function->getName(), (new PageBuilderExtension())->getFunctions());

        self::assertSame(['helse_block_style', 'helse_locations_from_ids'], $names);
    }

    /**
     * @param array<int, Location|\Throwable> $locations
     */
    private function locationsFrom(array $locations): PageBuilderExtension
    {
        $service = $this->createStub(LocationService::class);
        $service->method('loadLocation')->willReturnCallback(
            static fn (int $id): Location => ($locations[$id] ?? new NotFoundException('Location', $id)) instanceof \Throwable
                ? throw ($locations[$id] ?? new NotFoundException('Location', $id))
                : $locations[$id]
        );

        return new PageBuilderExtension($service);
    }

    private static function location(int $id, bool $hidden = false, bool $invisible = false): Location
    {
        return new \Ibexa\Core\Repository\Values\Content\Location(['id' => $id, 'hidden' => $hidden, 'invisible' => $invisible]);
    }

    public function testLocationsFromIdsAcceptsAStringAnArrayOrNullAndKeepsOrder(): void
    {
        $extension = $this->locationsFrom([12 => self::location(12), 13 => self::location(13), 14 => self::location(14)]);
        $ids = static fn (iterable $locations): array => array_map(static fn (Location $l): int => $l->id, [...$locations]);

        self::assertSame([13, 12, 14], $ids($extension->locationsFromIds('13,12,14')));
        self::assertSame([14, 12], $ids($extension->locationsFromIds([14, '12'])));
        self::assertSame([], $ids($extension->locationsFromIds(null)));
        self::assertSame([], $ids($extension->locationsFromIds('')));
    }

    public function testLocationsFromIdsSkipsNonNumericIds(): void
    {
        $extension = $this->locationsFrom([12 => self::location(12), 13 => self::location(13)]);

        self::assertSame([12, 13], array_map(static fn (Location $l): int => $l->id, $extension->locationsFromIds('12,x,13')));
    }

    public function testLocationsFromIdsDropsGoneForbiddenAndHiddenLocations(): void
    {
        $extension = $this->locationsFrom([
            1 => self::location(1),
            2 => new NotFoundException('Location', 2),
            3 => new UnauthorizedException('content', 'read'),
            4 => self::location(4, hidden: true),
            5 => self::location(5, invisible: true),
            6 => self::location(6),
        ]);

        self::assertSame([1, 6], array_map(static fn (Location $l): int => $l->id, $extension->locationsFromIds('1,2,3,4,5,6,7')));
    }

    public function testLocationsFromIdsIsEmptyWithoutALocationService(): void
    {
        self::assertSame([], (new PageBuilderExtension())->locationsFromIds('1,2'));
    }
}
