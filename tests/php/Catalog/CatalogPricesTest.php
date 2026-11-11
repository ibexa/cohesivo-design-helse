<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Catalog;

use Ibexa\Contracts\Core\Repository\SearchService;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\Content\Query;
use Ibexa\Contracts\Core\Repository\Values\Content\Search\SearchHit;
use Ibexa\Contracts\Core\Repository\Values\Content\Search\SearchResult;
use Ibexa\DesignHelse\Catalog\CatalogPrices;
use Ibexa\Tests\DesignHelse\Twig\ProductFixtures;
use Money\Money;
use PHPUnit\Framework\TestCase;

final class CatalogPricesTest extends TestCase
{
    /** @var list<Query> */
    private array $queries = [];

    /**
     * @param array<int, ?int> $pence content id => card price in pence (null: no price), in search order
     */
    private function prices(array $pence, int $max = CatalogPrices::MAX_PRODUCTS): CatalogPrices
    {
        $search = $this->createStub(SearchService::class);
        $search->method('findContent')->willReturnCallback(function (Query $query) use ($pence): SearchResult {
            $this->queries[] = $query;
            $hits = array_map(static fn (int $id): SearchHit => new SearchHit(['valueObject' => ProductFixtures::content($id)]), array_keys($pence));

            return new SearchResult(['searchHits' => array_slice($hits, 0, $query->limit), 'totalCount' => count($hits)]);
        });

        return new CatalogPrices(
            $search,
            static fn (Content $content): ?Money => $pence[$content->id] !== null ? Money::GBP($pence[$content->id]) : null,
            maxProducts: $max,
        );
    }

    /**
     * @param list<Content>|null $contents
     *
     * @return list<int>|null
     */
    private static function ids(?array $contents): ?array
    {
        return $contents === null ? null : array_map(static fn (Content $content): int => $content->id, $contents);
    }

    public function testTheListingSortsByCardPriceWithUnpricedProductsLastInSearchOrder(): void
    {
        $prices = $this->prices([1 => 79000, 2 => null, 3 => 950, 4 => 28400, 5 => null, 6 => 950]);

        self::assertSame([3, 6, 4, 1, 2, 5], self::ids($prices->sorted(new Query(), false)));
        self::assertSame([1, 4, 3, 6, 2, 5], self::ids($prices->sorted(new Query(), true)));
    }

    public function testEveryMatchFromTheFirstIsLoadedWhateverPageTheQueryWasFor(): void
    {
        $query = new Query(['offset' => 20, 'limit' => 10, 'sortClauses' => []]);

        $this->prices([1 => 100])->sorted($query, false);

        self::assertSame(0, $this->queries[1]->offset);
        self::assertSame(CatalogPrices::MAX_PRODUCTS + 1, $this->queries[1]->limit);
        self::assertSame(20, $query->offset, 'The caller\'s query is left alone.');
    }

    public function testAboveTheCapThereIsNeitherASortNorBounds(): void
    {
        $prices = $this->prices([1 => 100, 2 => 200, 3 => 300], max: 2);

        self::assertNull($prices->sorted(new Query(), false));
        self::assertNull($prices->bounds(new Query()));
        self::assertSame([0, 0], array_map(static fn (Query $query): int => $query->limit, $this->queries), 'Only counted, never loaded.');
    }

    public function testASearchEngineThatDoesNotCountIsCappedByTheLoad(): void
    {
        $search = $this->createStub(SearchService::class);
        $search->method('findContent')->willReturnCallback(static fn (Query $query): SearchResult => new SearchResult(['searchHits' => array_slice(
            array_map(static fn (int $id): SearchHit => new SearchHit(['valueObject' => ProductFixtures::content($id)]), [1, 2, 3]),
            0,
            $query->limit,
        )]));
        $prices = new CatalogPrices($search, static fn (Content $content): ?Money => Money::GBP($content->id * 100), maxProducts: 2);

        self::assertNull($prices->bounds(new Query()));
    }

    public function testTheBoundsAreTheLowestAndHighestPriceInWholeUnits(): void
    {
        self::assertSame(['min' => 9, 'max' => 1089], $this->prices([1 => 950, 2 => null, 3 => 108801, 4 => 2840])->bounds(new Query()));
    }

    public function testOnePriceOrNoneGivesNoBounds(): void
    {
        self::assertNull($this->prices([1 => 900, 2 => 900])->bounds(new Query()));
        self::assertNull($this->prices([1 => null])->bounds(new Query()));
    }

    public function testAProductWhosePriceFailsCountsAsUnpriced(): void
    {
        $search = $this->createStub(SearchService::class);
        $search->method('findContent')->willReturn(new SearchResult(['searchHits' => [
            new SearchHit(['valueObject' => ProductFixtures::content(1)]),
            new SearchHit(['valueObject' => ProductFixtures::content(2)]),
        ]]));
        $prices = new CatalogPrices($search, static fn (Content $content): ?Money => $content->id === 1 ? throw new \RuntimeException('no price') : Money::GBP(500));

        self::assertSame([2, 1], self::ids($prices->sorted(new Query(), false)));
    }

    public function testAFailingSearchGivesNothing(): void
    {
        $search = $this->createStub(SearchService::class);
        $search->method('findContent')->willThrowException(new \RuntimeException('down'));
        $prices = new CatalogPrices($search, static fn (): ?Money => null);

        self::assertNull($prices->sorted(new Query(), false));
        self::assertNull($prices->bounds(new Query()));
    }
}
