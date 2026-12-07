<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\FakeContent;
use Ibexa\Tests\DesignHelse\Twig\ProductFixtures;
use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;
use Pagerfanta\Adapter\ArrayAdapter;
use Pagerfanta\Pagerfanta;
use Symfony\Bridge\Twig\Extension\FormExtension;
use Symfony\Bridge\Twig\Form\TwigRendererEngine;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\SearchType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormRenderer;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Extra\Intl\IntlExtension;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;
use Twig\TwigFilter;

/**
 * The catalog listing (helse_commerce storefront/catalog.html.twig and category.html.twig) with the variables the stock
 * storefront ListController passes: `products` (a Pagerfanta) and `search_form`, the GET form `product_list`. The form
 * is a real Symfony form built like the stock ProductListType (the same names, block prefixes and `form_attr`), from
 * core types, so the storefront form theme (storefront/form_fields.html.twig) runs for real.
 */
final class CatalogTest extends TemplateTestCase
{
    private const CATALOG = '@ibexadesign/storefront/catalog.html.twig';
    private const CATEGORY = '@ibexadesign/storefront/category.html.twig';
    private const BASE = '@ibexadesign/test_base.html.twig';

    protected function configureTwig(Environment $twig): void
    {
        $loader = $twig->getLoader();
        self::assertInstanceOf(ChainLoader::class, $loader);
        $loader->addLoader(new FilesystemLoader(dirname(__DIR__, 3) . '/vendor/symfony/twig-bridge/Resources/views/Form'));

        $twig->addExtension(new FormExtension());
        $engine = new TwigRendererEngine(['form_div_layout.html.twig'], $twig);
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([FormRenderer::class => static fn (): FormRenderer => new FormRenderer($engine)]));

