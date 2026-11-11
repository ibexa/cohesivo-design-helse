<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Twig;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\ProductCatalog\AssetServiceInterface;
use Ibexa\Contracts\ProductCatalog\Local\LocalProductServiceInterface;
use Ibexa\Contracts\ProductCatalog\PriceResolverInterface;
use Ibexa\Contracts\ProductCatalog\ProductAvailabilityServiceInterface;
use Ibexa\Contracts\ProductCatalog\Values\Asset\AssetInterface;
use Ibexa\Contracts\ProductCatalog\Values\AttributeInterface;
use Ibexa\Contracts\ProductCatalog\Values\Availability\AvailabilityInterface;
use Ibexa\Contracts\ProductCatalog\Values\PriceInterface;
use Ibexa\Contracts\ProductCatalog\Values\Product\ProductQuery;
use Ibexa\Contracts\ProductCatalog\Values\Product\Query\Criterion\ProductType;
use Ibexa\Contracts\ProductCatalog\Values\Product\Query\SortClause\ProductName;
use Ibexa\Contracts\ProductCatalog\Values\ProductInterface;
use Ibexa\Core\Base\Exceptions\NotFoundException;
use Ibexa\Core\Base\Exceptions\UnauthorizedException;
use Ibexa\DesignHelse\Commerce\ProductSummary;
use Ibexa\DesignHelse\Commerce\SpecRow;
use Ibexa\DesignHelse\Commerce\VariantSet;
use Ibexa\DesignHelse\Twig\ProductExtension;
use Ibexa\ProductCatalog\Local\Repository\Attribute\ValueFormatterDispatcherInterface;
use Ibexa\ProductCatalog\Local\Repository\Values\ProductList;
use Ibexa\ProductCatalog\Local\Repository\Values\ProductVariantList;
use Ibexa\ProductCatalog\Money\IntlMoneyFactory;
use Money\Currencies\ISOCurrencies;
use Money\Formatter\IntlMoneyFormatter;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Stringable;
use Twig\TwigFunction;

final class ProductExtensionTest extends TestCase
{
    /** @var array<string, ?PriceInterface> code => price */
    private array $prices = [];

    /** @var array<string, ?AvailabilityInterface> code => availability; a missing code has none */
    private array $availabilities = [];

    /** @var array<string, list<ProductInterface>> base code => variants */
    private array $variants = [];

    /** @var array<string, ProductInterface> code => product, for helse_product('<code>') */
    private array $products = [];

    /** @var array<string, list<AssetInterface>> code => assets */
    private array $assets = [];

    /** @var array<int, Content> id => loadable content; any other id is not found */
    private array $contents = [];

    /** @var list<ProductInterface> what findProducts() returns */
    private array $found = [];

    private ?ProductQuery $lastQuery = null;

    /** @var array<string, int> code => price lookups */
    private array $priceLookups = [];

    /** @var array<string, int> code => availability lookups */
    private array $availabilityLookups = [];

    // Availability (headless lib/availability.ts)

    /**
     * @return iterable<string, array{?AvailabilityInterface, ?string, ?int}>
     */
    public static function availabilityCases(): iterable
    {
        yield 'infinite' => [ProductFixtures::availability(true, null), 'in', null];
        yield 'finite 10 is low' => [ProductFixtures::availability(true, 10), 'low', 10];
        yield 'finite 11 is in' => [ProductFixtures::availability(true, 11), 'in', 11];
        yield 'finite 0 is out' => [ProductFixtures::availability(true, 0), 'out', 0];
        yield 'not available' => [ProductFixtures::availability(false, null), 'out', null];
        yield 'no availability' => [null, null, null];
    }

    /**
     * @dataProvider availabilityCases
     */
    public function testAvailabilityState(?AvailabilityInterface $availability, ?string $state, ?int $stock): void
    {
        $product = ProductFixtures::product('SOAP287859');
        if ($availability !== null) {
            $this->availabilities['SOAP287859'] = $availability;
        }

        $summary = $this->summary($product);

        self::assertSame($state, $summary->availability);
        self::assertSame($stock, $summary->stock);
    }

    // Summary

