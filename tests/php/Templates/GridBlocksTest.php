<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\FakeContent;
use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;

/**
 * The card-grid blocks: teaser, content list, tagged content list, embed and banner.
 */
final class GridBlocksTest extends TemplateTestCase
{
    private const GRID = '@ibexadesign/blocks/teaser/grid.html.twig';
    private const FULLWIDTH = '@ibexadesign/blocks/teaser/fullwidth.html.twig';
    private const CONTENTLIST = '@ibexadesign/blocks/contentlist.html.twig';
    private const TAGGED = '@ibexadesign/blocks/tagged_content_list/default.html.twig';
    private const EMBED = '@ibexadesign/blocks/embed.html.twig';
    private const BANNER = '@ibexadesign/blocks/banner.html.twig';

    private static function content(int $id, string $type = 'article'): FakeContent
    {
        return FakeContent::create(
            $type,
            [
                'title' => ['value' => 'Title ' . $id],
                'intro' => ['type' => 'ibexa_text', 'value' => 'Intro ' . $id],
                'image' => ['type' => 'ibexa_image', 'value' => 'x'],
            ],
            ['id' => $id * 10, 'name' => 'Title ' . $id, 'locationId' => $id, 'typeName' => 'Article'],
        );
    }

    private static function location(int $id): object
    {
        return (object)['id' => $id, 'content' => self::content($id)];
    }

    private static function item(int $id): array
    {
        $location = self::location($id);

        return ['content' => $location->content, 'location' => $location];
    }

    /**
     * @param list<int> $unreadable
     * @param list<mixed> $calls collects each cache-tag call
     *
     * @return array<string, callable>
     */
    private static function functions(array $unreadable = [], array &$calls = []): array
    {
        return [
            'helse_locations_from_ids' => static function (mixed $ids) use ($unreadable): array {
                $ids = is_string($ids) ? explode(',', $ids) : (array)$ids;

                return array_values(array_map(
                    static fn ($id): object => self::location((int)$id),
                    array_filter($ids, static fn ($id): bool => !in_array((int)$id, $unreadable, true)),
                ));
            },
            'helse_content_from_id' => static fn (mixed $id): ?object => is_numeric($id) && !in_array((int)$id, $unreadable, true) ? self::content((int)$id) : null,
            'ibexa_http_cache_tag_relation_location_ids' => static function (mixed $ids) use (&$calls): string {
                $calls[] = ['location', array_values((array)$ids)];

                return '';
            },
            'ibexa_http_cache_tag_relation_ids' => static function (mixed $ids) use (&$calls): string {
                $calls[] = ['content', array_values((array)$ids)];

                return '';
            },
        ];
    }

    public function testTeaserGridOfThreeIsThreeCardsInThreeColumns(): void
    {
        $calls = [];
        $html = $this->render(self::GRID, ['block_id' => 1, 'teaser_location' => '11,12,13'], self::functions([], $calls));

        self::assertStringContainsString('block--teaser', $html);
        self::assertStringContainsString('listing-grid--cols-3', $html);
        self::assertSame(3, substr_count($html, '<article class="card '));
        self::assertContains(['location', [11, 12, 13]], $calls);
    }

    public function testTeaserGridDropsAnUnreadableLocationAndRendersTheWrapperOnlyWhenNoneIsLeft(): void
    {
        $html = $this->render(self::GRID, ['block_id' => 1, 'teaser_location' => '11,12'], self::functions([12]));
        self::assertSame(1, substr_count($html, '<article class="card '));
        self::assertStringNotContainsString('Title 12', $html);

        $html = $this->render(self::GRID, ['block_id' => 1, 'teaser_location' => '11'], self::functions([11]));
        self::assertStringContainsString('class="block block--teaser"', $html);
        self::assertStringNotContainsString('listing-grid', $html);
        self::assertStringNotContainsString('<h', $html);
    }

    public function testTeaserFullwidthMirrorsEverySecondRow(): void
    {
        $html = $this->render(self::FULLWIDTH, ['block_id' => 1, 'teaser_location' => '11,12,13'], self::functions());

        self::assertSame(3, substr_count($html, '<article class="teaser-row'));
        self::assertSame(1, substr_count($html, 'teaser-row--mirrored'));
        self::assertSame(1, preg_match('#teaser-row teaser-row--mirrored.*?Title 12#s', $html));
        self::assertSame(1, preg_match('#teaser-rows.*?<h2 class="teaser-row__title"><a class="teaser-row__link" href="/location/11">Title 11</a></h2>#s', $html));
        self::assertStringContainsString('Intro 11', $html);
        self::assertStringContainsString('/img/image/helse_card', $html);
        self::assertStringContainsString('landing.explore', $html);
    }

