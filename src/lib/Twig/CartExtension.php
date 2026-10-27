<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Twig;

use Closure;
use Psr\Log\LoggerInterface;
use Throwable;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * The cart page's server-side figures: `helse_cart_summary(cart)` is the cart bundle's own cart summary, the object
 * behind the REST cart summary the storefront cart script reads (line prices and subtotals, the subtotal, the VAT lines
 * and the total). The cart page prints it, so its lines and totals show before the script loads, and without
 * JavaScript; the script then replaces them. Templates format its Money with `ibexa_format_price` and never add up
 * prices themselves.
 *
 * Registered only when ibexa/cart is installed (`services_cart.yaml`), which is why the summary factory comes in as a
 * closure and the cart is not typed: this package does not depend on the cart bundle. A summary that cannot be built
 * (a product without a price in the cart's currency, a lost product, a line whose unit price does not resolve) gives
 * null: the page then leaves the figures to the script instead of failing.
 */
final class CartExtension extends AbstractExtension
{
    /**
     * @param \Closure(object): object $summaryFactory `CartSummaryFactory::createCartSummary()` of the cart bundle
     */
    public function __construct(
        private readonly Closure $summaryFactory,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('helse_cart_summary', $this->summary(...)),
        ];
    }

    public function summary(?object $cart): ?object
    {
        if ($cart === null) {
            return null;
        }

        try {
            $summary = ($this->summaryFactory)($cart);
            // A line's unit price is a lazy proxy that throws when its product or price is gone: it is resolved here,
            // where that is caught, and not first in a template.
            foreach ($summary->getEntries() as $entry) {
                $entry->getPrice()->getMoney();
            }

            return $summary;
        } catch (Throwable $exception) {
            $this->logger?->warning('Helse: the cart summary could not be built, the cart page leaves it to the cart script.', [
                'exception' => $exception,
            ]);

            return null;
        }
    }
}
