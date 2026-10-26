<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Twig;

use DateTimeImmutable;
use DateTimeInterface;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\Field;
use Ibexa\Contracts\Core\Repository\Values\Content\Thumbnail;
use Ibexa\Contracts\ProductCatalog\Values\Asset\AssetCollectionInterface;
use Ibexa\Contracts\ProductCatalog\Values\Asset\AssetInterface;
use Ibexa\Contracts\ProductCatalog\Values\AttributeDefinitionInterface;
use Ibexa\Contracts\ProductCatalog\Values\AttributeInterface;
use Ibexa\Contracts\ProductCatalog\Values\Availability\AvailabilityInterface;
use Ibexa\Contracts\ProductCatalog\Values\ContentAwareProductInterface;
use Ibexa\Contracts\ProductCatalog\Values\CurrencyInterface;
use Ibexa\Contracts\ProductCatalog\Values\Price\PriceEnvelopeInterface;
use Ibexa\Contracts\ProductCatalog\Values\Price\PriceStampInterface;
use Ibexa\Contracts\ProductCatalog\Values\PriceInterface;
use Ibexa\Contracts\ProductCatalog\Values\ProductInterface;
use Ibexa\Contracts\ProductCatalog\Values\ProductTypeInterface;
use Ibexa\Contracts\ProductCatalog\Values\ProductVariantInterface;
use Ibexa\Contracts\ProductCatalog\Values\RegionInterface;
use Ibexa\Contracts\ProductCatalog\Values\VatCategoryInterface;
use Ibexa\Core\FieldType\ImageAsset\Value as ImageAssetValue;
use Ibexa\Core\Repository\Values\Content\Content as CoreContent;
use Ibexa\Core\Repository\Values\Content\VersionInfo;
use Ibexa\DesignHelse\Commerce\ProductSummary;
use Ibexa\ProductCatalog\Local\Repository\Values\Asset\AssetCollection;
use Ibexa\ProductCatalog\Local\Repository\Values\Attribute;
use Ibexa\ProductCatalog\Local\Repository\Values\AttributeDefinition;
use Ibexa\ProductCatalog\Local\Repository\Values\AttributeDefinitionAssignment;
use Ibexa\ProductCatalog\Local\Repository\Values\AttributeGroup;
use Ibexa\ProductCatalog\Local\Repository\Values\AttributeType;
use Ibexa\ProductCatalog\Local\Repository\Values\Availability;
use Ibexa\ProductCatalog\Local\Repository\Values\Currency;
use Money\Currency as MoneyCurrency;
use Money\Money;

/**
 * Product catalog doubles for tests, with no repository: products, product types, availability, prices, content
 * and ready-made {@see ProductSummary} values for template tests.
 *
 * Usage:
 *     ProductFixtures::summary(['price' => '€66.00', 'availability' => 'low', 'stock' => 4])
 *     $type = ProductFixtures::type('vitamins', ['count' => ['name' => 'Count', 'type' => 'integer', 'discriminator' => true]]);
 *     $base = ProductFixtures::product('VIT1', ['type' => $type, 'content' => ProductFixtures::content(341)]);
 *     $variant = ProductFixtures::product('VIT1-1', ['base' => $base, 'attributes' => ['count' => 30]]);
 *     ProductFixtures::price('16.00'), ProductFixtures::availability(true, 4)
 */
final class ProductFixtures
{
    /** The class product-catalog's price stamps are looked up by (ibexa/discounts). */
    public const string DISCOUNT_STAMP = 'Ibexa\\Discounts\\Value\\Price\\Stamp\\DiscountStamp';

    /**
     * A card summary with sample values; `$values` overrides any {@see ProductSummary} constructor argument by name.
     *
     * @param array<string, mixed> $values
     */
    public static function summary(array $values = []): ProductSummary
    {
        return new ProductSummary(...($values + [
            'code' => 'CRM437615348',
            'name' => 'Luminous Face Cream',
            'typeIdentifier' => 'skin_care_product',
            'price' => '£66.00',
        ]));
    }

