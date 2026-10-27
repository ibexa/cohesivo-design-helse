<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Commerce;

use Ibexa\DesignHelse\Commerce\OriginalPrice;
use Money\Money;
use PHPUnit\Framework\TestCase;

final class OriginalPriceTest extends TestCase
{
    private static function stamp(int $original): object
    {
        return new class(Money::GBP($original)) {
            public function __construct(private readonly Money $original)
            {
            }

            public function getOriginalPrice(): Money
            {
                return $this->original;
            }
        };
    }

    public function testTwoStackedStampsGiveTheFirstOriginal(): void
    {
        $original = OriginalPrice::fromStamps([self::stamp(1250), self::stamp(1100)]);

        self::assertSame('1250', $original?->getAmount());
    }

    public function testNoStampsGiveNull(): void
    {
        self::assertNull(OriginalPrice::fromStamps([]));
    }

    public function testAnOriginalThatIsNotHigherThanTheCurrentPriceIsNoDiscount(): void
    {
        self::assertNull(OriginalPrice::fromStamps([self::stamp(1000)], Money::GBP(1000)));
        self::assertNull(OriginalPrice::fromStamps([self::stamp(1000)], Money::EUR(900)));
        self::assertSame('1250', OriginalPrice::fromStamps([self::stamp(1250)], Money::GBP(1000))?->getAmount());
    }
}
