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

final class ProductCardTest extends TemplateTestCase
{
    private const CARD = '@ibexadesign/components/product_card.html.twig';
    private const PATH = '/en/product-catalog/luminous-face-cream';
    private const SHOPPING_LIST = '@ibexadesign/shopping_list/component/add_to_shopping_list/add_to_shopping_list.html.twig';

    /**
     * @param array<string, mixed> $summary
     * @param array<string, callable> $functions
     */
    private function card(array $summary = [], array $functions = [], string $variant = 'default', array $templates = [], ?bool $addToCart = null): string
    {
        return $this->render(self::CARD, [
            'summary' => ProductFixtures::summary(['content' => ProductFixtures::content(341)] + $summary),
            'variant' => $variant,
            'add_to_cart' => $addToCart,
        ], ['ibexa_path' => static fn (): string => self::PATH] + $functions, $templates);
    }

    /**
     * @return array<string, callable>
     */
    private static function productViewFunctions(array $summary = []): array
    {
        $product = ProductFixtures::product('CRM437615348');

        return [
            'helse_product' => static fn (mixed $subject): mixed => $subject instanceof FakeContent ? null : $product,
            'helse_product_summary' => static fn (): object => ProductFixtures::summary(['content' => ProductFixtures::content(341)] + $summary),
            'ibexa_path' => static fn (): string => self::PATH,
        ];
    }

    public function testTheFullSummaryIsACardWithNamePriceBadgeAndLink(): void
    {
        $html = $this->card(['availability' => 'in', 'price' => '€66.00']);

        self::assertMatchesRegularExpression('#<h3 class="card__title"><a class="card__link" href="' . preg_quote(self::PATH, '#') . '">Luminous Face Cream</a></h3>#', $html);
        self::assertStringContainsString('€66.00', $html);
        self::assertStringContainsString('availability-badge--in', $html);
        self::assertStringContainsString('product.inStock', $html);
        self::assertStringContainsString('card--accent-accent', $html);
        self::assertStringNotContainsString('<s ', $html);
        self::assertStringNotContainsString('product.variantOptions', $html);
    }

    public function testACardHasNoAddToCartUnlessAsked(): void
    {
        self::assertStringNotContainsString('data-helse="add-to-cart"', $this->card(['price' => '€66.00']));
    }

    public function testASavedListCardThatCanGoToTheCartHasAnEnabledAddToCart(): void
    {
        $html = $this->card(['code' => 'CRM437615348', 'price' => '€66.00'], addToCart: true);

        self::assertMatchesRegularExpression('#<button type="button" class="[^"]*\bproduct-card__add-to-cart\b[^"]*" data-helse="add-to-cart" data-code="CRM437615348" data-label-added="cart\.addedToCart" data-label-failed="cart\.addToCartFailed">#', $html);
        self::assertMatchesRegularExpression('#<span data-add-to-cart-label>cart\.addToCart</span><span class="sr-only"> Luminous Face Cream</span>#', $html);
        self::assertStringContainsString('<span class="sr-only" role="status" data-add-to-cart-status></span>', $html);
    }

    public function testACardTheCartRefusesHasADisabledAddToCart(): void
    {
        $html = $this->card(['price' => '€66.00'], addToCart: false);

        self::assertMatchesRegularExpression('#data-helse="add-to-cart"[^>]* disabled>#', $html);
    }

    public function testTheEyebrowShowsTheTypeName(): void
    {
        $html = $this->card(['typeName' => 'Skin care product']);

        self::assertMatchesRegularExpression('#</svg>\s*</span>\s*Skin care product\s*</span>#', $html);
    }

    public function testTheEyebrowFallsBackToTheDefaultWhenTheTypeHasNeitherNameNorLabel(): void
    {
        // The identity translator returns the key, as for a product type with no `producttype.*` entry.
        $html = $this->card();

        self::assertMatchesRegularExpression('#</svg>\s*</span>\s*eyebrow\.productDefault\s*</span>#', $html);
    }

