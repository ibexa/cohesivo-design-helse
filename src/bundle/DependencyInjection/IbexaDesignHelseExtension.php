<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Bundle\DesignHelse\DependencyInjection;

use Symfony\Component\Config\FileLocator;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\HttpKernel\DependencyInjection\Extension;
use Symfony\Component\Yaml\Yaml;

class IbexaDesignHelseExtension extends Extension implements PrependExtensionInterface
{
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
