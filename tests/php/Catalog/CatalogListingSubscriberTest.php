<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Catalog;

use Ibexa\Contracts\Core\Container\ApiLoader\RepositoryConfigurationProviderInterface;
use Ibexa\Contracts\Core\Repository\SearchService;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\Content\Query;
use Ibexa\Contracts\Core\Repository\Values\Content\Search\SearchHit;
use Ibexa\Contracts\Core\Repository\Values\Content\Search\SearchResult;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Core\MVC\Symfony\Event\PreContentViewEvent;
use Ibexa\Core\MVC\Symfony\View\ContentView;
use Ibexa\Core\QueryType\QueryType;
use Ibexa\DesignHelse\Catalog\CatalogListingSubscriber;
use Ibexa\DesignHelse\Catalog\CatalogPrices;
use Ibexa\DesignHelse\Catalog\PriceSort;
use Ibexa\DesignHelse\SiteAccess\HelseDesign;
use Ibexa\Tests\DesignHelse\Twig\ProductFixtures;
use Money\Money;
use Pagerfanta\Adapter\ArrayAdapter;
use Pagerfanta\Pagerfanta;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormView;

final class CatalogListingSubscriberTest extends TestCase
{
    /** Card prices in pence by content id, in search order: 30 products, as v6d's catalog. */
    private array $pence = [];

    /** @var list<array<string, mixed>> what the listing query type was asked */
    private array $queries = [];

    protected function setUp(): void
    {
        foreach (range(1, 30) as $id) {
            $this->pence[$id] = $id === 7 ? null : (31 - $id) * 100;
        }
    }

    private function subscriber(bool $helse = true, string $engine = 'legacy'): CatalogListingSubscriber
    {
        $config = $this->createStub(ConfigResolverInterface::class);
        $config->method('hasParameter')->willReturn(true);
        $config->method('getParameter')->willReturn($helse ? 'helse' : 'standard');

        $queryType = new class($this->queries) implements QueryType {
            /** @param list<array<string, mixed>> $queries */
            public function __construct(private array &$queries)
            {
            }

            public function getQuery(array $parameters = []): Query
            {
                $this->queries[] = $parameters;

                return new Query();
            }

            public function getSupportedParameters(): array
            {
                return [];
            }

            public static function getName(): string
            {
                return 'Test:List';
            }
        };

        $search = $this->createStub(SearchService::class);
        $search->method('findContent')->willReturn(new SearchResult(['searchHits' => array_map(
            static fn (int $id): SearchHit => new SearchHit(['valueObject' => ProductFixtures::content($id)]),
            array_keys($this->pence),
        )]));
        $repositories = $this->createStub(RepositoryConfigurationProviderInterface::class);
        $repositories->method('getRepositoryConfig')->willReturn(['search' => ['engine' => $engine]]);

        return new CatalogListingSubscriber(
            new HelseDesign($config, ['helse' => ['helse_commerce', 'helse'], 'standard' => ['standard']]),
            $queryType,
            new CatalogPrices($search, fn (Content $content): ?Money => $this->pence[$content->id] !== null ? Money::GBP($this->pence[$content->id]) : null),
            new PriceSort($repositories),
            12,
        );
    }

    /**
     * The view the storefront's product ListController hands over: 10 a page, unsorted.
     */
    private function view(int $page = 1, ?string $sort = null, array $extra = [], bool $priceFilter = true): ContentView
    {
        $products = new Pagerfanta(new ArrayAdapter(array_map(static fn (int $id): Content => ProductFixtures::content($id), array_keys($this->pence))));
        $products->setMaxPerPage(10);
        $products->setCurrentPage($page);

        $form = new FormView();
        $form->vars['value'] = new class() {
            public function getQuery(): ?string
            {
                return 'vit';
            }

            public function getFilters(): mixed
            {
                return null;
            }
        };
        $form->children['sort'] = new FormView($form);
        $form->children['sort']->vars['value'] = $sort ?? '';
        $form->children['filters'] = new FormView($form);
        if ($priceFilter) {
            $form->children['filters']->children['price'] = new FormView($form->children['filters']);
            $form->children['filters']->children['price']->vars['block_prefixes'] = ['form', 'catalog_filter_price', '_product_list_filters_price'];
        }

        $view = new ContentView();
        $view->setParameters(['products' => $products, 'search_form' => $form] + $extra);

        return $view;
    }