    public function testSimpleProductSummary(): void
    {
        $content = ProductFixtures::content(400, ['image' => 401]);
        $image = ProductFixtures::content(401);
        $this->contents = [401 => $image];
        $product = ProductFixtures::product('CRM437615348', ['name' => 'Luminous Face Cream', 'content' => $content]);
        $this->prices['CRM437615348'] = ProductFixtures::price('66.00');

        $summary = $this->summary($product);

        self::assertSame('CRM437615348', $summary->code);
        self::assertSame('Luminous Face Cream', $summary->name);
        self::assertSame('skin_care_product', $summary->typeIdentifier);
        self::assertSame($content, $summary->content);
        self::assertSame($image, $summary->image);
        self::assertSame('£66.00', $summary->price);
        self::assertNull($summary->originalPrice);
        self::assertFalse($summary->isFromPrice);
        self::assertSame(0, $summary->variantCount);
    }

    public function testMissingPriceAndImageAreNull(): void
    {
        $summary = $this->summary(ProductFixtures::product('COABEA12', ['content' => ProductFixtures::content(400)]));

        self::assertNull($summary->price);
        self::assertNull($summary->image);
        self::assertNull($summary->availability);
    }

    public function testVariantBaseUsesLowestVariantPriceAndCount(): void
    {
        $base = $this->variantBase('VIT13649130', ['31.00', '16.00', '59.00']);

        $summary = $this->summary($base);

        self::assertTrue($summary->isFromPrice);
        self::assertSame('£16.00', $summary->price);
        self::assertSame(3, $summary->variantCount);
    }

    public function testFromPriceIgnoresVariantWithoutPrice(): void
    {
        $base = $this->variantBase('VIT1987612', ['21.00', null]);

        $summary = $this->summary($base);
        $set = $this->variantSet($base);

        self::assertSame('£21.00', $summary->price);
        self::assertTrue($summary->isFromPrice);
        self::assertNotNull($set);
        self::assertNull($set->options[1]->price);
        self::assertSame('VIT1987612-1', $set->selected->code);
    }

    public function testVariantBaseTakesBestAvailability(): void
    {
        $base = $this->variantBase('VIT1273698', ['10.00', '12.00', '14.00']);
        $this->availabilities = [
            'VIT1273698-1' => ProductFixtures::availability(true, 0),
            'VIT1273698-2' => ProductFixtures::availability(true, 4),
            'VIT1273698-3' => ProductFixtures::availability(false, null),
        ];

        $summary = $this->summary($base);

        self::assertSame('low', $summary->availability);
        self::assertSame(4, $summary->stock);
    }

    public function testVariantSummaryLinksToBaseContent(): void
    {
        $this->variantBase('VIT13649130', ['31.00', '16.00']);
        $variant = $this->variants['VIT13649130'][0];

        $summary = $this->summary($variant);

        self::assertNotNull($summary->content);
        self::assertSame(341, $summary->content->getId());
        self::assertSame('vitamins', $summary->typeIdentifier);
        self::assertSame('£31.00', $summary->price);
        self::assertFalse($summary->isFromPrice);
    }

    public function testDiscountSetsOriginalPrice(): void
    {
        self::defineDiscountStamp();
        $product = ProductFixtures::product('SOAP287859');
        $this->prices['SOAP287859'] = ProductFixtures::price('8.00', 'GBP', '9.50');

        $summary = $this->summary($product);

        self::assertSame('£8.00', $summary->price);
        self::assertSame('£9.50', $summary->originalPrice);
    }

    public function testTheSummaryCarriesTheTypeName(): void
    {
        $product = ProductFixtures::product('V1', ['type' => ProductFixtures::type('vitamins', [], 'Daily vitamins')]);

        self::assertSame('Daily vitamins', $this->summary($product)->typeName);
    }

    public function testTheTypeLabelFunctionIsTheSharedLabel(): void
    {
        $functions = [];
        foreach ($this->extension()->getFunctions() as $function) {
            $functions[$function->getName()] = $function->getCallable();
        }

        self::assertSame('Daily vitamins', $functions['helse_product_type_label'](ProductFixtures::summary(['typeName' => 'Daily vitamins'])));
        self::assertSame('Daily vitamins', $functions['helse_product_type_label'](ProductFixtures::product('V1', ['type' => ProductFixtures::type('vitamins', [], 'Daily vitamins')])));
        self::assertSame('eyebrow.productDefault', $functions['helse_product_type_label'](ProductFixtures::summary(['typeName' => ''])));
    }

    // Variants

