<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Bundle\DesignHelse\DependencyInjection;

use Ibexa\Bundle\DesignHelse\DependencyInjection\Compiler\DesignListPass;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\HttpKernel\DependencyInjection\Extension;
use Symfony\Component\Yaml\Yaml;

class IbexaDesignHelseExtension extends Extension implements PrependExtensionInterface
{
    private const array FRONT_GROUPS = ['corporate_group', 'site_factory_group_light', 'site_factory_group_dark', 'site_factory_group_color'];

    public function prepend(ContainerBuilder $container): void
    {
        /** @var array<string, class-string> $bundles */
        $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];

        $hasStorefront = isset($bundles['IbexaStorefrontBundle']);

        // The design list depends on installed bundles, so it is prepended here instead of shipped as a static dist file.
        $file = __DIR__ . '/../Resources/config/prepend/' . ($hasStorefront ? 'design_storefront.yaml' : 'design.yaml');
        /** @var list<string> $prospectThemes */
        $prospectThemes = $container->hasParameter('ibexa.design_helse.prospect_themes')
            ? array_values((array)$container->getParameter('ibexa.design_helse.prospect_themes'))
            : [];
        // Without this the compiled container stays stale after the prepend file changes.
        $container->addResource(new FileResource($file));
        foreach (Yaml::parseFile($file) as $extension => $config) {
            // Ibexa appends a project's `design_list.helse` to this prepended list instead of replacing it, so a project
            // theme could never get in front of `helse` by redefining the list. Prospect themes are put first here.
            if ($extension === 'ibexa_design_engine') {
                $config['design_list']['helse'] = array_merge($prospectThemes, $config['design_list']['helse']);
            }
            $container->prependExtensionConfig($extension, $config);
        }
        if (!$container->hasParameter('ibexa.design_helse.prospect_themes')) {
            $container->setParameter('ibexa.design_helse.prospect_themes', []);
        }

        if (!$container->hasParameter('ibexa.design_helse.redefined_designs')) {
            $container->setParameter('ibexa.design_helse.redefined_designs', DesignListPass::DESIGNS);
        }
        if (!$container->hasParameter('ibexa.design_helse.front_groups')) {
            $container->setParameter('ibexa.design_helse.front_groups', self::FRONT_GROUPS);
        }
        $this->prependFrontGroups($container);
        if (!$hasStorefront) {
            $this->prependCatalogRoot($container);
        }

        $container->setParameter('ibexa.design_helse.has_storefront', $hasStorefront);
        $container->setParameter('ibexa.design_helse.has_wishlist', isset($bundles['IbexaShoppingListBundle']));
        $container->setParameter('ibexa.design_helse.has_seo', isset($bundles['IbexaSeoBundle']));
        // Both parameters are defaults a project may override in its own parameters (`cms` logo, fallbacks off).
        if (!$container->hasParameter('ibexa.design_helse.logo_source')) {
            $container->setParameter('ibexa.design_helse.logo_source', 'svg');
        }
        // Fallback templates for not-yet-designed views.
        if (!$container->hasParameter('ibexa.design_helse.fallback_enabled')) {
            $container->setParameter('ibexa.design_helse.fallback_enabled', true);
        }
    }

    /**
     * Without the storefront nothing renders the catalog root's products (it would fall to `full.folder`), so Helse's
     * own listing rule is prepended, which puts it in front of the `full.folder` rule of the default views.
     */
    private function prependCatalogRoot(ContainerBuilder $container): void
    {
        $file = __DIR__ . '/../Resources/config/prepend/catalog_experience.yaml';
        $container->addResource(new FileResource($file));
        foreach (Yaml::parseFile($file) as $extension => $config) {
            $container->prependExtensionConfig($extension, $config);
        }
    }

    /**
     * The dist file scopes its hash to `site_group`. The front groups (corporate portal, Site Factory sites) get the same
     * hash, so their image variations, field templates and content views are Helse's too. Groups the app does not
     * configure are skipped, which keeps installs without corporate-account or Site Factory untouched.
     */
    private function prependFrontGroups(ContainerBuilder $container): void
    {
        $configured = [];
        foreach ($container->getExtensionConfig('ibexa') as $config) {
            foreach (array_keys((array)($config['siteaccess']['groups'] ?? [])) as $group) {
                $configured[(string)$group] = true;
            }
        }

        /** @var list<string> $frontGroups */
        $frontGroups = array_values((array)$container->getParameter('ibexa.design_helse.front_groups'));
        $groups = array_values(array_filter($frontGroups, static fn (string $group): bool => isset($configured[$group])));
        if ($groups === []) {
            return;
        }

        $file = __DIR__ . '/../Resources/config/dist/design_helse.yaml';
        $container->addResource(new FileResource($file));
        $hash = Yaml::parseFile($file)['ibexa']['system']['site_group'] ?? [];
        foreach ($groups as $group) {
            $container->prependExtensionConfig('ibexa', ['system' => [$group => $hash]]);
        }

        /** @var array<string, class-string> $bundles */
        $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];
        if (in_array('corporate_group', $groups, true) && isset($bundles['IbexaCorporateAccountBundle'])) {
            // The corporate settings form is the `user_settings_update_view` content view, and that view's default rule
            // (`user_settings_update_view_defaults`) names the `user_settings.templates.update` of the DEFAULT scope,
            // resolved once: the value corporate-account sets for its group is never read, so the form would keep the
            // default scope's auth-card page. A rule of the group itself comes first (as the storefront's own prepend
            // does). The list page needs nothing: it reads `user_settings.templates.list` per siteaccess.
            $container->prependExtensionConfig('ibexa', ['system' => ['corporate_group' => [
                'user_settings_update_view' => ['full' => ['default' => [
                    'template' => '@ibexadesign/customer_portal/account/settings/update.html.twig',
                    'match' => [],
                ]]],
            ]]]);
        }
    }

    public function load(array $configs, ContainerBuilder $container): void
    {
        $loader = new YamlFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config'));
        $loader->load('services.yaml');

        /** @var array<string, class-string> $bundles */
        $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];
        // The cart page's summary function needs the cart bundle's summary factory.
        if (isset($bundles['IbexaCartBundle'])) {
            $loader->load('services_cart.yaml');
        }
    }
}
