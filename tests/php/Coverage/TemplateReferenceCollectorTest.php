<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Coverage;

use Ibexa\Contracts\FieldTypePage\FieldType\Page\Block\Definition\BlockDefinition;
use Ibexa\DesignHelse\Coverage\TemplateReference;
use Ibexa\DesignHelse\Coverage\TemplateReferenceCollector;
use Ibexa\FieldTypePage\FieldType\LandingPage\Definition\LayoutDefinition;
use Ibexa\FieldTypePage\FieldType\Page\Block\Definition\BlockDefinitionFactoryInterface;
use Ibexa\FieldTypePage\Registry\LayoutDefinitionRegistry;
use PHPUnit\Framework\TestCase;

final class TemplateReferenceCollectorTest extends TestCase
{
    /**
     * @param list<TemplateReference> $references
     *
     * @return array<string, string> source => template
     */
    private static function bySource(array $references): array
    {
        $map = [];
        foreach ($references as $reference) {
            $map[$reference->source] = $reference->template;
        }

        return $map;
    }

    public function testCollectsViewConfigurationTemplatesWithTheirSource(): void
    {
        $collector = new TemplateReferenceCollector(new ArrayConfigResolver([
            'content_view' => [
                'full' => [
                    'article' => ['template' => '@ibexadesign/full/article.html.twig', 'match' => []],
                    'controller_only' => ['controller' => 'Foo::bar', 'match' => []],
                ],
            ],
            'location_view' => [],
        ]));

        $references = $collector->collect('en');

        self::assertContainsOnlyInstancesOf(TemplateReference::class, $references);
        self::assertSame(['content_view.full.article' => '@ibexadesign/full/article.html.twig'], self::bySource($references));
    }

    public function testCollectsBlockViewsAndReturnsBothReferences(): void
    {
        $block = new BlockDefinition();
        $block->setIdentifier('x');
        $block->setViews(['default' => ['template' => '@ibexadesign/blocks/x/default.html.twig', 'name' => 'Default']]);

        $factory = $this->createMock(BlockDefinitionFactoryInterface::class);
        $factory->method('getBlockIdentifiers')->willReturn(['x']);
        $factory->method('getBlockDefinition')->with('x')->willReturn($block);

        $collector = new TemplateReferenceCollector(
            new ArrayConfigResolver(['content_view' => ['full' => ['article' => ['template' => '@ibexadesign/full/article.html.twig']]]]),
            $factory,
        );

        self::assertSame([
            'content_view.full.article' => '@ibexadesign/full/article.html.twig',
            'block.x.default' => '@ibexadesign/blocks/x/default.html.twig',
        ], self::bySource($collector->collect('en')));
    }

    public function testCollectsPagelayoutsLayoutsViewParamsAndStorefrontSettings(): void
    {
        $registry = new LayoutDefinitionRegistry();
        $registry->addLayoutDefinition(new LayoutDefinition('homepage', 'Homepage', '', '', '@ibexadesign/layouts/homepage.html.twig', []));

        $collector = new TemplateReferenceCollector(
            new ArrayConfigResolver([
                'pagelayout' => '@ibexadesign/pagelayout.html.twig',
                'page_layout' => '@ibexadesign/pagelayout.html.twig',
                'content_view' => [
                    'full' => [
                        'catalog' => [
                            'template' => '@ibexadesign/storefront/catalog.html.twig',
                            'params' => ['page_layout' => '@ibexadesign/storefront/layout.html.twig'],
                        ],
                    ],
                ],
                'security.login_template' => '@ibexadesign/storefront/security/login.html.twig',
                'product_catalog.assets.templates' => [['template' => '@ibexadesign/storefront/product_assets.html.twig']],
                'user_settings_update_view' => ['full' => ['default' => ['template' => '@ibexadesign/storefront/user_settings_update.html.twig']]],
            ]),
            null,
            $registry,
        );

        self::assertSame([
            'pagelayout' => '@ibexadesign/pagelayout.html.twig',
            'page_layout' => '@ibexadesign/pagelayout.html.twig',
            'content_view.full.catalog' => '@ibexadesign/storefront/catalog.html.twig',
            'content_view.full.catalog.page_layout' => '@ibexadesign/storefront/layout.html.twig',
            'user_settings_update_view.full.default' => '@ibexadesign/storefront/user_settings_update.html.twig',
            'security.login_template' => '@ibexadesign/storefront/security/login.html.twig',
            'product_catalog.assets.templates.0' => '@ibexadesign/storefront/product_assets.html.twig',
            'layout.homepage' => '@ibexadesign/layouts/homepage.html.twig',
        ], self::bySource($collector->collect('en')));
    }
}
