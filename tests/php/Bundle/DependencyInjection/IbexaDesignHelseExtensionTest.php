<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Bundle\DependencyInjection;

use Ibexa\Bundle\DesignHelse\DependencyInjection\IbexaDesignHelseExtension;
use Ibexa\Bundle\DesignHelse\IbexaDesignHelseBundle;
use Ibexa\DesignHelse\Twig\CartExtension;
use Ibexa\DesignHelse\Twig\ProductExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\Config\Resource\ResourceInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

final class IbexaDesignHelseExtensionTest extends TestCase
{
    private const STOREFRONT = [
        'IbexaDesignHelseBundle' => IbexaDesignHelseBundle::class,
        'IbexaStorefrontBundle' => 'Ibexa\\Bundle\\Storefront\\IbexaStorefrontBundle',
        'IbexaShoppingListBundle' => 'Ibexa\\Bundle\\ShoppingList\\IbexaShoppingListBundle',
    ];

    public function testDesignListWithoutStorefront(): void
    {
        $container = $this->containerWithBundles(['IbexaDesignHelseBundle' => IbexaDesignHelseBundle::class]);
        (new IbexaDesignHelseExtension())->prepend($container);

        self::assertSame(['helse', 'standard'], $this->designList($container, 'helse'));
        self::assertFalse($container->getParameter('ibexa.design_helse.has_storefront'));
        self::assertFalse($container->getParameter('ibexa.design_helse.has_wishlist'));
        self::assertSame('svg', $container->getParameter('ibexa.design_helse.logo_source'));
    }

    public function testHasSeoFollowsTheSeoBundle(): void
    {
        $without = $this->containerWithBundles(['IbexaDesignHelseBundle' => IbexaDesignHelseBundle::class]);
        (new IbexaDesignHelseExtension())->prepend($without);
        $with = $this->containerWithBundles(['IbexaDesignHelseBundle' => IbexaDesignHelseBundle::class, 'IbexaSeoBundle' => 'Ibexa\\Bundle\\Seo\\IbexaSeoBundle']);
        (new IbexaDesignHelseExtension())->prepend($with);

        self::assertFalse($without->getParameter('ibexa.design_helse.has_seo'));
        self::assertTrue($with->getParameter('ibexa.design_helse.has_seo'));
    }

    public function testPrependRegistersPrependFilesAsResources(): void
    {
        $container = $this->containerWithBundles(['IbexaDesignHelseBundle' => IbexaDesignHelseBundle::class]);
        (new IbexaDesignHelseExtension())->prepend($container);

        $paths = array_map(
            static fn (ResourceInterface $resource): string => (string)$resource,
            array_filter($container->getResources(), static fn (ResourceInterface $resource): bool => $resource instanceof FileResource)
        );
        self::assertContains(
            realpath(dirname(__DIR__, 4) . '/src/bundle/Resources/config/prepend/design.yaml'),
            array_map('realpath', $paths)
        );
    }

    public function testProjectMayOverrideLogoSource(): void
    {
        $container = $this->containerWithBundles(['IbexaDesignHelseBundle' => IbexaDesignHelseBundle::class]);
        $container->setParameter('ibexa.design_helse.logo_source', 'cms');
        (new IbexaDesignHelseExtension())->prepend($container);

        self::assertSame('cms', $container->getParameter('ibexa.design_helse.logo_source'));
    }

    public function testTheCartSummaryFunctionIsRegisteredOnlyWithTheCartBundle(): void
    {
        $without = $this->containerWithBundles(self::STOREFRONT);
        (new IbexaDesignHelseExtension())->load([], $without);
        $with = $this->containerWithBundles(self::STOREFRONT + ['IbexaCartBundle' => 'Ibexa\\Bundle\\Cart\\IbexaCartBundle']);
        (new IbexaDesignHelseExtension())->load([], $with);

        self::assertFalse($without->hasDefinition(CartExtension::class));
        self::assertTrue($with->hasDefinition(CartExtension::class));
        self::assertArrayHasKey('twig.extension', $with->getDefinition(CartExtension::class)->getTags());
        $reference = $with->getDefinition(CartExtension::class)->getArgument('$summaryFactory');
        self::assertInstanceOf(Reference::class, $reference);
        $factory = $with->getDefinition((string)$reference);
        self::assertSame(['Closure', 'fromCallable'], $factory->getFactory());
        self::assertSame('Ibexa\\Cart\\Factory\\CartSummaryFactory', (string)$factory->getArgument(0)[0]);
        self::assertSame('createCartSummary', $factory->getArgument(0)[1]);
        $images = $with->getDefinition((string)$with->getDefinition(CartExtension::class)->getArgument('$images'));
        self::assertSame([ProductExtension::class, 'images'], [(string)$images->getArgument(0)[0], $images->getArgument(0)[1]]);
    }

