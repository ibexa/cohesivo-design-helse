<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Commerce;

/**
 * The cart summary as the cart page prints it ({@see \Ibexa\DesignHelse\Twig\CartExtension::summary()}), read once in
 * PHP from the cart bundle's cart summary: its VAT lines come from a generator, which can be traversed only once, and
 * every Money in it is resolved where a failure is caught. The Money objects are formatted by the template with
 * `ibexa_format_price`.
 */
final readonly class CartTotals
{
    /**
     * @param iterable<object> $entries the summary's entries (cart bundle `SummaryEntry`), for {@see CartLine}
     * @param ?object $subtotal the net total (Money)
     * @param ?object $total the total with VAT (Money)
     * @param list<array{rate: ?float, amount: object}> $vat one line per VAT rate, its amount a Money
     */
    public function __construct(
        public iterable $entries,
        public ?object $subtotal,
        public ?object $total,
        public array $vat,
    ) {
    }
}
