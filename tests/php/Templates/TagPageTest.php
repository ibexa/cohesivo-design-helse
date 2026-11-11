<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;
use Pagerfanta\Adapter\ArrayAdapter;
use Pagerfanta\Pagerfanta;

/**
 * The tag page (tag/index.html.twig, TagController) and the tag chips that link to it.
 */
final class TagPageTest extends TemplateTestCase
{
    private const PAGE = '@ibexadesign/tag/index.html.twig';

    /**
     * @param list<array<string, mixed>> $cards the card sub-requests, in order
     */
    private function page(int $total, int $page = 1, array &$cards = []): string
    {
        $locations = array_map(static fn (int $i): object => (object)['id' => 100 + $i], $total > 0 ? range(0, $total - 1) : []);
        $pager = new Pagerfanta(new ArrayAdapter($locations));
        $pager->setMaxPerPage(12);
        $pager->setCurrentPage($page);

        return $this->render(self::PAGE, ['tag' => (object)['identifier' => 'featured-stories'], 'tag_name' => 'Featured Stories', 'pager' => $pager], [
            'render' => static function (array $reference) use (&$cards): string {
                if (!isset($reference['params']['locationId'])) {
                    return '';
                }
                $cards[] = $reference['params'];

                return '<div class="card-stub"></div>';
            },
        ]);
    }

    public function testThePageNamesTheTagAndCardsItsPages(): void
    {
        $cards = [];
        $html = $this->page(3, cards: $cards);

        self::assertStringContainsString('<title>tagPage.metaTitle · ', $html);
        self::assertStringContainsString('<h1 class="listing-header__title">Featured Stories</h1>', $html);
        self::assertStringContainsString('tagPage.eyebrow', $html);
        self::assertStringContainsString('<p class="listing-header__count">count.items</p>', $html);
        self::assertSame([100, 101, 102], array_column($cards, 'locationId'));
        self::assertSame(['card'], array_unique(array_column($cards, 'viewType')));
        self::assertStringContainsString('class="listing-grid listing-grid--cols-3"', $html);
        self::assertStringNotContainsString('class="pagination"', $html);
        self::assertStringNotContainsString('empty-state', $html);
    }

    public function testTheBreadcrumbsEndAtTheTag(): void
    {
        $html = $this->page(1);

        self::assertMatchesRegularExpression('#nav\.home.*Featured Stories#s', $html);
    }

    public function testALongListIsPaged(): void
    {
        $cards = [];
        $html = $this->page(30, 2, $cards);

        self::assertCount(12, $cards);
        self::assertSame(112, $cards[0]['locationId']);
        self::assertStringContainsString('class="pagination"', $html);
    }

    public function testAnEmptyTagShowsTheEmptyStateAndAWayHome(): void
    {
        $html = $this->page(0);

        self::assertStringContainsString('class="empty-state"', $html);
        self::assertStringContainsString('tagPage.empty', $html);
        self::assertStringContainsString('tagPage.home', $html);
        self::assertStringNotContainsString('listing-header__count', $html);
        self::assertStringNotContainsString('listing-grid', $html);
    }

    public function testChipsMayLinkAndTheCapStillCountsTheRest(): void
    {
        $html = $this->render('@ibexadesign/components/tag_list.html.twig', ['tags' => [
            ['label' => 'Cardiology', 'href' => '/en/tags/cardiology'],
            'Sleep',
            ['label' => 'Diet', 'href' => null],
            ['label' => 'Hidden', 'href' => '/en/tags/hidden'],
        ], 'max' => 3]);

        self::assertStringContainsString('<a class="tag tag--link" href="/en/tags/cardiology"><span class="tag__dot" aria-hidden="true"></span>Cardiology</a>', $html);
        self::assertStringContainsString('<span class="tag"><span class="tag__dot" aria-hidden="true"></span>Sleep</span>', $html);
        self::assertStringContainsString('<span class="tag"><span class="tag__dot" aria-hidden="true"></span>Diet</span>', $html);
        self::assertStringNotContainsString('Hidden', $html);
        self::assertStringContainsString('+1', $html);
    }

    public function testACardLinksItsTagsBesideTheStretchedTitleLink(): void
    {
        $html = $this->render('@ibexadesign/components/card.html.twig', [
            'href' => '/en/news/q3',
            'title' => 'Q3 earnings',
            'tags' => [['label' => 'Featured Stories', 'href' => '/en/tags/featured-stories']],
        ]);

        self::assertStringContainsString('<a class="card__link" href="/en/news/q3">Q3 earnings</a></h3>', $html);
        self::assertStringContainsString('<a class="tag tag--link" href="/en/tags/featured-stories">', $html);
        self::assertStringNotContainsString('<a class="card__link" href="/en/news/q3">Q3 earnings<a', $html);
    }
}