    public function testTeaserFullwidthOfTwoMirrorsTheSecond(): void
    {
        $html = $this->render(self::FULLWIDTH, ['block_id' => 1, 'teaser_location' => '11,12'], self::functions());

        self::assertSame(2, substr_count($html, '<article class="teaser-row'));
        self::assertSame(1, preg_match('#<article class="teaser-row teaser-row--mirrored">.*?Title 12#s', $html));
    }

    public function testTeaserFullwidthWithNothingRendersTheWrapperOnly(): void
    {
        $html = $this->render(self::FULLWIDTH, ['block_id' => 1, 'teaser_location' => null], self::functions());

        self::assertStringContainsString('class="block block--teaser"', $html);
        self::assertStringNotContainsString('teaser-row', $html);
    }

    public function testContentListHasAHeadingAndAThreeColumnGrid(): void
    {
        $calls = [];
        $html = $this->render(
            self::CONTENTLIST,
            ['block_id' => 2, 'parentName' => 'News', 'contentArray' => [self::item(11), self::item(12)]],
            self::functions([], $calls),
        );

        self::assertStringContainsString('block--contentlist', $html);
        self::assertSame(1, preg_match('#<h2 class="section-heading__title[^"]*">News</h2>#', $html));
        self::assertStringContainsString('listing-grid--cols-3', $html);
        self::assertSame(2, substr_count($html, '<article class="card '));
        self::assertContains(['content', [110, 120]], $calls);
    }

    public function testContentListWithoutAParentNameHasNoHeading(): void
    {
        $html = $this->render(self::CONTENTLIST, ['block_id' => 2, 'parentName' => ' ', 'contentArray' => [self::item(11)]], self::functions());

        self::assertStringNotContainsString('section-heading', $html);
        self::assertSame(1, substr_count($html, '<article class="card '));
    }

    public function testContentListWithNoItemsIsTheWrapperOnlyWithoutAHeading(): void
    {
        $html = $this->render(self::CONTENTLIST, ['block_id' => 2, 'parentName' => 'News', 'contentArray' => []], self::functions());

        self::assertStringContainsString('class="block block--contentlist"', $html);
        self::assertStringNotContainsString('<h', $html);
        self::assertStringNotContainsString('listing-grid', $html);
    }

    public function testContentListSkipsAnItemWithoutContent(): void
    {
        $html = $this->render(
            self::CONTENTLIST,
            ['block_id' => 2, 'parentName' => 'News', 'contentArray' => [['content' => null, 'location' => null], self::item(11)]],
            self::functions(),
        );

        self::assertSame(1, substr_count($html, '<article class="card '));
    }

    public function testTaggedContentListIsAThreeColumnGridOfItsLocations(): void
    {
        $calls = [];
        $html = $this->render(self::TAGGED, ['block_id' => 3, 'locations' => [self::location(11), self::location(12)]], self::functions([], $calls));

        self::assertStringContainsString('block--tagged_content_list', $html);
        self::assertStringContainsString('listing-grid--cols-3', $html);
        self::assertSame(2, substr_count($html, '<article class="card '));
        self::assertContains(['location', [11, 12]], $calls);
    }

    public function testTaggedContentListLeavesOutHiddenLocationsAndRendersNothingWhenEmpty(): void
    {
        $hidden = (object)['id' => 12, 'hidden' => true, 'invisible' => false, 'content' => self::content(12)];
        $html = $this->render(self::TAGGED, ['block_id' => 3, 'locations' => [self::location(11), $hidden]], self::functions());
        self::assertSame(1, substr_count($html, '<article class="card '));

        $html = $this->render(self::TAGGED, ['block_id' => 3, 'locations' => []], self::functions());
        self::assertStringContainsString('class="block block--tagged_content_list"', $html);
        self::assertStringNotContainsString('listing-grid', $html);
    }