    public function testDesignListWithStorefront(): void
    {
        $container = $this->containerWithBundles(self::STOREFRONT);
        (new IbexaDesignHelseExtension())->prepend($container);

        self::assertSame(['helse_commerce', 'helse', 'storefront', 'standard'], $this->designList($container, 'helse'));
        self::assertTrue($container->getParameter('ibexa.design_helse.has_storefront'));
        self::assertTrue($container->getParameter('ibexa.design_helse.has_wishlist'));
    }

    public function testProspectThemesComeFirstWithoutStorefront(): void
    {
        $container = $this->containerWithBundles(['IbexaDesignHelseBundle' => IbexaDesignHelseBundle::class]);
        $container->setParameter('ibexa.design_helse.prospect_themes', ['acme', 'acme_extra']);
        (new IbexaDesignHelseExtension())->prepend($container);

        self::assertSame(['acme', 'acme_extra', 'helse', 'standard'], $this->designList($container, 'helse'));
    }

    public function testProspectThemesComeFirstWithStorefront(): void
    {
        $container = $this->containerWithBundles(self::STOREFRONT);
        $container->setParameter('ibexa.design_helse.prospect_themes', ['acme']);
        (new IbexaDesignHelseExtension())->prepend($container);

        self::assertSame(['acme', 'helse_commerce', 'helse', 'storefront', 'standard'], $this->designList($container, 'helse'));
    }

    public function testProspectThemesDefaultToNone(): void
    {
        $container = $this->containerWithBundles(self::STOREFRONT);
        (new IbexaDesignHelseExtension())->prepend($container);

        self::assertSame([], $container->getParameter('ibexa.design_helse.prospect_themes'));
        self::assertSame(['helse_commerce', 'helse', 'storefront', 'standard'], $this->designList($container, 'helse'));
    }

    public function testNoPrototypeLegacyThemeInAnyList(): void
    {
        foreach ([['IbexaDesignHelseBundle' => IbexaDesignHelseBundle::class], self::STOREFRONT] as $bundles) {
            $container = $this->containerWithBundles($bundles);
            (new IbexaDesignHelseExtension())->prepend($container);

            foreach ($this->designList($container, 'helse') as $theme) {
                self::assertNotContains($theme, ['base', 'creamy', 'creamy_commerce']);
            }
        }
    }

    public function testFrontGroupsGetTheDistSiteGroupHashPrepended(): void
    {
        $container = $this->containerWithBundles(['IbexaDesignHelseBundle' => IbexaDesignHelseBundle::class]);
        $container->prependExtensionConfig('ibexa', ['siteaccess' => ['groups' => ['corporate_group' => ['corporate'], 'other_group' => ['x']]]]);
        (new IbexaDesignHelseExtension())->prepend($container);

        $prepended = [];
        foreach ($container->getExtensionConfig('ibexa') as $config) {
            foreach (array_keys($config['system'] ?? []) as $group) {
                $prepended[$group] = $config['system'][$group];
            }
        }
        self::assertArrayHasKey('helse_card', $prepended['corporate_group']['image_variations']);
        self::assertArrayNotHasKey('other_group', $prepended);
        self::assertArrayNotHasKey('site_factory_group_light', $prepended);
        self::assertSame(
            ['corporate_group', 'site_factory_group_light', 'site_factory_group_dark', 'site_factory_group_color'],
            $container->getParameter('ibexa.design_helse.front_groups')
        );
        self::assertSame(
            ['portal', 'site_factory_design_light', 'site_factory_design_dark', 'site_factory_design_color'],
            $container->getParameter('ibexa.design_helse.redefined_designs')
        );
    }