        $intl = new IntlExtension();
        $twig->addFilter(new TwigFilter('currency_symbol', static fn (string $currency): string => $intl->getCurrencySymbol($currency, 'en')));
    }

    /**
     * Keys come back with their parameters (`count.products[%count%=3]`). `producttype.vitamins` is the one key with a
     * translation, so a product type without one shows its PIM name.
     */
    protected function translator(): TranslatorInterface
    {
        return new class() implements TranslatorInterface {
            public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
            {
                if ($id === 'producttype.vitamins') {
                    return 'Helse vitamins';
                }
                $out = $id;
                foreach ($parameters as $name => $value) {
                    $out .= '[' . $name . '=' . $value . ']';
                }

                return $out;
            }

            public function getLocale(): string
            {
                return 'en';
            }
        };
    }

    /**
     * The stock form: query, sort and the three filters v6d configures (product_type, product_availability,
     * product_price), each with the stock mapper's block prefix.
     *
     * @param array<string, mixed> $filters
     */
    private static function form(array $filters = [], string $query = ''): FormView
    {
        $factory = Forms::createFormFactoryBuilder()->getFormFactory();
        $builder = $factory->createNamedBuilder('product_list', FormType::class, ['query' => $query, 'sort' => null, 'filters' => $filters], [
            'method' => 'GET',
            'form_attr' => true,
            'translation_domain' => 'ibexa_storefront',
        ]);
        $builder->add('query', SearchType::class, ['required' => false, 'label' => 'form.product_search.query.label']);
        $builder->add('sort', ChoiceType::class, [
            'required' => false,
            'choices' => ['product.sort_clause.name_asc' => 'name_asc', 'product.sort_clause.created_at_desc' => 'created_at_desc'],
        ]);
        $filtersBuilder = $builder->create('filters', FormType::class, ['required' => false]);
        $filtersBuilder->add('product_type', ChoiceType::class, [
            'expanded' => true,
            'multiple' => true,
            'required' => false,
            'choices' => ['Blood Gas System' => 'blood_gas_system', 'Skin Care Product' => 'skin_care_product', 'Vitamins' => 'vitamins'],
            'choice_translation_domain' => false,
            'label' => 'filter.product_type.label',
            'block_prefix' => 'catalog_criteria_product_type',
            'translation_domain' => 'ibexa_product_catalog',
        ]);
        $filtersBuilder->add('product_availability', ChoiceType::class, [
            'expanded' => true,
            'required' => false,
            'choices' => ['filter.product_availability.value.1' => '1', 'filter.product_availability.value.0' => '0'],
            'placeholder' => 'All',
            'label' => 'filter.product_availability.label',
            'block_prefix' => 'catalog_criteria_product_availability',
            'translation_domain' => 'ibexa_product_catalog',
        ]);
        $price = $builder->create('product_price', FormType::class, [
            'required' => false,
            'label' => 'filter.product_price.label',
            'block_prefix' => 'catalog_filter_price',
            'translation_domain' => 'ibexa_product_catalog',
        ]);
        $price->add('currency', ChoiceType::class, ['required' => false, 'choices' => ['GBP' => 'GBP']]);
        $price->add('min_price', NumberType::class, ['required' => false, 'html5' => true, 'block_prefix' => 'catalog_criteria_product_price']);
        $price->add('max_price', NumberType::class, ['required' => false, 'html5' => true, 'block_prefix' => 'catalog_criteria_product_price']);
        $filtersBuilder->add($price);
        $builder->add($filtersBuilder);

        return $builder->getForm()->createView();
    }

    /**
     * @param list<string> $codes
     *
     * @return Pagerfanta<string>
     */
    private static function products(array $codes, int $total = 0, int $page = 1): Pagerfanta
    {
        $items = $total > count($codes) ? array_pad($codes, $total, 'MORE') : $codes;
        $pager = new Pagerfanta(new ArrayAdapter($items));
        $pager->setMaxPerPage(10);
        $pager->setCurrentPage($page);

        return $pager;
    }

    /**
     * @return array<string, callable>
     */
    private static function functions(): array
    {
        return [
            'helse_product' => static fn (mixed $subject): ?object => is_string($subject) ? ProductFixtures::product($subject) : null,
            'helse_product_summary' => static fn (object $product): object => ProductFixtures::summary(['name' => 'Name of ' . $product->getCode()]),
            'ibexa_storefront_get_active_currency' => static fn (): object => new class() {
                public string $code = 'GBP';

                public function getCode(): string
                {
                    return $this->code;
                }
            },
            'knp_menu_get' => static fn (): object => new class() {
                /** @return list<object> */
                public function getChildren(): array
                {
                    return [];
                }
            },
            'ibexa_get_product_catalog_root' => static fn (): object => (object)['id' => 60],
        ];
    }

    /**
     * @param array<string, mixed> $context
     * @param array<string, callable> $functions
     */
    private function page(string $template, array $context, string $uri = '/en/product-catalog', array $functions = []): string
    {
        return $this->render($template, $context + [
            'no_layout' => true,
            'view_base_layout' => self::BASE,
            'app' => (object)['request' => Request::create($uri)],
        ], $functions + self::functions(), [self::BASE => '{% block breadcrumbs %}{% endblock %}{% block content %}{% endblock %}']);
    }

    private function catalog(Pagerfanta $products, FormView $form, string $uri = '/en/product-catalog'): string
    {
        return $this->page(self::CATALOG, ['products' => $products, 'search_form' => $form, 'content' => null, 'location' => null], $uri);
    }

    public function testThreeProductsAreThreeCardsWithTheirCount(): void
    {
        $html = $this->catalog(self::products(['SOAP1', 'VIT2', 'SER3']), self::form());

        self::assertSame(3, substr_count($html, 'class="product-card '));
        self::assertStringContainsString('Name of VIT2', $html);
        self::assertStringContainsString('count.products[%count%=3]', $html);
        self::assertStringContainsString('listing-grid--cols-3', $html);
        self::assertStringNotContainsString('products.empty', $html);
    }

    public function testTheHeaderBandIsTheHeadlessProductsHeader(): void
    {
        $html = $this->catalog(self::products(['SOAP1']), self::form());

        self::assertMatchesRegularExpression('/<p class="listing-header__eyebrow">products\.eyebrow<\/p>/', $html);
        self::assertMatchesRegularExpression('/<h1 class="[^"]*\bibexa-store-products-list__title\b[^"]*">products\.h1<\/h1>/', $html);
        // The lead is sized and muted by `.prose.prose-lead`, as every listing lead (Phase 4 Task 14 parity fix).
        self::assertStringContainsString('<div class="prose prose-lead listing-header__lead ibexa-store-products-list__description"><p>products.lead</p></div>', $html);
        self::assertStringContainsString('class="listing-header__rule"', $html);
    }

    public function testNoProductsWithATypeFilterSaysTheFiltersMatchNothing(): void
    {
        $html = $this->catalog(self::products([]), self::form(['product_type' => ['skin_care_product']]));

        self::assertStringContainsString('products.emptyFiltered', $html);
        self::assertStringNotContainsString('products.emptyAll', $html);
        self::assertStringNotContainsString('product-card', $html);
        self::assertStringContainsString('filter.activeBadge[%count%=1]', $html);
        self::assertStringContainsString('filter.clear', $html);
    }

    public function testNoProductsWithAPriceOrAQuerySaysTheFiltersMatchNothing(): void
    {
        self::assertStringContainsString('products.emptyFiltered', $this->catalog(self::products([]), self::form(['product_price' => ['min_price' => 5000]])));
        self::assertStringContainsString('products.emptyFiltered', $this->catalog(self::products([]), self::form([], 'zzz')));
    }

    public function testNoProductsWithoutAFilterSaysNothingIsAvailable(): void
    {
        $html = $this->catalog(self::products([]), self::form());

        self::assertStringContainsString('products.emptyAll', $html);
        self::assertStringNotContainsString('products.emptyFiltered', $html);
        self::assertStringNotContainsString('count.products', $html, 'no count over the empty state');
        self::assertStringNotContainsString('filter.activeBadge', $html);
        self::assertStringNotContainsString('filter.clear', $html);
    }

    public function testTheFiltersAreAGetFormWithASubmitButton(): void
    {
        $html = $this->catalog(self::products(['SOAP1']), self::form());

        self::assertSame(1, preg_match('/<form name="product_list" method="get"[^>]*\bid="([^"]+)"/', $html, $formTag));
        $formId = preg_quote($formTag[1], '/');
        self::assertMatchesRegularExpression('/<button type="submit"[^>]*data-helse-filter-submit[^>]*>\s*filter\.apply\s*<\/button>/', $html);
        self::assertStringContainsString('data-helse="catalog-filters"', $html);
        // Every field is in the GET request: inside the form, or bound to it by `form` (the sort select in the toolbar).
        self::assertMatchesRegularExpression('/<select id="product_list_sort" name="product_list\[sort\]" form="' . $formId . '"/', $html);
        self::assertMatchesRegularExpression('/<input type="search" id="product_list_query" name="product_list\[query\]" form="' . $formId . '"/', $html);
    }

    public function testTheTypeOptionsArePillLabelsWrappingTheirCheckboxes(): void
    {
        $html = $this->catalog(self::products(['SOAP1']), self::form(['product_type' => ['vitamins']]));

        preg_match_all('/<label class="(filter-pill[^"]*)" for="product_list_filters_product_type_\d">\s*<input type="checkbox"[^>]*name="product_list\[filters\]\[product_type\]\[\]"/', $html, $pills);
        self::assertCount(3, $pills[1]);
        self::assertStringNotContainsString('filter-pill--active', $pills[1][0]);
        self::assertStringContainsString('filter-pill--active', $pills[1][2]);
        // Headless `producttype.*` labels; the PIM name is the fallback only for a type with no key.
        self::assertStringContainsString('<span class="filter-pill__text ibexa-store-choice__label">Helse vitamins</span>', $html);
        self::assertStringContainsString('<span class="filter-pill__text ibexa-store-choice__label">Blood Gas System</span>', $html);
    }

    public function testAvailabilityIsPillRadiosStartingWithAll(): void
    {
        $html = $this->catalog(self::products(['SOAP1']), self::form());

        preg_match_all('/<label class="filter-pill[^"]*" for="product_list_filters_product_availability_\w+">\s*<input type="radio"[^>]*value="([^"]*)"/', $html, $radios);
        self::assertSame(['', '1', '0'], $radios[1]);
        self::assertStringContainsString('filter.all', $html);
        self::assertStringContainsString('product.inStock', $html);
        self::assertStringContainsString('product.outOfStock', $html);
        self::assertStringContainsString('filter.availabilityLabel', $html);
    }

    public function testPriceIsTwoLabelledNumberInputs(): void
    {
        $html = $this->catalog(self::products(['SOAP1']), self::form());

        self::assertMatchesRegularExpression('/<label class="sr-only" for="product_list_filters_product_price_min_price">filter\.priceMinLabel<\/label>/', $html);
        self::assertMatchesRegularExpression('/<label class="sr-only" for="product_list_filters_product_price_max_price">filter\.priceMaxLabel<\/label>/', $html);
        self::assertSame(2, preg_match_all('/<input type="number" id="product_list_filters_product_price_(?:min|max)_price"/', $html));
        self::assertStringContainsString('data-helse="price-filter"', $html);
        self::assertStringContainsString('£', $html);
        self::assertStringNotContainsString('product_list[filters][product_price][currency]', $html, 'the currency is the active one');
    }

    public function testThePriceBoundsArePlaceholdersAndTheSlidersTrack(): void
    {
        $html = $this->page(self::CATALOG, ['products' => self::products(['SOAP1']), 'search_form' => self::form(), 'content' => null, 'location' => null, 'price_bounds' => ['min' => 9, 'max' => 1088]]);

        self::assertStringContainsString('data-helse="price-filter" data-price-min="9" data-price-max="1088"', $html);
        self::assertMatchesRegularExpression('/<input type="number" id="product_list_filters_product_price_min_price"[^>]* placeholder="9"/', $html);
        self::assertMatchesRegularExpression('/<input type="number" id="product_list_filters_product_price_max_price"[^>]* placeholder="1088"/', $html);
        self::assertDoesNotMatchRegularExpression('/product_price_m(?:in|ax)_price"[^>]* value="/', $html, 'a bound is no filter');
    }

    public function testWithoutBoundsThePriceInputsHaveNoPlaceholder(): void
    {
        $html = $this->catalog(self::products(['SOAP1']), self::form());

        self::assertDoesNotMatchRegularExpression('/product_price_m(?:in|ax)_price"[^>]* placeholder=/', $html);
        self::assertStringNotContainsString('data-price-min', $html);
    }

    /**
     * A card per code: SINGLE in stock, OUT out of stock, NOPRICE without a price, BASE with a selector of variants,
     * ONE a base product with a single variant (ONE-V, in stock).
     */
    public function testAProductBoughtAsIsHasAddToCartEnabledWhenPricedAndInStock(): void
    {
        $summaries = [
            'SINGLE' => ['price' => '£9.50', 'availability' => 'in'],
            'OUT' => ['price' => '£9.50', 'availability' => 'out'],
            'NOPRICE' => ['price' => null, 'availability' => 'in'],
            'BASE' => ['price' => '£9.00', 'availability' => 'in', 'variantCount' => 3],
            'ONE' => ['price' => null, 'availability' => null],
            'ONE-V' => ['price' => '£12.00', 'availability' => 'low'],
        ];
        $html = $this->page(self::CATALOG, ['products' => self::products(['SINGLE', 'OUT', 'NOPRICE', 'BASE', 'ONE']), 'search_form' => self::form(), 'content' => null, 'location' => null], functions: [
            'helse_product_summary' => static fn (object $product): object => ProductFixtures::summary(['code' => $product->getCode(), 'name' => 'Name of ' . $product->getCode()] + $summaries[$product->getCode()]),
            'helse_product_only_variant' => static fn (object $product): ?object => $product->getCode() === 'ONE' ? ProductFixtures::product('ONE-V') : null,
        ]);

        preg_match_all('/<button type="button" class="[^"]*product-card__add-to-cart[^"]*" data-helse="add-to-cart" data-code="([^"]+)"[^>]*?( disabled)?>/', $html, $buttons, PREG_SET_ORDER);
        self::assertSame([['SINGLE', ''], ['OUT', ' disabled'], ['NOPRICE', ' disabled'], ['ONE-V', '']], array_map(static fn (array $match): array => [$match[1], $match[2] ?? ''], $buttons));
    }

    public function testTheSortSelectUsesHelseLabels(): void
    {
        $html = $this->catalog(self::products(['SOAP1']), self::form());

        self::assertStringContainsString('filter.sortLabel', $html);
        self::assertMatchesRegularExpression('/<option value=""[^>]*>filter\.sortDefault<\/option>/', $html);
        self::assertMatchesRegularExpression('/<option value="name_asc">filter\.sort\.name_asc<\/option>/', $html);
        self::assertStringNotContainsString('product.sort_clause', $html);
    }

    public function testTheShellToggleAndStatusAreThere(): void
    {
        $html = $this->catalog(self::products(['SOAP1']), self::form());

        self::assertMatchesRegularExpression('/<button type="button"[^>]*data-helse-filter-toggle[^>]*aria-expanded="true"[^>]*aria-controls="product_list-content"/', $html);
        self::assertStringContainsString('id="product_list-content"', $html);
        self::assertMatchesRegularExpression('/<span[^>]*data-helse-filter-status[^>]*aria-live="polite"/', $html);
        self::assertStringContainsString('data-label="filter.updating"', $html);
        self::assertStringContainsString('aria-label="filter.heading"', $html);
    }

    public function testPaginationKeepsTheFiltersAndUsesTheStockPageParameter(): void
    {
        $html = $this->catalog(
            self::products(['A', 'B'], 25, 1),
            self::form(['product_type' => ['vitamins']]),
            '/en/product-catalog?product_list%5Bfilters%5D%5Bproduct_type%5D%5B0%5D=vitamins',
        );

        self::assertStringContainsString('class="pagination"', $html);
        self::assertMatchesRegularExpression('/<a class="pagination__link" href="[^"?]*\?product_list%5Bfilters%5D%5Bproduct_type%5D%5B0%5D=vitamins&amp;page=2" rel="next">/', $html);
        self::assertStringContainsString('ibexa-store-pagination', $html);
    }

    public function testOnePageHasNoPagination(): void
    {
        self::assertStringNotContainsString('ibexa-store-pagination', $this->catalog(self::products(['A']), self::form()));
    }

    public function testTheCatalogNeverLoadsTheStockProductListScript(): void
    {
        foreach ([self::CATALOG, self::CATEGORY] as $template) {
            $source = (string)file_get_contents(dirname(__DIR__, 3) . '/src/bundle/Resources/views/themes/helse_commerce/' . substr($template, strlen('@ibexadesign/')));
            $source = (string)preg_replace('/\{#.*?#\}/s', '', $source);
            self::assertStringNotContainsString('ibexa-storefront-product-list-js', $source);
        }
    }

    public function testTheCategoryShowsItsNameDescriptionAndProducts(): void
    {
        $category = (object)[
            'name' => 'Vitamins',
            'content' => FakeContent::create('product_category_tag', ['description' => ['type' => 'ibexa_richtext', 'html' => '<p>All our vitamins.</p>', 'empty' => false]]),
        ];
        $html = $this->page(self::CATEGORY, ['category' => $category, 'products' => self::products(['VIT1', 'VIT2']), 'search_form' => self::form(), 'content' => null, 'location' => null]);

        self::assertMatchesRegularExpression('/<h1 class="[^"]*\bibexa-store-products-list__title\b[^"]*">Vitamins<\/h1>/', $html);
        self::assertMatchesRegularExpression('/<div class="prose prose-lead listing-header__lead [^"]*\bibexa-store-products-list__description\b[^"]*">\s*<p>All our vitamins\.<\/p>/', $html);
        self::assertSame(2, substr_count($html, 'class="product-card '));
        self::assertStringContainsString('count.products[%count%=2]', $html);
        self::assertStringNotContainsString('products.lead', $html);
    }

    public function testACategoryWhoseContentTypeHasNoDescriptionFieldRendersWithoutOne(): void
    {
        $category = (object)['name' => 'Vitamins', 'content' => FakeContent::create('tag', ['name' => ['value' => 'Vitamins']])];
        $html = $this->page(self::CATEGORY, ['category' => $category, 'products' => self::products(['VIT1']), 'search_form' => self::form(), 'content' => null, 'location' => null]);

        self::assertMatchesRegularExpression('/<h1 class="[^"]*\bibexa-store-products-list__title\b[^"]*">Vitamins<\/h1>/', $html);
        self::assertStringNotContainsString('ibexa-store-products-list__description', $html);
        self::assertSame(1, substr_count($html, 'class="product-card '));
    }

    public function testTheToggleIsDisabledUntilTheScriptRuns(): void
    {
        self::assertMatchesRegularExpression('/<button type="button"[^>]*data-helse-filter-toggle[^>]*\sdisabled>/', $this->catalog(self::products(['A']), self::form()));
    }

    public function testTheFormThemeKeepsTheAddressFieldAttributes(): void
    {
        $data = new class() {
            public object $contentType;

            public string $mainLanguageCode = 'eng-GB';

            public function __construct()
            {
                $this->contentType = (object)['identifier' => 'customer'];
            }

            /** @return list<object> */
            public function getLocationStructs(): array
            {
                return [(object)['parentLocationId' => 42]];
            }
        };
        $factory = Forms::createFormFactoryBuilder()->getFormFactory();
        $builder = $factory->createNamedBuilder('content_edit', FormType::class, $data, ['data_class' => $data::class]);
        $fields = $builder->create('fieldsData', FormType::class, ['mapped' => false]);
        $address = $fields->create('billing_address', FormType::class);
        $value = $address->create('value', FormType::class, ['block_prefix' => 'ibexa_fieldtype_address']);
        $value->add('name', TextType::class, ['required' => false]);
        $value->add('country', TextType::class, ['required' => false]);
        $value->add('street', TextType::class, ['required' => false]);
        $address->add($value);
        $fields->add($address);
        $builder->add($fields);

        $html = $this->render('address.html.twig', ['form' => $builder->getForm()->createView()], [], [
            'address.html.twig' => "{% form_theme form '@ibexadesign/storefront/form_fields.html.twig' %}{{ form_widget(form.fieldsData.billing_address.value) }}",
        ]);

        self::assertStringContainsString('data-content-type-identifier="customer"', $html);
        self::assertStringContainsString('data-field-identifier="billing_address"', $html);
        self::assertStringContainsString('data-language-code="eng-GB"', $html);
        self::assertStringContainsString('data-form-name="content_edit"', $html);
        self::assertStringContainsString('data-parent-location-id="42"', $html);
        self::assertStringContainsString('class="ibexa-store-address"', $html);
        self::assertStringContainsString('content_edit[fieldsData][billing_address][value][street]', $html);
    }

    public function testTheHomeCrumbFallsBackToTheSiteaccessHomeWithoutARootLocation(): void
    {
        $html = $this->page(self::CATALOG, ['products' => self::products(['SOAP1']), 'search_form' => self::form(), 'content' => null, 'location' => null], '/en/product-catalog', [
            'helse_root_location' => static fn (): ?object => null,
            'helse_siteaccess_path' => static fn (string $path): string => '/en' . $path,
        ]);

        self::assertMatchesRegularExpression('#<a class="breadcrumbs__link" href="/en/">nav\\.home</a>#', $html);
    }
}
