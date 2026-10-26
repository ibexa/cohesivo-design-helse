<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Twig;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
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

    /**
     * @return iterable<string, array{?string, ?string}>
     */
    public static function youtubeSources(): iterable
    {
        yield 'watch' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'dQw4w9WgXcQ'];
        yield 'watch with other parameters first' => ['https://youtube.com/watch?feature=share&v=dQw4w9WgXcQ&t=5', 'dQw4w9WgXcQ'];
        yield 'short link' => ['https://youtu.be/dQw4w9WgXcQ?t=5', 'dQw4w9WgXcQ'];
        yield 'embed' => ['https://www.youtube.com/embed/dQw4w9WgXcQ', 'dQw4w9WgXcQ'];
        yield 'shorts' => ['https://www.youtube.com/shorts/dQw4w9WgXcQ', 'dQw4w9WgXcQ'];
        yield 'id with dash and underscore' => ['https://youtu.be/a-b_c-d_e-f', 'a-b_c-d_e-f'];
        yield 'another host' => ['https://evil.com/watch?v=abcdefghijk', null];
        yield 'host that merely contains youtube.com' => ['https://youtube.com.evil.com/watch?v=abcdefghijk', null];
        yield 'ten characters' => ['https://www.youtube.com/watch?v=abcdefghij', null];
        yield 'plain file' => ['https://example.test/video.mp4', null];
        yield 'null' => [null, null];
        yield 'empty' => ['', null];
    }

    /**
     * @dataProvider youtubeSources
     */
    public function testYoutubeId(?string $source, ?string $expected): void
    {
        self::assertSame($expected, (new PageBuilderExtension())->youtubeId($source));
    }

    public function testGalleryLayoutIsAGridOfCompleteRowsWhenEveryImageIsLandscape(): void
    {
        $images = array_fill(0, 7, ['width' => 1500, 'height' => 1000]);

        self::assertSame(['mode' => 'grid', 'ratio' => 1.5, 'count' => 6], (new PageBuilderExtension())->galleryLayout($images));
        self::assertSame(2, (new PageBuilderExtension())->galleryLayout(array_slice($images, 0, 2))['count'], 'fewer than one row are all kept');
        self::assertSame(9, (new PageBuilderExtension())->galleryLayout(array_fill(0, 14, ['width' => 1500, 'height' => 1000]))['count'], 'at most ten images are read, 9 fill the rows');
    }

    public function testGalleryLayoutIsMasonryForAnythingElse(): void
    {
        $extension = new PageBuilderExtension();
        $landscape = ['width' => 1500, 'height' => 1000];

        self::assertSame(['mode' => 'masonry', 'ratio' => null, 'count' => 5], $extension->galleryLayout([...array_fill(0, 4, $landscape), ['width' => 800, 'height' => 1200]]));
        self::assertSame('masonry', $extension->galleryLayout([$landscape, ['width' => 1000, 'height' => 1000]])['mode'], 'a square is not landscape');
        self::assertSame('masonry', $extension->galleryLayout([$landscape, ['width' => null, 'height' => null]])['mode'], 'unknown dimensions are not assumed landscape');
        self::assertSame(10, $extension->galleryLayout(array_fill(0, 12, ['width' => 800, 'height' => 1200]))['count']);
        self::assertSame(['mode' => 'masonry', 'ratio' => null, 'count' => 0], $extension->galleryLayout([]));
    }

    public function testGalleryLayoutUsesTheMedianRatioClampedToOnePointTwoToTwo(): void
    {
        $extension = new PageBuilderExtension();

        self::assertSame(2.0, $extension->galleryLayout([['width' => 3000, 'height' => 1000]])['ratio']);
        self::assertSame(1.2, $extension->galleryLayout([['width' => 1010, 'height' => 1000]])['ratio']);
        // Median, not mean: the outlier does not move the shared shape.
        self::assertSame(1.5, $extension->galleryLayout([['width' => 1500, 'height' => 1000], ['width' => 1500, 'height' => 1000], ['width' => 3000, 'height' => 1000]])['ratio']);
        // Even count: the mean of the two middle ratios.
        self::assertSame(1.75, $extension->galleryLayout([['width' => 1500, 'height' => 1000], ['width' => 2000, 'height' => 1000]])['ratio']);
    }

    public function testRegistersTheTwigFunction(): void
    {
        $names = array_map(static fn ($function): string => $function->getName(), (new PageBuilderExtension())->getFunctions());

        self::assertSame(['helse_block_style', 'helse_locations_from_ids', 'helse_content_from_id', 'helse_youtube_id', 'helse_gallery_layout'], $names);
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

    /**
     * @param array<int, int|\Throwable> $mainLocations content id => main location id (null: none) or the exception loading it throws
     * @param array<int, Location|\Throwable> $locations
     */
    private function contentFrom(array $mainLocations, array $locations, ?Content $content = null): PageBuilderExtension
    {
        $contentService = $this->createStub(ContentService::class);
        $contentService->method('loadContentInfo')->willReturnCallback(
            static function (int $id) use ($mainLocations): ContentInfo {
                $main = array_key_exists($id, $mainLocations) ? $mainLocations[$id] : new NotFoundException('Content', $id);
                if ($main instanceof \Throwable) {
                    throw $main;
                }

                return new ContentInfo(['id' => $id, 'mainLocationId' => $main]);
            }
        );

        $locationService = $this->createStub(LocationService::class);
        $locationService->method('loadLocation')->willReturnCallback(
            static fn (int $id): Location => ($locations[$id] ?? new NotFoundException('Location', $id)) instanceof \Throwable
                ? throw ($locations[$id] ?? new NotFoundException('Location', $id))
                : $locations[$id]
        );

        return new PageBuilderExtension($locationService, $contentService);
    }

    /** A location that hands out the given content, as a loaded Location does. */
    private static function locationWithContent(int $id, Content $content, bool $hidden = false, bool $invisible = false): Location
    {
        return new class(['id' => $id, 'hidden' => $hidden, 'invisible' => $invisible], $content) extends \Ibexa\Core\Repository\Values\Content\Location {
            /** @param array<string, mixed> $properties */
            public function __construct(array $properties, private readonly Content $loaded)
            {
                parent::__construct($properties);
            }

            public function getContent(): Content
            {
                return $this->loaded;
            }
        };
    }

    public function testContentFromIdReturnsTheContentOfItsMainLocation(): void
    {
        $content = $this->createStub(Content::class);
        $extension = $this->contentFrom([10 => 12], [12 => self::locationWithContent(12, $content)]);

        self::assertSame($content, $extension->contentFromId(10));
        self::assertSame($content, $extension->contentFromId('10'));
    }

    public function testContentFromIdIsNullForNothingUsable(): void
    {
        $content = $this->createStub(Content::class);
        $extension = $this->contentFrom(
            [
                10 => 12,
                11 => new NotFoundException('Content', 11),
                12 => new UnauthorizedException('content', 'read'),
                13 => null,
                14 => 15,
                16 => 17,
                18 => 19,
            ],
            [
                12 => self::locationWithContent(12, $content),
                15 => self::locationWithContent(15, $content, hidden: true),
                17 => self::locationWithContent(17, $content, invisible: true),
                19 => new UnauthorizedException('content', 'read'),
            ],
        );

        foreach ([null, '', 'x', '1x', 11, 12, 13, 14, 16, 18, 99] as $id) {
            self::assertNull($extension->contentFromId($id), var_export($id, true));
        }
        self::assertNotNull($extension->contentFromId(10));
    }

    public function testContentFromIdIsNullWithoutServices(): void
    {
        self::assertNull((new PageBuilderExtension())->contentFromId(10));
    }
}
