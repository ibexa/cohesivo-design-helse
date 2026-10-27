<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Commerce;

use Ibexa\Contracts\Core\Repository\Values\Content\Content;

/**
 * One line of the cart page as printed for a visitor without JavaScript (helse_commerce maincart.html.twig), resolved
 * in PHP ({@see \Ibexa\DesignHelse\Twig\CartExtension::lines()}) so the template never touches a product, which can
 * throw when it is gone.
 *
 * The prices are the cart summary's Money objects (the template formats them with `ibexa_format_price`); they are null
 * without a summary, and the line then shows no prices. The checkout summary prints the same lines
 * (helse_commerce checkout/component/order_summary.html.twig).
 */
final readonly class CartLine
{
    /**
     * @param ?string $url the product page: the base product content's URL alias, a variant with `?variant=<code>`
     * @param ?Content $image the first image of the product's gallery
     * @param ?object $price the unit price (Money), net
     * @param ?object $subtotal the line subtotal (Money), net
     * @param ?object $originalPrice the unit price (Money) before a discount lowered it; null without a discount
     */
    public function __construct(
        public string $identifier,
        public string $code,
        public string $name,
        public int $quantity,
        public bool $isAvailable,
        public ?string $url = null,
        public ?Content $image = null,
        public ?object $price = null,
        public ?object $subtotal = null,
        public ?object $originalPrice = null,
    ) {
    }
}