    public function testNeitherPriceNorAvailabilityLeavesNoMeta(): void
    {
        $html = $this->card(['price' => null, 'availability' => null]);

        self::assertStringNotContainsString('product-card__meta', $html);
        self::assertStringNotContainsString('price', str_replace('product-card__', '', $html));
        self::assertStringNotContainsString('availability-badge', $html);
    }

    public function testAnAvailabilityWithoutPriceStillShowsTheBadgeOnly(): void
    {
        $html = $this->card(['price' => null, 'availability' => 'out']);

        self::assertStringContainsString('product-card__meta', $html);
        self::assertStringContainsString('availability-badge--out', $html);
        self::assertStringNotContainsString('product-card__price-row', $html);
    }

    public function testAFromPriceShowsTheOptionsPill(): void
    {
        $html = $this->card(['price' => '£16.00', 'isFromPrice' => true, 'variantCount' => 3]);

        self::assertStringContainsString('product.fromPrice', $html);
        self::assertStringContainsString('product.variantOptions', $html);
    }

    public function testALowStockShowsTheCountLabelAndAWarningDot(): void
    {
        $html = $this->card(['availability' => 'low', 'stock' => 4]);

        self::assertStringContainsString('availability-badge--low', $html);
        self::assertStringContainsString('product.stockLeft', $html);
    }

    public function testADiscountStrikesTheOriginalPriceWithAHiddenLabel(): void
    {
        $html = $this->card(['price' => '£50.00', 'originalPrice' => '£66.00']);

        self::assertMatchesRegularExpression('#<s class="price__original"><span class="sr-only">product\.originalPrice </span>£66\.00</s>#', $html);
    }

    public function testNoImageShowsThePlaceholder(): void
    {
        $html = $this->card(['image' => null]);

        self::assertStringContainsString('product-card__placeholder', $html);
        self::assertStringNotContainsString('<img', $html);
    }

    public function testASummaryWithoutContentHasAPlainTitle(): void
    {
        $html = $this->render(self::CARD, ['summary' => ProductFixtures::summary()]);

        self::assertStringContainsString('<h3 class="card__title">Luminous Face Cream</h3>', $html);
        self::assertStringNotContainsString('<a ', str_replace('<a class="card__link"', '', $html));
    }

    public function testAnExplicitHrefWins(): void
    {
        $html = $this->render(self::CARD, ['summary' => ProductFixtures::summary(), 'href' => '/en/products?variant=X']);

        self::assertStringContainsString('<a class="card__link" href="/en/products?variant=X">', $html);
    }

    public function testVariantsMapToTheCardShell(): void
    {
        self::assertStringContainsString('card card--accent-accent card--lift"', $this->card());
        self::assertStringContainsString('card--wide', $this->card([], [], 'wide'));
        self::assertStringContainsString('card--rail', $this->card([], [], 'rail'));
        $embed = $this->card([], [], 'embed');
        self::assertStringContainsString('product-card--embed', $embed);
        self::assertStringNotContainsString('card--wide', $embed);
    }

    public function testWithoutTheWishListTheSaveControlIsTheSavedListToggle(): void
    {
        $html = $this->card();

        self::assertMatchesRegularExpression('#<button type="button" class="save-toggle save-toggle--card" data-helse="saved-list-toggle" data-code="CRM437615348" aria-pressed="false" aria-label="savedList\.addAria"\s#', $html);
        self::assertStringContainsString('savedList.add', $html);
        self::assertGreaterThan(strpos($html, '</article>'), strpos($html, 'saved-list-toggle'), 'the toggle is a sibling of the card, not inside its link');
    }

