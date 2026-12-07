<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Account;

use Ibexa\DesignHelse\Account\AccountGateSubscriber;
use Ibexa\DesignHelse\SiteAccess\HelseDesign;
use Ibexa\Tests\DesignHelse\SiteAccess\HelseDesignTest;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class AccountGateSubscriberTest extends TestCase
{
    private static function subscriber(bool $granted, string $design = 'helse', bool $enabled = true): AccountGateSubscriber
    {
        $checker = new class($granted) implements AuthorizationCheckerInterface {
            public function __construct(private readonly bool $granted)
            {
            }

            public function isGranted(mixed $attribute, mixed $subject = null, ?\Symfony\Component\Security\Core\Authorization\AccessDecision $accessDecision = null): bool
            {
                return $this->granted;
            }
        };

        return new AccountGateSubscriber($checker, new HelseDesign(HelseDesignTest::resolver($design), HelseDesignTest::DESIGNS), $enabled);
    }

    private static function event(string $route, int $type = HttpKernelInterface::MAIN_REQUEST, string $method = 'GET', bool $xhr = false): RequestEvent
    {
        $request = Request::create('/en/anything', $method);
        $request->attributes->set('_route', $route);
        if ($xhr) {
            $request->headers->set('X-Requested-With', 'XMLHttpRequest');
        }

        return new RequestEvent(new class() implements HttpKernelInterface {
            public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
            {
                return new Response();
            }
        }, $request, $type);
    }

    public function testASignedOutVisitorOnAnAccountRouteIsDenied(): void
    {
        $this->expectException(AccessDeniedException::class);

        self::subscriber(false)->onRequest(self::event('ibexa.storefront.order.list'));
    }

    public function testEveryListedRouteIsGated(): void
    {
        foreach (AccountGateSubscriber::ROUTES as $route) {
            try {
                self::subscriber(false)->onRequest(self::event($route));
                self::fail($route . ' is not gated');
            } catch (AccessDeniedException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testASignedInVisitorPasses(): void
    {
        self::subscriber(true)->onRequest(self::event('ibexa.storefront.order.list'));

        $this->addToAssertionCount(1);
    }

    public function testOtherRoutesPass(): void
    {
        self::subscriber(false)->onRequest(self::event('ibexa.content.view'));

        $this->addToAssertionCount(1);
    }

    public function testSubRequestsPass(): void
    {
        self::subscriber(false)->onRequest(self::event('ibexa.storefront.order.list', HttpKernelInterface::SUB_REQUEST));

        $this->addToAssertionCount(1);
    }

    public function testXmlHttpRequestsPass(): void
    {
        self::subscriber(false)->onRequest(self::event('ibexa.shopping_list.list', xhr: true));

        $this->addToAssertionCount(1);
    }

    public function testNonSafeMethodsPass(): void
    {
        self::subscriber(false)->onRequest(self::event('ibexa.storefront.order.list', method: 'POST'));

        $this->addToAssertionCount(1);
    }

    public function testHeadRequestsAreGated(): void
    {
        $this->expectException(AccessDeniedException::class);

        self::subscriber(false)->onRequest(self::event('ibexa.storefront.order.list', method: 'HEAD'));
    }

    public function testANonHelseSiteaccessPasses(): void
    {
        self::subscriber(false, 'admin')->onRequest(self::event('ibexa.storefront.order.list'));

        $this->addToAssertionCount(1);
    }

    public function testTheParameterSwitchesItOff(): void
    {
        self::subscriber(false, 'helse', false)->onRequest(self::event('ibexa.storefront.order.list'));

        $this->addToAssertionCount(1);
    }

    public function testItRunsAfterTheFirewall(): void
    {
        // The firewall listener is at priority 8: the token must exist before the gate asks for it.
        self::assertLessThan(8, AccountGateSubscriber::getSubscribedEvents()[KernelEvents::REQUEST][1]);
    }
}
