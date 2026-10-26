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
use Ibexa\Contracts\Core\Repository\Values\Content\Field;
use Ibexa\Contracts\Core\Repository\Values\Content\Location;
use Ibexa\DesignHelse\Twig\ContentExtension;
use PHPUnit\Framework\TestCase;
use Twig\TwigFunction;

final class ContentExtensionTest extends TestCase
{
    private function seoRenderer(): object
    {
        return new class() {
            public function renderSeoFields(Content $content): string
            {
                return '<meta name="x">';
            }
        };
    }

    private function content(array $fields = []): Content
    {
        $content = $this->createStub(Content::class);
        $content->method('getField')->willReturnCallback(
            static fn (string $identifier): ?Field => isset($fields[$identifier]) ? new Field(['fieldDefIdentifier' => $identifier, 'value' => $fields[$identifier]]) : null
        );

        return $content;
    }

    /**
     * @return array<string, callable>
     */
    private function functions(ContentExtension $extension): array
    {
        $functions = [];
        foreach ($extension->getFunctions() as $function) {
            self::assertInstanceOf(TwigFunction::class, $function);
            $functions[$function->getName()] = $function->getCallable();
        }

        return $functions;
    }

    public function testSeoMetaIsEmptyWithSeoDisabled(): void
    {
        $functions = $this->functions(new ContentExtension(false, $this->seoRenderer()));

        self::assertSame('', $functions['helse_seo_meta']($this->content()));
    }

    public function testSeoMetaIsEmptyWithoutRendererService(): void
    {
        $functions = $this->functions(new ContentExtension(true, null));

        self::assertSame('', $functions['helse_seo_meta']($this->content()));
    }

    public function testSeoMetaIsEmptyWithoutContent(): void
    {
        $functions = $this->functions(new ContentExtension(true, $this->seoRenderer()));

        self::assertSame('', $functions['helse_seo_meta'](null));
    }

    public function testSeoMetaDelegatesToTheRenderer(): void
    {
        $functions = $this->functions(new ContentExtension(true, $this->seoRenderer()));

        self::assertSame('<meta name="x">', $functions['helse_seo_meta']($this->content()));
    }

    public function testSeoMetaDropsTheRenderersTitleTag(): void
    {
        $renderer = new class() {
            public function renderSeoFields(Content $content): string
            {
                return "<title></title>\n<meta name=\"x\">";
            }
        };
        $functions = $this->functions(new ContentExtension(true, $renderer));

        self::assertSame('<meta name="x">', $functions['helse_seo_meta']($this->content()));
    }

    public function testSeoMetaIsHtmlSafe(): void
    {
        foreach ((new ContentExtension(true, null))->getFunctions() as $function) {
            if ($function->getName() === 'helse_seo_meta') {
                self::assertSame(['html'], $function->getSafe(new \Twig\Node\Node()));
            }
        }
    }

    public function testMetaDescriptionTakesTheFirstNonEmptyField(): void
    {
        $functions = $this->functions(new ContentExtension(false, null));
        $content = $this->content([
            'seo_description' => new \Ibexa\Core\FieldType\TextLine\Value('   '),
            'intro' => new \Ibexa\Core\FieldType\TextLine\Value("  Intro <b>text</b>\n here "),
        ]);

        self::assertSame('Intro text here', $functions['helse_meta_description']($content));
    }

    public function testMetaDescriptionIsEmptyWhenNothingMatchesOrContentIsNull(): void
    {
        $functions = $this->functions(new ContentExtension(false, null));

        self::assertSame('', $functions['helse_meta_description']($this->content()));
        self::assertSame('', $functions['helse_meta_description'](null));
    }

    /**
     * Stand-in for prototype-base's ImageExtension (a final class), which the extension calls by method name.
     */
    private function imageExtension(?\Throwable $error, ?object $value = null): object
    {
        return new class($error, $value) {
            /** @var list<array{string, string}> */
            public array $calls = [];

            public function __construct(private readonly ?\Throwable $error, private readonly ?object $value)
            {
            }

            public function getImageFieldValue(Content $content, string $fieldIdentifier, string $imageAlias): ?object
            {
                $this->calls[] = [$fieldIdentifier, $imageAlias];
                if ($this->error !== null) {
                    throw $this->error;
                }

                return $this->value;
            }
        };
    }

    public function testImageValueDelegatesToThePrototypeImageFunction(): void
    {
        $value = (object)['uri' => '/var/x.jpg'];
        $images = $this->imageExtension(null, $value);
        $functions = $this->functions(new ContentExtension(false, null, $images));

        self::assertSame($value, $functions['helse_image_value']($this->content(), 'image', 'helse_card'));
        self::assertSame([['image', 'helse_card']], $images->calls);
    }

    /**
     * @return iterable<string, array{\Throwable}>
     */
    public static function unavailableAssets(): iterable
    {
        yield 'asset content trashed or deleted' => [new \Ibexa\Core\Base\Exceptions\NotFoundException('Content', 404)];
        yield 'asset content not readable' => [new \Ibexa\Core\Base\Exceptions\UnauthorizedException('content', 'read')];
        // The image asset exists, but its image field has no file: core's variation path generator gets a null path.
        yield 'asset image has no file' => [new \TypeError('getVariationPath(): Argument #1 ($path) must be of type string, null given')];
    }

