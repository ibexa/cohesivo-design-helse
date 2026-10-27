<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\ProductFixtures;
use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;

final class CommerceBlocksTest extends TemplateTestCase
{
    private const COLLECTION = '@ibexadesign/product_catalog/page_builder/blocks/product_collection.html.twig';
    private const CATALOG = '@ibexadesign/product_catalog/page_builder/blocks/catalog.html.twig';
    private const EMBED = '@ibexadesign/product_catalog/page_builder/blocks/product_embed.html.twig';
    private const PREVIEW = '@ibexadesign/personalization/page_builder/blocks/pim_block_preview.html.twig';
    private const BESTSELLERS = '@ibexadesign/personalization/page_builder/blocks/bestsellers.html.twig';
    private const PERSONALIZED = '@ibexadesign/personalization/page_builder/blocks/personalized.html.twig';
    private const DYNAMIC = '@ibexadesign/personalization/page_builder/blocks/dynamic_targeting.html.twig';

    /**
     * Product resolution as the real extension answers it: a code the visitor cannot read, or no longer exists, is null
     * (helse_product swallows NotFound/Unauthorized), the rest is a product whose summary carries the content id.
     *
     * @param list<string> $unreadable product codes that resolve to null
     * @param list<mixed> $tags collects each cache-tag call
     *
     * @return array<string, callable>
     */
    private static function functions(array $unreadable = [], array &$tags = []): array
    {
        return [
            'helse_product' => static fn (mixed $subject): ?object => $subject === null || $subject === '' || in_array($subject, $unreadable, true)
                ? null
                : ProductFixtures::product((string)$subject),
            'helse_product_summary' => static fn (object $product): object => ProductFixtures::summary([
                'name' => 'Name of ' . $product->getCode(),
                'content' => ProductFixtures::content((int)substr(md5($product->getCode()), 0, 4) % 1000 + 1),
            ]),
            'ibexa_path' => static fn (): string => '/en/product-catalog/x',
            'ibexa_http_cache_tag_relation_ids' => static function (mixed $ids) use (&$tags): string {
                $tags[] = $ids;

                return '';
            },
        ];
    }

    private function collection(string $template, iterable $products, array $functions = []): string
    {
        return $this->render($template, ['products' => $products, 'block_class' => '', 'block_id' => 'b1'], $functions + self::functions());
    }

    public function testAnUnreadableProductIsSkippedAndTheOthersBecomeCards(): void
    {
        $tags = [];
        $html = $this->collection(self::COLLECTION, ['SOAP1938793', 'GONE', 'SER23984729'], self::functions(['GONE'], $tags));

        self::assertSame(2, substr_count($html, 'class="product-card '));
        self::assertStringContainsString('Name of SOAP1938793', $html);
        self::assertStringContainsString('Name of SER23984729', $html);
        self::assertStringNotContainsString('Name of GONE', $html);
        self::assertStringContainsString('block--product_collection', $html);
        self::assertStringContainsString('listing-grid--cols-3', $html);
        self::assertCount(1, $tags);
        self::assertCount(2, $tags[0]);
    }

    public function testEveryProductGoneLeavesTheWrapperOnly(): void
    {
        $html = $this->collection(self::COLLECTION, ['A', 'B'], self::functions(['A', 'B']));

        self::assertStringNotContainsString('product-card', $html);
        self::assertStringNotContainsString('listing-grid', $html);
        self::assertSame('<div class="block block--product_collection" id="block-b1"></div>', preg_replace('/>\s+</', '><', trim($html)));
    }

    public function testNoProductsLeavesTheWrapperOnly(): void
    {
        $tags = [];
        $html = $this->collection(self::COLLECTION, [], self::functions([], $tags));

        self::assertStringNotContainsString('listing-grid', $html);
        self::assertStringContainsString('block--product_collection', $html);
        self::assertSame([], $tags);
    }

    public function testAnIterableOfProductsWorksLikeAList(): void
    {
        $html = $this->collection(self::COLLECTION, new \ArrayIterator(['A', 'B', 'C']));

        self::assertSame(3, substr_count($html, 'class="product-card '));
    }

    public function testTheCatalogIsAThreeColumnGrid(): void
    {
        $html = $this->collection(self::CATALOG, ['A']);

        self::assertStringContainsString('listing-grid--cols-3', $html);
        self::assertStringContainsString('block--catalog', $html);
        self::assertSame(1, substr_count($html, 'class="product-card '));
    }

