<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Controller;

use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\SearchService;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\Content\LocationQuery;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\Criterion;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\SortClause;
use Ibexa\Contracts\Core\Repository\Values\Content\Search\SearchHit;
use Ibexa\Contracts\Core\Repository\Values\Content\Search\SearchResult;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Contracts\HttpCache\Handler\ContentTagInterface;
use Ibexa\Contracts\Taxonomy\Search\Query\Criterion\TaxonomyEntryId;
use Ibexa\Contracts\Taxonomy\Service\TaxonomyServiceInterface;
use Ibexa\Contracts\Taxonomy\Value\TaxonomyEntry;
use Ibexa\Core\Base\Exceptions\UnauthorizedException;
use Ibexa\Core\Repository\Values\Content\Location;
use Ibexa\DesignHelse\Controller\PageCache;
use Ibexa\DesignHelse\Controller\TagController;
use Ibexa\Taxonomy\Exception\TaxonomyEntryNotFoundException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

final class TagControllerTest extends TestCase
{
    /** @var list<array{0: LocationQuery, 1: array<string, mixed>}> */
    private array $searchCalls = [];

    /** @var array<string, mixed> */
    private array $rendered = [];

    private function entry(array $names = ['eng-GB' => 'Featured Stories', 'nor-NO' => 'Utvalgte historier']): TaxonomyEntry
    {
        return new TaxonomyEntry(92, 'featured-stories', 'Featured Stories', 'eng-GB', $names, null, $this->createStub(Content::class), 'tags');
    }

    private function controller(?\Throwable $loadFailure = null, int $total = 3, bool $withTaxonomy = true, ?PageCache $cache = null): TagController
    {
        $searchService = $this->createStub(SearchService::class);
        $searchService->method('findLocations')->willReturnCallback(
            function (LocationQuery $query, array $languageFilter = []) use ($total): SearchResult {
                $this->searchCalls[] = [$query, $languageFilter];
                $hits = [];
                for ($i = $query->offset; $i < min($total, $query->offset + $query->limit); ++$i) {
                    $hits[] = new SearchHit(['valueObject' => new Location(['id' => 100 + $i])]);
                }

                return new SearchResult(['searchHits' => $hits, 'totalCount' => $total]);
            }
        );

        $locationService = $this->createStub(LocationService::class);
        $locationService->method('loadLocation')->willReturnCallback(
            static fn (int $id): Location => new Location(['id' => $id, 'pathString' => '/1/' . $id . '/'])
        );

        $config = $this->createStub(ConfigResolverInterface::class);
        $config->method('getParameter')->willReturnCallback(static fn (string $name): mixed => [
            'languages' => ['nor-NO', 'eng-GB'],
            'content.tree_root.location_id' => 42,
        ][$name]);

        $taxonomy = $this->createStub(TaxonomyServiceInterface::class);
        $taxonomy->method('loadEntryByIdentifier')->willReturnCallback(
            function (string $identifier, ?string $taxonomyName = null) use ($loadFailure): TaxonomyEntry {
                self::assertSame('tags', $taxonomyName, 'only the tags taxonomy has tag pages');
                if ($loadFailure !== null) {
                    throw $loadFailure;
                }

                return $this->entry();
            }
        );

        return new TagController($searchService, $locationService, $config, $this->recordingTwig(), $withTaxonomy ? $taxonomy : null, $cache);
    }

    private function recordingTwig(): Environment
    {
        $test = $this;

        return new class($test) extends Environment {
            public function __construct(private TagControllerTest $test)
            {
                parent::__construct(new ArrayLoader([]));
            }

            public function render($name, array $context = []): string
            {
                $this->test->record($name, $context);

                return 'rendered';
            }
        };
    }

    /**
     * @param array<string, mixed> $context
     */
    public function record(string $name, array $context): void
    {
        $this->rendered = ['template' => $name] + $context;
    }

