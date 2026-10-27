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
use Ibexa\Core\Helper\TranslationHelper;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * The siteaccess tree root for the chrome: `helse_root_location()` (home links, breadcrumb check) and
 * `helse_root_name()` (the site name fallback in the head).
 *
 * Core's `ibexa.rootLocation` loads the same location as the current user and throws when that user may not read it.
 * On a commerce install the customer role usually cannot read the site root, so every page that printed a home link
 * answered 500 for a signed-in customer. The root is loaded with sudo() here (as `helse_project_information()` reads
 * the project information item): its URL and name are site chrome, not page content, and the output is then the same
 * for every visitor, which keeps cached pages user-independent. The name is resolved inside sudo() too:
 * `ibexa_content_name()` loads the version info as the current user and would throw for the same visitor.
 * Null when the root does not exist; the templates fall back to the siteaccess home path and the translated key.
 *
 * Both are memoised per root location id (the id is per siteaccess) and cleared between requests (`kernel.reset`).
 */
final class SiteRootExtension extends AbstractExtension implements ResetInterface
{
    /** @var array<int, ?Location> */
    private array $locations = [];

    /** @var array<int, ?string> */
    private array $names = [];

    public function __construct(
        private readonly Repository $repository,
        private readonly ConfigResolverInterface $configResolver,
        private readonly TranslationHelper $translationHelper,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('helse_root_location', $this->rootLocation(...)),
            new TwigFunction('helse_root_name', $this->rootName(...)),
        ];
    }

    public function rootLocation(): ?Location
    {
        $rootLocationId = $this->rootLocationId();
        if (array_key_exists($rootLocationId, $this->locations)) {
            return $this->locations[$rootLocationId];
        }

        try {
            $location = $this->repository->sudo(
                static fn (Repository $repository): Location => $repository->getLocationService()->loadLocation($rootLocationId)
            );
        } catch (NotFoundException|UnauthorizedException) {
            $location = null;
        }

        return $this->locations[$rootLocationId] = $location;
    }

    /**
     * The root content's name in the siteaccess languages (what `ibexa_content_name()` prints), or null without a root.
     */
    public function rootName(): ?string
    {
        $rootLocationId = $this->rootLocationId();
        if (array_key_exists($rootLocationId, $this->names)) {
            return $this->names[$rootLocationId];
        }

        $location = $this->rootLocation();
        $name = null;
        if ($location !== null) {
            try {
                $name = $this->repository->sudo(
                    fn (): string => (string) $this->translationHelper->getTranslatedContentNameByContentInfo($location->getContentInfo())
                );
            } catch (NotFoundException|UnauthorizedException) {
                $name = null;
            }
        }

        return $this->names[$rootLocationId] = $name;
    }

    public function reset(): void
    {
        $this->locations = [];
        $this->names = [];
    }

    private function rootLocationId(): int
    {
        return (int) $this->configResolver->getParameter('content.tree_root.location_id');
    }
}
