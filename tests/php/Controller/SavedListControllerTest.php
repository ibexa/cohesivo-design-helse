<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Controller;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\DesignHelse\Controller\PageCache;
use Ibexa\DesignHelse\Controller\SavedListController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * The saved list page is a frame the browser fills, so the same HTML serves every visitor of a URL and may be cached
 * as a content view. The template context itself is covered by Templates\SavedListTest.
 */
final class SavedListControllerTest extends TestCase
{
    private static function twig(): Environment
    {
        return new Environment(new ArrayLoader(['@ibexadesign/saved_list/index.html.twig' => 'frame']));
    }

    private function pageCache(): PageCache
    {
        $config = $this->createStub(ConfigResolverInterface::class);
        $config->method('getParameter')->willReturnMap([
            ['content.view_cache', null, null, true],
            ['content.ttl_cache', null, null, true],
            ['content.default_ttl', null, null, 300],
        ]);

        return new PageCache($config);
    }

    public function testWithAPageCacheTheFrameIsSharedForTheContentViewTtl(): void
    {
        $response = (new SavedListController(self::twig(), $this->pageCache()))(Request::create('/en/_helse/list'));

        self::assertSame('frame', $response->getContent());
        self::assertTrue($response->headers->hasCacheControlDirective('public'));
        self::assertSame('300', $response->headers->getCacheControlDirective('s-maxage'));
    }

    /**
     * A shared list is part of the URL (`?items=`), so its frame is as cacheable as the personal one.
     */
    public function testASharedListIsCachedToo(): void
    {
        $response = (new SavedListController(self::twig(), $this->pageCache()))(Request::create('/en/_helse/list?items=A1,B2'));

        self::assertTrue($response->headers->hasCacheControlDirective('public'));
    }

    public function testWithoutAPageCacheTheResponseKeepsSymfonysPrivateDefault(): void
    {
        $response = (new SavedListController(self::twig()))(Request::create('/en/_helse/list'));

        self::assertSame('frame', $response->getContent());
        self::assertTrue($response->headers->hasCacheControlDirective('private'));
        self::assertFalse($response->headers->hasCacheControlDirective('s-maxage'));
    }
}
