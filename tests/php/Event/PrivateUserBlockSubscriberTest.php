<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Event;

use Ibexa\DesignHelse\Event\PrivateUserBlockSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;

final class PrivateUserBlockSubscriberTest extends TestCase
{
    /** Stands in for fieldtype-page's BlockResponseEvent (not installed here): the two getters the subscriber reads. */
    private static function event(string $blockType, Response $response): object
    {
        return new class($blockType, $response) {
            public function __construct(private readonly string $type, private readonly Response $response)
            {
            }

            public function getBlockValue(): object
            {
                return new class($this->type) {
                    public function __construct(private readonly string $type)
                    {
                    }

                    public function getType(): string
                    {
                        return $this->type;
                    }
                };
            }

            public function getResponse(): Response
            {
                return $this->response;
            }
        };
    }

    /** What fieldtype-page's SetCacheHeadersResponseSubscriber leaves on a block response. */
    private static function sharedResponse(): Response
    {
        $response = new Response('<p>Anna</p>');
        $response->setPublic();
        $response->setSharedMaxAge(86400);
        $response->setVary(['X-User-Context-Hash', 'X-Editorial-Mode']);

        return $response;
    }

    public function testUserBlockResponseEndsPrivateWithoutASharedMaxAge(): void
    {
        $response = self::sharedResponse();
        (new PrivateUserBlockSubscriber())->onBlockResponse(self::event('user', $response));

        self::assertTrue($response->headers->hasCacheControlDirective('private'));
        self::assertFalse($response->headers->hasCacheControlDirective('public'));
        self::assertFalse($response->headers->hasCacheControlDirective('s-maxage'));
        self::assertNull($response->getMaxAge());
    }

    public function testOtherBlockTypesAreLeftUntouched(): void
    {
        foreach (['banner', 'user_profile', 'seenthis'] as $type) {
            $response = self::sharedResponse();
            (new PrivateUserBlockSubscriber())->onBlockResponse(self::event($type, $response));

            self::assertTrue($response->headers->hasCacheControlDirective('public'), $type);
            self::assertEquals(86400, $response->headers->getCacheControlDirective('s-maxage'), $type);
        }
    }

    public function testRunsAfterFieldtypePagesOwnCacheHeaderSubscriber(): void
    {
        // SetCacheHeadersResponseSubscriber::onBlockResponse is priority 0.
        $subscribed = PrivateUserBlockSubscriber::getSubscribedEvents();

        self::assertLessThan(0, $subscribed['ezplatform.ibexa_landing_page.block.response'][1]);
    }
}
