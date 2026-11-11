<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Catalog;

use Ibexa\Contracts\ProductCatalog\CurrencyResolverInterface;
use Ibexa\Contracts\ProductCatalog\Values\Product\Query\SortClause;
use Ibexa\Contracts\ProductCatalog\Values\Product\Query\SortClause\BasePrice;
use Ibexa\DesignHelse\SiteAccess\HelseDesign;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Adds "Price: low to high" and "Price: high to low" to the storefront's product sort select on Helse siteaccesses:
 * product-catalog's `BasePrice` sort clause in the active currency, as `price_asc` and `price_desc` (the labels are the
 * Helse keys `filter.sort.price_asc` / `filter.sort.price_desc`, storefront/component/product_search_sort). The stock
 * `choice_value` only knows its own clauses, so it is wrapped. Without an active currency there is no price sort.
 */
final class PriceSortChoiceExtension extends AbstractTypeExtension
{
    public const string EXTENDED_TYPE = 'Ibexa\Bundle\Storefront\Form\Type\ProductSortChoiceType';

    public function __construct(
        private readonly HelseDesign $helseDesign,
        private readonly CurrencyResolverInterface $currencyResolver,
    ) {
    }

    public static function getExtendedTypes(): iterable
    {
        return [self::EXTENDED_TYPE];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setNormalizer('choices', fn (Options $options, mixed $choices): mixed => is_array($choices) ? $this->withPrices($choices) : $choices);
        $resolver->setNormalizer('choice_value', static fn (Options $options, mixed $value): \Closure => static function (?SortClause $clause) use ($value): ?string {
            if ($clause instanceof BasePrice) {
                return $clause->getDirection() === SortClause::SORT_DESC ? PriceSort::DESC : PriceSort::ASC;
            }

            return is_callable($value) ? $value($clause) : null;
        });
    }

    /**
     * @param array<string, mixed> $choices
     *
     * @return array<string, mixed>
     */
    private function withPrices(array $choices): array
    {
        if (!$this->helseDesign->isActive()) {
            return $choices;
        }

        try {
            $currency = $this->currencyResolver->resolveCurrency();
        } catch (\Throwable) {
            return $choices;
        }

        return $choices + [
            PriceSort::ASC => new BasePrice($currency, SortClause::SORT_ASC),
            PriceSort::DESC => new BasePrice($currency, SortClause::SORT_DESC),
        ];
    }
}