    private function handle(ContentView $view, ?CatalogListingSubscriber $subscriber = null): ContentView
    {
        ($subscriber ?? $this->subscriber())->onPreContentView(new PreContentViewEvent($view));

        return $view;
    }

    /**
     * @return list<int>
     */
    private static function page(ContentView $view): array
    {
        $ids = [];
        foreach ($view->getParameter('products')->getCurrentPageResults() as $content) {
            $ids[] = $content->id;
        }

        return $ids;
    }

    public function testAPageHoldsTwelveProductsWholeRowsOfThree(): void
    {
        $view = $this->handle($this->view());

        self::assertSame(12, $view->getParameter('products')->getMaxPerPage());
        self::assertSame(range(1, 12), self::page($view));
    }

    public function testThePageAskedForIsKeptAndOnePastTheNewEndShowsTheLast(): void
    {
        self::assertSame(range(13, 24), self::page($this->handle($this->view(2))));
        self::assertSame(range(25, 30), self::page($this->handle($this->view(3))));
    }

    public function testAPriceSortOnTheLegacyEngineSortsTheWholeListingByCardPrice(): void
    {
        $view = $this->handle($this->view(1, PriceSort::ASC));

        self::assertSame([30, 29, 28, 27, 26, 25, 24, 23, 22, 21, 20, 19], self::page($view));
        self::assertSame(['category' => null, 'query' => 'vit', 'filter' => null], $this->queries[0]);

        // Descending, the last page is the five cheapest, then the product without a price.
        self::assertSame([26, 27, 28, 29, 30, 7], self::page($this->handle($this->view(3, PriceSort::DESC))));
    }

    public function testTheUnpricedProductComesLastInBothDirections(): void
    {
        self::assertSame(7, self::page($this->handle($this->view(3, PriceSort::ASC)))[5]);
        self::assertSame(7, self::page($this->handle($this->view(3, PriceSort::DESC)))[5]);
    }

    public function testOnSolrThePriceSortIsTheSearchEnginesOwn(): void
    {
        $view = $this->handle($this->view(1, PriceSort::ASC), $this->subscriber(engine: 'solr'));

        self::assertSame(range(1, 12), self::page($view));
    }

    public function testThePriceBoundsAreTheWholeCatalogsOrCategorysWhateverIsFiltered(): void
    {
        $category = new \stdClass();
        $view = $this->handle($this->view(1, null, ['category' => $category]));

        self::assertSame(['min' => 1, 'max' => 30], $view->getParameter('price_bounds'));
        self::assertSame([['category' => $category]], $this->queries);
    }

    public function testWithoutAPriceFilterTheListingIsNotPriced(): void
    {
        $view = $this->handle($this->view(priceFilter: false));

        self::assertFalse($view->hasParameter('price_bounds'));
        self::assertSame([], $this->queries);
    }

    public function testAnotherDesignOrAnotherViewIsLeftAlone(): void
    {
        $view = $this->handle($this->view(), $this->subscriber(helse: false));
        self::assertSame(10, $view->getParameter('products')->getMaxPerPage());
        self::assertFalse($view->hasParameter('price_bounds'));

        $plain = new ContentView();
        $plain->setParameters(['products' => ['not a pager']]);
        self::assertSame(['not a pager'], $this->handle($plain)->getParameter('products'));
        self::assertFalse($plain->hasParameter('price_bounds'));
    }
}
