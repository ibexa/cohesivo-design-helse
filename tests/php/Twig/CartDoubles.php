<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Twig;

use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\ProductCatalog\ProductAvailabilityServiceInterface;
use Ibexa\Contracts\ProductCatalog\Values\Availability\AvailabilityInterface;
use Ibexa\Contracts\ProductCatalog\Values\ContentAwareProductInterface;
use Ibexa\Contracts\ProductCatalog\Values\ProductInterface;
use Ibexa\Contracts\ProductCatalog\Values\ProductVariantInterface;
use Ibexa\DesignHelse\Twig\CartExtension;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Doubles of the cart bundle's cart, entries and summary ({@see CartValue}) and of product-catalog products, and a real
 * {@see CartExtension} over them: the URL generator gives `/location/<contentId>`, a product is available unless its
 * code is in `$unavailable`, and products have no images.
 */
trait CartDoubles
{
    protected static function money(string $formatted): CartValue
    {
        return new CartValue(['money' => (object)['formatted' => $formatted]]);
    }

    /**
     * @param list<object> $items
     *
     * @return \Generator<object>
     */
    protected static function generatorOf(array $items): \Generator
    {
        yield from $items;
    }

    protected function product(string $code, string $name, int $contentId = 100): ContentAwareProductInterface
    {
        $content = $this->createMock(Content::class);
        $content->method('getId')->willReturn($contentId);
        $product = $this->createMock(ContentAwareProductInterface::class);
        $product->method('getCode')->willReturn($code);
        $product->method('getName')->willReturn($name);
        $product->method('getContent')->willReturn($content);

        return $product;
    }

    protected function variant(string $code, string $name, int $baseContentId): ProductVariantInterface
    {
        $variant = $this->createMock(ProductVariantInterface::class);
        $variant->method('getCode')->willReturn($code);
        $variant->method('getName')->willReturn($name);
        $variant->method('isVariant')->willReturn(true);
        $variant->method('getBaseProduct')->willReturn($this->product('BASE', 'Base', $baseContentId));

        return $variant;
    }

    /**
     * A cart entry whose product was deleted or unpublished: product-catalog's lazy product throws on first use.
     */
    protected static function goneEntry(string $identifier): CartValue
    {
        return new CartValue([
            'identifier' => $identifier,
            'quantity' => 1,
            'product' => static fn (): never => throw new RuntimeException('Could not find Product with code "GONE"'),
            'price' => static fn (): never => throw new RuntimeException('Could not find Product with code "GONE"'),
            'subtotalPrice' => self::money('€0.00'),
        ]);
    }

    /**
     * @param list<array{string, string, int}> $items code, name, quantity
     *
     * @return array{CartValue, CartValue} the cart and its summary
     */
    protected function cartWith(array $items): array
    {
        $cartEntries = [];
        $summaryEntries = [];
        foreach ($items as $i => [$code, $name, $quantity]) {
            $entry = new CartValue(['identifier' => 'entry-' . $i, 'quantity' => $quantity, 'product' => $this->product($code, $name)]);
            $cartEntries[] = $entry;
            $summaryEntries[] = new CartValue([
                'identifier' => $entry->identifier,
                'quantity' => $quantity,
                'product' => $entry->product,
                'price' => self::money('€1' . $i . '.00'),
                'subtotalPrice' => self::money('€2' . $i . '.00'),
            ]);
        }

        $cart = new CartValue(['identifier' => 'cart-1', 'entries' => $cartEntries]);
        $summary = new CartValue([
            'entries' => $summaryEntries,
            'totalPrice' => self::money('€40.00'),
            'totalPriceInclVat' => self::money('€49.20'),
            // A generator, as in the cart bundle (VatCategorySummaryCalculator): it can be traversed once only.
            'vatCategorySummary' => self::generatorOf($items !== [] ? [new CartValue(['subtotal' => self::money('€9.20'), 'vatCategory' => new CartValue(['vatValue' => 23.0])])] : []),
        ]);

        return [$cart, $summary];
    }

    /**
     * @param \Closure(object): object $summaryFactory
     * @param list<string> $unavailable product codes that are out of stock
     */
    protected function cartExtension(\Closure $summaryFactory, array $unavailable = [], ?LoggerInterface $logger = null): CartExtension
    {
        $availabilityService = $this->createMock(ProductAvailabilityServiceInterface::class);
        $availabilityService->method('hasAvailability')->willReturn(true);
        $availabilityService->method('getAvailability')->willReturnCallback(function (ProductInterface $product) use ($unavailable): AvailabilityInterface {
            $availability = $this->createMock(AvailabilityInterface::class);
            $availability->method('getComputedAvailability')->willReturn(!in_array($product->getCode(), $unavailable, true));

            return $availability;
        });
        $urlGenerator = $this->createMock(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturnCallback(static fn (string $route, array $parameters): string => '/location/' . $parameters['contentId']);

        return new CartExtension($summaryFactory, $availabilityService, $urlGenerator, static fn (ProductInterface $product): array => [], $logger);
    }
}