    /**
     * The corporate settings form is the `user_settings_update_view` content view, whose default rule reads the
     * `user_settings.templates.update` of the default scope only: corporate-account's own setting for its group is never
     * read by it. So the corporate group gets its own `full.default` rule, but only with corporate-account installed.
     */
    public function testTheCorporateGroupGetsTheSettingsUpdateViewRuleWhenCorporateAccountIsInstalled(): void
    {
        $with = $this->containerWithBundles(['IbexaDesignHelseBundle' => IbexaDesignHelseBundle::class, 'IbexaCorporateAccountBundle' => 'Ibexa\\Bundle\\CorporateAccount\\IbexaCorporateAccountBundle']);
        $with->prependExtensionConfig('ibexa', ['siteaccess' => ['groups' => ['corporate_group' => ['corporate'], 'site_factory_group_light' => ['sf']]]]);
        (new IbexaDesignHelseExtension())->prepend($with);

        $rules = [];
        foreach ($with->getExtensionConfig('ibexa') as $config) {
            foreach (['corporate_group', 'site_factory_group_light'] as $group) {
                $rules[$group] ??= $config['system'][$group]['user_settings_update_view'] ?? null;
            }
        }
        self::assertSame(
            ['full' => ['default' => ['template' => '@ibexadesign/customer_portal/account/settings/update.html.twig', 'match' => []]]],
            $rules['corporate_group']
        );
        // Only the portal has the portal settings frame; a Site Factory group gets Helse's plain settings form.
        self::assertSame(
            ['full' => ['default' => ['template' => '@ibexadesign/user/settings/update.html.twig', 'match' => []]]],
            $rules['site_factory_group_light']
        );

        $without = $this->containerWithBundles(['IbexaDesignHelseBundle' => IbexaDesignHelseBundle::class]);
        $without->prependExtensionConfig('ibexa', ['siteaccess' => ['groups' => ['corporate_group' => ['corporate']]]]);
        (new IbexaDesignHelseExtension())->prepend($without);
        foreach ($without->getExtensionConfig('ibexa') as $config) {
            self::assertArrayNotHasKey('user_settings_update_view', $config['system']['corporate_group'] ?? []);
        }
    }

    /**
     * Helse's settings form is never put at the default scope (a siteaccess of another design would get it): each Helse
     * group gets its own `user_settings_update_view` rule, site_group included, and no other group does.
     */
    public function testTheSettingsUpdateViewRuleGoesToHelseGroupsOnly(): void
    {
        $container = $this->containerWithBundles(['IbexaDesignHelseBundle' => IbexaDesignHelseBundle::class]);
        $container->prependExtensionConfig('ibexa', ['siteaccess' => ['groups' => ['site_group' => ['en'], 'mine' => ['shop']]]]);
        (new IbexaDesignHelseExtension())->prepend($container);

        $rule = null;
        foreach ($container->getExtensionConfig('ibexa') as $config) {
            $rule ??= $config['system']['site_group']['user_settings_update_view'] ?? null;
            self::assertArrayNotHasKey('user_settings_update_view', $config['system']['mine'] ?? []);
            self::assertArrayNotHasKey('user_settings_update_view', $config['system']['default'] ?? []);
        }
        self::assertSame(['full' => ['default' => ['template' => '@ibexadesign/user/settings/update.html.twig', 'match' => []]]], $rule);
    }

    public function testNoFrontGroupsMeansNothingPrepended(): void
    {
        $container = $this->containerWithBundles(['IbexaDesignHelseBundle' => IbexaDesignHelseBundle::class]);
        $container->prependExtensionConfig('ibexa', ['siteaccess' => ['groups' => ['site_group' => ['site']]]]);
        (new IbexaDesignHelseExtension())->prepend($container);

        foreach ($container->getExtensionConfig('ibexa') as $config) {
            self::assertArrayNotHasKey('corporate_group', $config['system'] ?? []);
        }
    }

