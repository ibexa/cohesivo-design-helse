<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Twig;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\Exceptions\UnauthorizedException;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\ProductCatalog\AssetServiceInterface;
use Ibexa\Contracts\ProductCatalog\Local\LocalProductServiceInterface;
use Ibexa\Contracts\ProductCatalog\PriceResolverInterface;
use Ibexa\Contracts\ProductCatalog\ProductAvailabilityServiceInterface;
use Ibexa\Contracts\ProductCatalog\Values\AttributeDefinitionInterface;
use Ibexa\Contracts\ProductCatalog\Values\AttributeInterface;
use Ibexa\Contracts\ProductCatalog\Values\ContentAwareProductInterface;
use Ibexa\Contracts\ProductCatalog\Values\Price\PriceEnvelopeInterface;
use Ibexa\Contracts\ProductCatalog\Values\PriceInterface;
use Ibexa\Contracts\ProductCatalog\Values\Product\ProductQuery;
use Ibexa\Contracts\ProductCatalog\Values\Product\ProductVariantQuery;
use Ibexa\Contracts\ProductCatalog\Values\Product\Query\Criterion\ProductType;
use Ibexa\Contracts\ProductCatalog\Values\Product\Query\SortClause\ProductName;
use Ibexa\Contracts\ProductCatalog\Values\ProductInterface;
use Ibexa\Contracts\ProductCatalog\Values\ProductVariantInterface;
use Ibexa\Core\FieldType\ImageAsset\Value as ImageAssetValue;
use Ibexa\DesignHelse\Commerce\OriginalPrice;
use Ibexa\DesignHelse\Commerce\ProductSummary;
use Ibexa\DesignHelse\Commerce\ProductTypeLabel;
use Ibexa\DesignHelse\Commerce\SpecRow;
use Ibexa\DesignHelse\Commerce\VariantOption;
use Ibexa\DesignHelse\Commerce\VariantSet;
use Ibexa\ProductCatalog\Local\Repository\Attribute\ValueFormatterDispatcherInterface;
use Ibexa\ProductCatalog\Money\IntlMoneyFactory;
use Money\Money;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * The product data layer of the Helse templates: cards, the product page and the product blocks read products only
 * through these functions.
 *
 * Prices are resolved and formatted here, in PHP, by the same services as product-catalog's `ibexa_get_product_price`
 * (the price resolver) and `ibexa_format_price` (the Intl money formatter of the active currency). Templates then get
 * plain strings: they never do price arithmetic (lowest variant price, discount), and the styleguide and the template
 * tests can render cards from sample strings ({@see ProductSummary}) without Money objects or a repository.
 *
 * Every lookup that can miss (no price, no availability, a deleted or hidden image, an unknown code, a code the user
 * may not read) gives null or an empty list, so a template leaves the part out instead of failing the page.
 *
 * Prices, availabilities and selectable variants are remembered by product code for the request (reset between
 * requests by `kernel.reset`): a card, the variant selector and the catalog's price bounds (Catalog\CatalogPrices) ask
 * for the same products many times, and each answer is a price or stock lookup.
 */
final class ProductExtension extends AbstractExtension implements ResetInterface
{
    /** Finite stock at or below this is "low" (headless `lib/availability.ts`). */
    public const int LOW_STOCK_THRESHOLD = 10;

    /** Headless fetches at most 100 variants per base product. */
    private const int VARIANT_LIMIT = 100;

    private const array AVAILABILITY_RANK = ['out' => 1, 'low' => 2, 'in' => 3];

    private const array NUMBER_TYPES = ['integer', 'float'];

    /** @var array<string, ?array{Money, ?Money}> */
    private array $moneyByCode = [];

    /** @var array<string, array{?string, ?int}> */
    private array $availabilityByCode = [];

    /** @var array<string, list<ProductInterface>> */
    private array $variantsByCode = [];