    /**
     * @param array<string, array{name?: string, type?: string, discriminator?: bool}> $attributes identifier => definition,
     *     in definition order; `type` is the attribute type identifier (`checkbox`, `integer`, `float`, `selection`, ...)
     */
    public static function type(string $identifier = 'skin_care_product', array $attributes = [], ?string $name = null): ProductTypeInterface
    {
        $assignments = [];
        $position = 0;
        foreach ($attributes as $attributeIdentifier => $attribute) {
            $assignments[] = new AttributeDefinitionAssignment(
                self::definition($attributeIdentifier, $attribute['name'] ?? ucfirst($attributeIdentifier), $attribute['type'] ?? 'selection', $position++),
                false,
                $attribute['discriminator'] ?? false
            );
        }

        return new class($identifier, $name ?? ucfirst(str_replace('_', ' ', $identifier)), $assignments) implements ProductTypeInterface {
            /** @param list<AttributeDefinitionAssignment> $assignments */
            public function __construct(private readonly string $identifier, private readonly string $name, private readonly array $assignments)
            {
            }

            public function getIdentifier(): string
            {
                return $this->identifier;
            }

            public function getName(): string
            {
                return $this->name;
            }

            public function getAttributesDefinitions(): iterable
            {
                return $this->assignments;
            }

            public function getVatCategory(RegionInterface $region): ?VatCategoryInterface
            {
                return null;
            }

            public function isVirtual(): bool
            {
                return false;
            }
        };
    }

    public static function definition(string $identifier, string $name, string $type = 'selection', int $position = 0): AttributeDefinitionInterface
    {
        return new AttributeDefinition(
            $position + 1,
            $identifier,
            new AttributeType($type),
            new AttributeGroup(1, 'group', 'Group', 0, ['eng-GB'], ['eng-GB' => 'Group']),
            $name,
            $position,
            ['eng-GB'],
            null,
            ['eng-GB' => $name],
            []
        );
    }

    /**
     * A product, or a variant when `base` is given (it then inherits the base's type and content).
     *
     * @param array{name?: string, type?: ProductTypeInterface, attributes?: array<string, mixed>, content?: ?Content, base?: ProductInterface} $opts
     *     `attributes`: identifier => value for attributes the type defines; a variant's are its discriminator attributes
     */
    public static function product(string $code, array $opts = []): ProductInterface
    {
        $base = $opts['base'] ?? null;
        $type = $opts['type'] ?? $base?->getProductType() ?? self::type();
        $definitions = [];
        foreach ($type->getAttributesDefinitions() as $assignment) {
            $definitions[$assignment->getAttributeDefinition()->getIdentifier()] = $assignment->getAttributeDefinition();
        }
        $attributes = [];
        foreach ($opts['attributes'] ?? [] as $identifier => $value) {
            $attributes[] = new Attribute($definitions[$identifier] ?? self::definition($identifier, ucfirst($identifier)), $value);
        }
        $name = $opts['name'] ?? $code;

        if ($base !== null) {
            return new class($code, $name, $type, $attributes, $base) extends AbstractFakeProduct implements ProductVariantInterface, ContentAwareProductInterface {
                /** @param list<AttributeInterface> $attributes */
                public function __construct(string $code, string $name, ProductTypeInterface $type, array $attributes, private readonly ProductInterface $base)
                {
                    parent::__construct($code, $name, $type, $attributes);
                }

                public function getBaseProduct(): ProductInterface
                {
                    return $this->base;
                }

                public function getDiscriminatorAttributes(): iterable
                {
                    return $this->attributes;
                }

                public function getAttributes(): iterable
                {
                    return [...$this->base->getAttributes(), ...$this->attributes];
                }

                public function isBaseProduct(): bool
                {
                    return false;
                }

                public function isVariant(): bool
                {
                    return true;
                }

                public function getContent(): Content
                {
                    return $this->base instanceof ContentAwareProductInterface ? $this->base->getContent() : ProductFixtures::content(0);
                }
            };
        }

        $content = $opts['content'] ?? null;
        if ($content === null) {
            return new class($code, $name, $type, $attributes) extends AbstractFakeProduct {
            };
        }

        return new class($code, $name, $type, $attributes, $content) extends AbstractFakeProduct implements ContentAwareProductInterface {
            /** @param list<AttributeInterface> $attributes */
            public function __construct(string $code, string $name, ProductTypeInterface $type, array $attributes, private readonly Content $content)
            {
                parent::__construct($code, $name, $type, $attributes);
            }

            public function getContent(): Content
            {
                return $this->content;
            }
        };
    }