    public function testAnAccountWishListGivesTheSaveControlOfTheStockComponent(): void
    {
        $html = $this->card([], ['helse_has_wishlist' => static fn (): bool => true, 'helse_has_account_wishlist' => static fn (): bool => true], 'default', [
            self::SHOPPING_LIST => 'STUB[{{ product_code }}|{{ is_simple ? "simple" : "full" }}]',
        ]);

        self::assertStringContainsString('STUB[CRM437615348|simple]', $html);
        self::assertStringNotContainsString('saved-list-toggle', $html);
    }

    public function testWithTheBundleButNoAccountWishListTheSaveControlIsTheSavedListToggle(): void
    {
        // A signed-out visitor, or a signed-in user without the shopping-list policy: the stock pill would render nothing.
        $html = $this->card([], ['helse_has_wishlist' => static fn (): bool => true, 'helse_has_account_wishlist' => static fn (): bool => false], 'default', [
            self::SHOPPING_LIST => 'STUB[{{ product_code }}]',
        ]);

        self::assertStringContainsString('data-helse="saved-list-toggle" data-code="CRM437615348"', $html);
        self::assertStringNotContainsString('STUB[', $html);
    }

    public function testAWishListControlThatRendersNothingLeavesNoEmptyWrapper(): void
    {
        // The wish list's bare pill renders nothing for a visitor who is not signed in.
        $html = $this->card([], ['helse_has_wishlist' => static fn (): bool => true, 'helse_has_account_wishlist' => static fn (): bool => true], 'default', [
            self::SHOPPING_LIST => '{# nothing for an anonymous visitor #}',
        ]);

        self::assertStringNotContainsString('product-card__save', $html);
        self::assertStringContainsString('card__title', $html);
    }

    public function testWithoutTheStorefrontNothingStorefrontIsReferenced(): void
    {
        $html = $this->card(['availability' => 'low', 'stock' => 4, 'originalPrice' => '£99.00', 'isFromPrice' => true, 'variantCount' => 2]);

        self::assertStringNotContainsString('ibexa-', $html);
        self::assertStringNotContainsString('ibexa_', $html);
    }

    public function testThePriceRendersNothingWithoutAPrice(): void
    {
        $html = $this->render('@ibexadesign/components/product_price.html.twig', ['price' => null, 'original_price' => '£1.00']);

        self::assertSame('', trim($html));
    }

    public function testThePagePriceIsLarger(): void
    {
        $html = $this->render('@ibexadesign/components/product_price.html.twig', ['price' => '£5.00', 'original_price' => null, 'is_from' => false, 'size' => 'page']);

        self::assertStringContainsString('price price--page', $html);
        self::assertStringContainsString('£5.00', $html);
    }

    public function testTheBadgeRendersNothingWithoutAState(): void
    {
        self::assertSame('', trim($this->render('@ibexadesign/components/availability_badge.html.twig', ['state' => null, 'stock' => null])));
        self::assertSame('', trim($this->render('@ibexadesign/components/availability_badge.html.twig', ['state' => 'bogus', 'stock' => null])));
    }

    public function testTheCardViewIsTheProductCard(): void
    {
        $html = $this->render('@ibexadesign/card/product.html.twig', ['content' => ProductFixtures::content(341)], self::productViewFunctions());

        self::assertStringContainsString('product-card product-card--default', $html);
        self::assertStringContainsString('href="' . self::PATH . '"', $html);
    }

    public function testTheCardViewKeepsTheCallersVariant(): void
    {
        $html = $this->render('@ibexadesign/card/product.html.twig', ['content' => ProductFixtures::content(341), 'variant' => 'wide'], self::productViewFunctions());

        self::assertStringContainsString('card--wide', $html);
    }

    public function testTheWidgetViewIsTheRailCard(): void
    {
        $html = $this->render('@ibexadesign/widget/product.html.twig', ['content' => ProductFixtures::content(341)], self::productViewFunctions());

        self::assertStringContainsString('product-card--rail', $html);
        self::assertStringContainsString('card--rail', $html);
    }