    public function testVariantSetSelectsRequestedVariantOfThisProduct(): void
    {
        $base = $this->variantBase('VIT13649130', ['31.00', '16.00', '59.00']);

        $set = $this->variantSet($base, 'VIT13649130-3');

        self::assertNotNull($set);
        self::assertSame('Count', $set->name);
        self::assertSame(['VIT13649130-1', 'VIT13649130-2', 'VIT13649130-3'], array_map(static fn ($o): string => $o->code, $set->options));
        self::assertSame(['formatted:30', 'formatted:60', 'formatted:90'], array_map(static fn ($o): string => $o->label, $set->options));
        self::assertSame('VIT13649130-3', $set->selected->code);
        self::assertSame('£59.00', $set->selected->price);
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function foreignSelections(): iterable
    {
        yield 'another product\'s variant' => ['VIT1273698-1'];
        yield 'garbage' => ['x<script>'];
        yield 'none' => [null];
    }

    /**
     * @dataProvider foreignSelections
     */
    public function testVariantSetFallsBackToLowestPricedVariant(?string $selectedCode): void
    {
        $base = $this->variantBase('VIT13649130', ['31.00', '16.00', '59.00']);

        $set = $this->variantSet($base, $selectedCode);

        self::assertNotNull($set);
        self::assertSame('VIT13649130-2', $set->selected->code);
    }

    public function testLowestPriceTieTakesFirstCode(): void
    {
        $base = $this->variantBase('VIT13649130', ['16.00', '31.00', '16.00']);
        // Listed out of code order: the tie still goes to the lower code.
        $this->variants['VIT13649130'] = array_reverse($this->variants['VIT13649130']);

        self::assertSame('VIT13649130-1', $this->variantSet($base)?->selected->code);
    }

    public function testPricesAndAvailabilitiesAreLookedUpOncePerRequest(): void
    {
        $base = $this->variantBase('VIT13649130', ['31.00', '16.00', '59.00']);
        $extension = $this->extension();

        $extension->summary($base);
        $extension->variants($base);
        $extension->shownMoney($base);

        self::assertSame(['VIT13649130-1' => 1, 'VIT13649130-2' => 1, 'VIT13649130-3' => 1], $this->priceLookups);
        self::assertSame(['VIT13649130-1' => 1, 'VIT13649130-2' => 1, 'VIT13649130-3' => 1], $this->availabilityLookups);

        $this->prices['VIT13649130-2'] = ProductFixtures::price('12.00');
        $extension->reset();

        self::assertSame('£12.00', $extension->summary($base)->price);
        self::assertSame(2, $this->priceLookups['VIT13649130-2']);
    }

    public function testOneVariantGivesNoVariantSet(): void
    {
        $base = $this->variantBase('VIT13649130', ['31.00']);

        self::assertNull($this->variantSet($base));
        self::assertSame(0, $this->summary($base)->variantCount);
        self::assertFalse($this->summary($base)->isFromPrice);
    }

    public function testOnlyVariantIsTheOneABaseWithOneVariantSells(): void
    {
        $base = $this->variantBase('VIT13649130', ['31.00']);

        self::assertSame('VIT13649130-1', $this->extension()->onlyVariant($base)?->getCode());
        self::assertNull($this->extension()->onlyVariant($this->variants['VIT13649130'][0]), 'a variant is sold as itself');
    }

    public function testOnlyVariantIsNullWithTwoVariantsOrNone(): void
    {
        $base = $this->variantBase('VIT13649130', ['31.00', '16.00']);

        self::assertNull($this->extension()->onlyVariant($base));
        self::assertNull($this->extension()->onlyVariant(ProductFixtures::product('SOAP287859')));
    }

    public function testTypeWithoutDiscriminatorGivesNoVariantSet(): void
    {
        self::assertNull($this->variantSet(ProductFixtures::product('SOAP287859')));
    }

    public function testVariantOptionCarriesItsAvailability(): void
    {
        $base = $this->variantBase('VIT13649130', ['31.00', '16.00']);
        $this->availabilities['VIT13649130-2'] = ProductFixtures::availability(true, 7);

        $set = $this->variantSet($base);

        self::assertSame('low', $set?->selected->availability);
        self::assertSame(7, $set?->selected->stock);
        self::assertNull($set?->options[0]->availability);
    }

    // Images

    public function testImagesKeepLoadableVisibleAssetsInOrder(): void
    {
        $product = ProductFixtures::product('VIT13649130', ['content' => ProductFixtures::content(341, ['image' => 500])]);
        $this->assets['VIT13649130'] = [
            ProductFixtures::asset(177),
            ProductFixtures::asset(999),
            ProductFixtures::asset(175),
            ProductFixtures::asset(176),
            ProductFixtures::asset('https://example.test/remote.jpg'),
        ];
        $this->contents = [
            175 => ProductFixtures::content(175),
            176 => ProductFixtures::content(176, ['hidden' => true]),
            177 => ProductFixtures::content(177),
            500 => ProductFixtures::content(500),
        ];

        $images = $this->call('helse_product_images', $product);

        self::assertSame([177, 175], array_map(static fn (Content $c): int => $c->getId(), $images));
    }

    public function testImagesDropAssetOfDeletedContent(): void
    {
        $product = ProductFixtures::product('VIT1', ['content' => ProductFixtures::content(341)]);
        $this->assets['VIT1'] = [ProductFixtures::asset(999)];

        self::assertSame([], $this->call('helse_product_images', $product));
    }

    public function testImagesFallBackToImageField(): void
    {
        $product = ProductFixtures::product('SOAP287859', ['content' => ProductFixtures::content(300, ['image' => 140])]);
        $this->contents = [140 => ProductFixtures::content(140)];

        self::assertSame([$this->contents[140]], $this->call('helse_product_images', $product));
    }

    public function testImagesSkipTrashedImageFieldTarget(): void
    {
        $product = ProductFixtures::product('SOAP287859', ['content' => ProductFixtures::content(300, ['image' => 140])]);
        $this->contents = [140 => ProductFixtures::content(140, ['status' => ContentInfo::STATUS_TRASHED])];

        self::assertSame([], $this->call('helse_product_images', $product));
        self::assertNull($this->summary($product)->image);
    }

    public function testNoAssetsAndNoImageFieldGivesNoImages(): void
    {
        $product = ProductFixtures::product('SOAP287859', ['content' => ProductFixtures::content(300)]);

        self::assertSame([], $this->call('helse_product_images', $product));
    }

    // helse_product()

    public function testProductByUnknownCodeIsNull(): void
    {
        self::assertNull($this->call('helse_product', 'NOPE'));
    }

    public function testProductByForbiddenCodeIsNull(): void
    {
        $service = $this->createMock(LocalProductServiceInterface::class);
        $service->method('getProduct')->willThrowException(new UnauthorizedException('product', 'view'));

        self::assertNull($this->call('helse_product', 'SECRET', $this->extension($service)));
    }

    public function testProductFromCodeProductContentAndNull(): void
    {
        $product = ProductFixtures::product('SOAP287859');
        $this->products['SOAP287859'] = $product;
        $content = ProductFixtures::content(300);
        $fromContent = ProductFixtures::product('CRM437615348');
        $service = $this->productService();
        $service->method('isProduct')->willReturnCallback(static fn (Content $c): bool => $c === $content);
        $service->method('getProductFromContent')->willReturn($fromContent);
        $extension = $this->extension($service);

        self::assertSame($product, $this->call('helse_product', 'SOAP287859', $extension));
        self::assertSame($product, $this->call('helse_product', $product, $extension));
        self::assertSame($fromContent, $this->call('helse_product', $content, $extension));
        self::assertNull($this->call('helse_product', ProductFixtures::content(301), $extension));
        self::assertNull($this->call('helse_product', null, $extension));
        self::assertNull($this->call('helse_product', '', $extension));
    }

    // Spec rows

    public function testSpecRowsFollowDefinitionOrderAndKinds(): void
    {
        $type = ProductFixtures::type('coaching', [
            'duration_hours' => ['name' => 'Duration', 'type' => 'integer'],
            'online' => ['name' => 'Online', 'type' => 'checkbox'],
            'individual_coaching' => ['name' => 'Individual', 'type' => 'checkbox'],
            'notes' => ['name' => 'Notes', 'type' => 'selection'],
            'flavor' => ['name' => 'Flavor', 'type' => 'selection'],
        ]);
        // Attributes given out of definition order; `flavor` is not set at all.
        $product = ProductFixtures::product('COABEA12', ['type' => $type, 'attributes' => [
            'notes' => 'Weekly',
            'online' => true,
            'individual_coaching' => false,
            'duration_hours' => 12,
        ]]);

        $rows = $this->call('helse_product_spec_rows', $product);

        self::assertEquals([
            new SpecRow('Duration', SpecRow::KIND_NUMBER, 'formatted:12'),
            new SpecRow('Online', SpecRow::KIND_BOOL, '1'),
            new SpecRow('Individual', SpecRow::KIND_BOOL, '0'),
            new SpecRow('Notes', SpecRow::KIND_TEXT, 'formatted:Weekly'),
            new SpecRow('Flavor', SpecRow::KIND_EMPTY, null),
        ], $rows);
    }

    public function testSpecRowWithNullValueIsEmpty(): void
    {
        $type = ProductFixtures::type('vitamins', ['flavor' => ['name' => 'Flavor']]);
        $product = ProductFixtures::product('VIT1', ['type' => $type, 'attributes' => ['flavor' => null]]);

        self::assertEquals([new SpecRow('Flavor', SpecRow::KIND_EMPTY, null)], $this->call('helse_product_spec_rows', $product));
    }

    // Related products

    public function testRelatedProductsExcludeSelfAndCapAtLimit(): void
    {
        $product = ProductFixtures::product('CRM2');
        $this->found = [
            ProductFixtures::product('CRM1', ['name' => 'A']),
            ProductFixtures::product('CRM2', ['name' => 'B']),
            ProductFixtures::product('CRM3', ['name' => 'C']),
            ProductFixtures::product('CRM4', ['name' => 'D']),
        ];

        $related = $this->call('helse_related_products', $product, null, 2);

        self::assertSame(['CRM1', 'CRM3'], array_map(static fn (ProductSummary $s): string => $s->code, $related));
        self::assertNotNull($this->lastQuery);
        self::assertSame(ProductQuery::SORT_ASC, $this->lastQuery->getSortClauses()[0]->getDirection());
        self::assertInstanceOf(ProductName::class, $this->lastQuery->getSortClauses()[0]);
        $filter = $this->lastQuery->getFilter();
        self::assertInstanceOf(ProductType::class, $filter);
        self::assertSame(['skin_care_product'], $filter->getTypes());
    }

    public function testRelatedProductsWithZeroLimitAreEmpty(): void
    {
        $this->found = [ProductFixtures::product('CRM1')];

        self::assertSame([], $this->call('helse_related_products', ProductFixtures::product('CRM2'), null, 0));
    }

    /**
     * The product page drops the related band quietly, so the warning is what tells an editor why it is gone.
     */
    public function testAFailedRelatedSearchGivesNoProductsAndIsLogged(): void
    {
        $service = $this->createMock(LocalProductServiceInterface::class);
        $service->method('findProducts')->willThrowException(new RuntimeException('index down'));
        $logger = new class() extends AbstractLogger {
            /** @var list<array{string, array<string, mixed>}> */
            public array $records = [];

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->records[] = [(string)$level, $context];
            }
        };

        $related = $this->call('helse_related_products', ProductFixtures::product('CRM2'), $this->extension($service, $logger), 4);

        self::assertSame([], $related);
        self::assertCount(1, $logger->records);
        self::assertSame('warning', $logger->records[0][0]);
        self::assertSame('CRM2', $logger->records[0][1]['code']);
    }

