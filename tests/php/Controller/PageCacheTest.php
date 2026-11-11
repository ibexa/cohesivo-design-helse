<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Controller;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Contracts\HttpCache\Handler\ContentTagInterface;
use Ibexa\DesignHelse\Controller\PageCache;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;

final class PageCacheTest extends TestCase
{
    private function cache(bool $viewCache, bool $ttlCache = true, ?ContentTagInterface $tagger = null): PageCache
    {
        $config = $this->createStub(ConfigResolverInterface::class);
        $config->method('getParameter')->willReturnMap([
            ['content.view_cache', null, null, $viewCache],
            ['content.ttl_cache', null, null, $ttlCache],
            ['content.default_ttl', null, null, 120],
        ]);

        return new PageCache($config, $tagger);
    }

    public function testWithViewCacheTheResponseIsPublicForTheDefaultTtl(): void
    {
        $response = $this->cache(true)->configure(new Response());

        self::assertTrue($response->headers->hasCacheControlDirective('public'));
        self::assertSame('120', $response->headers->getCacheControlDirective('s-maxage'));
    }

    public function testWithoutTtlCacheThereIsNoSharedMaxAge(): void
    {
        $response = $this->cache(true, false)->configure(new Response());

        self::assertTrue($response->headers->hasCacheControlDirective('public'));
        self::assertFalse($response->headers->hasCacheControlDirective('s-maxage'));
    }

    public function testWithoutViewCacheTheResponseStaysPrivateAndUntagged(): void
    {
        $tagger = $this->createMock(ContentTagInterface::class);
        $tagger->expects(self::never())->method('addLocationTags');

        $response = $this->cache(false, tagger: $tagger)->configure(new Response(), [5]);

        self::assertTrue($response->headers->hasCacheControlDirective('private'));
    }
}
