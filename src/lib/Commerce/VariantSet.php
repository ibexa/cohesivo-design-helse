<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Commerce;

/**
 * The variant selector of a base product: the discriminator name, the options and the one that is selected.
 */
final readonly class VariantSet
{
    /**
     * @param string $name the discriminator attribute name (e.g. "Count")
     * @param list<VariantOption> $options
     * @param VariantOption $selected one of `$options`
     */
    public function __construct(
        public string $name,
        public array $options,
        public VariantOption $selected,
    ) {
    }
}
