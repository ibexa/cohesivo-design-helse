<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\SiteAccess;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;

/**
 * Whether the current siteaccess renders with Helse: its design (`ibexa.design.list`, after the bundle's rewrite of the
 * redefined designs) has a theme starting with `helse`. A project can put a siteaccess of its own into a Helse group
 * with another design, and a route or gate meant for Helse must leave that one alone.
 */
final class HelseDesign
{
    public function __construct(
        private readonly ?ConfigResolverInterface $configResolver,
        /** @var array<string, list<string>> `ibexa.design.list`: design name => theme names, in lookup order */
        private readonly array $designList = [],
    ) {
    }

    public function isActive(): bool
    {
        if ($this->configResolver === null || !$this->configResolver->hasParameter('design')) {
            return false;
        }

        $themes = $this->designList[$this->configResolver->getParameter('design')] ?? [];

        return array_filter($themes, static fn (string $theme): bool => str_starts_with($theme, 'helse')) !== [];
    }
}