    public function testTheEmbedViewIsAProseFreeResponsiveCard(): void
    {
        $html = $this->render('@ibexadesign/embed/product.html.twig', ['content' => ProductFixtures::content(341)], self::productViewFunctions());

        self::assertStringContainsString('<div class="embed not-prose">', $html);
        self::assertStringContainsString('product-card--embed', $html);
    }

    public function testTheLineViewIsAListRow(): void
    {
        $html = $this->render('@ibexadesign/line/product.html.twig', ['content' => ProductFixtures::content(341)], self::productViewFunctions(['availability' => 'in']));

        self::assertStringContainsString('product-row', $html);
        self::assertMatchesRegularExpression('#<a class="product-row__link" href="' . preg_quote(self::PATH, '#') . '">Luminous Face Cream</a>#', $html);
        self::assertStringContainsString('£66.00', $html);
        self::assertStringContainsString('availability-badge--in', $html);
        self::assertStringContainsString('product-row__placeholder', $html);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function views(): iterable
    {
        foreach (['card', 'line', 'widget', 'embed'] as $view) {
            yield $view => [$view];
        }
    }

    /**
     * @dataProvider views
     */
    public function testContentThatIsNotAProductGetsTheGenericView(string $view): void
    {
        $content = FakeContent::create('event', [], ['name' => 'Not a product', 'id' => 7, 'locationId' => 42]);
        $html = $this->render('@ibexadesign/' . $view . '/product.html.twig', ['content' => $content, 'location' => (object)['id' => 42]], self::productViewFunctions());

        self::assertStringContainsString('Not a product', $html);
        self::assertStringNotContainsString('product-card', $html);
        self::assertStringNotContainsString('product-row', $html);
    }

    public function testTheRichTextEmbedIsTheEmbedCard(): void
    {
        $html = $this->render('@ibexadesign/product_catalog/richtext/embed/product.html.twig', [
            'product' => ProductFixtures::product('CRM437615348'),
            'embedParams' => [],
        ], self::productViewFunctions());

        self::assertStringContainsString('<div class="embed not-prose">', $html);
        self::assertStringContainsString('product-card--embed', $html);
    }

    public function testTheInlineEmbedLinksTheProductName(): void
    {
        $product = ProductFixtures::product('CRM437615348', ['name' => 'Luminous Face Cream', 'content' => ProductFixtures::content(341)]);
        $html = $this->render('@ibexadesign/product_catalog/richtext/embed/product_inline.html.twig', ['product' => $product, 'embedParams' => []], self::productViewFunctions());

        self::assertSame('<a class="richtext-product-inline" href="' . self::PATH . '">Luminous Face Cream</a>', trim($html));
    }

    public function testTheInlineEmbedOfAVariantCodeIsLinkedThroughTheSummary(): void
    {
        // A variant carries no content of its own: the link is the summary's, the base product's page.
        $variant = (object)['name' => 'Luminous Face Cream 50 ml', 'code' => 'CRM437615348-50'];
        $html = $this->render('@ibexadesign/product_catalog/richtext/embed/product_inline.html.twig', ['product' => $variant, 'embedParams' => []], self::productViewFunctions());

        self::assertStringContainsString('<a class="richtext-product-inline" href="' . self::PATH . '">', $html);
        self::assertStringNotContainsString('<span', $html);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function silentEmbeds(): iterable
    {
        foreach (['product_denied', 'product_not_found', 'product_inline_denied', 'product_inline_not_found'] as $name) {
            yield $name => [$name];
        }
    }

    /**
     * @dataProvider silentEmbeds
     */
    public function testDeniedAndMissingProductEmbedsRenderNothing(string $name): void
    {
        $html = $this->render('@ibexadesign/product_catalog/richtext/embed/' . $name . '.html.twig', ['productCode' => 'GONE', 'embedParams' => []]);

        self::assertSame('', trim($html));
    }
}
