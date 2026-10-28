<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\ProductCatalog\Values\ProductInterface;
use Ibexa\DesignHelse\Commerce\SpecRow;
use Ibexa\DesignHelse\Commerce\VariantOption;
use Ibexa\DesignHelse\Commerce\VariantSet;
use Ibexa\Tests\DesignHelse\Twig\FakeContent;
use Ibexa\Tests\DesignHelse\Twig\ProductFixtures;
use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;
use Symfony\Bridge\Twig\Extension\FormExtension;
use Symfony\Bridge\Twig\Form\TwigRendererEngine;
use Symfony\Component\Form\FormRenderer;
use Twig\Environment;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

/**
 * The product page (full/product, after headless ProductView) and the stock storefront product templates Helse ships
 * as thin rewrites over the same components.
 */
final class ProductPageTest extends TemplateTestCase
{
    private const string PAGE = '@ibexadesign/full/product.html.twig';
    private const string PATH = '/en/product-catalog/40-plus-multi-vitamins-for-men';
    private const string ADD_TO_CART = '@ibexadesign/cart/component/add_to_cart/add_to_cart.html.twig';
    private const string ADD_TO_CART_STUB = 'CART[{{ product_code }}|{{ product.code }}|{{ is_product_with_variants ? "variants" : "single" }}|{{ is_disabled ? "disabled" : "enabled" }}|{{ attr.class }}]';

    /** The storefront's head and foot partials need the storefront's own functions; they have their own tests. */
    private const array STOREFRONT_CHROME = [
        '@ibexadesign/layout/commerce_head.html.twig' => '',
        '@ibexadesign/layout/commerce_foot.html.twig' => '',
    ];

    /** Variant codes the stubbed helse_product_variants() received, in call order. */
    private array $selectedCodes = [];

    /** What the stubbed helse_product_only_variant() returns. */
    private ?ProductInterface $onlyVariant = null;