    public function __construct(
        private readonly LocalProductServiceInterface $productService,
        private readonly PriceResolverInterface $priceResolver,
        private readonly ProductAvailabilityServiceInterface $availabilityService,
        private readonly AssetServiceInterface $assetService,
        private readonly ContentService $contentService,
        private readonly ValueFormatterDispatcherInterface $attributeFormatter,
        private readonly IntlMoneyFactory $moneyFactory,
        private readonly TranslatorInterface $translator,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('helse_product', $this->product(...)),
            new TwigFunction('helse_product_summary', $this->summary(...)),
            new TwigFunction('helse_product_type_label', $this->typeLabel(...)),
            new TwigFunction('helse_product_variants', $this->variants(...)),
            new TwigFunction('helse_product_only_variant', $this->onlyVariant(...)),
            new TwigFunction('helse_product_images', $this->images(...)),
            new TwigFunction('helse_product_spec_rows', $this->specRows(...)),
            new TwigFunction('helse_related_products', $this->relatedProducts(...)),
        ];
    }

    public function reset(): void
    {
        $this->moneyByCode = [];
        $this->availabilityByCode = [];
        $this->variantsByCode = [];
    }

    /**
     * The product behind a content item, a product (returned as is) or a product code. Null for null, for content that
     * is not a product, and for a code that does not exist or that the current user may not view.
     */
    public function product(Content|ProductInterface|string|null $subject): ?ProductInterface
    {
        if ($subject instanceof ProductInterface) {
            return $subject;
        }
        if ($subject === null || $subject === '') {
            return null;
        }

        try {
            if ($subject instanceof Content) {
                return $this->productService->isProduct($subject) ? $this->productService->getProductFromContent($subject) : null;
            }

            return $this->productService->getProduct($subject);
        } catch (NotFoundException|UnauthorizedException) {
            return null;
        }
    }

    /**
     * The product type label of a card, the product page and the saved list: see {@see ProductTypeLabel}.
     */
    public function typeLabel(ProductSummary|ProductInterface $subject): string
    {
        if ($subject instanceof ProductInterface) {
            $type = $subject->getProductType();

            return ProductTypeLabel::for($type->getName(), $type->getIdentifier(), $this->translator);
        }

        return ProductTypeLabel::for($subject->typeName, $subject->typeIdentifier, $this->translator);
    }

    /**
     * What a card shows. A base product with a variant selector (see {@see self::variants()}) shows the lowest variant
     * price as a "from" price, its variant count and the best availability of its variants (`in` > `low` > `out`).
     */
    public function summary(ProductInterface $product): ProductSummary
    {
        $variants = $this->selectableVariants($product);
        if ($variants !== []) {
            $lowest = $this->lowestPriced($variants);
            [$availability, $stock] = $this->bestAvailability($variants);
            [$price, $originalPrice] = $lowest !== null ? $this->formattedPrice($lowest) : [null, null];
            $isFromPrice = $price !== null;
        } else {
            [$price, $originalPrice] = $this->formattedPrice($product);
            [$availability, $stock] = $this->availability($product);
            $isFromPrice = false;
        }
        $content = $this->content($product);

        return new ProductSummary(
            code: $product->getCode(),
            name: $product->getName(),
            typeIdentifier: $product->getProductType()->getIdentifier(),
            typeName: $product->getProductType()->getName(),
            content: $content,
            image: $content !== null ? $this->imageFieldTarget($content) : null,
            price: $price,
            originalPrice: $originalPrice,
            isFromPrice: $isFromPrice,
            variantCount: count($variants),
            availability: $availability,
            stock: $stock,
        );
    }

    /**
     * The price a card shows, as money: a base product's lowest-priced variant (the "from" price), else the product's
     * own; null without a price. The catalog sorts and bounds its price filter by it (Catalog\CatalogPrices).
     */
    public function shownMoney(ProductInterface $product): ?Money
    {
        $variants = $this->selectableVariants($product);
        $priced = $variants !== [] ? $this->lowestPriced($variants) : $product;

        return $priced !== null ? ($this->money($priced)[0] ?? null) : null;
    }

    /**
     * {@see self::shownMoney()} of the product behind a content item; null for content that is no product or that the
     * visitor may not read.
     */
    public function contentMoney(Content $content): ?Money
    {
        $product = $this->product($content);

        return $product !== null ? $this->shownMoney($product) : null;
    }

    /**
     * The variant selector of a base product (a variant stands for its base), or null unless the product type has a
     * discriminator and there are at least 2 variants.
     *
     * The selected option is `$selectedCode` when that is one of this product's variants, else the lowest-priced
     * variant (ties: the first by code). Anything else (another product's code, garbage, a non-string query value)
     * falls back the same way.
     */
    public function variants(ProductInterface $product, mixed $selectedCode = null): ?VariantSet
    {
        if ($product instanceof ProductVariantInterface) {
            $selectedCode ??= $product->getCode();
            $product = $product->getBaseProduct();
        }
        $variants = $this->selectableVariants($product);
        if ($variants === []) {
            return null;
        }

        $discriminators = $this->discriminators($product);
        $options = [];
        $selected = null;
        $lowest = $this->lowestPriced($variants) ?? $this->sortedByCode($variants)[0];
        foreach ($variants as $variant) {
            [$price, $originalPrice] = $this->formattedPrice($variant);
            [$availability, $stock] = $this->availability($variant);
            $option = new VariantOption(
                code: $variant->getCode(),
                label: $this->variantLabel($variant, $discriminators),
                price: $price,
                originalPrice: $originalPrice,
                availability: $availability,
                stock: $stock,
            );
            $options[] = $option;
            if (is_string($selectedCode) && $variant->getCode() === $selectedCode) {
                $selected = $option;
            }
        }
        if ($selected === null) {
            foreach ($options as $option) {
                if ($option->code === $lowest->getCode()) {
                    $selected = $option;
                }
            }
        }

        return new VariantSet(
            name: implode(' / ', array_map(static fn (AttributeDefinitionInterface $d): string => $d->getName(), $discriminators)),
            options: $options,
            selected: $selected ?? $options[0],
        );
    }

    /**
     * The only variant of a base product that has exactly one: there is no selector to pick it (see
     * {@see self::variants()}), but it is what the product page sends to the cart, as a base product with variants
     * cannot be bought itself. Null for a variant, for a product without variants and for one with two or more.
     */
    public function onlyVariant(ProductInterface $product): ?ProductInterface
    {
        if ($product->isVariant()) {
            return null;
        }

        try {
            $variants = $this->productService->findProductVariants($product, new ProductVariantQuery(0, 2))->getVariants();
        } catch (NotFoundException|UnauthorizedException) {
            return null;
        }

        return count($variants) === 1 ? array_values($variants)[0] : null;
    }

    /**
     * The product's gallery: the image content of its `ezcontent://<id>` assets, in asset order, keeping only content
     * that loads and is published and not hidden. Without such assets, the target of the `image` field; else empty.
     * A variant shows its base product's images.
     *
     * @return list<Content>
     */
    public function images(ProductInterface $product): array
    {
        $product = $this->base($product);

        try {
            $assets = $this->assetService->findAssets($product);
        } catch (NotFoundException|UnauthorizedException) {
            $assets = [];
        }

        $images = [];
        foreach ($assets as $asset) {
            if (preg_match('#^ezcontent://(\d+)$#', $asset->getUri(), $match) !== 1) {
                continue;
            }
            $image = $this->visibleContent((int) $match[1]);
            if ($image !== null && !isset($images[$image->getId()])) {
                $images[$image->getId()] = $image;
            }
        }
        if ($images !== []) {
            return array_values($images);
        }

        $content = $this->content($product);
        $image = $content !== null ? $this->imageFieldTarget($content) : null;

        return $image !== null ? [$image] : [];
    }

    /**
     * One row per attribute of the product type, in definition order, with the value formatted by the formatter behind
     * `ibexa_format_product_attribute`. A checkbox is `bool` with `'1'` or `'0'`; integer and float are `number`;
     * an attribute the product does not set is `empty`.
     *
     * @return list<SpecRow>
     */
    public function specRows(ProductInterface $product): array
    {
        $attributes = [];
        foreach ($product->getAttributes() as $attribute) {
            $attributes[$attribute->getIdentifier()] = $attribute;
        }

        $rows = [];
        foreach ($product->getProductType()->getAttributesDefinitions() as $assignment) {
            $definition = $assignment->getAttributeDefinition();
            $rows[] = $this->specRow($definition, $attributes[$definition->getIdentifier()] ?? null);
        }

        return $rows;
    }

    /**
     * Up to `$limit` other products of the same product type, sorted by name. A failing search gives none: the
     * related band is optional and must not take the product page down.
     *
     * @return list<ProductSummary>
     */
    public function relatedProducts(ProductInterface $product, int $limit = 4): array
    {
        if ($limit < 1) {
            return [];
        }

        $query = new ProductQuery(
            new ProductType([$product->getProductType()->getIdentifier()]),
            null,
            [new ProductName(ProductQuery::SORT_ASC)],
            0,
            $limit + 1,
        );

        try {
            $found = $this->productService->findProducts($query);
        } catch (\Exception $e) {
            $this->logger?->warning('Related products of {code} could not be searched: {message}', ['code' => $product->getCode(), 'message' => $e->getMessage(), 'exception' => $e]);

            return [];
        }

        $code = $this->base($product)->getCode();
        $related = [];
        foreach ($found as $candidate) {
            if ($candidate->getCode() === $code || $candidate->isVariant()) {
                continue;
            }
            $related[] = $this->summary($candidate);
            if (count($related) === $limit) {
                break;
            }
        }

        return $related;
    }

    /**
     * The variants a selector shows: those of a base product whose type has a discriminator, when there are at least 2.
     *
     * @return list<ProductInterface>
     */
    private function selectableVariants(ProductInterface $product): array
    {
        if ($product->isVariant() || $this->discriminators($product) === []) {
            return [];
        }
        $code = $product->getCode();
        if (array_key_exists($code, $this->variantsByCode)) {
            return $this->variantsByCode[$code];
        }

        try {
            $variants = $this->productService->findProductVariants($product, new ProductVariantQuery(0, self::VARIANT_LIMIT))->getVariants();
        } catch (NotFoundException|UnauthorizedException) {
            return $this->variantsByCode[$code] = [];
        }

        return $this->variantsByCode[$code] = count($variants) >= 2 ? array_values($variants) : [];
    }

    /**
     * @return list<AttributeDefinitionInterface>
     */
    private function discriminators(ProductInterface $product): array
    {
        $definitions = [];
        foreach ($product->getProductType()->getAttributesDefinitions() as $assignment) {
            if ($assignment->isDiscriminator()) {
                $definitions[] = $assignment->getAttributeDefinition();
            }
        }

        return $definitions;
    }

    /**
     * @param list<AttributeDefinitionInterface> $discriminators
     */
    private function variantLabel(ProductInterface $variant, array $discriminators): string
    {
        $identifiers = array_map(static fn (AttributeDefinitionInterface $d): string => $d->getIdentifier(), $discriminators);
        $attributes = $variant instanceof ProductVariantInterface ? $variant->getDiscriminatorAttributes() : $variant->getAttributes();
        $parts = [];
        foreach ($attributes as $attribute) {
            if (!in_array($attribute->getIdentifier(), $identifiers, true) || $attribute->getValue() === null) {
                continue;
            }
            $formatted = $this->attributeFormatter->formatValue($attribute);
            if ($formatted !== null && $formatted !== '') {
                $parts[] = $formatted;
            }
        }

        return $parts !== [] ? implode(' / ', $parts) : $variant->getName();
    }

    /**
     * The lowest-priced variant (ties: the first by code), or null when none has a price.
     *
     * @param list<ProductInterface> $variants
     */
    private function lowestPriced(array $variants): ?ProductInterface
    {
        $lowest = null;
        $lowestMoney = null;
        foreach ($this->sortedByCode($variants) as $variant) {
            $money = $this->money($variant)[0] ?? null;
            if ($money !== null && ($lowestMoney === null || $money->lessThan($lowestMoney))) {
                $lowest = $variant;
                $lowestMoney = $money;
            }
        }

        return $lowest;
    }

    /**
     * @param list<ProductInterface> $products
     *
     * @return list<ProductInterface>
     */
    private function sortedByCode(array $products): array
    {
        usort($products, static fn (ProductInterface $a, ProductInterface $b): int => strcmp($a->getCode(), $b->getCode()));

        return $products;
    }

    /**
     * The best availability among the variants (`in` > `low` > `out`; among equals, the larger stock, infinite first),
     * or [null, null] when none has an availability.
     *
     * @param list<ProductInterface> $variants
     *
     * @return array{?string, ?int}
     */
    private function bestAvailability(array $variants): array
    {
        $best = [null, null];
        foreach ($variants as $variant) {
            $candidate = $this->availability($variant);
            if ($candidate[0] === null) {
                continue;
            }
            if ($best[0] === null) {
                $best = $candidate;
                continue;
            }
            $rank = self::AVAILABILITY_RANK[$candidate[0]] <=> self::AVAILABILITY_RANK[$best[0]];
            $moreStock = $best[1] !== null && ($candidate[1] === null || $candidate[1] > $best[1]);
            if ($rank > 0 || ($rank === 0 && $moreStock)) {
                $best = $candidate;
            }
        }

        return $best;
    }

    /**
     * The availability state and finite stock (headless `lib/availability.ts`): no availability → none; not
     * available or finite stock 0 → `out`; finite stock up to {@see self::LOW_STOCK_THRESHOLD} → `low`; else `in`.
     *
     * @return array{?string, ?int}
     */
    private function availability(ProductInterface $product): array
    {
        $code = $product->getCode();
        if (!array_key_exists($code, $this->availabilityByCode)) {
            $this->availabilityByCode[$code] = $this->resolveAvailability($product);
        }

        return $this->availabilityByCode[$code];
    }

    /**
     * @return array{?string, ?int}
     */
    private function resolveAvailability(ProductInterface $product): array
    {
        try {
            if (!$this->availabilityService->hasAvailability($product)) {
                return [null, null];
            }
            $availability = $this->availabilityService->getAvailability($product);
        } catch (NotFoundException|UnauthorizedException) {
            return [null, null];
        }

        $stock = $availability->isInfinite() ? null : $availability->getStock();
        $isAvailable = method_exists($availability, 'isAvailable') ? $availability->isAvailable() : $availability->getAvailability();
        if (!$isAvailable || ($stock !== null && $stock <= 0)) {
            return ['out', $stock];
        }

        return [$stock !== null && $stock <= self::LOW_STOCK_THRESHOLD ? 'low' : 'in', $stock];
    }

    /**
     * The formatted price and, when a discount lowered it, the formatted original price.
     *
     * @return array{?string, ?string}
     */
    private function formattedPrice(ProductInterface $product): array
    {
        [$money, $original] = $this->money($product) ?? [null, null];
        if ($money === null) {
            return [null, null];
        }
        $formatter = $this->moneyFactory->getMoneyFormatter();

        return [$formatter->format($money), $original !== null ? $formatter->format($original) : null];
    }

    /**
     * The price to show (as `ibexa_get_product_price(product).getNewestMoney()` in the stock storefront templates) and
     * the original price when a discount stamp lowered it; null when the product has no price.
     *
     * @return ?array{Money, ?Money}
     */
    private function money(ProductInterface $product): ?array
    {
        $code = $product->getCode();
        if (!array_key_exists($code, $this->moneyByCode)) {
            $this->moneyByCode[$code] = $this->resolveMoney($product);
        }

        return $this->moneyByCode[$code];
    }

    /**
     * @return ?array{Money, ?Money}
     */
    private function resolveMoney(ProductInterface $product): ?array
    {
        $price = $this->priceResolver->resolvePrice($product);
        if (!$price instanceof PriceInterface) {
            return null;
        }

        // getNewestMoney() is on product-catalog's price values, not on PriceInterface.
        $money = method_exists($price, 'getNewestMoney') ? $price->getNewestMoney() : $price->getMoney();
        $original = $price instanceof PriceEnvelopeInterface && class_exists(OriginalPrice::DISCOUNT_STAMP)
            ? OriginalPrice::fromStamps($price->all(OriginalPrice::DISCOUNT_STAMP), $money)
            : null;

        return [$money, $original];
    }

    private function specRow(AttributeDefinitionInterface $definition, ?AttributeInterface $attribute): SpecRow
    {
        $name = $definition->getName();
        $value = $attribute?->getValue();
        if ($attribute === null || $value === null) {
            return new SpecRow($name, SpecRow::KIND_EMPTY);
        }

        $type = $definition->getType()->getIdentifier();
        if ($type === 'checkbox') {
            return new SpecRow($name, SpecRow::KIND_BOOL, $value ? '1' : '0');
        }

        $formatted = $this->attributeFormatter->formatValue($attribute);
        if ($formatted === null || $formatted === '') {
            return new SpecRow($name, SpecRow::KIND_EMPTY);
        }

        return new SpecRow($name, in_array($type, self::NUMBER_TYPES, true) ? SpecRow::KIND_NUMBER : SpecRow::KIND_TEXT, $formatted);
    }

    private function base(ProductInterface $product): ProductInterface
    {
        return $product instanceof ProductVariantInterface ? $product->getBaseProduct() : $product;
    }

    /**
     * The base product's content (a variant has none of its own), for `ibexa_path()`.
     */
    private function content(ProductInterface $product): ?Content
    {
        $product = $this->base($product);

        return $product instanceof ContentAwareProductInterface ? $product->getContent() : null;
    }

    /**
     * The content the `image` asset field points to, when it loads and is visible.
     */
    private function imageFieldTarget(Content $content): ?Content
    {
        $value = $content->getFieldValue('image');
        if (!$value instanceof ImageAssetValue || empty($value->destinationContentId)) {
            return null;
        }

        return $this->visibleContent((int) $value->destinationContentId);
    }

    private function visibleContent(int $contentId): ?Content
    {
        try {
            $content = $this->contentService->loadContent($contentId);
        } catch (NotFoundException|UnauthorizedException) {
            return null;
        }
        $info = $content->getContentInfo();

        return $info->isPublished() && !$info->isHidden() ? $content : null;
    }
}
