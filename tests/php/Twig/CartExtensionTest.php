<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Twig;

use Ibexa\DesignHelse\Twig\CartExtension;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;

final class CartExtensionTest extends TestCase
{
    /**
     * A summary double whose lines' unit prices resolve, or throw.
     */
    private static function summary(bool $pricesResolve = true): object
    {
        $price = new class($pricesResolve) {
            public function __construct(private readonly bool $resolves)
            {
            }

            public function getMoney(): object
            {
                return $this->resolves ? (object)['amount' => '1000'] : throw new RuntimeException('product gone');
            }
        };
        $entry = new class($price) {
            public function __construct(private readonly object $price)
            {
            }

            public function getPrice(): object
            {
                return $this->price;
            }
        };

        return new class([$entry]) {
            /** @param list<object> $entries */
            public function __construct(private readonly array $entries)
            {
            }

            /** @return list<object> */
            public function getEntries(): array
            {
                return $this->entries;
            }
        };
    }

    public function testTheSummaryIsTheFactorysSummaryOfTheCart(): void
    {
        $cart = (object)['identifier' => 'c1'];
        $summary = self::summary();
        $seen = null;
        $extension = new CartExtension(static function (object $given) use ($summary, &$seen): object {
            $seen = $given;

            return $summary;
        });

        self::assertSame($summary, $extension->summary($cart));
        self::assertSame($cart, $seen);
    }

    public function testNoCartHasNoSummary(): void
    {
        $extension = new CartExtension(static fn (object $cart): object => self::fail('the factory must not run'));

        self::assertNull($extension->summary(null));
    }

    public function testASummaryThatCannotBeBuiltIsNullAndLogged(): void
    {
        $logger = new class() extends AbstractLogger {
            /** @var list<string> */
            public array $levels = [];

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->levels[] = (string)$level;
            }
        };
        $extension = new CartExtension(static fn (object $cart): object => throw new RuntimeException('no price'), $logger);

        self::assertNull($extension->summary((object)[]));
        self::assertSame(['warning'], $logger->levels);
    }

    public function testASummaryWithALineWhosePriceDoesNotResolveIsNull(): void
    {
        $extension = new CartExtension(static fn (object $cart): object => self::summary(false));

        self::assertNull($extension->summary((object)[]));
    }

    public function testItRegistersTheFunction(): void
    {
        $names = array_map(static fn ($function): string => $function->getName(), (new CartExtension(static fn (object $c): object => $c))->getFunctions());

        self::assertSame(['helse_cart_summary'], $names);
    }
}
