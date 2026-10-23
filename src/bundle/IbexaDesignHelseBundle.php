<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Bundle\DesignHelse;

use Ibexa\Bundle\DesignHelse\DependencyInjection\IbexaDesignHelseExtension;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\HttpKernel\Bundle\Bundle;

class IbexaDesignHelseBundle extends Bundle
{
    public function getContainerExtension(): ExtensionInterface
    {
        // Explicit instance: the extension alias follows the bundle name by convention anyway,
        // but this keeps it independent of Symfony's class-name guessing.
        return $this->extension ??= new IbexaDesignHelseExtension();
    }
}