    // Helpers

    /**
     * A base product of the `vitamins` type with one variant per price (null: no price), codes `<code>-1`, `-2`, ...
     * and counts 30, 60, 90, ...
     *
     * @param list<?string> $prices
     */
    private function variantBase(string $code, array $prices): ProductInterface
    {
        $type = ProductFixtures::type('vitamins', [
            'purpose' => ['name' => 'Purpose'],
            'count' => ['name' => 'Count', 'type' => 'integer', 'discriminator' => true],
        ]);
        $base = ProductFixtures::product($code, ['type' => $type, 'content' => ProductFixtures::content(341), 'name' => '40 Plus']);
        $this->prices[$code] = ProductFixtures::price('99.00');
        $this->variants[$code] = [];
        foreach ($prices as $i => $price) {
            $variantCode = $code . '-' . ($i + 1);
            $this->variants[$code][] = ProductFixtures::product($variantCode, ['base' => $base, 'attributes' => ['count' => 30 * ($i + 1)]]);
            $this->prices[$variantCode] = $price === null ? null : ProductFixtures::price($price);
        }

        return $base;
    }

    private function summary(ProductInterface $product): ProductSummary
    {
        return $this->call('helse_product_summary', $product);
    }

    private function variantSet(ProductInterface $product, ?string $selectedCode = null): ?VariantSet
    {
        return $this->call('helse_product_variants', $product, null, $selectedCode);
    }

