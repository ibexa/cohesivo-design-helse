<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Bundle\DependencyInjection\Compiler;

use Ibexa\Bundle\DesignHelse\DependencyInjection\Compiler\FallbackLoaderPass;
use Ibexa\Bundle\DesignHelse\DependencyInjection\IbexaDesignHelseExtension;
use Ibexa\DesignHelse\Twig\FallbackLoader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;

final class FallbackLoaderPassTest extends TestCase
{
    private function container(string $twigLoaderAlias): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setDefinition('twig', new Definition(\stdClass::class));
        $container->setDefinition('twig.loader.native_filesystem', new Definition(FilesystemLoader::class));
        $container->setDefinition('twig.loader.chain', new Definition(ChainLoader::class));
        $container->setDefinition(FallbackLoader::class, new Definition(FallbackLoader::class));
        $container->setAlias('twig.loader', $twigLoaderAlias);

        return $container;
    }

    /**
     * @return list<string>
     */
    private function chainedLoaders(ContainerBuilder $container): array
    {
        return array_map(
            static fn (array $call): string => (string)$call[1][0],
            $container->getDefinition('twig.loader.chain')->getMethodCalls()
        );
    }

    public function testWrapsASingleLoaderInTheChain(): void
    {
        $container = $this->container('twig.loader.native_filesystem');

        (new FallbackLoaderPass())->process($container);

        self::assertSame('twig.loader.chain', (string)$container->getAlias('twig.loader'));
        self::assertSame(['twig.loader.native_filesystem', FallbackLoader::class], $this->chainedLoaders($container));
    }

    public function testAppendsAfterExistingChainLoaders(): void
    {
        $container = $this->container('twig.loader.chain');
        $container->getDefinition('twig.loader.chain')->addMethodCall('addLoader', [new Reference('twig.loader.native_filesystem')]);

        (new FallbackLoaderPass())->process($container);

        self::assertSame(['twig.loader.native_filesystem', FallbackLoader::class], $this->chainedLoaders($container));
    }

    public function testFallbackParameterDefaultsToEnabled(): void
    {
        $container = new ContainerBuilder();
        (new IbexaDesignHelseExtension())->prepend($container);

        self::assertTrue($container->getParameter('ibexa.design_helse.fallback_enabled'));
    }

    public function testFallbackParameterKeepsAppValue(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('ibexa.design_helse.fallback_enabled', false);
        (new IbexaDesignHelseExtension())->prepend($container);

        self::assertFalse($container->getParameter('ibexa.design_helse.fallback_enabled'));
    }
}
