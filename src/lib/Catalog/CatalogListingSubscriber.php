<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Catalog;

use Ibexa\Core\MVC\Symfony\Event\PreContentViewEvent;
use Ibexa\Core\MVC\Symfony\MVCEvents;
use Ibexa\Core\QueryType\QueryType;
use Ibexa\DesignHelse\SiteAccess\HelseDesign;
use Pagerfanta\Adapter\ArrayAdapter;
use Pagerfanta\Pagerfanta;
use Pagerfanta\PagerfantaInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Form\FormView;

/**
 * The storefront catalog and category listings (the storefront's product ListController: `products`, a Pagerfanta,
 * and `search_form`) on a Helse siteaccess, before they render:
 * - {@see self::$perPage} products a page (`ibexa.design_helse.product_list_limit`, 12: whole rows of the 3-column
 *   grid) instead of `storefront.product_list_limit`; a page past the end shows the last one;
 * - with a price sort on the legacy search engine (PriceSort), the listing sorted by the cards' prices
 *   (CatalogPrices::sorted()), from the same query as the controller's, without its sort;
 * - `price_bounds` ({min, max}) for the price filter: the lowest and highest card price of the catalog or category,
 *   whatever is filtered, so the slider's track stays put (storefront/form_fields, the price widget). Only when the
 *   form has a price filter: the bounds price every product of the listing.
 */
final class CatalogListingSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly HelseDesign $helseDesign,
        private readonly QueryType $listQueryType,
        private readonly CatalogPrices $prices,
        private readonly PriceSort $priceSort,
        private readonly int $perPage,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [MVCEvents::PRE_CONTENT_VIEW => 'onPreContentView'];
    }

    public function onPreContentView(PreContentViewEvent $event): void
    {
        $view = $event->getContentView();
        if (!$view->hasParameter('products') || !$view->hasParameter('search_form') || !$this->helseDesign->isActive()) {
            return;
        }
        $products = $view->getParameter('products');
        $form = $view->getParameter('search_form');
        if (!$products instanceof PagerfantaInterface || !$form instanceof FormView) {
            return;
        }

        $scope = ['category' => $view->hasParameter('category') ? $view->getParameter('category') : null];
        $page = $products->getCurrentPage();
        $sort = $form->children['sort']->vars['value'] ?? null;
        if (in_array($sort, [PriceSort::ASC, PriceSort::DESC], true) && $this->priceSort->inMemory()) {
            $data = $form->vars['value'] ?? null;
            $sorted = $this->prices->sorted($this->listQueryType->getQuery($scope + [
                'query' => is_object($data) && method_exists($data, 'getQuery') ? $data->getQuery() : null,
                'filter' => is_object($data) && method_exists($data, 'getFilters') ? $data->getFilters() : null,
            ]), $sort === PriceSort::DESC);
            if ($sorted !== null) {
                $products = new Pagerfanta(new ArrayAdapter($sorted));
            }
        }

        // From page 1, so that a page the old size had is never out of range for the new one.
        $products->setCurrentPage(1);
        $products->setMaxPerPage($this->perPage);
        $products->setCurrentPage(max(1, min($page, $products->getNbPages())));

        $parameters = ['products' => $products];
        $bounds = self::hasPriceFilter($form) ? $this->prices->bounds($this->listQueryType->getQuery($scope)) : null;
        if ($bounds !== null) {
            $parameters['price_bounds'] = $bounds;
        }
        $view->addParameters($parameters);
    }

    /**
     * Whether one of the form's filters is the price filter (the `catalog_filter_price` widget).
     */
    private static function hasPriceFilter(FormView $form): bool
    {
        foreach ($form->children['filters']->children ?? [] as $filter) {
            if (in_array('catalog_filter_price', $filter->vars['block_prefixes'] ?? [], true)) {
                return true;
            }
        }

        return false;
    }
}