    private function call(string $function, mixed $subject, ?ProductExtension $extension = null, mixed ...$args): mixed
    {
        $functions = [];
        foreach (($extension ?? $this->extension())->getFunctions() as $twigFunction) {
            self::assertInstanceOf(TwigFunction::class, $twigFunction);
            $functions[$twigFunction->getName()] = $twigFunction->getCallable();
        }
        self::assertArrayHasKey($function, $functions);

        return ($functions[$function])($subject, ...$args);
    }

    /**
     * @return \Ibexa\Contracts\ProductCatalog\Local\LocalProductServiceInterface&\PHPUnit\Framework\MockObject\MockObject
     */
    private function productService(): LocalProductServiceInterface
    {
        $service = $this->createMock(LocalProductServiceInterface::class);
        $service->method('getProduct')->willReturnCallback(function (string $code): ProductInterface {
            return $this->products[$code] ?? throw new NotFoundException('product', $code);
        });
        $service->method('findProductVariants')->willReturnCallback(function (ProductInterface $product): ProductVariantList {
            $variants = $this->variants[$product->getCode()] ?? [];

            return new ProductVariantList($variants, count($variants));
        });
        $service->method('findProducts')->willReturnCallback(function (ProductQuery $query): ProductList {
            $this->lastQuery = $query;
            $found = array_slice($this->found, $query->getOffset(), $query->getLimit());

            return new ProductList($found, count($this->found));
        });

        return $service;
    }

