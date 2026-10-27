<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Controller;

use Ibexa\Contracts\ProductCatalog\ProductServiceInterface;
use Ibexa\Contracts\ProductCatalog\ProductTypeServiceInterface;
use Ibexa\Contracts\ProductCatalog\Values\Product\ProductQuery;
use Ibexa\Contracts\ProductCatalog\Values\Product\Query\Criterion\LogicalAnd;
use Ibexa\Contracts\ProductCatalog\Values\Product\Query\Criterion\ProductAvailability;
use Ibexa\Contracts\ProductCatalog\Values\Product\Query\Criterion\ProductType;
use Ibexa\Contracts\ProductCatalog\Values\Product\Query\SortClause\ProductName;
use Ibexa\Contracts\ProductCatalog\Values\ProductType\ProductTypeQuery;
use Ibexa\Core\MVC\Symfony\View\ContentView;
use Ibexa\DesignHelse\Commerce\ProductTypeLabel;
use Ibexa\ProductCatalog\Pagerfanta\Adapter\ProductListAdapter;
use Pagerfanta\Exception\OutOfRangeCurrentPageException;
use Pagerfanta\Pagerfanta;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The catalog root of an install without the storefront (`full.helse_catalog_root`, see
 * Resources/config/prepend/catalog_experience.yaml): the products of the catalog, 12 a page sorted by name, filtered by
 * `?type[]=<product type identifier>` and `?availability=in`, with `?page`. Without the storefront nothing else shows
 * them: the root would fall to the folder view.
 *
 * Sets `products` (a Pagerfanta of products), `product_types` (`list<{identifier, name}>`, every product type with its
 * Helse label), `selected_types` and `availability_only`. The filters are a plain GET form, so a visitor's query string
 * is untrusted: anything that is not a list of identifiers, a page that is not a number or `availability` other than
 * `in` is ignored, never a 4xx or 5xx. There is no price filter: the Legacy search engine cannot filter by price.
 */
final class ExperienceCatalogController
{
    public const int PER_PAGE = 12;

    /** Product type identifiers as the catalog accepts them; anything else never reaches the query. */
    private const string IDENTIFIER_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/';

    private const int MAX_TYPES = 50;

    /** The most product types the filter lists; a catalog has a handful. */
    public const int TYPE_LIMIT = 100;

    public function __construct(
        private readonly ProductServiceInterface $productService,
        private readonly ProductTypeServiceInterface $productTypeService,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function viewAction(ContentView $view, Request $request): ContentView
    {
        // all() rather than get(): `?type=x` or `?page[]=1` must not become a 400 from InputBag.
        $query = $request->query->all();
        $selected = self::selectedTypes($query['type'] ?? null);
        $availabilityOnly = ($query['availability'] ?? null) === 'in';

        $criteria = [];
        if ($selected !== []) {
            $criteria[] = new ProductType($selected);
        }
        if ($availabilityOnly) {
            $criteria[] = new ProductAvailability(true);
        }
        $filter = match (count($criteria)) {
            0 => null,
            1 => $criteria[0],
            default => new LogicalAnd($criteria),
        };

        $products = new Pagerfanta(new ProductListAdapter(
            $this->productService,
            new ProductQuery($filter, null, [new ProductName(ProductQuery::SORT_ASC)])
        ));
        $products->setMaxPerPage(self::PER_PAGE);
        $this->setPage($products, $query['page'] ?? null);

        $view->addParameters([
            'products' => $products,
            'product_types' => $this->productTypes(),
            'selected_types' => $selected,
            'availability_only' => $availabilityOnly,
        ]);

        return $view;
    }

    /**
     * @return list<string>
     */
    private static function selectedTypes(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $types = array_filter($value, static fn (mixed $type): bool => is_string($type) && preg_match(self::IDENTIFIER_PATTERN, $type) === 1);

        return array_slice(array_values(array_unique($types)), 0, self::MAX_TYPES);
    }

    /**
     * @param Pagerfanta<\Ibexa\Contracts\ProductCatalog\Values\ProductInterface> $products
     */
    private function setPage(Pagerfanta $products, mixed $value): void
    {
        $page = is_string($value) && ctype_digit($value) ? max(1, (int)$value) : 1;
        try {
            $products->setCurrentPage($page);
        } catch (OutOfRangeCurrentPageException) {
            $products->setCurrentPage($products->getNbPages());
        }
    }

    /**
     * @return list<array{identifier: string, name: string}>
     */
    private function productTypes(): array
    {
        $types = [];
        foreach ($this->productTypeService->findProductTypes(new ProductTypeQuery(null, 0, self::TYPE_LIMIT))->getProductTypes() as $type) {
            $types[] = [
                'identifier' => $type->getIdentifier(),
                'name' => ProductTypeLabel::for($type->getName(), $type->getIdentifier(), $this->translator),
            ];
        }

        return $types;
    }
}
