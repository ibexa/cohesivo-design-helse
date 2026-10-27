<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Commerce;

use Ibexa\Contracts\Core\Repository\Values\Content\Content;

/**
 * What a product card shows, resolved once in PHP so templates never touch Money objects or availability rules.
 *
 * Every optional part is null when the product does not have it: the card then leaves the price line, the badge or
 * the image out instead of printing an empty element.
 */
final readonly class ProductSummary
{
    /**
     * @param ?string $typeName the product type's name, for {@see ProductTypeLabel}
     * @param ?Content $content the base product's content, for `ibexa_path()`
     * @param ?Content $image the image content behind the product's `image` asset field
     * @param ?string $price formatted in the active currency; for a variant base, the lowest variant price
     * @param ?string $originalPrice formatted, set only when a discount lowers the price
     * @param bool $isFromPrice true when `price` is the lowest of several variant prices ("From £16.00")
     * @param int $variantCount the number of variants when the product shows a variant selector, else 0
     * @param ?string $availability `in`, `low` or `out`; null when the product has no availability (no badge)
     * @param ?int $stock the finite stock, null when infinite or unknown
     */
    public function __construct(
        public string $code,
        public string $name,
        public string $typeIdentifier,
        public ?Content $content = null,
        public ?Content $image = null,
        public ?string $price = null,
        public ?string $originalPrice = null,
        public bool $isFromPrice = false,
        public int $variantCount = 0,
        public ?string $availability = null,
        public ?int $stock = null,
        public ?string $typeName = null,
    ) {
    }
}
