<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\ProductFixtures;
use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;
use Pagerfanta\Adapter\ArrayAdapter;
use Pagerfanta\Pagerfanta;
use Symfony\Component\HttpFoundation\Request;

/**
 * The catalog listing of installs without the storefront (product_catalog/listing.html.twig), rendered with the
 * variables ExperienceCatalogController sets. The view has no search form: the filters are a plain GET form of type
 * and availability pills.
 */
final class ExperienceCatalogTest extends TemplateTestCase
{
    private const LISTING = '@ibexadesign/product_catalog/listing.html.twig';
    private const BASE = '@ibexadesign/test_base.html.twig';

    private const TYPES = [
        ['identifier' => 'vitamins', 'name' => 'Vitamins'],
        ['identifier' => 'coaching', 'name' => 'Coaching'],
        ['identifier' => 'skin_care_product', 'name' => 'Skin care'],
    ];

    /**
     * @param list<string> $codes
     * @param list<string> $selected
     * @param list<array{identifier: string, name: string}> $types
     */
    private function listing(array $codes, array $selected = [], bool $availabilityOnly = false, array $types = self::TYPES, string $uri = '/en/product-catalog', int $total = 0): string
    {
        $items = $total > count($codes) ? array_pad($codes, $total, 'MORE') : $codes;
        $pager = new Pagerfanta(new ArrayAdapter($items));
        $pager->setMaxPerPage(12);

        return $this->render(self::LISTING, [
            'no_layout' => true,
            'view_base_layout' => self::BASE,
            'app' => (object)['request' => Request::create($uri)],
            'products' => $pager,
            'product_types' => $types,
            'selected_types' => $selected,
            'availability_only' => $availabilityOnly,
            'content' => null,
            'location' => null,
        ], [
            'helse_product' => static fn (mixed $subject): ?object => is_string($subject) ? ProductFixtures::product($subject) : null,
            'helse_product_summary' => static fn (object $product): object => ProductFixtures::summary(['name' => 'Name of ' . $product->getCode()]),
        ], [self::BASE => '{% block breadcrumbs %}{% endblock %}{% block content %}{% endblock %}']);
    }

    public function testNoProductsShowsTheEmptyState(): void
    {
        $html = $this->listing([]);

        self::assertStringContainsString('empty-state', $html);
        self::assertStringContainsString('products.emptyAll', $html);
        self::assertStringNotContainsString('count.products', $html);
    }

    public function testAFilteredEmptyListSaysSo(): void
    {
        $html = $this->listing([], ['vitamins']);

        self::assertStringContainsString('products.emptyFiltered', $html);
    }

    public function testTheHeaderBandAndTheCount(): void
    {
        $html = $this->listing(['A', 'B', 'C']);

        self::assertStringContainsString('listing-header', $html);
        self::assertStringContainsString('products.eyebrow', $html);
        self::assertStringContainsString('products.h1', $html);
        self::assertStringContainsString('products.lead', $html);
        self::assertStringContainsString('count.products', $html);
        self::assertSame(3, substr_count($html, 'Name of '));
    }

    public function testOnePillPerTypeAndTheSelectedOneIsPressed(): void
    {
        $html = $this->listing(['A'], ['coaching']);

        self::assertStringContainsString('data-helse="catalog-filters"', $html);
        self::assertSame(3, substr_count($html, 'name="type[]"'));
        self::assertSame(1, substr_count($html, 'aria-pressed="true"') - substr_count($html, 'name="availability" value="in" aria-pressed="true"'));
        self::assertMatchesRegularExpression('/value="coaching"[^>]*aria-pressed="true"/', $html);
        self::assertMatchesRegularExpression('/value="vitamins"[^>]*aria-pressed="false"/', $html);
        self::assertStringContainsString('Skin care', $html);
        self::assertStringContainsString('filter.apply', $html);
    }

    public function testTheAvailabilityPillFollowsTheFlag(): void
    {
        self::assertMatchesRegularExpression('/name="availability" value="in"[^>]*aria-pressed="false"/', $this->listing(['A']));
        self::assertMatchesRegularExpression('/name="availability" value="in"[^>]*aria-pressed="true"/', $this->listing(['A'], [], true));
    }

    public function testThereIsNoPriceFilterAndNoStorefrontMarkup(): void
    {
        $html = $this->listing(['A']);

        self::assertStringNotContainsString('filter.priceLabel', $html);
        self::assertStringNotContainsString('type="number"', $html);
        self::assertStringNotContainsString('ibexa-store-', $html);
    }

    public function testPaginationKeepsTheFilters(): void
    {
        $html = $this->listing(['A'], ['vitamins'], false, self::TYPES, '/en/product-catalog?type[]=vitamins', 30);

        self::assertStringContainsString('pagination', $html);
        self::assertStringContainsString('page=2', $html);
        self::assertStringContainsString('type%5B0%5D=vitamins', $html);
    }

    public function testATypeNameIsEscaped(): void
    {
        $html = $this->listing(['A'], [], false, [['identifier' => 'x', 'name' => '<script>alert(1)</script>']]);

        self::assertStringNotContainsString('<script>alert', $html);
    }
}
