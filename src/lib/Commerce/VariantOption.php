<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Commerce;

/**
 * One variant in a {@see VariantSet}: its discriminator value as the label, with its own price and availability.
 */
final readonly class VariantOption
{
    /**
     * @param string $label the formatted discriminator value (e.g. "60")
     * @param ?string $price formatted; null when the variant has no price
     * @param ?string $availability `in`, `low`, `out` or null, as {@see ProductSummary::$availability}
     */
    public function __construct(
        public string $code,
        public string $label,
        public ?string $price = null,
        public ?string $originalPrice = null,
        public ?string $availability = null,
        public ?int $stock = null,
    ) {
    }
}