    public function testEmbedRendersTheWideCard(): void
    {
        $calls = [];
        $html = $this->render(self::EMBED, ['block_id' => 4, 'contentId' => 11, 'locationId' => 11], self::functions([], $calls));

        self::assertStringContainsString('block--embed', $html);
        self::assertStringContainsString('card--wide', $html);
        self::assertStringContainsString('Title 11', $html);
        self::assertContains(['content', [110]], $calls);
    }

    public function testEmbedWithNoContentIsTheWrapperOnly(): void
    {
        foreach ([null, 99, 'x'] as $content_id) {
            $html = $this->render(self::EMBED, ['block_id' => 4, 'contentId' => $content_id, 'locationId' => null], self::functions([99]));

            self::assertStringContainsString('class="block block--embed"', $html, var_export($content_id, true));
            self::assertStringNotContainsString('card', $html);
        }
    }

    /**
     * The banner re-resolves its content by id (content(11) has id 110); `$readable` false hides it.
     *
     * @return array<string, callable>
     */
    private static function bannerFunctions(bool $readable = true): array
    {
        return ['helse_content_from_id' => static fn (mixed $id): ?object => $readable && (int)$id === 110 ? self::content(11) : ($readable && (int)$id === 7 ? FakeContent::create('article', [], ['id' => 7, 'name' => 'Bare', 'locationId' => 4]) : null)] + self::functions();
    }

    public function testBannerHasTheImageTheHeadingTheSnippetAndTheEditorLink(): void
    {
        $html = $this->render(self::BANNER, ['block_id' => 5, 'content' => self::content(11), 'url' => 'https://example.test/offer'], self::bannerFunctions());

        self::assertStringContainsString('block--banner', $html);
        self::assertStringContainsString('/img/image/helse_hero', $html);
        self::assertSame(1, preg_match('#<h2 class="banner__title"><a class="banner__link" href="https://example.test/offer" target="_blank" rel="noopener noreferrer">Title 11</a></h2>#', $html));
        self::assertStringContainsString('Intro 11', $html);
        self::assertStringContainsString('landing.explore', $html);
    }

    public function testBannerFallsBackToTheContentPathForAHostileOrMissingUrl(): void
    {
        foreach (["java\tscript:x", 'javascript:alert(1)', '', null] as $url) {
            $html = $this->render(self::BANNER, ['block_id' => 5, 'content' => self::content(11), 'url' => $url], self::bannerFunctions());

            self::assertStringContainsString('href="/location/110"', $html, var_export($url, true));
            self::assertStringNotContainsString('script:', $html);
            self::assertStringNotContainsString('target="_blank"', $html);
        }
    }

    public function testBannerWithoutContentIsTheWrapperOnly(): void
    {
        $html = $this->render(self::BANNER, ['block_id' => 5, 'content' => null, 'url' => 'https://example.test'], self::bannerFunctions());

        self::assertStringContainsString('class="block block--banner"', $html);
        self::assertStringNotContainsString('banner__', $html);
    }

    public function testBannerWithoutAnImageShowsThePlaceholder(): void
    {
        $content = FakeContent::create('article', [], ['id' => 7, 'name' => 'Bare', 'locationId' => 4]);
        $html = $this->render(self::BANNER, ['block_id' => 5, 'content' => $content, 'url' => ''], self::bannerFunctions());

        self::assertStringContainsString('>Bare</a>', $html);
        self::assertStringContainsString('image-placeholder', $html);
    }

    public function testBannerOfHiddenOrUnreadableContentIsTheWrapperOnly(): void
    {
        $html = $this->render(self::BANNER, ['block_id' => 5, 'content' => self::content(11), 'url' => 'https://example.test'], self::bannerFunctions(false));

        self::assertStringContainsString('class="block block--banner"', $html);
        self::assertStringNotContainsString('banner__', $html);
    }

    public function testBannerOpensANewTabOnlyForAnAbsoluteUrl(): void
    {
        $relative = $this->render(self::BANNER, ['block_id' => 5, 'content' => self::content(11), 'url' => '/en/offer'], self::bannerFunctions());
        $upper = $this->render(self::BANNER, ['block_id' => 5, 'content' => self::content(11), 'url' => 'HTTPS://example.test/offer'], self::bannerFunctions());

        self::assertStringContainsString('href="/en/offer"', $relative);
        self::assertStringNotContainsString('target="_blank"', $relative);
        self::assertStringContainsString('target="_blank"', $upper);
    }
}
