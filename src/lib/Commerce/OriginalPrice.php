<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Commerce;

use Money\Money;

/**
 * The price before a discount lowered it, read the way product-catalog does: from the first discount stamp.
 */
final class OriginalPrice
{
    /** ibexa/discounts' price stamp; read only when that package is installed. */
    public const string DISCOUNT_STAMP = 'Ibexa\\Discounts\\Value\\Price\\Stamp\\DiscountStamp';

    /**
     * The first stamp's original price. With `$current`, null unless it is in the same currency and higher (a stamp
     * that did not lower the price is no discount).
     *
     * @param iterable<object> $stamps the price's discount stamps, in stacking order
     */
    public static function fromStamps(iterable $stamps, ?Money $current = null): ?Money
    {
        foreach ($stamps as $stamp) {
            $original = $stamp->getOriginalPrice();
            if ($current !== null && !($original->isSameCurrency($current) && $original->greaterThan($current))) {
                return null;
            }

            return $original;
        }

        return null;
    }
}
