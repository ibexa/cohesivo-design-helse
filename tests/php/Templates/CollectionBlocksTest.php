<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\FakeContent;
use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;

final class CollectionBlocksTest extends TemplateTestCase
{
    private const COLLECTION = '@ibexadesign/blocks/collection/default.html.twig';
    private const TWO_COLUMNS = '@ibexadesign/blocks/collection/cards_two_columns.html.twig';
    private const TARGETING = '@ibexadesign/blocks/targeting/default.html.twig';
    private const SCHEDULE = '@ibexadesign/blocks/schedule/default.html.twig';
    private const HERO = '@ibexadesign/components/hero_collection.html.twig';
    private const PANEL = '@ibexadesign/components/featured_panel.html.twig';

    /** A location as the block templates read it: an id and its content. */
    private static function location(int $id, string $type = 'article'): object
    {
        return (object)[
            'id' => $id,
            'content' => FakeContent::create(
                $type,
                [
                    'title' => ['value' => 'Title ' . $id],
                    'intro' => ['type' => 'ibexa_text', 'value' => 'Intro ' . $id],
                    'image' => ['type' => 'ibexa_image', 'value' => 'x'],
                ],
                ['id' => $id * 10, 'name' => 'Title ' . $id, 'locationId' => $id, 'typeName' => 'Article'],
            ),
        ];
    }

    private static function item(int $id): array
    {
        $location = self::location($id);

        return ['content' => $location->content, 'location' => $location];
    }

