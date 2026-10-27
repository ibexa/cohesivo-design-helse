<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Twig;

use Closure;
use Ibexa\Contracts\ProductCatalog\ProductAvailabilityServiceInterface;
use Ibexa\Contracts\ProductCatalog\Values\ContentAwareProductInterface;
use Ibexa\Contracts\ProductCatalog\Values\Price\PriceEnvelopeInterface;
use Ibexa\Contracts\ProductCatalog\Values\ProductInterface;
use Ibexa\Contracts\ProductCatalog\Values\ProductVariantInterface;
use Ibexa\DesignHelse\Commerce\CartLine;
use Ibexa\DesignHelse\Commerce\CartTotals;
use Money\Money;
use Psr\Log\LoggerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Throwable;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * The cart page's server-side data, so its lines and totals show before the storefront cart script loads, and without
 * JavaScript; the script then replaces them.
 *
 * - `helse_cart_summary(cart)` reads the cart bundle's own cart summary, the object behind the REST cart summary the
 *   cart script reads, into a {@see CartTotals} (the subtotal, the VAT lines and the total; the VAT lines come from a
 *   generator, which a template could not traverse again). Templates format its Money with `ibexa_format_price` and
 *   never add up prices themselves.
 * - `helse_cart_lines(cart, summary)` is what a line shows ({@see CartLine}): code, name, product URL, availability,
 *   image and, from the summary, the unit price, its original price when a discount lowered it, and the subtotal.
 *   The checkout summary step passes its summary's entries instead (no cart).
 *
 * A cart can hold a product that has since been deleted or unpublished: product-catalog gives the entry a lazy product
 * that throws on first use. Nothing here lets that reach a template. Every value a template reads is resolved inside a
 * try: a summary that cannot be built or read gives null (the page then leaves the figures to the script), and a line
 * whose product does not resolve is left out (the script shows the cart's own account of it).
 *
 * Registered only when ibexa/cart is installed (`services_cart.yaml`), which is why the summary factory comes in as a
 * closure and the cart is not typed: this package does not depend on the cart bundle.
 */
final class CartExtension extends AbstractExtension
{
    private const string DISCOUNT_STAMP = 'Ibexa\\Discounts\\Value\\Price\\Stamp\\DiscountStamp';

    /**
     * @param \Closure(object): object $summaryFactory `CartSummaryFactory::createCartSummary()` of the cart bundle
     * @param \Closure(ProductInterface): list<\Ibexa\Contracts\Core\Repository\Values\Content\Content> $images
     *        the product's gallery images ({@see ProductExtension::images()})
     */
    public function __construct(
        private readonly Closure $summaryFactory,
        private readonly ProductAvailabilityServiceInterface $availabilityService,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly Closure $images,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('helse_cart_summary', $this->summary(...)),
            new TwigFunction('helse_cart_lines', $this->lines(...)),
        ];
    }

    public function summary(?object $cart): ?CartTotals
    {
        if ($cart === null) {
            return null;
        }

        try {
            $summary = ($this->summaryFactory)($cart);
            // Prices are lazy: everything the templates read is resolved here, where a failure is caught.
            $entries = $summary->getEntries();
            foreach ($entries as $entry) {
                $entry->getPrice()->getMoney();
                $entry->getSubtotalPrice()->getMoney();
            }
            $vat = [];
            foreach ($summary->getVatCategorySummary() as $category) {
                $vat[] = ['rate' => $category->getVatCategory()->getVatValue(), 'amount' => $category->getSubtotal()->getMoney()];
            }

            return new CartTotals(
                entries: $entries,
                subtotal: $summary->getTotalPrice()?->getMoney(),
                total: $summary->getTotalPriceInclVat()?->getMoney(),
                vat: $vat,
            );
        } catch (Throwable $exception) {
            $this->logger?->warning('Helse: the cart summary could not be built, the cart page leaves it to the cart script.', [
                'exception' => $exception,
            ]);

            return null;
        }
    }

    /**
     * The lines of the summary when there is one, else of the cart (without prices). The summary is the cart page's
     * {@see CartTotals}, or the checkout summary step's entries (`ibexa_checkout_summary_entries(summary)`), which
     * carry their prices too. A line whose product, price or URL does not resolve is left out.
     *
     * @param \Ibexa\DesignHelse\Commerce\CartTotals|iterable<object>|null $summary
     *
     * @return list<CartLine>
     */
    public function lines(?object $cart, CartTotals|iterable|null $summary = null): array
    {
        if ($cart === null && $summary === null) {
            return [];
        }

        try {
            $entries = match (true) {
                $summary instanceof CartTotals => $summary->entries,
                $summary !== null => $summary,
                default => $cart->getEntries(),
            };
        } catch (Throwable $exception) {
            $this->logger?->warning('Helse: the cart entries could not be read.', ['exception' => $exception]);

            return [];
        }

        $lines = [];
        foreach ($entries as $entry) {
            try {
                $lines[] = $this->line($entry, $summary !== null);
            } catch (Throwable $exception) {
                $this->logger?->warning('Helse: a cart line is left out of the cart page, its product does not resolve.', [
                    'exception' => $exception,
                ]);
            }
        }

        return $lines;
    }

    private function line(object $entry, bool $withPrices): CartLine
    {
        /** @var \Ibexa\Contracts\ProductCatalog\Values\ProductInterface $product */
        $product = $entry->getProduct();
        $code = $product->getCode();
        $base = $product instanceof ProductVariantInterface ? $product->getBaseProduct() : $product;
        $url = null;
        if ($base instanceof ContentAwareProductInterface) {
            $url = $this->urlGenerator->generate('ibexa.url.alias', ['contentId' => $base->getContent()->getId()]);
            if ($product !== $base) {
                $url .= '?variant=' . rawurlencode($code);
            }
        }

        $price = $withPrices ? $entry->getPrice() : null;
        $money = $price?->getMoney();

        return new CartLine(
            identifier: $entry->getIdentifier(),
            code: $code,
            name: $product->getName(),
            quantity: $entry->getQuantity(),
            isAvailable: $this->availabilityService->hasAvailability($product)
                && $this->availabilityService->getAvailability($product)->getComputedAvailability(),
            url: $url,
            image: ($this->images)($product)[0] ?? null,
            price: $money,
            subtotal: $withPrices ? $entry->getSubtotalPrice()->getMoney() : null,
            originalPrice: $money !== null ? self::originalPrice($price, $money) : null,
        );
    }

    /**
     * The unit price before a discount lowered it: the original price of the price's last discount stamp (as the stock
     * checkout order summary reads it), when it is higher than the price; null without a discount, or without
     * ibexa/discounts.
     */
    private static function originalPrice(object $price, object $money): ?Money
    {
        if (!$price instanceof PriceEnvelopeInterface || !$money instanceof Money || !class_exists(self::DISCOUNT_STAMP)) {
            return null;
        }
        $original = $price->last(self::DISCOUNT_STAMP)?->getOriginalPrice();

        return $original !== null && $original->isSameCurrency($money) && $original->greaterThan($money) ? $original : null;
    }
}
