<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Catalog;

use Ibexa\Contracts\ProductCatalog\Values\Product\Query\SortClause\BasePrice;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;

/**
 * On the legacy search engine, which cannot sort by price, takes a submitted price sort back out of the storefront's
 * product list data, so the list controller queries unsorted; the sort select keeps showing the choice, and
 * CatalogListingSubscriber sorts the listing by it. Elsewhere the `BasePrice` clause goes to the search engine as is.
 */
final class PriceSortListExtension extends AbstractTypeExtension
{
    public const string EXTENDED_TYPE = 'Ibexa\Bundle\Storefront\Form\Type\ProductListType';

    public function __construct(private readonly PriceSort $priceSort)
    {
    }

    public static function getExtendedTypes(): iterable
    {
        return [self::EXTENDED_TYPE];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $data = $event->getData();
            if (is_object($data) && method_exists($data, 'getSortClause') && method_exists($data, 'setSortClause')
                && $data->getSortClause() instanceof BasePrice && $this->priceSort->inMemory()) {
                $data->setSortClause(null);
            }
        });
    }
}
