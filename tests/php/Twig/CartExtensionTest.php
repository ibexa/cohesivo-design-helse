<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Twig;

use Ibexa\Contracts\ProductCatalog\Values\Price\PriceEnvelopeInterface;
use Ibexa\Contracts\ProductCatalog\Values\Price\PriceStampInterface;
use Ibexa\DesignHelse\Commerce\CartLine;
use Ibexa\DesignHelse\Commerce\CartTotals;
use Money\Money;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;

final class CartExtensionTest extends TestCase
{
    use CartDoubles;

    private static function logger(): AbstractLogger
    {
        return new class() extends AbstractLogger {
            /** @var list<string> */
            public array $levels = [];

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->levels[] = (string)$level;
            }
        };
    }

    /**
     * A price envelope as product-catalog's: its money, and a discount stamp holding the price before the discount.
     */
    private static function envelope(string $amount, string $originalAmount): PriceEnvelopeInterface
    {
        $money = Money::GBP((int)round((float)$amount * 100));
        $original = Money::GBP((int)round((float)$originalAmount * 100));
        $envelope = new class($money) implements PriceEnvelopeInterface {
            /** @var list<PriceStampInterface> */
            public array $stamps = [];

            public function __construct(private readonly Money $money)
            {
            }

            public function getMoney(): Money
            {
                return $this->money;
            }

            public function with(PriceStampInterface ...$stamps): PriceEnvelopeInterface
            {
                $copy = clone $this;
                $copy->stamps = [...$this->stamps, ...$stamps];

                return $copy;
            }

            public function withoutAll(string $stampFqcn): PriceEnvelopeInterface
            {
                return $this;
            }

            public function withoutStampsOfType(string $type): PriceEnvelopeInterface
            {
                return $this;
            }

            public function all(?string $stampFqcn = null): array
            {
                return $this->stamps;
            }

            public function last(string $stampFqcn): ?PriceStampInterface
            {
                return $this->stamps === [] ? null : $this->stamps[array_key_last($this->stamps)];
            }
        };

        return $envelope->with(new class($original, $money) implements PriceStampInterface {
            public function __construct(private readonly Money $original, private readonly Money $new)
            {
            }

            public function getOriginalPrice(): Money
            {
                return $this->original;
            }

            public function getNewPrice(): Money
            {
                return $this->new;
            }
        });
    }

    /**
     * ibexa/discounts is not installed here; the extension reads the stamp only when its class exists.
     */
    private static function defineDiscountStamp(): void
    {
        if (!class_exists(ProductFixtures::DISCOUNT_STAMP)) {
            class_alias(CartDiscountStampStub::class, ProductFixtures::DISCOUNT_STAMP);
        }
    }

    private static function throws(): \Closure
    {
        return static fn (): never => throw new RuntimeException('gone');
    }

    public function testTheTotalsAreReadFromTheFactorysSummaryOfTheCart(): void
    {
        [$cart, $summary] = $this->cartWith([['SOAP1', 'Cream', 2]]);
        $seen = null;
        $extension = $this->cartExtension(static function (object $given) use ($summary, &$seen): object {
            $seen = $given;

            return $summary;
        });

        $totals = $extension->summary($cart);

        self::assertInstanceOf(CartTotals::class, $totals);
        self::assertSame($cart, $seen);
        self::assertSame($summary->entries, $totals->entries);
        self::assertSame('€40.00', $totals->subtotal->formatted);
        self::assertSame('€49.20', $totals->total->formatted);
        self::assertSame(23.0, $totals->vat[0]['rate']);
        self::assertSame('€9.20', $totals->vat[0]['amount']->formatted);
    }

    public function testTheVatLinesSurviveTheirGeneratorBeingReadOnce(): void
    {
        [$cart, $summary] = $this->cartWith([['SOAP1', 'Cream', 2]]);
        $totals = $this->cartExtension(static fn (object $c): object => $summary)->summary($cart);

        self::assertCount(1, $totals->vat);
        self::assertCount(1, $totals->vat, 'a list, not the spent generator');
    }

    public function testNoCartHasNoSummary(): void
    {
        self::assertNull($this->cartExtension(static fn (object $cart): object => self::fail('the factory must not run'))->summary(null));
    }

    public function testASummaryThatCannotBeBuiltIsNullAndLogged(): void
    {
        $logger = self::logger();
        $extension = $this->cartExtension(static fn (object $cart): object => throw new RuntimeException('no price'), [], $logger);

        self::assertNull($extension->summary((object)[]));
        self::assertSame(['warning'], $logger->levels);
    }

    /**
     * @return iterable<string, array{callable(CartValue): void}>
     */
    public static function unreadableSummaries(): iterable
    {
        yield 'a line unit price' => [static function (CartValue $summary): void { $summary->entries[0]->price = self::throws(); }];
        yield 'a line subtotal' => [static function (CartValue $summary): void { $summary->entries[0]->subtotalPrice = self::throws(); }];
        yield 'the subtotal' => [static function (CartValue $summary): void { $summary->totalPrice = new CartValue(['money' => self::throws()]); }];
        yield 'the total' => [static function (CartValue $summary): void { $summary->totalPriceInclVat = new CartValue(['money' => self::throws()]); }];
        yield 'a VAT subtotal' => [static function (CartValue $summary): void {
            $summary->vatCategorySummary = self::generatorOf([new CartValue(['subtotal' => new CartValue(['money' => self::throws()]), 'vatCategory' => new CartValue(['vatValue' => 23.0])])]);
        }];
    }

    /**
     * @dataProvider unreadableSummaries
     *
     * @param callable(CartValue): void $break
     */
    public function testASummaryWithAValueThatDoesNotResolveIsNull(callable $break): void
    {
        [$cart, $summary] = $this->cartWith([['SOAP1', 'Cream', 2]]);
        $break($summary);

        self::assertNull($this->cartExtension(static fn (object $c): object => $summary)->summary($cart));
    }

    public function testLinesFromTheSummaryCarryTheirPricesUrlAndAvailability(): void
    {
        [$cart, $summary] = $this->cartWith([['SOAP1', 'Cream', 2], ['VIT2', 'Vitamins', 1]]);
        $extension = $this->cartExtension(static fn (object $c): object => $summary, ['VIT2']);
        $lines = $extension->lines($cart, $extension->summary($cart));

        self::assertCount(2, $lines);
        self::assertInstanceOf(CartLine::class, $lines[0]);
        self::assertSame(['entry-0', 'SOAP1', 'Cream', 2, true, '/location/100'], [$lines[0]->identifier, $lines[0]->code, $lines[0]->name, $lines[0]->quantity, $lines[0]->isAvailable, $lines[0]->url]);
        self::assertSame('€10.00', $lines[0]->price->formatted);
        self::assertSame('€20.00', $lines[0]->subtotal->formatted);
        self::assertFalse($lines[1]->isAvailable);
        self::assertNull($lines[0]->image);
    }

    public function testLinesFromTheCartHaveNoPrices(): void
    {
        [$cart] = $this->cartWith([['SOAP1', 'Cream', 2]]);
        $lines = $this->cartExtension(static fn (object $c): object => $c)->lines($cart);

        self::assertCount(1, $lines);
        self::assertNull($lines[0]->price);
        self::assertNull($lines[0]->subtotal);
    }

    public function testAVariantLinksToItsBaseProductWithTheVariantSelected(): void
    {
        [$cart] = $this->cartWith([['SOAP1', 'Cream', 1]]);
        $cart->entries[0]->product = $this->variant('VIT 1/2', 'Vitamins 60', 200);
        $lines = $this->cartExtension(static fn (object $c): object => $c)->lines($cart);

        self::assertSame('/location/200?variant=VIT%201%2F2', $lines[0]->url);
    }

    public function testALineWhoseProductIsGoneIsLeftOutAndLogged(): void
    {
        [$cart, $summary] = $this->cartWith([['SOAP1', 'Cream', 2]]);
        $cart->entries[] = self::goneEntry('entry-gone');
        $logger = self::logger();
        $extension = $this->cartExtension(static fn (object $c): object => $summary, [], $logger);

        $lines = $extension->lines($cart);

        self::assertSame(['SOAP1'], array_map(static fn (CartLine $line): string => $line->code, $lines));
        self::assertSame(['warning'], $logger->levels);
    }

    public function testASummaryHoldingAProductThatIsGoneIsNullAndItsCartLinesSkipIt(): void
    {
        [$cart, $summary] = $this->cartWith([['SOAP1', 'Cream', 2]]);
        $cart->entries[] = self::goneEntry('entry-gone');
        $summary->entries[] = self::goneEntry('entry-gone');
        $extension = $this->cartExtension(static fn (object $c): object => $summary);

        $resolved = $extension->summary($cart);

        self::assertNull($resolved);
        self::assertCount(1, $extension->lines($cart, $resolved));
    }

    public function testLinesFromCheckoutSummaryEntriesCarryTheirPricesAndSkipAProductThatIsGone(): void
    {
        // The checkout summary step hands its entries over as a list (ibexa_checkout_summary_entries), with no cart.
        [, $summary] = $this->cartWith([['SOAP1', 'Cream', 2]]);
        $entries = [...$summary->entries, self::goneEntry('entry-gone')];
        $logger = self::logger();

        $lines = $this->cartExtension(static fn (object $c): object => $c, [], $logger)->lines(null, $entries);

        self::assertSame(['SOAP1'], array_map(static fn (CartLine $line): string => $line->code, $lines));
        self::assertSame('€10.00', $lines[0]->price->formatted);
        self::assertSame('€20.00', $lines[0]->subtotal->formatted);
        self::assertNull($lines[0]->originalPrice);
        self::assertSame(['warning'], $logger->levels);
    }

    public function testADiscountedLineKeepsItsOriginalUnitPrice(): void
    {
        self::defineDiscountStamp();
        [, $summary] = $this->cartWith([['SOAP1', 'Cream', 1], ['SOAP2', 'Soap', 1]]);
        $summary->entries[0]->price = self::envelope('10.00', '12.50');
        // A stamp that did not lower the price is no discount.
        $summary->entries[1]->price = self::envelope('10.00', '10.00');

        $lines = $this->cartExtension(static fn (object $c): object => $c)->lines(null, $summary->entries);

        self::assertSame('1250', $lines[0]->originalPrice->getAmount());
        self::assertSame('1000', $lines[0]->price->getAmount());
        self::assertNull($lines[1]->originalPrice);
    }

    public function testStackedDiscountsKeepTheFirstOriginalUnitPrice(): void
    {
        self::defineDiscountStamp();
        [, $summary] = $this->cartWith([['SOAP1', 'Cream', 1]]);
        $second = new class() implements PriceStampInterface {
            public function getOriginalPrice(): Money
            {
                return Money::GBP(1100);
            }

            public function getNewPrice(): Money
            {
                return Money::GBP(1000);
            }
        };
        $summary->entries[0]->price = self::envelope('10.00', '12.50')->with($second);

        $lines = $this->cartExtension(static fn (object $c): object => $c)->lines(null, $summary->entries);

        self::assertSame('1250', $lines[0]->originalPrice->getAmount());
    }

    public function testNoCartHasNoLines(): void
    {
        self::assertSame([], $this->cartExtension(static fn (object $c): object => $c)->lines(null));
    }

    public function testItRegistersTheFunctions(): void
    {
        $names = array_map(static fn ($function): string => $function->getName(), $this->cartExtension(static fn (object $c): object => $c)->getFunctions());

        self::assertSame(['helse_cart_summary', 'helse_cart_lines'], $names);
    }
}

/**
 * Stands in for `Ibexa\Discounts\Value\Price\Stamp\DiscountStamp` so `class_exists()` is true in the test.
 *
 * @internal
 */
final class CartDiscountStampStub
{
}
