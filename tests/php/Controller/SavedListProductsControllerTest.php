<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Controller;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\ProductCatalog\AssetServiceInterface;
use Ibexa\Contracts\ProductCatalog\Local\LocalProductServiceInterface;
use Ibexa\Contracts\ProductCatalog\PriceResolverInterface;
use Ibexa\Contracts\ProductCatalog\ProductAvailabilityServiceInterface;
use Ibexa\Contracts\ProductCatalog\Values\PriceInterface;
use Ibexa\Contracts\ProductCatalog\Values\ProductInterface;
use Ibexa\Core\Base\Exceptions\NotFoundException;
use Ibexa\Core\Base\Exceptions\UnauthorizedException;
use Ibexa\DesignHelse\Controller\SavedListProductsController;
use Ibexa\DesignHelse\Twig\ProductExtension;
use Ibexa\ProductCatalog\Local\Repository\Attribute\ValueFormatterDispatcherInterface;
use Ibexa\ProductCatalog\Local\Repository\Values\ProductVariantList;
use Ibexa\ProductCatalog\Money\IntlMoneyFactory;
use Ibexa\Tests\DesignHelse\Twig\ProductFixtures;
use Money\Currencies\ISOCurrencies;
use Money\Formatter\IntlMoneyFormatter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Translation\IdentityTranslator;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

final class SavedListProductsControllerTest extends TestCase
{
    /** @var list<string> */
    private array $lookups = [];

    /** @var array<string, ProductInterface> */
    private array $products = [];

    /** @var array<string, PriceInterface> */
    private array $prices = [];

    /** @var list<string> codes the current user may not view */
    private array $forbidden = [];

    protected function setUp(): void
    {
        $this->products = [
            'A' => ProductFixtures::product('A', ['name' => 'Alpha', 'type' => ProductFixtures::type('vitamins')]),
            'B' => ProductFixtures::product('B', ['name' => 'Beta']),
        ];
        $this->prices = ['A' => ProductFixtures::price('16.00', 'GBP', null, $this->products['A'])];
    }

    /**
     * @return array{cards: array<string, string>, rows: list<array<string, mixed>>, missing: list<string>}
     */
    private function call(string $query): array
    {
        $response = $this->controller()(Request::create('/en/_helse/saved-list/products?' . $query));

        return json_decode((string)$response->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function controller(): SavedListProductsController
    {
        $service = $this->createStub(LocalProductServiceInterface::class);
        $service->method('getProduct')->willReturnCallback(function (string $code): ProductInterface {
            $this->lookups[] = $code;
            if (in_array($code, $this->forbidden, true)) {
                throw new UnauthorizedException('product', 'view');
            }

            return $this->products[$code] ?? throw new NotFoundException('product', $code);
        });
        $service->method('findProductVariants')->willReturn(new ProductVariantList([], 0));

        $prices = $this->createStub(PriceResolverInterface::class);
        $prices->method('resolvePrice')->willReturnCallback(fn (ProductInterface $p): ?PriceInterface => $this->prices[$p->getCode()] ?? null);
        $availability = $this->createStub(ProductAvailabilityServiceInterface::class);
        $availability->method('hasAvailability')->willReturn(false);
        $assets = $this->createStub(AssetServiceInterface::class);
        $assets->method('findAssets')->willReturn(ProductFixtures::assets([]));
        $moneyFactory = $this->createStub(IntlMoneyFactory::class);
        $moneyFactory->method('getMoneyFormatter')->willReturn(
            new IntlMoneyFormatter(new \NumberFormatter('en_GB', \NumberFormatter::CURRENCY), new ISOCurrencies())
        );

        $translator = new IdentityTranslator();
        $extension = new ProductExtension(
            $service,
            $prices,
            $availability,
            $assets,
            $this->createStub(ContentService::class),
            $this->createStub(ValueFormatterDispatcherInterface::class),
            $moneyFactory,
            $translator,
        );
        $twig = new Environment(new ArrayLoader([
            '@ibexadesign/components/product_card.html.twig' => 'CARD[{{ summary.code }}|{{ summary.name }}|{{ helse_product_type_label(summary) }}]',
        ]), ['strict_variables' => true]);
        $twig->addExtension($extension);

        return new SavedListProductsController($service, $extension, $twig);
    }

    public function testCodesAreDeduplicatedAndInvalidOnesAreNeverLookedUp(): void
    {
        $data = $this->call('codes=' . rawurlencode('A,A,<b>,B'));

        self::assertSame(['A', 'B'], $this->lookups);
        self::assertSame(['A' => 'CARD[A|Alpha|Vitamins]', 'B' => 'CARD[B|Beta|Skin care product]'], $data['cards']);
    }

    public function testRowsCarryNameTypeAndFormattedPriceInCodeOrder(): void
    {
        $data = $this->call('codes=B,A');

        self::assertSame([
            ['code' => 'B', 'name' => 'Beta', 'type' => 'Skin care product', 'price' => null],
            ['code' => 'A', 'name' => 'Alpha', 'type' => 'Vitamins', 'price' => '£16.00'],
        ], $data['rows']);
    }

    public function testTheRowAndTheCardShowTheSameLabelForAnUnnamedType(): void
    {
        $this->products['C'] = ProductFixtures::product('C', ['name' => 'Gamma', 'type' => ProductFixtures::type('coaching', [], '')]);

        $data = $this->call('codes=C');

        // The identity translator has no `producttype.coaching`, so both fall back to the translated default.
        self::assertSame('eyebrow.productDefault', $data['rows'][0]['type']);
        self::assertSame('CARD[C|Gamma|eyebrow.productDefault]', $data['cards']['C']);
    }

    public function testAnUnknownCodeIsMissing(): void
    {
        $data = $this->call('codes=A,NOPE');

        self::assertSame(['NOPE'], $data['missing']);
        self::assertArrayNotHasKey('NOPE', $data['cards']);
    }

    public function testAnUnauthorizedCodeIsNeitherACardNorMissing(): void
    {
        $this->forbidden = ['B'];
        $data = $this->call('codes=A,B');

        self::assertSame(['A'], array_keys($data['cards']));
        self::assertSame([], $data['missing']);
        self::assertSame(['A'], array_column($data['rows'], 'code'));
    }

    public function testAtMostAHundredCodesAreLookedUp(): void
    {
        $this->call('codes=' . implode(',', array_map(static fn (int $i): string => 'C' . $i, range(1, 150))));

        self::assertCount(SavedListProductsController::MAX_CODES, $this->lookups);
        self::assertSame('C100', $this->lookups[99]);
    }

    public function testOverlongOrArrayCodesAreIgnored(): void
    {
        $data = $this->call('codes[]=A');
        self::assertSame([], $this->lookups);
        self::assertSame([], $data['cards']);

        $this->call('codes=' . str_repeat('x', 65) . ',B');
        self::assertSame(['B'], $this->lookups);
    }

    public function testNoCodesGiveEmptyCollectionsWithAnObjectForCards(): void
    {
        $response = $this->controller()(Request::create('/en/_helse/saved-list/products'));

        self::assertSame('{"cards":{},"rows":[],"missing":[]}', $response->getContent());
    }

    public function testTheAnswerIsPrivateAndNeverReused(): void
    {
        // Prices follow the visitor's price context (currency, customer group), not only the query.
        $response = $this->controller()(Request::create('/en/_helse/saved-list/products?codes=A'));

        self::assertTrue($response->headers->hasCacheControlDirective('private'));
        self::assertSame('0', $response->headers->getCacheControlDirective('max-age'));
        self::assertFalse($response->headers->hasCacheControlDirective('public'));
    }
}
