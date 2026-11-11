<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Twig;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\SearchService;
use Ibexa\Contracts\Core\Repository\URLAliasService;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\Field;
use Ibexa\Contracts\Core\Repository\Values\Content\Search\SearchHit;
use Ibexa\Contracts\Core\Repository\Values\Content\Search\SearchResult;
use Ibexa\Contracts\Core\Repository\Values\Content\URLAlias;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Core\Base\Exceptions\NotFoundException;
use Ibexa\Core\Base\Exceptions\UnauthorizedException;
use Ibexa\Core\FieldType\EmailAddress\Value as EmailValue;
use Ibexa\Core\FieldType\Relation\Value as RelationValue;
use Ibexa\Core\FieldType\RelationList\Value as RelationListValue;
use Ibexa\Core\Repository\Values\Content\Location;
use Ibexa\DesignHelse\Twig\ProjectInformationExtension;
use PHPUnit\Framework\TestCase;

final class ProjectInformationExtensionTest extends TestCase
{
    public function testReadsEmailAndLegalRelationsInDisplayOrder(): void
    {
        $item = $this->item([
            'email' => new EmailValue('info@helse.test'),
            'privacy' => new RelationListValue([390]),
            'terms' => new RelationValue(389),
            'cookies' => new RelationListValue([391]),
        ]);
        $extension = $this->extension($item, [
            390 => $this->location(401),
            389 => $this->location(402),
            391 => $this->location(403),
        ]);

        $info = $extension->projectInformation();

        self::assertSame('info@helse.test', $info['email']);
        self::assertSame(['privacy', 'terms', 'cookies'], array_keys($info['legal']));
        self::assertSame([401, 402, 403], array_map(static fn (Location $l): int => $l->id, array_values($info['legal'])));
    }

    public function testSkipsEmptyRelationsUnreadableTargetsAndHiddenLocations(): void
    {
        $item = $this->item([
            'email' => new EmailValue(''),
            'privacy' => new RelationListValue([]),
            'terms' => new RelationListValue([389]),
            'cookies' => new RelationListValue([391]),
        ]);
        $extension = $this->extension($item, [
            389 => new UnauthorizedException('content', 'read'),
            391 => $this->location(403, invisible: true),
        ]);

        self::assertSame(['email' => null, 'legal' => []], $extension->projectInformation());
    }

    public function testNoItemGivesNothing(): void
    {
        self::assertSame(['email' => null, 'legal' => []], $this->extension(null, [])->projectInformation());
    }

    /**
     * The footer's configured legal paths: a URL alias inside the siteaccess' tree (root alias + path), or an absolute URL.
     */
    public function testAConfiguredPathResolvesOnlyAsAUrlAliasInsideTheTree(): void
    {
        $lookups = [];
        $aliases = $this->createMock(URLAliasService::class);
        $aliases->method('reverseLookup')->willReturn(new URLAlias(['path' => '/portal/']));
        $aliases->method('lookup')->willReturnCallback(static function (string $url) use (&$lookups): URLAlias {
            $lookups[] = $url;
            if ($url !== '/portal/legal/privacy') {
                throw new NotFoundException('URLAlias', $url);
            }

            return new URLAlias(['path' => $url]);
        });
        $extension = $this->extension(null, [136 => $this->location(136)], $aliases);

        self::assertTrue($extension->pathResolves('/legal/privacy'));
        self::assertFalse($extension->pathResolves('/privacy-policy'));
        self::assertTrue($extension->pathResolves('https://example.test/terms'));
        self::assertTrue($extension->pathResolves('//example.test/terms'));
        self::assertTrue($extension->pathResolves('mailto:legal@example.test'));
        self::assertFalse($extension->pathResolves(''));
        self::assertSame(['/portal/legal/privacy', '/portal/privacy-policy'], $lookups, 'absolute URLs are not looked up');
    }

    public function testAPathIsLookedUpOnceARequest(): void
    {
        $aliases = $this->createMock(URLAliasService::class);
        $aliases->method('reverseLookup')->willReturn(new URLAlias(['path' => '/']));
        $aliases->expects(self::exactly(2))->method('lookup')->willThrowException(new NotFoundException('URLAlias', '/privacy-policy'));
        $extension = $this->extension(null, [136 => $this->location(136)], $aliases);

        self::assertFalse($extension->pathResolves('/privacy-policy'));
        self::assertFalse($extension->pathResolves('/privacy-policy'));
        $extension->reset();
        self::assertFalse($extension->pathResolves('/privacy-policy'));
    }

    public function testARootWithoutAnAliasLooksThePathUpAsItIs(): void
    {
        $aliases = $this->createMock(URLAliasService::class);
        $aliases->method('reverseLookup')->willThrowException(new NotFoundException('URLAlias', 'root'));
        $aliases->expects(self::once())->method('lookup')->with('/privacy-policy')->willReturn(new URLAlias(['path' => '/privacy-policy']));

        self::assertTrue($this->extension(null, [136 => $this->location(136)], $aliases)->pathResolves('privacy-policy'));
    }

    /**
     * @param array<string, object> $values
     */
    private function item(array $values): Content
    {
        $content = $this->createMock(Content::class);
        $content->method('getField')->willReturnCallback(
            static fn (string $identifier): ?Field => isset($values[$identifier])
                ? new Field(['fieldDefIdentifier' => $identifier, 'value' => $values[$identifier]])
                : null
        );

        return $content;
    }

    private function location(int $id, bool $invisible = false): Location
    {
        return new Location(['id' => $id, 'invisible' => $invisible]);
    }

    /**
     * @param array<int, Location|\Throwable> $targets content id => main location, or the exception loading it throws
     */
    private function extension(?Content $item, array $targets, ?URLAliasService $aliases = null): ProjectInformationExtension
    {
        $search = $this->createMock(SearchService::class);
        $search->method('findContent')->willReturn(new SearchResult([
            'searchHits' => $item === null ? [] : [new SearchHit(['valueObject' => $item])],
            'totalCount' => $item === null ? 0 : 1,
        ]));

        $contentService = $this->createMock(ContentService::class);
        $contentService->method('loadContentInfo')->willReturnCallback(static function (int $id) use ($targets): ContentInfo {
            if ($targets[$id] instanceof \Throwable) {
                throw $targets[$id];
            }

            return new ContentInfo(['id' => $id, 'mainLocationId' => $targets[$id]->id, 'status' => ContentInfo::STATUS_PUBLISHED]);
        });

        $locations = [];
        foreach ($targets as $target) {
            if ($target instanceof Location) {
                $locations[$target->id] = $target;
            }
        }
        $locationService = $this->createMock(LocationService::class);
        $locationService->method('loadLocation')->willReturnCallback(static fn (int $id): Location => $locations[$id]);

        $repository = $this->createMock(Repository::class);
        $repository->method('sudo')->willReturnCallback(static fn (callable $callback) => $callback($repository));
        $repository->method('getSearchService')->willReturn($search);
        $repository->method('getContentService')->willReturn($contentService);
        $repository->method('getLocationService')->willReturn($locationService);
        $repository->method('getURLAliasService')->willReturn($aliases ?? $this->createMock(URLAliasService::class));

        $configResolver = $this->createMock(ConfigResolverInterface::class);
        $configResolver->method('hasParameter')->willReturn(true);
        $configResolver->method('getParameter')->with('content.tree_root.location_id')->willReturn(136);

        return new ProjectInformationExtension($repository, $configResolver);
    }
}
