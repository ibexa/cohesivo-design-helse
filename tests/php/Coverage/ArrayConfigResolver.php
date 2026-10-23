<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Coverage;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;

/**
 * Config resolver holding the parameters of a single siteaccess scope; any other scope has no parameters,
 * so a test fails loudly when the collector forgets to pass the siteaccess through.
 */
final class ArrayConfigResolver implements ConfigResolverInterface
{
    /**
     * @param array<string, mixed> $parameters
     */
    public function __construct(private readonly array $parameters, private readonly string $scope = 'en')
    {
    }

    public function getParameter(string $paramName, ?string $namespace = null, ?string $scope = null): mixed
    {
        if (!$this->hasParameter($paramName, $namespace, $scope)) {
            throw new \LogicException(sprintf('No parameter "%s" in scope "%s".', $paramName, (string)$scope));
        }

        return $this->parameters[$paramName];
    }

    public function hasParameter(string $paramName, ?string $namespace = null, ?string $scope = null): bool
    {
        return $scope === $this->scope && array_key_exists($paramName, $this->parameters);
    }

    public function setDefaultNamespace(string $defaultNamespace): void
    {
    }

    public function getDefaultNamespace(): string
    {
        return 'ibexa.site_access.config';
    }
}
