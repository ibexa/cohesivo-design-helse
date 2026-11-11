<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Twig;

use Ibexa\Contracts\Core\Repository\Exceptions\InvalidArgumentException;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\Exceptions\UnauthorizedException;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\Content\Location;
use Ibexa\Contracts\Core\Repository\Values\Content\Query;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Reads the footer's e-mail address and legal links from the `project_information` content item (the editor-managed
 * item under the site root that prototype-base also reads).
 *
 * prototype-base's `prototype_project_information_param()` turns every field into a string through `->text`. On
 * Cohesivo 6 that loses two of the footer's fields: the e-mail field type is `ibexa_email` (prototype-base still
 * matches the 5.x `ezemail` name and so falls back to `->text`, which an e-mail value does not have), and the
 * privacy, terms and cookies fields are relations, which have no text at all. This reads those fields by their
 * value objects instead, so the footer shows what the headless app shows from the same item.
 *
 * Both answers are remembered for the request (the footer is on every page; reset between requests by
 * `kernel.reset`): each is a sudo search or URL alias lookup.
 */
final class ProjectInformationExtension extends AbstractExtension implements ResetInterface
{
    private const string CONTENT_TYPE = 'project_information';
    public const array LEGAL_FIELDS = ['privacy', 'terms', 'cookies'];

    /** @var array{email: ?string, legal: array<string, Location>}|null */
    private ?array $information = null;

    /** @var array<string, bool> path => resolves */
    private array $resolves = [];

    public function __construct(
        private readonly Repository $repository,
        private readonly ConfigResolverInterface $configResolver,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('helse_project_information', $this->projectInformation(...)),
            new TwigFunction('helse_path_resolves', $this->pathResolves(...)),
        ];
    }

    public function reset(): void
    {
        $this->information = null;
        $this->resolves = [];
    }

    /**
     * @return array{email: ?string, legal: array<string, Location>} `legal` is keyed by field identifier, in
     *     privacy/terms/cookies order, and holds only relations whose target the visitor may read
     */
    public function projectInformation(): array
    {
        if ($this->information !== null) {
            return $this->information;
        }
        $content = $this->findItem();

        return $this->information = $content === null
            ? ['email' => null, 'legal' => []]
            : ['email' => $this->email($content), 'legal' => $this->legalLocations($content)];
    }

    private function findItem(): ?Content
    {
        if (!$this->configResolver->hasParameter('content.tree_root.location_id')) {
            return null;
        }
        $rootLocationId = (int) $this->configResolver->getParameter('content.tree_root.location_id');

        // sudo(): the item is configuration, not a page, so anonymous visitors usually cannot read it directly.
        // prototype-base reads it the same way.
        $result = $this->repository->sudo(static fn (Repository $repository) => $repository->getSearchService()->findContent(
            new Query([
                'filter' => new Query\Criterion\LogicalAnd([
                    new Query\Criterion\ContentTypeIdentifier(self::CONTENT_TYPE),
                    new Query\Criterion\ParentLocationId($rootLocationId),
                ]),
                'limit' => 1,
            ])
        ));
        $item = $result->searchHits[0]->valueObject ?? null;

        return $item instanceof Content ? $item : null;
    }

    private function email(Content $content): ?string
    {
        $value = $content->getField('email')?->value;
        $email = is_object($value) && property_exists($value, 'email') ? trim((string) $value->email) : '';

        return $email !== '' ? $email : null;
    }

    /**
     * @return array<string, Location>
     */
    private function legalLocations(Content $content): array
    {
        $locations = [];
        foreach (self::LEGAL_FIELDS as $identifier) {
            $contentId = $this->firstRelation($content, $identifier);
            $location = $contentId !== null ? $this->mainLocation($contentId) : null;
            if ($location !== null) {
                $locations[$identifier] = $location;
            }
        }

        return $locations;
    }

    /**
     * Accepts both relation field types: Relation (`destinationContentId`) and RelationList (`destinationContentIds`).
     */
    private function firstRelation(Content $content, string $identifier): ?int
    {
        $value = $content->getField($identifier)?->value;
        if (!is_object($value)) {
            return null;
        }
        if (property_exists($value, 'destinationContentIds') && is_array($value->destinationContentIds)) {
            $id = $value->destinationContentIds[0] ?? null;
        } else {
            $id = property_exists($value, 'destinationContentId') ? $value->destinationContentId : null;
        }

        return is_numeric($id) ? (int) $id : null;
    }

    /**
     * Loaded as the current user, unlike the item itself: a legal page the visitor cannot read gets no link.
     */
    private function mainLocation(int $contentId): ?Location
    {
        try {
            $contentInfo = $this->repository->getContentService()->loadContentInfo($contentId);
            $mainLocationId = $contentInfo->getMainLocationId();
            if ($mainLocationId === null || !$contentInfo->isPublished()) {
                return null;
            }
            $location = $this->repository->getLocationService()->loadLocation($mainLocationId);
        } catch (NotFoundException | UnauthorizedException) {
            return null;
        }

        return $location->isInvisible() ? null : $location;
    }

    /**
     * Whether a configured legal path (prototype-base's `project_information.privacy` / `.terms` settings, used when the
     * siteaccess has no `project_information` item) leads anywhere, so the footer never links to a 404. An absolute
     * URL is not checked. A path is a URL alias inside the siteaccess' content tree: prototype-base's defaults
     * (`/privacy-policy`, `/terms-and-conditions`) exist in no demo tree, and on the corporate portal, whose tree root
     * has no `project_information` item, they were the only legal links. A Symfony route path is not looked up.
     */
    public function pathResolves(string $path): bool
    {
        $path = trim($path);
        if ($path === '') {
            return false;
        }
        if (preg_match('#^([a-z][a-z0-9+.-]*:|//)#i', $path) === 1) {
            return true;
        }
        if (array_key_exists($path, $this->resolves)) {
            return $this->resolves[$path];
        }

        try {
            $this->repository->getURLAliasService()->lookup($this->treeRootPrefix() . '/' . ltrim($path, '/'));
        } catch (NotFoundException | InvalidArgumentException) {
            return $this->resolves[$path] = false;
        }

        return $this->resolves[$path] = true;
    }

    /**
     * The URL alias of the siteaccess' tree root without its trailing slash (`''` for the repository root, or when the
     * root has no alias), as Cohesivo prefixes a path inside the tree.
     */
    private function treeRootPrefix(): string
    {
        if (!$this->configResolver->hasParameter('content.tree_root.location_id')) {
            return '';
        }
        $rootLocationId = (int) $this->configResolver->getParameter('content.tree_root.location_id');

        try {
            $alias = $this->repository->sudo(static fn (Repository $repository) => $repository->getURLAliasService()->reverseLookup(
                $repository->getLocationService()->loadLocation($rootLocationId)
            ));
        } catch (NotFoundException | UnauthorizedException) {
            return '';
        }

        return rtrim($alias->path, '/');
    }
}
