<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Bundle\DesignHelse;

use Ibexa\Bundle\DesignHelse\DependencyInjection\Compiler\DesignListPass;
use Ibexa\Bundle\DesignHelse\DependencyInjection\Compiler\FallbackLoaderPass;
use Ibexa\Bundle\DesignHelse\DependencyInjection\Compiler\FrontGroupDefaultsPass;
use Ibexa\Bundle\DesignHelse\DependencyInjection\Compiler\PersonalizedBlockPass;
use Ibexa\Bundle\DesignHelse\DependencyInjection\Compiler\UserTemplatesPass;
use Ibexa\Bundle\DesignHelse\DependencyInjection\IbexaDesignHelseExtension;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\HttpKernel\Bundle\Bundle;

class IbexaDesignHelseBundle extends Bundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        // Positive priority: both rewrite parameters that TwigThemePass / AssetThemePass (priority 0) and the siteaccess
        // config processing read.
        $container->addCompilerPass(new DesignListPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 10);
        $container->addCompilerPass(new FrontGroupDefaultsPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 10);
        $container->addCompilerPass(new UserTemplatesPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 10);
        $container->addCompilerPass(new PersonalizedBlockPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 10);

        // Negative priority: must run after TwigBundle's TwigLoaderPass (priority 0, same type) has wired the loaders.
        $container->addCompilerPass(new FallbackLoaderPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, -100);
    }

    public function getContainerExtension(): ExtensionInterface
    {
        // Explicit instance: the extension alias follows the bundle name by convention anyway,
        // but this keeps it independent of Symfony's class-name guessing.
        return $this->extension ??= new IbexaDesignHelseExtension();
    }
}