    public function testProjectMayOverrideFrontGroupsAndRedefinedDesigns(): void
    {
        $container = $this->containerWithBundles(['IbexaDesignHelseBundle' => IbexaDesignHelseBundle::class]);
        $container->setParameter('ibexa.design_helse.front_groups', ['mine']);
        $container->setParameter('ibexa.design_helse.redefined_designs', []);
        $container->prependExtensionConfig('ibexa', ['siteaccess' => ['groups' => ['corporate_group' => ['c'], 'mine' => ['m']]]]);
        (new IbexaDesignHelseExtension())->prepend($container);

        self::assertSame([], $container->getParameter('ibexa.design_helse.redefined_designs'));
        $systems = array_merge(...array_map(static fn (array $c): array => array_keys($c['system'] ?? []), $container->getExtensionConfig('ibexa')));
        self::assertContains('mine', $systems);
        self::assertNotContains('corporate_group', $systems);
    }

    /**
     * The saved list's products endpoint answers anyone, so its limiter ships with a default a project can override
     * under the same key (a project's own `framework` config is merged after the prepended one).
     */
    public function testTheSavedListRateLimiterIsPrependedWithItsDefaults(): void
    {
        $container = $this->containerWithBundles(['IbexaDesignHelseBundle' => IbexaDesignHelseBundle::class]);
        (new IbexaDesignHelseExtension())->prepend($container);

        $limiters = [];
        foreach ($container->getExtensionConfig('framework') as $config) {
            $limiters += $config['rate_limiter'] ?? [];
        }
        self::assertSame(
            ['helse_saved_list' => ['policy' => 'sliding_window', 'limit' => 120, 'interval' => '1 minute']],
            $limiters
        );
    }

    public function testTheProductListLimitDefaultsToTwelveAndAProjectMayOverrideIt(): void
    {
        $default = $this->containerWithBundles(self::STOREFRONT);
        (new IbexaDesignHelseExtension())->prepend($default);
        $project = $this->containerWithBundles(self::STOREFRONT);
        $project->setParameter('ibexa.design_helse.product_list_limit', 24);
        (new IbexaDesignHelseExtension())->prepend($project);

        self::assertSame(12, $default->getParameter('ibexa.design_helse.product_list_limit'));
        self::assertSame(24, $project->getParameter('ibexa.design_helse.product_list_limit'));
    }

    public function testTheCatalogRootRuleIsPrependedOnlyWithoutTheStorefront(): void
    {
        $without = $this->containerWithBundles(['IbexaDesignHelseBundle' => IbexaDesignHelseBundle::class]);
        (new IbexaDesignHelseExtension())->prepend($without);
        $with = $this->containerWithBundles(self::STOREFRONT);
        (new IbexaDesignHelseExtension())->prepend($with);

        $rules = [];
        foreach ($without->getExtensionConfig('ibexa') as $config) {
            if (isset($config['system']['site_group']['content_view']['full']['helse_catalog_root'])) {
                $rules[] = $config['system']['site_group']['content_view']['full']['helse_catalog_root'];
            }
        }
        self::assertCount(1, $rules);
        self::assertSame('Ibexa\\DesignHelse\\Controller\\ExperienceCatalogController::viewAction', $rules[0]['controller']);
        self::assertSame('@ibexadesign/product_catalog/listing.html.twig', $rules[0]['template']);
        self::assertSame(['@Ibexa\\Contracts\\ProductCatalog\\ViewMatcher\\LocationBased\\RootLocation' => true], $rules[0]['match']);

        self::assertStringNotContainsString('helse_catalog_root', json_encode($with->getExtensionConfig('ibexa'), JSON_THROW_ON_ERROR));
    }

    /**
     * @param array<string, string> $bundles
     */
    private function containerWithBundles(array $bundles): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', $bundles);

        return $container;
    }

    /**
     * @return list<string>
     */
    private function designList(ContainerBuilder $container, string $name): array
    {
        $merged = [];
        foreach ($container->getExtensionConfig('ibexa_design_engine') as $config) {
            $merged = array_replace($merged, $config['design_list'] ?? []);
        }

        return $merged[$name];
    }
}