    public function testTheTagPageListsTheTaggedLocationsOfTheSiteNewestFirst(): void
    {
        $response = $this->controller()(new Request(), 'featured-stories');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('@ibexadesign/tag/index.html.twig', $this->rendered['template']);
        self::assertSame('Utvalgte historier', $this->rendered['tag_name'], 'the name in the first siteaccess language');
        self::assertSame(3, $this->rendered['pager']->getNbResults());

        [$query, $languages] = $this->searchCalls[0];
        self::assertSame(['languages' => ['nor-NO', 'eng-GB'], 'useAlwaysAvailable' => true], $languages);
        self::assertInstanceOf(Criterion\LogicalAnd::class, $query->filter);
        $criteria = $query->filter->criteria;
        self::assertInstanceOf(TaxonomyEntryId::class, $criteria[0]);
        self::assertSame([92], $criteria[0]->value);
        self::assertEquals(new Criterion\Subtree('/1/42/'), $criteria[1]);
        self::assertEquals(new Criterion\Visibility(Criterion\Visibility::VISIBLE), $criteria[2]);
        self::assertEquals(new Criterion\Location\IsMainLocation(Criterion\Location\IsMainLocation::MAIN), $criteria[3]);
        self::assertEquals([new SortClause\DatePublished(LocationQuery::SORT_DESC)], $query->sortClauses);
    }

    public function testThePageIsCachedAsAContentViewAndTaggedWithTheLocationsItLists(): void
    {
        $config = $this->createStub(ConfigResolverInterface::class);
        $config->method('getParameter')->willReturnMap([
            ['content.view_cache', null, null, true],
            ['content.ttl_cache', null, null, true],
            ['content.default_ttl', null, null, 600],
        ]);
        $tagger = $this->createMock(ContentTagInterface::class);
        $tagger->expects(self::once())->method('addLocationTags')->with([112, 113]);

        $response = $this->controller(total: 14, cache: new PageCache($config, $tagger))(new Request(['page' => '2']), 'featured-stories');

        self::assertTrue($response->headers->hasCacheControlDirective('public'));
        self::assertSame('600', $response->headers->getCacheControlDirective('s-maxage'));
    }

    public function testTheListIsPagedTwelveAPage(): void
    {
        $this->controller(total: 30)(new Request(['page' => '2']), 'featured-stories');

        self::assertSame(2, $this->rendered['pager']->getCurrentPage());
        self::assertSame(TagController::PER_PAGE, $this->rendered['pager']->getMaxPerPage());
        self::assertCount(12, iterator_to_array($this->rendered['pager']->getCurrentPageResults()));
    }

    /**
     * @return iterable<string, array{mixed, int}>
     */
    public static function pages(): iterable
    {
        yield 'past the end' => ['9', 3];
        yield 'not a number' => ['two', 1];
        yield 'zero' => ['0', 1];
        yield 'an array' => [['2'], 1];
    }

    /**
     * @dataProvider pages
     */
    public function testAnUnusablePageNumberShowsAPageThatExists(mixed $page, int $expected): void
    {
        $this->controller(total: 30)(new Request(['page' => $page]), 'featured-stories');

        self::assertSame($expected, $this->rendered['pager']->getCurrentPage());
    }

    public function testAnUnknownTagIsA404(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->controller(TaxonomyEntryNotFoundException::createWithIdentifier('nope', 'tags'))(new Request(), 'nope');
    }

    public function testATagTheVisitorMayNotReadIsA404(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->controller(new UnauthorizedException('taxonomy', 'read'))(new Request(), 'featured-stories');
    }

    public function testWithoutTaxonomyEveryTagIsA404(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->controller(withTaxonomy: false)(new Request(), 'featured-stories');
    }

    public function testTheNameFallsBackToTheMainName(): void
    {
        self::assertSame('Featured Stories', TagController::name($this->entry(['eng-GB' => ' ']), ['fre-FR', 'eng-GB']));
    }
}