    /**
     * Content with the given id. `image` sets the `image` asset field's target content id; `hidden` and `status`
     * (a ContentInfo::STATUS_* value) set the visibility the extension checks.
     *
     * @param array{name?: string, image?: ?int, hidden?: bool, status?: int} $opts
     */
    public static function content(int $id, array $opts = []): Content
    {
        $fields = [];
        if (array_key_exists('image', $opts)) {
            $fields[] = new Field([
                'fieldDefIdentifier' => 'image',
                'value' => new ImageAssetValue($opts['image']),
                'languageCode' => 'eng-GB',
                'fieldTypeIdentifier' => 'ibexa_image_asset',
            ]);
        }

        return new CoreContent([
            'versionInfo' => new VersionInfo([
                'contentInfo' => new ContentInfo([
                    'id' => $id,
                    'name' => $opts['name'] ?? 'Content ' . $id,
                    'mainLanguageCode' => 'eng-GB',
                    'status' => $opts['status'] ?? ContentInfo::STATUS_PUBLISHED,
                    'isHidden' => $opts['hidden'] ?? false,
                ]),
            ]),
            'internalFields' => $fields,
            'prioritizedFieldLanguageCode' => 'eng-GB',
        ]);
    }

    /**
     * @param ?int $stock null for infinite stock
     */
    public static function availability(bool $available = true, ?int $stock = null, ?ProductInterface $product = null): AvailabilityInterface
    {
        return new Availability($product ?? self::product('ANY'), $available, $available, $stock === null, $stock);
    }

