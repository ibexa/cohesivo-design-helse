<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Account;

use Ibexa\DesignHelse\SiteAccess\HelseDesign;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Sends a signed-out visitor who opens a My account page to the sign-in page, and back after signing in.
 *
 * Most of these pages answer an anonymous visitor with an empty 200 (order list, shopping lists) or a bare 404. The
 * AccessDeniedException is handled by the firewall's exception listener, which for an anonymous token saves the full
 * request URI as the target path (safe, non-XHR requests only) and starts the form-login entry point; the Helse login
 * form posts no `_target_path`, so the visitor lands on the page they asked for. Runs after the firewall (priority 8)
 * has set the token. Only main GET/HEAD page loads are gated: XHR, REST and other methods get what they got before,
 * not a login redirect. The parameter `ibexa.design_helse.account_requires_login` switches the gate off.
 */
final class AccountGateSubscriber implements EventSubscriberInterface
{
    /** Account pages of the storefront, the shopping lists and the user settings (docs/dev/phase-6-inventory.md, 1). */
    public const array ROUTES = [
        'ibexa.storefront.order.list',
        'ibexa.storefront.order.detail',
        'ibexa.storefront.shopping_list.default',
        'ibexa.shopping_list.list',
        'ibexa.shopping_list.view',
        'ibexa.shopping_list.create',
        'ibexa.shopping_list.update',
        'ibexa.shopping_list.delete',
        'ibexa.shopping_list.add',
        'ibexa.user_profile.change_password',
        'ibexa.user_settings.list',
        'ibexa.user_settings.update',
    ];

    public function __construct(
        private readonly AuthorizationCheckerInterface $authorizationChecker,
        private readonly HelseDesign $helseDesign,
        private readonly bool $enabled,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onRequest', 0]];
    }

    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (
            !$this->enabled
            || !$event->isMainRequest()
            || !$request->isMethod('GET') && !$request->isMethod('HEAD')
            || $request->isXmlHttpRequest()
            || !in_array($request->attributes->get('_route'), self::ROUTES, true)
            || !$this->helseDesign->isActive()
            || $this->authorizationChecker->isGranted('IS_AUTHENTICATED_REMEMBERED')
        ) {
            return;
        }

        throw new AccessDeniedException();
    }
}