    public function testTheProductEmbedIsAWideCardAndTagsItsContent(): void
    {
        $tags = [];
        $html = $this->render(self::EMBED, ['product' => 'A', 'block_class' => '', 'block_id' => 'b1'], self::functions([], $tags));

        self::assertStringContainsString('product-card--embed', $html);
        self::assertCount(1, $tags);
    }

    public function testTheProductEmbedWithNoProductIsTheWrapperOnly(): void
    {
        foreach ([null, 'GONE'] as $product) {
            $html = $this->render(self::EMBED, ['product' => $product, 'block_class' => '', 'block_id' => 'b1'], self::functions(['GONE']));

            self::assertSame('<div class="block block--product_embed" id="block-b1"></div>', preg_replace('/>\s+</', '><', trim($html)));
        }
    }

    public function testThePreviewDrawsAProductAsACardAndAnythingElseAsATile(): void
    {
        $html = $this->render(self::PREVIEW, ['recommendations' => [
            (object)['code' => 'SOAP1', 'name' => 'Soap'],
            (object)['code' => 'GONE', 'name' => 'Old thing'],
            ['name' => 'Array item'],
            (object)['name' => ''],
        ]], self::functions(['GONE', 'Array item']));

        self::assertSame(1, substr_count($html, 'class="product-card '));
        self::assertStringContainsString('Old thing', $html);
        self::assertStringContainsString('Array item', $html);
        self::assertSame(3, substr_count($html, 'listing-grid__item'));
    }

    /** A recommendation's name is a display name, never a product code: only `code` is resolved. */
    public function testThePreviewResolvesOnlyTheCodeNeverTheName(): void
    {
        $asked = [];
        $functions = self::functions();
        $resolve = $functions['helse_product'];
        $functions['helse_product'] = static function (mixed $subject) use (&$asked, $resolve): ?object {
            $asked[] = $subject;

            return $resolve($subject);
        };

        $html = $this->render(self::PREVIEW, ['recommendations' => [
            (object)['name' => 'SOAP2'],
            (object)['code' => 'SOAP1', 'name' => 'Soap'],
        ]], $functions);

        self::assertNotContains('SOAP2', $asked);
        self::assertContains('SOAP1', $asked);
        self::assertSame(1, substr_count($html, 'class="product-card '));
        self::assertMatchesRegularExpression('#<article class="card[^"]*">.*SOAP2#s', $html, 'the name-only item is a tile');
    }

    public function testThePreviewWithNoRecommendationsIsEmpty(): void
    {
        self::assertSame('', trim($this->render(self::PREVIEW, ['recommendations' => []], self::functions())));
        self::assertSame('', trim($this->render(self::PREVIEW, [], self::functions())));
    }

    public function testThePersonalizationBlocksKeepTheStockDataCallAndRenderTheWrapperOnly(): void
    {
        $captured = [];
        $render = static function (mixed $controller) use (&$captured): string {
            $captured[] = $controller;

            return '';
        };
        $context = ['scenario' => 's', 'product_types' => ['t'], 'limit' => 4, 'output' => 'o', 'number' => 3, 'block_class' => '', 'block_id' => 'b1'];

        $html = $this->render(self::BESTSELLERS, $context, ['render' => $render]);
        self::assertStringContainsString('block--bestsellers', $html);
        self::assertStringContainsString('ibexa-bestsellers-block', $html);
        self::assertStringNotContainsString('Unsupported', $html);

        $this->render(self::PERSONALIZED, $context, ['render' => $render]);

        self::assertSame('ibexa_personalization::showRecommendationsAction', $captured[0]['controller']);
        self::assertSame(self::PREVIEW, $captured[0]['params']['template']);
        self::assertSame(self::PREVIEW, $captured[1]['params']['template']);
        self::assertSame('o', $captured[1]['params']['outputType']);
    }

    public function testDynamicTargetingWithNothingToRecommendIsTheWrapperOnly(): void
    {
        $html = $this->render(self::DYNAMIC, [
            'default_scenario' => 's', 'default_output' => 'o', 'scenario_map' => [], 'limit' => 3, 'block_class' => '', 'block_id' => 'b1',
        ], ['ibexa_personalization_dynamic_targeting_block_recommendations' => static fn (): array => []] + self::functions());

        self::assertStringContainsString('block--dynamic_targeting', $html);
        self::assertStringNotContainsString('listing-grid', $html);
    }
}
