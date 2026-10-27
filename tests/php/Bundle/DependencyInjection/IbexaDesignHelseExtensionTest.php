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