    /**
     * @dataProvider unavailableAssets
     */
    public function testImageValueIsNullWhenTheAssetIsUnavailable(\Throwable $error): void
    {
        $functions = $this->functions(new ContentExtension(false, null, $this->imageExtension($error)));

        self::assertNull($functions['helse_image_value']($this->content(), 'image', 'helse_card'));
    }

    public function testImageValueLetsOtherErrorsThrough(): void
    {
        $functions = $this->functions(new ContentExtension(false, null, $this->imageExtension(new \LogicException('bug'))));

        $this->expectException(\LogicException::class);
        $functions['helse_image_value']($this->content(), 'image', 'helse_card');
    }

    public function testImageValueIsNullWithoutContentOrImageService(): void
    {
        self::assertNull($this->functions(new ContentExtension(false, null, null))['helse_image_value']($this->content(), 'image'));
        self::assertNull($this->functions(new ContentExtension(false, null, $this->imageExtension(null, (object)[])))['helse_image_value'](null, 'image'));
    }

    /**
     * @param array<int, ContentInfo|\Throwable> $infos
     * @param array<int, Location|\Throwable> $locations
     */
    private function visibility(array $infos, array $locations): callable
    {
        $contentService = $this->createStub(ContentService::class);
        $contentService->method('loadContentInfo')->willReturnCallback(
            static function (int $id) use ($infos): ContentInfo {
                $info = $infos[$id] ?? new \Ibexa\Core\Base\Exceptions\NotFoundException('Content', $id);

                return $info instanceof \Throwable ? throw $info : $info;
            }
        );
        $locationService = $this->createStub(LocationService::class);
        $locationService->method('loadLocation')->willReturnCallback(
            static fn (int $id): Location => $locations[$id] instanceof \Throwable ? throw $locations[$id] : $locations[$id]
        );

        return $this->functions(new ContentExtension(false, null, null, $contentService, $locationService))['helse_visible_content_ids'];
    }

    public function testVisibleContentIdsDropsHiddenGoneAndForbiddenTargets(): void
    {
        $info = static fn (int $id, bool $hidden = false, ?int $location = null): ContentInfo => new ContentInfo(['id' => $id, 'isHidden' => $hidden, 'mainLocationId' => $location ?? $id * 10]);
        $location = static fn (int $id, bool $hidden = false, bool $invisible = false): Location => new \Ibexa\Core\Repository\Values\Content\Location(['id' => $id, 'hidden' => $hidden, 'invisible' => $invisible]);

        $visible = $this->visibility(
            [
                1 => $info(1),
                2 => $info(2, hidden: true),
                3 => $info(3),
                4 => $info(4),
                5 => $info(5),
                6 => new \Ibexa\Core\Base\Exceptions\UnauthorizedException('content', 'read'),
                7 => new ContentInfo(['id' => 7, 'isHidden' => false, 'mainLocationId' => null]),
                9 => $info(9),
            ],
            [10 => $location(10), 30 => $location(30, hidden: true), 40 => $location(40, invisible: true), 50 => $location(50), 90 => $location(90)],
        );

        // 2: content hidden; 3: main location hidden; 4: hidden by an ancestor; 6: forbidden; 7: no location; 8: gone
        self::assertSame([1, 5, 9], $visible([1, 2, 3, 4, 5, 6, 7, 8, 9]));
    }

    public function testVisibleContentIdsKeepsEverythingWithoutRepositoryServices(): void
    {
        $functions = $this->functions(new ContentExtension(false, null));

        self::assertSame([3, 4], $functions['helse_visible_content_ids']([3, 4]));
    }

    private static function richtext(string $text): object
    {
        $xml = new \DOMDocument();
        $xml->loadXML('<section xmlns="http://docbook.org/ns/docbook">' . $text . '</section>');

        return (object)['xml' => $xml];
    }

    private static function words(int $count): string
    {
        return implode(' ', array_fill(0, $count, 'word'));
    }

    /**
     * @return iterable<string, array{list<string>, array<string, mixed>, int}>
     */
    public static function readingTimes(): iterable
    {
        yield 'no words' => [['intro', 'body'], ['intro' => null], 1];
        yield '220 words' => [['body'], ['body' => self::richtext('<para>' . self::words(220) . '</para>')], 1];
        yield '221 words' => [['body'], ['body' => self::richtext('<para>' . self::words(221) . '</para>')], 2];
        yield 'adds the fields up' => [['intro', 'body'], ['intro' => self::richtext('<para>' . self::words(150) . '</para>'), 'body' => self::richtext('<para>' . self::words(150) . '</para>')], 2];
        yield 'paragraphs do not run words together' => [['body'], ['body' => self::richtext('<para>' . self::words(110) . '</para><para>' . self::words(111) . '</para>')], 2];
        yield 'plain text field and unknown field' => [['body', 'missing'], ['body' => self::words(221)], 2];
    }

    /**
     * @param list<string> $identifiers
     * @param array<string, mixed> $fields
     *
     * @dataProvider readingTimes
     */
    public function testReadingMinutesRoundsUpAndIsAtLeastOne(array $identifiers, array $fields, int $minutes): void
    {
        $functions = $this->functions(new ContentExtension(false));

        self::assertSame($minutes, $functions['helse_reading_minutes']($this->content($fields), $identifiers));
    }
}