    private function extension(?LocalProductServiceInterface $productService = null, ?LoggerInterface $logger = null): ProductExtension
    {
        $prices = $this->createMock(PriceResolverInterface::class);
        $prices->method('resolvePrice')->willReturnCallback(function (ProductInterface $p): ?PriceInterface {
            $this->priceLookups[$p->getCode()] = ($this->priceLookups[$p->getCode()] ?? 0) + 1;

            return $this->prices[$p->getCode()] ?? null;
        });

        $availability = $this->createMock(ProductAvailabilityServiceInterface::class);
        $availability->method('hasAvailability')->willReturnCallback(function (ProductInterface $p): bool {
            $this->availabilityLookups[$p->getCode()] = ($this->availabilityLookups[$p->getCode()] ?? 0) + 1;

            return isset($this->availabilities[$p->getCode()]);
        });
        $availability->method('getAvailability')->willReturnCallback(
            fn (ProductInterface $p): AvailabilityInterface => $this->availabilities[$p->getCode()] ?? throw new NotFoundException('availability', $p->getCode())
        );

        $assets = $this->createMock(AssetServiceInterface::class);
        $assets->method('findAssets')->willReturnCallback(fn (ProductInterface $p) => ProductFixtures::assets($this->assets[$p->getCode()] ?? []));

        $contentService = $this->createMock(ContentService::class);
        $contentService->method('loadContent')->willReturnCallback(
            fn (int $id): Content => $this->contents[$id] ?? throw new NotFoundException('content', $id)
        );

        $formatter = $this->createMock(ValueFormatterDispatcherInterface::class);
        $formatter->method('formatValue')->willReturnCallback(static function (AttributeInterface $attribute): ?string {
            $value = $attribute->getValue();

            return $value === null ? null : 'formatted:' . (is_bool($value) ? ($value ? 'yes' : 'no') : (string) $value);
        });

        $moneyFactory = $this->createMock(IntlMoneyFactory::class);
        $moneyFactory->method('getMoneyFormatter')->willReturn(
            new IntlMoneyFormatter(new \NumberFormatter('en_GB', \NumberFormatter::CURRENCY), new ISOCurrencies())
        );

        return new ProductExtension(
            $productService ?? $this->productService(),
            $prices,
            $availability,
            $assets,
            $contentService,
            $formatter,
            $moneyFactory,
            new \Symfony\Component\Translation\IdentityTranslator(),
            $logger,
        );
    }

    /**
     * ibexa/discounts is not installed here; the extension reads the stamp only when its class exists.
     */
    private static function defineDiscountStamp(): void
    {
        if (!class_exists(ProductFixtures::DISCOUNT_STAMP)) {
            class_alias(DiscountStampStub::class, ProductFixtures::DISCOUNT_STAMP);
        }
    }
}

/**
 * Stands in for `Ibexa\Discounts\Value\Price\Stamp\DiscountStamp` so `class_exists()` is true in the test.
 *
 * @internal
 */
final class DiscountStampStub
{
}