    /**
     * What `helse_locations_from_ids()` hands the template: the same ids, minus the ones the visitor cannot read.
     *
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
            'ibexa_http_cache_tag_relation_location_ids' => static function (mixed $ids) use (&$calls): string {
                $calls[] = ['location', $ids];

                return '';
            },
            'ibexa_http_cache_tag_relation_ids' => static function (mixed $ids) use (&$calls): string {
                $calls[] = ['content', $ids];

                return '';
            },
        ];
    }

    private static function list(int ...$ids): array
    {
        return array_combine($ids, array_map(static fn (int $id): array => ['locationId' => $id], $ids));
    }

    public function testHeroCollectionOfThreeHasALeadWithAnH2AndTwoRailCards(): void
    {
        $html = $this->render(self::HERO, ['items' => [self::item(1), self::item(2), self::item(3)]]);

        self::assertSame(1, substr_count($html, 'hero-collection__item--lead'));
        self::assertSame(1, preg_match('#hero-collection__item--lead.*?<h2[^>]*>.*?Title 1.*?</h2>#s', $html));
        self::assertStringNotContainsString('<h1', $html);
        self::assertSame(2, substr_count($html, 'card card--rail'));
        self::assertStringContainsString('container container--wide', $html);
        self::assertStringContainsString('/img/image/helse_hero', $html);
    }

    public function testHeroCollectionOfOneHasTheLeadOnly(): void
    {
        $html = $this->render(self::HERO, ['items' => [self::item(1)]]);

        self::assertSame(1, substr_count($html, 'hero-collection__item--lead'));
        self::assertStringNotContainsString('hero-collection__rail', $html);
        self::assertStringNotContainsString('card--rail', $html);
    }

    public function testHeroCollectionLeadWithoutAnImageShowsThePlaceholder(): void
    {
        $content = FakeContent::create('article', [], ['name' => 'Bare', 'locationId' => 4]);
        $html = $this->render(self::HERO, ['items' => [['content' => $content, 'location' => (object)['id' => 4]]]]);

        self::assertStringContainsString('>Bare</a>', $html);
        self::assertStringContainsString('image-placeholder', $html);
    }

    public function testHeroCollectionWithNoItemsRendersNothing(): void
    {
        self::assertSame('', trim($this->render(self::HERO, ['items' => []])));
    }

    public function testCollectionDropsAnUnreadableLocation(): void
    {
        $calls = [];
        $html = $this->render(self::COLLECTION, ['block_id' => 7, 'locationlist' => self::list(11, 12, 13)], self::functions([12], $calls));

        self::assertStringContainsString('block--collection', $html);
        self::assertStringContainsString('Title 11', $html);
        self::assertStringNotContainsString('Title 12', $html);
        self::assertStringContainsString('Title 13', $html);
        self::assertSame(1, substr_count($html, 'hero-collection__item--lead'));
        self::assertSame(1, substr_count($html, 'card card--rail'));
        self::assertContains(['location', [11, 13]], array_map(static fn (array $c): array => [$c[0], array_values((array)$c[1])], $calls));
    }

    public function testCollectionWithNothingReadableRendersTheWrapperOnly(): void
    {
        $html = $this->render(self::COLLECTION, ['block_id' => 7, 'locationlist' => self::list(11)], self::functions([11]));

        self::assertStringContainsString('class="block block--collection"', $html);
        self::assertStringNotContainsString('hero-collection', $html);
        self::assertStringNotContainsString('<h2', $html);
    }

    public function testCollectionWithNoListRendersTheWrapperOnly(): void
    {
        $html = $this->render(self::COLLECTION, ['block_id' => 7], self::functions());

        self::assertStringContainsString('block--collection', $html);
        self::assertStringNotContainsString('hero-collection', $html);
    }

    public function testCardsTwoColumnsIsATwoColumnGridOfDefaultCards(): void
    {
        $html = $this->render(self::TWO_COLUMNS, ['block_id' => 8, 'locationlist' => self::list(11, 12, 13)], self::functions([13]));

        self::assertStringContainsString('listing-grid--cols-2', $html);
        self::assertSame(2, substr_count($html, 'listing-grid__item'));
        self::assertSame(2, substr_count($html, '<article class="card card--accent-'));
        self::assertStringNotContainsString('card--rail', $html);
        self::assertStringNotContainsString('card--wide', $html);
    }

    public function testCardsTwoColumnsWithNothingReadableRendersTheWrapperOnly(): void
    {
        $html = $this->render(self::TWO_COLUMNS, ['block_id' => 8, 'locationlist' => self::list(11)], self::functions([11]));

        self::assertStringNotContainsString('listing-grid', $html);
    }

    public function testTargetingWithoutALocationRendersTheWrapperOnly(): void
    {
        $html = $this->render(self::TARGETING, ['block_id' => 9, 'location' => null], self::functions());

        self::assertStringContainsString('class="block block--targeting"', $html);
        self::assertStringNotContainsString('featured-panel', $html);
    }

    public function testTargetingRendersTheLocationAsAFeaturedPanelAndTagsTheCache(): void
    {
        $calls = [];
        $html = $this->render(self::TARGETING, ['block_id' => 9, 'location' => self::location(21)], self::functions([], $calls));

        self::assertStringContainsString('featured-panel', $html);
        self::assertSame(1, preg_match('#<h2[^>]*>\s*(<a[^>]*>)?\s*Title 21#', $html));
        self::assertSame([['location', 21]], $calls);
    }

    public function testScheduleWithOneItemIsAFeaturedPanel(): void
    {
        $html = $this->render(self::SCHEDULE, ['block_id' => 10, 'items' => [self::location(31)]], self::functions());

        self::assertStringContainsString('featured-panel', $html);
        self::assertStringNotContainsString('listing-grid', $html);
    }

    public function testScheduleWithSeveralItemsIsAThreeColumnGridOfCards(): void
    {
        $html = $this->render(self::SCHEDULE, ['block_id' => 10, 'items' => [self::location(31), self::location(32), self::location(33), self::location(34)]], self::functions());

        self::assertStringContainsString('listing-grid--cols-3', $html);
        self::assertSame(4, substr_count($html, '<article class="card card--accent-'));
        self::assertStringNotContainsString('featured-panel', $html);
    }

    public function testScheduleWithNoItemsRendersTheWrapperOnly(): void
    {
        $html = $this->render(self::SCHEDULE, ['block_id' => 10, 'items' => []], self::functions());

        self::assertStringContainsString('class="block block--schedule"', $html);
        self::assertStringNotContainsString('listing-grid', $html);
        self::assertStringNotContainsString('featured-panel', $html);
    }

    public function testFeaturedPanelHasTheContentTypeEyebrowTitleSnippetAndCta(): void
    {
        $location = self::location(5);
        $html = $this->render(self::PANEL, ['content' => $location->content, 'location' => $location]);

        self::assertStringContainsString('featured-panel__eyebrow', $html);
        self::assertSame(1, preg_match('#<h2[^>]*class="featured-panel__title"[^>]*>.*Title 5.*</h2>#s', $html));
        self::assertStringContainsString('Intro 5', $html);
        self::assertStringContainsString('/img/image/helse_card', $html);
        self::assertStringContainsString('landing.explore', $html);
        self::assertStringContainsString('href="/location/5"', $html);
    }

    public function testFeaturedPanelWithNoContentRendersNothing(): void
    {
        self::assertSame('', trim($this->render(self::PANEL, ['content' => null, 'location' => null])));
    }

    public function testTargetingLeavesOutAHiddenOrInvisibleLocation(): void
    {
        foreach (['hidden', 'invisible'] as $flag) {
            $location = self::location(21);
            $location->$flag = true;
            $calls = [];
            $html = $this->render(self::TARGETING, ['block_id' => 9, 'location' => $location], self::functions([], $calls));

            self::assertStringContainsString('class="block block--targeting"', $html, $flag);
            self::assertStringNotContainsString('featured-panel', $html, $flag);
            self::assertStringNotContainsString('Title 21', $html, $flag);
            self::assertSame([], $calls, $flag);
        }
    }
}
