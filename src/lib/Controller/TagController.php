<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Controller;

use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\Exceptions\UnauthorizedException;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\SearchService;
use Ibexa\Contracts\Core\Repository\Values\Content\LocationQuery;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\Criterion;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\SortClause;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Contracts\Taxonomy\Search\Query\Criterion\TaxonomyEntryId;
use Ibexa\Contracts\Taxonomy\Service\TaxonomyServiceInterface;
use Ibexa\Contracts\Taxonomy\Value\TaxonomyEntry;
use Ibexa\Core\Pagination\Pagerfanta\LocationSearchAdapter;
use Pagerfanta\Pagerfanta;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;

/**
 * The tag page (`/<siteaccess>/tags/<identifier>`, route `helse.tag`): every page of the site tagged with one entry of
 * the `tags` taxonomy, newest first, as cards, 12 a page. The tag chips of the full views, cards and featured panels
 * link here.
 *
 * A tag's own content item lives outside the site tree (`/taxonomy/tags/…`, a section visitors cannot read), so the
 * page is a route of its own rather than the tag's location. Only the tag's own items are listed, not those of its
 * child tags. SearchService filters the hits by the visitor's read permissions; an unknown identifier, a tag the
 * visitor may not read and an install without taxonomy are a 404.
 *
 * Cached as a content view ({@see PageCache}), tagged with the locations it lists.
 */
final class TagController
{
    public const string TAXONOMY = 'tags';
    public const int PER_PAGE = 12;

    private const string TEMPLATE = '@ibexadesign/tag/index.html.twig';

    public function __construct(
        private readonly SearchService $searchService,
        private readonly LocationService $locationService,
        private readonly ConfigResolverInterface $configResolver,
        private readonly Environment $twig,
        private readonly ?TaxonomyServiceInterface $taxonomyService = null,
        private readonly ?PageCache $cache = null,
    ) {
    }

    public function __invoke(Request $request, string $identifier): Response
    {
        $entry = $this->entry($identifier);
        /** @var list<string> $languages */
        $languages = $this->configResolver->getParameter('languages');

        $pager = new Pagerfanta(new LocationSearchAdapter($this->query($entry), $this->searchService, [
            'languages' => $languages,
            'useAlwaysAvailable' => true,
        ]));
        $pager->setMaxPerPage(self::PER_PAGE);
        // A page past the end shows the last one rather than an error; anything that is not a number is page 1.
        $pager->setNormalizeOutOfRangePages(true);
        $page = $request->query->all()['page'] ?? 1;
        $pager->setCurrentPage(is_string($page) && ctype_digit($page) && (int)$page > 0 ? (int)$page : 1);

        $response = new Response($this->twig->render(self::TEMPLATE, [
            'tag' => $entry,
            'tag_name' => self::name($entry, $languages),
            'pager' => $pager,
        ]));
        $locationIds = [];
        foreach ($pager->getCurrentPageResults() as $location) {
            $locationIds[] = (int)$location->id;
        }

        return $this->cache?->configure($response, $locationIds) ?? $response;
    }

    /**
     * The entry's name in the first siteaccess language it has, else its main name.
     *
     * @param list<string> $languages
     */
    public static function name(TaxonomyEntry $entry, array $languages): string
    {
        $names = $entry->getNames();
        foreach ($languages as $language) {
            if (trim((string)($names[$language] ?? '')) !== '') {
                return trim((string)$names[$language]);
            }
        }

        return $entry->getName();
    }

    private function entry(string $identifier): TaxonomyEntry
    {
        if ($this->taxonomyService === null) {
            throw new NotFoundHttpException('Taxonomy is not installed.');
        }

        try {
            return $this->taxonomyService->loadEntryByIdentifier($identifier, self::TAXONOMY);
        } catch (NotFoundException|UnauthorizedException $e) {
            throw new NotFoundHttpException(sprintf('No tag "%s".', $identifier), $e);
        }
    }

    private function query(TaxonomyEntry $entry): LocationQuery
    {
        $treeRoot = $this->locationService->loadLocation(
            (int)$this->configResolver->getParameter('content.tree_root.location_id')
        );

        $query = new LocationQuery();
        $query->filter = new Criterion\LogicalAnd([
            new TaxonomyEntryId([$entry->getId()], self::TAXONOMY),
            new Criterion\Subtree($treeRoot->pathString),
            new Criterion\Visibility(Criterion\Visibility::VISIBLE),
            new Criterion\Location\IsMainLocation(Criterion\Location\IsMainLocation::MAIN),
        ]);
        $query->sortClauses = [new SortClause\DatePublished(LocationQuery::SORT_DESC)];

        return $query;
    }
}
