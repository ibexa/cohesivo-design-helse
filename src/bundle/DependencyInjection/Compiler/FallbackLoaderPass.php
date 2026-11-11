<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Bundle\DesignHelse\DependencyInjection\Compiler;

use Ibexa\DesignHelse\Twig\FallbackLoader;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Appends {@see FallbackLoader} as the very last Twig loader.
 *
 * A `twig.loader` tag cannot guarantee "last": TwigBundle orders tagged loaders by priority, and with a single
 * tagged loader (the usual Cohesivo setup, where the design engine decorates `twig.loader.native_filesystem`) it
 * points `twig.loader` straight at it and never builds the chain. This pass runs after TwigBundle's
 * TwigLoaderPass and appends to the chain, creating it around the single loader when needed.
 */
final class FallbackLoaderPass implements CompilerPassInterface
{
    private const string LOADER_ALIAS = 'twig.loader';
    private const string CHAIN = 'twig.loader.chain';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('twig')
            || !$container->hasDefinition(FallbackLoader::class)
            || !$container->hasDefinition(self::CHAIN)
            || !$container->hasAlias(self::LOADER_ALIAS)
        ) {
            return;
        }

        $chain = $container->getDefinition(self::CHAIN);
        $current = (string)$container->getAlias(self::LOADER_ALIAS);
        if ($current !== self::CHAIN) {
            $chain->addMethodCall('addLoader', [new Reference($current)]);
            $container->setAlias(self::LOADER_ALIAS, self::CHAIN);
        }

        $chain->addMethodCall('addLoader', [new Reference(FallbackLoader::class)]);
    }
}
