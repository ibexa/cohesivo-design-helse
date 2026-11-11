<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Controller;

use Ibexa\Contracts\ProductCatalog\ProductServiceInterface;
use Ibexa\Contracts\ProductCatalog\ProductTypeServiceInterface;
use Ibexa\Contracts\ProductCatalog\Values\Product\ProductListInterface;
use Ibexa\Contracts\ProductCatalog\Values\Product\ProductQuery;
use Ibexa\Contracts\ProductCatalog\Values\Product\Query\Criterion\LogicalAnd;
use Ibexa\Contracts\ProductCatalog\Values\Product\Query\Criterion\ProductAvailability;
use Ibexa\Contracts\ProductCatalog\Values\Product\Query\Criterion\ProductType;
use Ibexa\Contracts\ProductCatalog\Values\Product\Query\SortClause\ProductName;
use Ibexa\Contracts\ProductCatalog\Values\ProductType\ProductTypeListInterface;
use Ibexa\Contracts\ProductCatalog\Values\ProductType\ProductTypeQuery;
use Ibexa\Core\MVC\Symfony\View\ContentView;
use Ibexa\DesignHelse\Controller\ExperienceCatalogController;
use Ibexa\ProductCatalog\Local\Repository\Values\ProductList;
use Ibexa\Tests\DesignHelse\Twig\ProductFixtures;
use Pagerfanta\Pagerfanta;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Translation\IdentityTranslator;

final class ExperienceCatalogControllerTest extends TestCase
{
    /** @var list<ProductQuery> */
    private array $queries = [];

    private function view(string $query): ContentView
    {
        $products = $this->createStub(ProductServiceInterface::class);
        $products->method('findProducts')->willReturnCallback(function (ProductQuery $query): ProductListInterface {
            $this->queries[] = $query;

            return new ProductList([], 30);
        });

        $types = $this->createStub(ProductTypeServiceInterface::class);
        $list = $this->createStub(ProductTypeListInterface::class);
        $list->method('getProductTypes')->willReturn([
            ProductFixtures::type('vitamins'),
            ProductFixtures::type('coaching', [], ''),
        ]);
        $types->method('findProductTypes')->willReturnCallback(static function (?ProductTypeQuery $query) use ($list): ProductTypeListInterface {
            self::assertSame(ExperienceCatalogController::TYPE_LIMIT, $query?->getLimit());

            return $list;
        });

        $controller = new ExperienceCatalogController($products, $types, new IdentityTranslator());

        return $controller->viewAction(new ContentView(), Request::create('/en/product-catalog?' . $query));
    }

    /**
     * The slice query the pager asked for (the count query has limit 0).
     */
    private function slice(ContentView $view): ProductQuery
    {
        $pager = $view->getParameter('products');
        self::assertInstanceOf(Pagerfanta::class, $pager);
        $pager->getCurrentPageResults();
        $slices = array_values(array_filter($this->queries, static fn (ProductQuery $q): bool => $q->getLimit() > 0));
        self::assertNotSame([], $slices);

        return $slices[array_key_last($slices)];
    }

    public function testTypeAndPageBuildOneCriterionAndTheSecondSlice(): void
    {
        $query = $this->slice($this->view('type[]=vitamins&page=2'));

        $filter = $query->getFilter();
        self::assertInstanceOf(ProductType::class, $filter);
        self::assertSame(['vitamins'], $filter->getTypes());
        self::assertSame(12, $query->getOffset());
        self::assertSame(12, $query->getLimit());
        self::assertInstanceOf(ProductName::class, $query->getSortClauses()[0]);
        self::assertSame('ascending', $query->getSortClauses()[0]->getDirection());
    }

    public function testGarbageParametersAreIgnored(): void
    {
        $view = $this->view('type=garbage&page=-3&availability[]=x');
        $query = $this->slice($view);

        self::assertNull($query->getFilter());
        self::assertSame(0, $query->getOffset());
        self::assertSame([], $view->getParameter('selected_types'));
        self::assertFalse($view->getParameter('availability_only'));
    }

    public function testNonIdentifierTypesAreDropped(): void
    {
        $view = $this->view('type[]=' . rawurlencode('<b>') . '&type[a]=vitamins&type[]=coaching&type[][]=x');

        self::assertSame(['vitamins', 'coaching'], $view->getParameter('selected_types'));
    }

    public function testAPageBeyondTheLastFallsBackToTheLast(): void
    {
        $view = $this->view('page=99');
        $this->slice($view);

        self::assertSame(3, $view->getParameter('products')->getCurrentPage());
    }

    public function testAvailabilityAndTypeAreCombined(): void
    {
        $view = $this->view('type[]=vitamins&availability=in');
        $filter = $this->slice($view)->getFilter();

        self::assertInstanceOf(LogicalAnd::class, $filter);
        $classes = array_map(static fn (object $c): string => $c::class, $filter->getCriteria());
        self::assertSame([ProductType::class, ProductAvailability::class], $classes);
        self::assertTrue($view->getParameter('availability_only'));
    }

    public function testProductTypesCarryIdentifierAndLabel(): void
    {
        $view = $this->view('');

        self::assertSame([
            ['identifier' => 'vitamins', 'name' => 'Vitamins'],
            ['identifier' => 'coaching', 'name' => 'eyebrow.productDefault'],
        ], $view->getParameter('product_types'));
    }
}
