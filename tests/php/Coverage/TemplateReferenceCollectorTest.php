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

    /**
     * Cohesivo renders a custom tag or style from its global definition whatever the siteaccess enables (the enabled
     * list only feeds the editor toolbar), and editors insert them in the back office, so every defined one is
     * listed, enabled on the siteaccess or not.
     */
    public function testCollectsFieldTemplatesViewDefaultsAndEveryDefinedRichTextTagAndStyle(): void
    {
        $collector = new TemplateReferenceCollector(
            new ArrayConfigResolver([
                'field_templates' => [['template' => '@ibexadesign/fields.html.twig', 'priority' => 10]],
                'content_view_defaults' => ['full' => ['default' => ['template' => '@ibexadesign/full/default.html.twig', 'match' => []]]],
                'fieldtypes.ibexa_richtext.custom_tags' => [],
                'fieldtypes.ibexa_richtext.custom_styles' => ['button_dark'],
            ]),
            null,
            null,
            [
                'ezyoutube' => ['template' => '@ibexadesign/richtext/youtube.html.twig'],
                'qualifio' => ['template' => '@ibexadesign/richtext/not-enabled.html.twig'],
                'broken' => ['template' => ''],
            ],
            ['button_dark' => ['template' => '@ibexadesign/richtext/button_dark.html.twig']],
        );

        self::assertSame([
            'field_templates.0' => '@ibexadesign/fields.html.twig',
            'content_view_defaults.full.default' => '@ibexadesign/full/default.html.twig',
            'richtext.custom_tag.ezyoutube' => '@ibexadesign/richtext/youtube.html.twig',
            'richtext.custom_tag.qualifio' => '@ibexadesign/richtext/not-enabled.html.twig',
            'richtext.custom_style.button_dark' => '@ibexadesign/richtext/button_dark.html.twig',
        ], self::bySource($collector->collect('en')));
    }

    public function testPhase2SourcesAreOptional(): void
    {
        self::assertSame([], (new TemplateReferenceCollector(new ArrayConfigResolver([])))->collect('en'));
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

    /**
     * @return iterable<string, array{string}>
     */
    public static function dashboardTemplates(): iterable
    {
        yield 'dashboard' => ['@ibexadesign/dashboard/blocks/my_content.html.twig'];
        yield 'order management' => ['@ibexadesign/order_management/dashboard/blocks/recent_orders.html.twig'];
        yield 'product catalog' => ['@ibexadesign/product_catalog/dashboard/blocks/product_by_category.html.twig'];
        yield 'personalization' => ['@ibexadesign/personalization/dashboard/blocks/top_clicked_items.html.twig'];
        yield 'prototype' => ['@ibexadesign/prototype/dashboard/blocks/prototype_help.html.twig'];
    }

    /**
     * @dataProvider dashboardTemplates
     */
    public function testSkipsBackOfficeDashboardBlocks(string $template): void
    {
        $dashboard = new BlockDefinition();
        $dashboard->setIdentifier('dash');
        $dashboard->setViews(['default' => ['template' => $template]]);
        $site = new BlockDefinition();
        $site->setIdentifier('site');
        // A front-end block of a commerce package, under the same package prefix but not under `dashboard/`.
        $site->setViews(['default' => ['template' => '@ibexadesign/product_catalog/page_builder/blocks/catalog.html.twig']]);

        $factory = $this->createMock(BlockDefinitionFactoryInterface::class);
        $factory->method('getBlockIdentifiers')->willReturn(['dash', 'site']);
        $factory->method('getBlockDefinition')->willReturnMap([['dash', $dashboard], ['site', $site]]);

        $collector = new TemplateReferenceCollector(new ArrayConfigResolver([]), $factory);

        self::assertSame(
            ['block.site.default' => '@ibexadesign/product_catalog/page_builder/blocks/catalog.html.twig'],
            self::bySource($collector->collect('en'))
        );
    }

    public function testSkipsBackOfficeDashboardLayouts(): void
    {
        // Dashboard layouts share the Page Builder layout registry with the site's layouts, like dashboard blocks.
        $registry = new LayoutDefinitionRegistry();
        $registry->addLayoutDefinition(new LayoutDefinition('dashboard_two_columns', 'Two columns', '', '', '@ibexadesign/dashboard/builder/layouts/two_columns.html.twig', []));
        $registry->addLayoutDefinition(new LayoutDefinition('split', 'Split', '', '', '@ibexadesign/layouts/split.html.twig', []));

        $collector = new TemplateReferenceCollector(new ArrayConfigResolver([]), null, $registry);

        self::assertSame(['layout.split' => '@ibexadesign/layouts/split.html.twig'], self::bySource($collector->collect('en')));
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

    public function testCollectsTheTemplatesStorefrontControllersAndFormThemesRenderByName(): void
    {
        $collector = new TemplateReferenceCollector(new ArrayConfigResolver([]), bundles: [
            'IbexaStorefrontBundle' => 'Ibexa\\Bundle\\Storefront\\IbexaStorefrontBundle',
            'IbexaShoppingListBundle' => 'Ibexa\\Bundle\\ShoppingList\\IbexaShoppingListBundle',
        ]);

        $references = self::bySource($collector->collect('en'));

        self::assertSame('@ibexadesign/cart/view.html.twig', $references['storefront.cart/view.html.twig'] ?? null);
        self::assertSame('@ibexadesign/checkout/step/summary.html.twig', $references['storefront.checkout/step/summary.html.twig'] ?? null);
        self::assertSame('@ibexadesign/storefront/form_fields.html.twig', $references['storefront.storefront/form_fields.html.twig'] ?? null);
        self::assertSame('@ibexadesign/component/discount_badge.html.twig', $references['storefront.component/discount_badge.html.twig'] ?? null);
        self::assertSame('@ibexadesign/shopping_list/no_default_list.html.twig', $references['storefront.shopping_list/no_default_list.html.twig'] ?? null);
        foreach ($references as $source => $template) {
            self::assertSame('storefront.' . substr($template, strlen('@ibexadesign/')), $source);
        }
        // Out of scope (Phase 5) or not a real template: the stock quick order form theme name points at nothing.
        self::assertArrayNotHasKey('storefront.storefront/quick_order_form_fields.html.twig', $references);
    }

    public function testShoppingListTemplatesNeedTheShoppingListBundle(): void
    {
        $collector = new TemplateReferenceCollector(new ArrayConfigResolver([]), bundles: ['IbexaStorefrontBundle' => 'Ibexa\\Bundle\\Storefront\\IbexaStorefrontBundle']);

        $sources = array_keys(self::bySource($collector->collect('en')));

        self::assertContains('storefront.cart/view.html.twig', $sources);
        self::assertSame([], array_values(array_filter($sources, static fn (string $source): bool => str_starts_with($source, 'storefront.shopping_list/'))));
    }

    public function testNoStorefrontRowsWithoutTheStorefront(): void
    {
        $content = ['content_view' => ['full' => ['article' => ['template' => '@ibexadesign/full/article.html.twig']]]];

        self::assertSame(
            ['content_view.full.article' => '@ibexadesign/full/article.html.twig'],
            self::bySource((new TemplateReferenceCollector(new ArrayConfigResolver($content), bundles: [
                'IbexaCoreBundle' => 'Ibexa\\Bundle\\Core\\IbexaCoreBundle',
                // Helse's shopping list pages are storefront pages (helse_commerce): nothing without the storefront.
                'IbexaShoppingListBundle' => 'Ibexa\\Bundle\\ShoppingList\\IbexaShoppingListBundle',
            ]))->collect('en')),
        );
        self::assertSame([], (new TemplateReferenceCollector(new ArrayConfigResolver([])))->collect('en'));
    }

    public function testCollectsEveryUserPageParameterAndTheInvitationTemplates(): void
    {
        $parameters = [
            'user_registration.templates.form' => '@ibexadesign/security/register.html.twig',
            'user_registration.templates.confirmation' => '@ibexadesign/security/register_confirmation.html.twig',
            'user_change_password.templates.success' => '@ibexadesign/security/change_password_success.html.twig',
            'user_forgot_password.templates.form' => '@ibexadesign/user/forgot_password/index.html.twig',
            'user_forgot_password.templates.mail' => '@IbexaUser/forgot_password/mail/forgot_user_password.html.twig',
            'user_forgot_password_success.templates.form' => '@ibexadesign/user/forgot_password/success.html.twig',
            'user_forgot_password_login.templates.form' => '@ibexadesign/user/forgot_password/with_login.html.twig',
            'user_reset_password.templates.form' => '@ibexadesign/user/reset_password/index.html.twig',
            'user_reset_password.templates.invalid_link' => '@ibexadesign/user/reset_password/invalid_link.html.twig',
            'user_reset_password.templates.success' => '@ibexadesign/user/reset_password/success.html.twig',
            'user_settings.templates.update' => '@IbexaUser/user_settings/update.html.twig',
            'user_invitation.templates.form' => '@IbexaUser/invitation/form.html.twig',
            'user_invitation.templates.mail' => '@IbexaUser/invitation/mail/user_invitation.html.twig',
        ];

        $collected = self::bySource((new TemplateReferenceCollector(new ArrayConfigResolver($parameters)))->collect('en'));

        self::assertSame($parameters, $collected);
    }

    public function testPortalRowsNeedTheCorporateBundleAndThePortalDesign(): void
    {
        $key = 'portal.customer_portal/members/members.html.twig';
        $bundles = ['IbexaCorporateAccountBundle' => 'x'];

        $withBundle = self::bySource((new TemplateReferenceCollector(new ArrayConfigResolver(['design' => 'portal']), bundles: $bundles))->collect('en'));
        self::assertSame('@ibexadesign/customer_portal/members/members.html.twig', $withBundle[$key]);
        self::assertSame('@ibexadesign/corporate_account/member/create/create_member.html.twig', $withBundle['portal.corporate_account/member/create/create_member.html.twig']);
        self::assertArrayNotHasKey('portal.customer_portal/orders/past_orders.html.twig', $withBundle);

        self::assertArrayNotHasKey($key, self::bySource((new TemplateReferenceCollector(new ArrayConfigResolver(['design' => 'portal'])))->collect('en')));
        self::assertArrayNotHasKey($key, self::bySource((new TemplateReferenceCollector(new ArrayConfigResolver(['design' => 'helse']), bundles: $bundles))->collect('en')));
    }

    public function testPortalOrdersRowsNeedTheOrderManagementBundle(): void
    {
        $bundles = ['IbexaCorporateAccountBundle' => 'x', 'IbexaOrderManagementBundle' => 'x'];

        $sources = self::bySource((new TemplateReferenceCollector(new ArrayConfigResolver(['design' => 'portal']), bundles: $bundles))->collect('en'));

        self::assertArrayHasKey('portal.customer_portal/orders/past_orders.html.twig', $sources);
        self::assertArrayHasKey('portal.customer_portal/orders/pending_orders.html.twig', $sources);
    }
}
