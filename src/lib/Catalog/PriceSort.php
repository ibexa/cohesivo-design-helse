<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Catalog;

use Ibexa\Contracts\Core\Container\ApiLoader\RepositoryConfigurationProviderInterface;

/**
 * The catalog's price sort (`price_asc`, `price_desc`, PriceSortChoiceExtension). product-catalog's `BasePrice` sort
 * clause works on Solr and Elasticsearch only; on the legacy search engine Helse sorts the listing itself
 * (PriceSortListExtension keeps the clause out of the query, CatalogListingSubscriber sorts by CatalogPrices).
 */
final class PriceSort
{
    public const string ASC = 'price_asc';
    public const string DESC = 'price_desc';

    public function __construct(private readonly ?RepositoryConfigurationProviderInterface $repositories = null)
    {
    }

    public function inMemory(): bool
    {
        try {
            return ($this->repositories?->getRepositoryConfig()['search']['engine'] ?? null) === 'legacy';
        } catch (\Throwable) {
            return false;
        }
    }
}