    protected function configureTwig(Environment $twig): void
    {
        // The stock storefront product page keeps its `search` block, which uses form_theme.
        $loader = $twig->getLoader();
        self::assertInstanceOf(ChainLoader::class, $loader);
        $loader->addLoader(new FilesystemLoader(dirname(__DIR__, 3) . '/vendor/symfony/twig-bridge/Resources/views/Form'));
        $twig->addExtension(new FormExtension());
        $engine = new TwigRendererEngine(['form_div_layout.html.twig'], $twig);
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([FormRenderer::class => static fn (): FormRenderer => new FormRenderer($engine)]));
    }

    private static function content(array $fields = []): FakeContent
    {
        return FakeContent::create('vitamins', $fields + [
            'name' => ['value' => '40 Plus Multi-Vitamins for Men'],
            'short_description' => ['type' => 'ibexa_richtext', 'value' => (object)['xml' => '<p>Daily support.</p>']],
            'description' => ['type' => 'ibexa_richtext', 'value' => (object)['xml' => '<p>All about it.</p>']],
            'directions' => ['type' => 'ibexa_richtext', 'value' => (object)['xml' => '<p>One a day.</p>']],
            'warnings' => ['type' => 'ibexa_richtext', 'value' => (object)['xml' => '<p>Keep away from children.</p>']],
        ], ['name' => '40 Plus Multi-Vitamins for Men', 'id' => 341, 'locationId' => 200]);
    }

    private static function image(): FakeContent
    {
        return FakeContent::create('image', ['image' => ['type' => 'ibexa_image', 'value' => (object)['id' => 1]]], ['id' => 174]);
    }

    private static function base(): ProductInterface
    {
        $type = ProductFixtures::type('vitamins', ['count' => ['name' => 'Count', 'type' => 'integer', 'discriminator' => true]]);

        return ProductFixtures::product('VIT13649130', ['name' => '40 Plus Multi-Vitamins for Men', 'type' => $type]);
    }

    /**
     * @return list<VariantOption>
     */
    private static function options(): array
    {
        return [
            new VariantOption('VIT13649130-1', '50', '£16.00', null, 'in', 120),
            new VariantOption('VIT13649130-2', '100', '£31.00', null, 'low', 4),
            new VariantOption('VIT13649130-3', '200', '£59.00', null, 'in', 80),
        ];
    }

    /**
     * Stubs of the product data layer. `variants`: the selector's options, or null for a simple product; the stub picks
     * the selected one as the extension does (the code when it is an option, else the lowest-priced one, here the first).
     *
     * @param ?list<VariantOption> $variants
     * @param array<string, mixed> $summary
     * @param list<SpecRow> $rows
     * @param list<object> $images
     * @param list<object> $related
     *
     * @return array<string, callable>
     */
    private function data(?array $variants = null, array $summary = [], ?array $rows = null, ?array $images = null, array $related = [], bool $isProduct = true): array
    {
        $base = self::base();
        $variantProducts = [];
        foreach ($variants ?? [] as $option) {
            $variantProducts[$option->code] = ProductFixtures::product($option->code, ['base' => $base]);
        }

        return [
            'helse_product' => static fn (mixed $subject): ?ProductInterface => match (true) {
                $subject instanceof FakeContent => $isProduct ? $base : null,
                $subject instanceof ProductInterface => $subject,
                default => $variantProducts[$subject] ?? null,
            },
            'helse_product_summary' => static fn (): object => ProductFixtures::summary($summary + [
                'code' => 'VIT13649130',
                'name' => '40 Plus Multi-Vitamins for Men',
                'typeIdentifier' => 'vitamins',
                'typeName' => 'Vitamins',
                'price' => $variants !== null ? '£16.00' : '£66.00',
                'isFromPrice' => $variants !== null,
                'variantCount' => count($variants ?? []),
                'availability' => 'in',
            ]),
            'helse_product_variants' => function (ProductInterface $product, mixed $selected = null) use ($variants): ?VariantSet {
                $this->selectedCodes[] = $selected;
                if ($product->isVariant()) {
                    $selected ??= $product->getCode();
                }
                if ($variants === null) {
                    return null;
                }
                $chosen = $variants[0];
                foreach ($variants as $option) {
                    if (is_string($selected) && $option->code === $selected) {
                        $chosen = $option;
                    }
                }

                return new VariantSet('Count', $variants, $chosen);
            },
            'helse_product_images' => static fn (): array => $images ?? [self::image()],
            'helse_product_spec_rows' => static fn (): array => $rows ?? [
                new SpecRow('Count', SpecRow::KIND_EMPTY),
                new SpecRow('Form type', SpecRow::KIND_TEXT, 'Tablet'),
                new SpecRow('Vegan', SpecRow::KIND_BOOL, '1'),
                new SpecRow('Gluten', SpecRow::KIND_BOOL, '0'),
                new SpecRow('Flavor', SpecRow::KIND_EMPTY),
            ],
            'helse_related_products' => static fn (): array => $related,
            'helse_product_only_variant' => fn (): ?ProductInterface => $this->onlyVariant,
            'ibexa_get_product_catalog_root' => static fn (): object => (object)['id' => 60],
            'ibexa_path' => static fn (object|string $subject = '', array $params = []): string => match (true) {
                $subject instanceof FakeContent, $subject instanceof Content => self::PATH . ($params !== [] ? '?' . http_build_query($params) : ''),
                is_object($subject) => '/location/' . $subject->id,
                default => $subject,
            },
        ];
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function app(array $query = []): object
    {
        return (object)['request' => (object)[
            'locale' => 'en',
            'baseUrl' => '',
            'pathInfo' => self::PATH,
            'uri' => 'https://example.test' . self::PATH,
            'query' => new class($query) {
                /** @param array<string, mixed> $parameters */
                public function __construct(private readonly array $parameters)
                {
                }

                /** @return array<string, mixed> */
                public function all(): array
                {
                    return $this->parameters;
                }
            },
        ]];
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, callable> $functions
     * @param array<string, string> $templates
     */
    private function page(array $query = [], array $functions = [], array $templates = [], ?FakeContent $content = null): string
    {
        return $this->render(self::PAGE, [
            'content' => $content ?? self::content(),
            'location' => (object)['id' => 200],
            'app' => self::app($query),
        ], $functions + $this->data(), $templates);
    }

    /**
     * @param array<string, callable> $functions
     */
    private static function storefrontOn(array $functions = []): array
    {
        return $functions + [
            'helse_has_storefront' => static fn (): bool => true,
            'ibexa_can_be_added_to_cart' => static fn (ProductInterface $product): bool => true,
            // The stock `search` block of storefront/product compiles against it; the Helse layout never prints it.
            'ibexa_storefront_create_inline_product_search_form' => static fn (): ?object => null,
        ];
    }

    public function testASimpleProductShowsNamePriceBadgeAndTheSpecTable(): void
    {
        $html = $this->page();

        self::assertStringContainsString('class="product-hero"', $html);
        self::assertMatchesRegularExpression('#<h1 class="product-hero__name">40 Plus Multi-Vitamins for Men</h1>#', $html);
        self::assertStringContainsString('price price--page', $html);
        self::assertStringContainsString('£66.00', $html);
        self::assertStringContainsString('availability-badge--in', $html);
        self::assertStringContainsString('class="spec-table"', $html);
        self::assertStringContainsString('heading.atAGlance', $html);
        self::assertStringNotContainsString('<fieldset', $html);
        self::assertSame([null], $this->selectedCodes, 'no ?variant= reaches the selector as null');
    }

    public function testTheEyebrowShowsTheTypeAndTheCode(): void
    {
        $html = $this->page();

        self::assertMatchesRegularExpression('#<p class="product-hero__eyebrow">\s*Vitamins\s*<span class="product-hero__dot" aria-hidden="true"></span>\s*<span class="product-hero__code">VIT13649130</span>#', $html);
    }

    public function testTheSpecTableShowsChipsTextAndADashForNotSpecified(): void
    {
        $html = $this->page();

        self::assertMatchesRegularExpression('#<th scope="row" class="spec-table__name">Form type</th>\s*<td class="spec-table__value"><span class="spec-table__text">Tablet</span></td>#', $html);
        self::assertMatchesRegularExpression('#<span class="spec-chip spec-chip--yes"><span class="spec-chip__dot" aria-hidden="true"></span>product\.yes</span>#', $html);
        self::assertMatchesRegularExpression('#<span class="spec-chip spec-chip--no"><span class="spec-chip__dot" aria-hidden="true"></span>product\.no</span>#', $html);
        self::assertMatchesRegularExpression('#Flavor</th>\s*<td class="spec-table__value"><span class="spec-table__empty" aria-hidden="true">—</span><span class="sr-only">product\.notSpecified</span></td>#', $html);
        self::assertMatchesRegularExpression('#<thead class="sr-only">\s*<tr>\s*<th scope="col">product\.specHeader</th>\s*<th scope="col">product\.valueHeader</th>#', $html);
    }

    public function testASimpleProductKeepsAnEmptyRowOfItsOwn(): void
    {
        self::assertMatchesRegularExpression('#>Count</th>#', $this->page(), 'only a variant base hides its discriminator row');
    }

    public function testTheSelectedVariantIsCheckedAndItsPriceShown(): void
    {
        $html = $this->page(['variant' => 'VIT13649130-3'], $this->data(self::options()));

        self::assertSame(['VIT13649130-3'], $this->selectedCodes);
        self::assertMatchesRegularExpression('#<fieldset class="variant-selector">\s*<legend class="variant-selector__legend">Count</legend>\s*<div class="variant-selector__options" role="radiogroup" aria-label="Count">#', $html);
        self::assertMatchesRegularExpression('#<a class="variant-selector__option variant-selector__option--active" href="[^"]*\?variant=VIT13649130-3" role="radio" aria-checked="true" aria-current="true" aria-label="product\.selectOption">200</a>#', $html);
        self::assertMatchesRegularExpression('#href="[^"]*\?variant=VIT13649130-1" role="radio" aria-checked="false" aria-label="product\.selectOption">50</a>#', $html);
        self::assertSame(1, substr_count($html, 'aria-checked="true"'));
        self::assertStringContainsString('£59.00', $html);
        self::assertStringNotContainsString('£16.00', $html, 'neither the from price nor another option price');
        self::assertStringNotContainsString('product.fromPrice', $html);
    }

    public function testTheSelectedVariantsAvailabilityReplacesTheBase(): void
    {
        $html = $this->page(['variant' => 'VIT13649130-2'], $this->data(self::options()));

        self::assertStringContainsString('availability-badge--low', $html);
        self::assertStringNotContainsString('availability-badge--in', $html);
    }

    public function testAnUnknownVariantFallsBackToTheLowestPricedOption(): void
    {
        $html = $this->page(['variant' => 'bogus'], $this->data(self::options()));

        self::assertSame(['bogus'], $this->selectedCodes);
        self::assertMatchesRegularExpression('#\?variant=VIT13649130-1" role="radio" aria-checked="true"#', $html);
        self::assertStringContainsString('£16.00', $html);
    }

    public function testAnArrayVariantQueryDoesNotBreakThePage(): void
    {
        $html = $this->page(['variant' => ['x']], $this->data(self::options()));

        self::assertSame([['x']], $this->selectedCodes);
        self::assertStringContainsString('class="product-hero"', $html);
    }

    public function testTheVariantLinksPointAtTheProductPage(): void
    {
        $html = $this->page([], $this->data(self::options()));

        foreach (['VIT13649130-1', 'VIT13649130-2', 'VIT13649130-3'] as $code) {
            self::assertStringContainsString('href="' . self::PATH . '?variant=' . $code . '"', $html);
        }
    }

    public function testAVariantWithoutAPriceLeavesThePriceOut(): void
    {
        $options = [new VariantOption('VIT1987612-1', '30', '£12.00', null, 'in', 21), new VariantOption('VIT1987612-2', '60', null, null, 'in', 30)];
        $html = $this->page(['variant' => 'VIT1987612-2'], $this->data($options));

        self::assertStringNotContainsString('price price--page', $html);
        self::assertStringNotContainsString('£', $html);
        self::assertStringContainsString('availability-badge--in', $html);
    }

    public function testAVariantBaseHidesTheDiscriminatorRowButKeepsOtherEmptyRows(): void
    {
        $html = $this->page([], $this->data(self::options()));

        self::assertDoesNotMatchRegularExpression('#>Count</th>#', $html);
        self::assertMatchesRegularExpression('#>Flavor</th>#', $html);
    }

    public function testNoImagesShowTheFourByThreePlaceholder(): void
    {
        $html = $this->page([], $this->data(null, [], null, []));

        self::assertMatchesRegularExpression('#<figure class="product-media">\s*<div class="product-media__frame">\s*<svg[^>]*class="[^"]*image-placeholder product-media__placeholder#', $html);
        self::assertStringNotContainsString('<img', substr($html, (int)strpos($html, 'product-media')));
    }

    public function testTheFirstImageIsTheHeroImage(): void
    {
        $html = $this->page();

        self::assertMatchesRegularExpression('#<figure class="product-media">\s*<div class="product-media__frame">\s*<img class="product-media__image" src="/img/image/helse_hero"[^>]*loading="eager"#', $html);
    }

    public function testFourImagesRenderTheGalleryWithThumbnailsAndTheLightbox(): void
    {
        $html = $this->page([], $this->data(null, [], null, [self::image(), self::image(), self::image(), self::image()]));

        self::assertSame(1, substr_count($html, 'data-helse="product-gallery"'));
        self::assertMatchesRegularExpression('#<a class="product-media__frame product-gallery__main" href="/img/image/helse_hero" data-helse="product-gallery" aria-label="product\.viewLargerImage">\s*<img class="product-media__image" src="/img/image/helse_hero"[^>]*loading="eager"#', $html);
        self::assertSame(4, substr_count($html, 'data-helse="product-gallery-thumb"'));
        self::assertSame(1, substr_count($html, 'aria-current="true"'), 'the first thumbnail is current');
        self::assertStringContainsString('src="/img/image/helse_thumb"', $html);
        self::assertSame(4, preg_match_all('#<a class="product-gallery__thumb[^"]*" href="/img/image/helse_hero" data-helse="product-gallery-thumb"#', $html), 'the thumbnails are links to the large image without JS');
        self::assertStringNotContainsString('<button type="button" class="product-media__frame', $html);
        self::assertMatchesRegularExpression('#<dialog class="lightbox" data-helse="product-gallery-dialog" aria-label="40 Plus Multi-Vitamins for Men">#', $html);
        foreach (['close', 'prev', 'next'] as $control) {
            self::assertStringContainsString('data-helse="product-gallery-' . $control . '"', $html);
        }
        self::assertStringContainsString('aria-label="product.closeGallery"', $html);
        self::assertStringContainsString('aria-label="product.previousImage"', $html);
        self::assertStringContainsString('aria-label="product.nextImage"', $html);
    }

    public function testAnImageWithoutAltTextGetsTheThumbnailAltFallback(): void
    {
        $noAlt = static fn (?object $content, string $identifier, string $alias = 'original'): object => (object)['uri' => '/img/' . $alias, 'alternativeText' => '', 'width' => 800, 'height' => 600];
        $html = $this->page([], ['helse_image_value' => $noAlt] + $this->data(null, [], null, [self::image(), self::image()]));

        self::assertStringContainsString('alt="product.galleryThumbnailAlt"', $html);
    }

    public function testOneImageIsAPlainFigureWithNoGallery(): void
    {
        $html = $this->page();

        self::assertStringNotContainsString('data-helse="product-gallery"', $html);
        self::assertStringNotContainsString('lightbox', $html);
        self::assertStringNotContainsString('product-gallery-thumb', $html);
        self::assertStringContainsString('<figure class="product-media">', $html);
    }

    public function testNoSpecRowsLeaveNoSpecificationsBand(): void
    {
        $html = $this->page([], $this->data(null, [], []));

        self::assertStringNotContainsString('product-specs', $html);
        self::assertStringNotContainsString('spec-table', $html);
        self::assertStringNotContainsString('heading.atAGlance', $html);
    }

    public function testTheDetailBandsShowTheFilledRichTextFieldsAndTheWarnings(): void
    {
        $html = $this->page();

        self::assertStringContainsString('<div class="prose prose-lead product-hero__lead"><p>Daily support.</p></div>', $html);
        self::assertStringContainsString('product.aboutHeading', $html);
        self::assertStringContainsString('<p>All about it.</p>', $html);
        self::assertStringContainsString('product.directions', $html);
        self::assertStringNotContainsString('product.howToUse', $html, 'no usage field');
        self::assertStringNotContainsString('product.uses<', $html, 'no uses field');
        self::assertMatchesRegularExpression('#<div class="product-warnings">.*eyebrow\.pleaseRead.*heading\.warnings.*Keep away from children\.#s', $html);
    }

    public function testNoProseFieldsLeaveNoDetailBand(): void
    {
        $content = FakeContent::create('skin_care_product', ['name' => ['value' => 'Cream']], ['name' => 'Cream', 'id' => 9]);
        $html = $this->page([], [], [], $content);

        self::assertStringNotContainsString('product-details', $html);
        self::assertStringNotContainsString('product-warnings', $html);
        self::assertStringNotContainsString('product-hero__lead', $html);
    }

    public function testAProseFieldThatIsNotRichTextIsSkipped(): void
    {
        $content = self::content(['description' => ['type' => 'ibexa_text', 'value' => 'Plain text']]);
        $html = $this->page([], [], [], $content);

        self::assertStringNotContainsString('Plain text', $html);
        self::assertStringNotContainsString('product.aboutHeading', $html);
    }

    public function testRelatedProductsAreFourColumnCards(): void
    {
        $related = [ProductFixtures::summary(['code' => 'VIT1', 'name' => 'Daily']), ProductFixtures::summary(['code' => 'VIT2', 'name' => 'Prenatal'])];
        $html = $this->page([], $this->data(null, [], null, null, $related));

        self::assertStringContainsString('heading.relatedProducts', $html);
        self::assertStringContainsString('eyebrow.youMayAlsoLike', $html);
        self::assertStringContainsString('listing-grid listing-grid--cols-4', $html);
        self::assertSame(2, substr_count($html, 'product-card product-card--default'));
    }

    public function testNoRelatedProductsLeaveNoRelatedBand(): void
    {
        $html = $this->page();

        self::assertStringNotContainsString('product-related', $html);
        self::assertStringNotContainsString('heading.relatedProducts', $html);
    }

    public function testTheBreadcrumbsAreHomeProductsAndTheName(): void
    {
        $html = $this->page();

        self::assertMatchesRegularExpression('#<a class="breadcrumbs__link" href="/location/2">nav\.home</a>.*<a class="breadcrumbs__link" href="/location/60">products\.breadcrumb</a>.*<span class="breadcrumbs__current" aria-current="page">40 Plus Multi-Vitamins for Men</span>#s', $html);
        self::assertSame(1, substr_count($html, 'class="breadcrumbs"'));
    }

    public function testWithoutACatalogRootTheProductsCrumbIsLeftOut(): void
    {
        $html = $this->page([], ['ibexa_get_product_catalog_root' => static fn (): ?object => null]);

        self::assertStringNotContainsString('products.breadcrumb', $html);
        self::assertStringContainsString('breadcrumbs__current', $html);
    }

    /**
     * No cart or storefront function is registered here, as on an install without the storefront: the page must still
     * compile.
     */
    public function testWithoutTheStorefrontThereIsNoAddToCartButTheSaveToggle(): void
    {
        $html = $this->page([], [], [self::ADD_TO_CART => self::ADD_TO_CART_STUB]);

        self::assertStringNotContainsString('CART[', $html);
        self::assertStringNotContainsString('ibexa-', $html);
        self::assertStringNotContainsString('ibexa_', $html);
        self::assertStringContainsString('save-toggle save-toggle--page', $html);
    }

    public function testWithTheStorefrontTheSelectedVariantGoesToTheCart(): void
    {
        $html = $this->page(['variant' => 'VIT13649130-2'], self::storefrontOn($this->data(self::options())), [self::ADD_TO_CART => self::ADD_TO_CART_STUB] + self::STOREFRONT_CHROME);

        self::assertStringContainsString('CART[VIT13649130-2|VIT13649130-2|single|enabled|product-hero__cart]', $html);
        self::assertStringContainsString('save-toggle save-toggle--page', $html);
    }

    public function testWithTheStorefrontASimpleProductGoesToTheCartAsItself(): void
    {
        $html = $this->page([], self::storefrontOn(), [self::ADD_TO_CART => self::ADD_TO_CART_STUB] + self::STOREFRONT_CHROME);

        // The stock component disables itself through ibexa_can_be_added_to_cart(), which helse/ must not call.
        self::assertStringContainsString('CART[VIT13649130|VIT13649130|single|enabled|product-hero__cart]', $html);
    }

    public function testWithoutAnAccountWishListTheProductPageSavesToSavedProducts(): void
    {
        $shoppingList = '@ibexadesign/shopping_list/component/add_to_shopping_list/add_to_shopping_list.html.twig';

        $html = $this->page([], ['helse_has_wishlist' => static fn (): bool => true, 'helse_has_account_wishlist' => static fn (): bool => false], [$shoppingList => 'LIST[{{ product_code }}]']);

        self::assertMatchesRegularExpression('#<div class="product-hero__save"><button type="button" class="save-toggle save-toggle--page" data-helse="saved-list-toggle" data-code="VIT13649130"#', $html);
        self::assertStringNotContainsString('LIST[', $html);
    }

    public function testAWishListControlThatRendersNothingLeavesNoEmptyWrapper(): void
    {
        $wishList = ['helse_has_wishlist' => static fn (): bool => true, 'helse_has_account_wishlist' => static fn (): bool => true];
        $shoppingList = '@ibexadesign/shopping_list/component/add_to_shopping_list/add_to_shopping_list.html.twig';

        $empty = $this->page([], $wishList, [$shoppingList => '  ']);
        self::assertStringNotContainsString('product-hero__save', $empty);
        self::assertStringNotContainsString('product-hero__actions', $empty);

        $filled = $this->page([], $wishList, [$shoppingList => 'LIST[{{ product_code }}]']);
        self::assertMatchesRegularExpression('#<div class="product-hero__save">LIST\[VIT13649130\]</div>#', $filled);
    }

    public function testABaseWithOneVariantShowsNoSelectorAndSellsThatVariant(): void
    {
        $this->onlyVariant = ProductFixtures::product('VIT13649130-1', ['base' => self::base()]);
        $html = $this->page([], self::storefrontOn($this->data()), [self::ADD_TO_CART => self::ADD_TO_CART_STUB] + self::STOREFRONT_CHROME);

        self::assertStringNotContainsString('<fieldset', $html);
        self::assertStringContainsString('CART[VIT13649130-1|VIT13649130-1|single|enabled|product-hero__cart]', $html);
    }

    public function testContentThatIsNotAProductGetsTheDefaultFullView(): void
    {
        $html = $this->page([], $this->data(null, [], null, null, [], false));

        self::assertStringContainsString('class="generic-view"', $html);
        self::assertStringNotContainsString('product-hero', $html);
        self::assertSame(1, substr_count($html, '<html'), 'one page, not the default view nested in a product page');
        // The default view's trail is prototype_render_breadcrumbs(), a stub that prints nothing here.
        self::assertSame(0, substr_count($html, 'class="breadcrumbs"'), 'no product trail');
        self::assertStringNotContainsString('products.breadcrumb', $html);
    }

    public function testTheSelectorMarkupStandsAlone(): void
    {
        $set = new VariantSet('Count', self::options(), self::options()[1]);
        $html = $this->render('@ibexadesign/components/variant_selector.html.twig', ['set' => $set, 'base_href' => '/p?x=1']);

        self::assertStringContainsString('href="/p?x=1&amp;variant=VIT13649130-1"', $html);
        self::assertMatchesRegularExpression('#variant=VIT13649130-2" role="radio" aria-checked="true" aria-current="true"#', $html);
    }

    public function testTheSpecTableRendersNothingWithoutRows(): void
    {
        self::assertSame('', trim($this->render('@ibexadesign/components/spec_table.html.twig', ['rows' => []])));
    }

    // --- The stock storefront templates Helse ships (Ruling P1) -------------------------------------------------

    /**
     * @param array<string, mixed> $context
     */
    private function storefrontProduct(ProductInterface $product, array $context = [], ?array $variants = null): string
    {
        return $this->render('@ibexadesign/storefront/product.html.twig', $context + [
            'content' => self::content(),
            'location' => (object)['id' => 200],
            'product' => $product,
            'no_layout' => false,
            'page_layout' => '@ibexadesign/storefront/layout.html.twig',
            'app' => self::app(),
        ], self::storefrontOn($this->data($variants)), [
            self::ADD_TO_CART => self::ADD_TO_CART_STUB,
            '@ibexadesign/test/base.html.twig' => '{% block content %}{% endblock %}',
        ] + self::STOREFRONT_CHROME);
    }

    public function testTheStorefrontProductPageIsTheHelsePageForTheResolvedVariant(): void
    {
        $variant = ProductFixtures::product('VIT13649130-3', ['base' => self::base()]);
        $html = $this->storefrontProduct($variant, [], self::options());

        self::assertStringContainsString('class="product-hero', $html);
        self::assertMatchesRegularExpression('#\?variant=VIT13649130-3" role="radio" aria-checked="true"#', $html);
        self::assertStringContainsString('CART[VIT13649130-3|', $html);
        self::assertMatchesRegularExpression('#<h1 class="product-hero__name ibexa-store-product__name">40 Plus Multi-Vitamins for Men</h1>#', $html);
        self::assertStringContainsString('data-product-variant-view-link-template="' . self::PATH . '?variant=__variant_code__"', $html);
        self::assertStringContainsString('breadcrumbs__current', $html);
        self::assertStringNotContainsString('ibexa-storefront-product-details-js', $html);
    }

    public function testTheStorefrontProductPageSellsTheVariantItWasOpenedForWithoutASelector(): void
    {
        // A base with one variant: no set, and the stock controller resolved `?variant=` to that variant.
        $variant = ProductFixtures::product('VIT13649130-1', ['base' => self::base()]);
        $html = $this->storefrontProduct($variant);

        self::assertStringNotContainsString('<fieldset', $html);
        self::assertStringContainsString('CART[VIT13649130-1|', $html);
    }

    public function testTheStorefrontProductPageWithoutLayoutUsesTheBaseLayout(): void
    {
        $html = $this->storefrontProduct(self::base(), ['no_layout' => true, 'view_base_layout' => '@ibexadesign/test/base.html.twig'], null);

        self::assertStringContainsString('class="product-hero', $html);
        self::assertStringNotContainsString('<html', $html);
    }

    public function testTheStorefrontProductCardWrapsTheHelseCard(): void
    {
        $html = $this->render('@ibexadesign/storefront/product_card.html.twig', ['content' => self::content()], self::storefrontOn($this->data()), [self::ADD_TO_CART => self::ADD_TO_CART_STUB]);

        self::assertStringContainsString('product-card product-card--default', $html);
        self::assertStringContainsString(' ibexa-store-product-card"', $html);
        self::assertStringContainsString('CART[VIT13649130|VIT13649130|single|enabled|ibexa-store-product-card__add-to-cart]', $html);
    }

    public function testTheStorefrontProductCardOfABaseWithOneVariantSellsThatVariant(): void
    {
        $this->onlyVariant = ProductFixtures::product('VIT13649130-1', ['base' => self::base()]);
        $html = $this->render('@ibexadesign/storefront/product_card.html.twig', ['content' => self::content()], self::storefrontOn($this->data()), [self::ADD_TO_CART => self::ADD_TO_CART_STUB]);

        self::assertStringContainsString('CART[VIT13649130-1|VIT13649130-1|single|enabled|ibexa-store-product-card__add-to-cart]', $html);
    }

    public function testTheStorefrontProductCardOfAVariantBaseLinksToTheDetails(): void
    {
        $html = $this->render('@ibexadesign/storefront/product_card.html.twig', ['content' => self::content()], self::storefrontOn($this->data(self::options(), ['content' => ProductFixtures::content(341)])), [self::ADD_TO_CART => self::ADD_TO_CART_STUB]);

        self::assertStringNotContainsString('CART[', $html);
        self::assertMatchesRegularExpression('#<a class="btn btn--secondary btn--sm ibexa-store-btn ibexa-store-btn--outline-light ibexa-store-product-card__view-details" href="' . preg_quote(self::PATH, '#') . '">fallback\.read_more</a>#', $html);
    }

    public function testTheStorefrontProductCardOfSomethingElseRendersNothing(): void
    {
        $html = $this->render('@ibexadesign/storefront/product_card.html.twig', ['content' => self::content()], self::storefrontOn($this->data(null, [], null, null, [], false)));

        self::assertSame('', trim($html));
    }

    public function testTheStockAttributesComponentIsTheSpecTable(): void
    {
        $html = $this->render('@ibexadesign/storefront/component/product_attributes.html.twig', ['product' => self::base(), 'content' => self::content()], $this->data());

        self::assertStringContainsString('class="spec-table ibexa-store-attributes"', $html);
        self::assertStringContainsString('class="spec-table__row ibexa-store-attributes__item"', $html);
    }

    public function testTheStockAssetsComponentIsTheProductMedia(): void
    {
        $html = $this->render('@ibexadesign/storefront/component/product_assets.html.twig', ['product' => self::base(), 'content' => self::content(), 'assets' => []], $this->data());

        self::assertStringContainsString('class="product-media ibexa-store-product__slider-wrapper"', $html);
        self::assertStringContainsString('src="/img/image/helse_hero"', $html);
    }

    public function testTheStockAssetsComponentGalleryIsLabelledWithTheProductName(): void
    {
        $html = $this->render('@ibexadesign/storefront/component/product_assets.html.twig', ['product' => self::base(), 'content' => self::content(), 'assets' => []], ['helse_product_images' => static fn (): array => [self::image(), self::image()]] + $this->data());

        self::assertStringContainsString('<dialog class="lightbox" data-helse="product-gallery-dialog" aria-label="40 Plus Multi-Vitamins for Men">', $html);
        self::assertStringContainsString('ibexa-store-product-slider__thumbnail', $html);
        self::assertStringContainsString('ibexa-store-product-slider__control--next', $html);
    }

    public function testOneRenderableImageOutOfSeveralIsAPlainImageWithoutThumbnailsOrArrows(): void
    {
        $html = $this->page([], ['helse_image_value' => static fn (?object $content, string $identifier, string $alias = 'original'): ?object => $content?->id === 174 ? (object)['uri' => '/img/' . $alias, 'alternativeText' => 'a', 'width' => 8, 'height' => 6] : null] + $this->data(null, [], null, [self::image(), FakeContent::create('image', ['image' => ['type' => 'ibexa_image', 'value' => (object)['id' => 2]]], ['id' => 175])]));

        self::assertStringNotContainsString('product-gallery-thumb', $html);
        self::assertStringNotContainsString('data-helse="product-gallery', $html);
        self::assertStringContainsString('<img class="product-media__image" src="/img/helse_hero"', $html);
    }

    public function testTheProductAssetTemplateRendersTheAssetImage(): void
    {
        $html = $this->render('@ibexadesign/storefront/product_assets.html.twig', ['asset' => (object)['uri' => 'ezcontent://174']], [
            'helse_content_from_id' => static fn (mixed $id): ?object => $id === '174' ? self::image() : null,
        ]);

        self::assertStringContainsString('src="/img/image/helse_hero"', $html);
    }

    public function testTheProductAssetTemplateOfAMissingAssetShowsThePlaceholder(): void
    {
        $html = $this->render('@ibexadesign/storefront/product_assets.html.twig', ['asset' => (object)['uri' => 'ezcontent://999']], [
            'helse_content_from_id' => static fn (): ?object => null,
        ]);

        self::assertStringContainsString('image-placeholder', $html);
        self::assertStringNotContainsString('<img', $html);
    }

    public function testTheSpecificationFieldIsTheSpecTable(): void
    {
        $html = $this->render('@ibexadesign/product_catalog/field_type/product.html.twig', ['content' => self::content()], $this->data());

        self::assertStringContainsString('class="spec-table"', $html);
        self::assertStringContainsString('Form type', $html);
    }

    public function testTheSpecificationFieldOfANonProductIsEmpty(): void
    {
        $html = $this->render('@ibexadesign/product_catalog/field_type/product.html.twig', ['content' => self::content()], $this->data(null, [], null, null, [], false));

        self::assertSame('', trim($html));
    }

    public function testTheHomeCrumbFallsBackToTheSiteaccessHomeWithoutARootLocation(): void
    {
        $html = $this->page([], [
            'helse_root_location' => static fn (): ?object => null,
            'helse_siteaccess_path' => static fn (string $path): string => '/en' . $path,
        ]);

        self::assertMatchesRegularExpression('#<a class="breadcrumbs__link" href="/en/">nav\\.home</a>#', $html);
    }
}