    /**
     * A price of `$amount` (a decimal string such as '16.00'). With `$originalAmount`, a discount stamp records that
     * the price was lowered from it; it is stored under {@see self::DISCOUNT_STAMP}.
     */
    public static function price(string $amount, string $currency = 'GBP', ?string $originalAmount = null, ?ProductInterface $product = null): PriceInterface
    {
        $money = self::money($amount, $currency);
        $stamps = [];
        if ($originalAmount !== null) {
            $original = self::money($originalAmount, $currency);
            $stamps[self::DISCOUNT_STAMP] = [new class($original, $money) implements PriceStampInterface {
                public function __construct(private readonly Money $original, private readonly Money $new)
                {
                }

                public function getNewPrice(): Money
                {
                    return $this->new;
                }

                public function getOriginalPrice(): Money
                {
                    return $this->original;
                }
            }];
            // The discount stamp holds the lowered price; the price itself keeps the original, as with ibexa/discounts.
            $money = $original;
        }

        return new class($money, new Currency(1, $currency, 2, true), $product ?? self::product('ANY'), $stamps) implements PriceInterface, PriceEnvelopeInterface {
            /** @param array<string, list<PriceStampInterface>> $stamps */
            public function __construct(
                private readonly Money $money,
                private readonly CurrencyInterface $currency,
                private readonly ProductInterface $product,
                private array $stamps,
            ) {
            }

            public function getId(): int
            {
                return 1;
            }

            public function getProduct(): ProductInterface
            {
                return $this->product;
            }

            public function getAmount(): string
            {
                return $this->money->getAmount();
            }

            public function getBaseAmount(): string
            {
                return $this->money->getAmount();
            }

            public function getCurrency(): CurrencyInterface
            {
                return $this->currency;
            }

            public function getMoney(): Money
            {
                return $this->money;
            }

            public function getBaseMoney(): Money
            {
                return $this->money;
            }

            /** As product-catalog's AbstractPrice: the last stamp's new price, else the price. */
            public function getNewestMoney(): Money
            {
                $last = null;
                foreach ($this->stamps as $stamps) {
                    $last = end($stamps) ?: $last;
                }

                return $last?->getNewPrice() ?? $this->money;
            }

            public function __toString(): string
            {
                return $this->money->getAmount();
            }

            public function with(PriceStampInterface ...$stamps): PriceEnvelopeInterface
            {
                $clone = clone $this;
                foreach ($stamps as $stamp) {
                    $clone->stamps[get_class($stamp)][] = $stamp;
                }

                return $clone;
            }

            public function withoutAll(string $stampFqcn): PriceEnvelopeInterface
            {
                $clone = clone $this;
                unset($clone->stamps[$stampFqcn]);

                return $clone;
            }

            public function withoutStampsOfType(string $type): PriceEnvelopeInterface
            {
                return $this->withoutAll($type);
            }

            public function last(string $stampFqcn): ?PriceStampInterface
            {
                $stamps = $this->stamps[$stampFqcn] ?? [];

                return $stamps === [] ? null : $stamps[array_key_last($stamps)];
            }

            public function all(?string $stampFqcn = null): array
            {
                return $stampFqcn === null ? $this->stamps : ($this->stamps[$stampFqcn] ?? []);
            }
        };
    }

    /**
     * An asset pointing at `ezcontent://<id>` (or any URI).
     */
    public static function asset(int|string $target, string $identifier = ''): AssetInterface
    {
        $uri = is_int($target) ? 'ezcontent://' . $target : $target;

        return new class($identifier !== '' ? $identifier : $uri, $uri) implements AssetInterface {
            public function __construct(private readonly string $identifier, private readonly string $uri)
            {
            }

            public function getIdentifier(): string
            {
                return $this->identifier;
            }

            public function getUri(): string
            {
                return $this->uri;
            }

            public function getName(): string
            {
                return $this->identifier;
            }

            public function getTags(): array
            {
                return [];
            }
        };
    }

    /**
     * @param list<AssetInterface> $assets
     */
    public static function assets(array $assets): AssetCollectionInterface
    {
        return new AssetCollection($assets);
    }

    private static function money(string $amount, string $currency): Money
    {
        return new Money((string) (int) round((float) $amount * 100), new MoneyCurrency($currency));
    }
}

/**
 * The part of a product double that base products and variants share.
 *
 * @internal
 */
abstract class AbstractFakeProduct implements ProductInterface
{
    /**
     * @param list<AttributeInterface> $attributes
     */
    public function __construct(
        private readonly string $code,
        private readonly string $name,
        private readonly ProductTypeInterface $type,
        protected readonly array $attributes,
    ) {
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getProductType(): ProductTypeInterface
    {
        return $this->type;
    }

    public function getThumbnail(): ?Thumbnail
    {
        return null;
    }

    public function getAssets(): AssetCollectionInterface
    {
        return new AssetCollection([]);
    }

    public function getCreatedAt(): DateTimeInterface
    {
        return new DateTimeImmutable('2026-01-15T09:00:00+00:00');
    }

    public function getUpdatedAt(): DateTimeInterface
    {
        return new DateTimeImmutable('2026-01-15T09:00:00+00:00');
    }

    public function getAttributes(): iterable
    {
        return $this->attributes;
    }

    public function isBaseProduct(): bool
    {
        foreach ($this->type->getAttributesDefinitions() as $assignment) {
            if ($assignment->isDiscriminator()) {
                return true;
            }
        }

        return false;
    }

    public function isVariant(): bool
    {
        return false;
    }
}
