<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Twig;

use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\Exceptions\UnauthorizedException;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\Location;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `helse_root_location()`: the siteaccess tree root, for the chrome's home links, site name and breadcrumb check.
 *
 * Core's `ibexa.rootLocation` loads the same location as the current user and throws when that user may not read it.
 * On a commerce install the customer role usually cannot read the site root, so every page that printed a home link
 * answered 500 for a signed-in customer. The root is loaded with sudo() here (as `helse_project_information()` reads
 * the project information item): its URL and name are site chrome, not page content, and the output is then the same
 * for every visitor, which keeps cached pages user-independent. Null when the root does not exist; the templates fall
 * back to the siteaccess home path.
 */
final class SiteRootExtension extends AbstractExtension
{
    public function __construct(
        private readonly Repository $repository,
        private readonly ConfigResolverInterface $configResolver,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('helse_root_location', $this->rootLocation(...)),
        ];
    }

    public function rootLocation(): ?Location
    {
        $rootLocationId = (int) $this->configResolver->getParameter('content.tree_root.location_id');

        try {
            return $this->repository->sudo(
                static fn (Repository $repository): Location => $repository->getLocationService()->loadLocation($rootLocationId)
            );
        } catch (NotFoundException|UnauthorizedException) {
            return null;
        }
    }
}
