<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Event;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Keeps the Page Builder `user` block (the profile card, blocks/user/profile) out of shared caches.
 *
 * fieldtype-page's SetCacheHeadersResponseSubscriber makes every block fragment public, with
 * `s-maxage = content.default_ttl` and `Vary: X-User-Context-Hash`. That hash identifies a role set, not a person, so
 * two signed-in users with the same roles would be served each other's name and e-mail from Varnish or Fastly. This
 * runs after it (lower priority) and makes the `user` block response private. The event class is fieldtype-page's
 * BlockResponseEvent; it is read by its getters only, so this library needs no dependency on that package.
 */
final class PrivateUserBlockSubscriber implements EventSubscriberInterface
{
    private const string EVENT = 'ezplatform.ibexa_landing_page.block.response'; // BlockResponseEvents::BLOCK_RESPONSE

    public static function getSubscribedEvents(): array
    {
        return [self::EVENT => ['onBlockResponse', -10]];
    }

    public function onBlockResponse(object $event): void
    {
        if ($event->getBlockValue()->getType() !== 'user') {
            return;
        }

        $response = $event->getResponse();
        $response->setPrivate();
        $response->headers->removeCacheControlDirective('s-maxage');
        $response->headers->removeCacheControlDirective('max-age');
    }
}
