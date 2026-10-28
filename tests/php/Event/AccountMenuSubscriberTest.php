<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Event;

require_once __DIR__ . '/Stub/StorefrontMenuContracts.php';

use Ibexa\Contracts\Storefront\Menu\Event\ConfigureMenuEvent;
use Ibexa\Contracts\Storefront\Menu\ItemFactoryInterface;
use Ibexa\DesignHelse\Event\AccountMenuSubscriber;
use Knp\Menu\ItemInterface;
use Knp\Menu\MenuFactory;
use Knp\Menu\MenuItem;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final class AccountMenuSubscriberTest extends TestCase
{
    private const ORDERS = 'ibexa_storefront.menu.user.orders';
    private const SHOPPING_LISTS = 'ibexa_storefront.menu.user.shopping_lists';
    private const CHANGE_PASSWORD = 'ibexa_storefront.menu.user.change_password';
    private const LOGOUT = 'ibexa_storefront.menu.user.logout';
    private const SETTINGS = 'helse.account_menu.settings';

    public function testSubscribesAfterTheStockUserMenuSubscriber(): void
    {
        self::assertSame(
            ['ibexa.storefront.user_menu.configure' => ['onConfigure', -10]],
            AccountMenuSubscriber::getSubscribedEvents()
        );
    }

    public function testAddsSettingsAfterWishListsAndBeforeChangePassword(): void
    {
        $menu = $this->menu([self::ORDERS, self::SHOPPING_LISTS, self::CHANGE_PASSWORD, self::LOGOUT]);

        $factory = $this->itemFactory();
        $this->subscriber(true, $factory)->onConfigure(new ConfigureMenuEvent($menu, []));

        self::assertSame(
            [self::ORDERS, self::SHOPPING_LISTS, self::SETTINGS, self::CHANGE_PASSWORD, self::LOGOUT],
            array_keys($menu->getChildren())
        );
        self::assertSame(
            [self::SETTINGS => ['route' => 'ibexa.user_settings.list', 'label' => 'account.menu.settings']],
            $factory->created,
            'the item is created through the storefront item factory, with the route and the Helse label key'
        );
    }

    public function testWithoutShoppingListsSettingsFollowsOrders(): void
    {
        $menu = $this->menu([self::ORDERS, self::CHANGE_PASSWORD, self::LOGOUT]);

        $this->subscriber(true)->onConfigure(new ConfigureMenuEvent($menu, []));

        self::assertSame(
            [self::ORDERS, self::SETTINGS, self::CHANGE_PASSWORD, self::LOGOUT],
            array_keys($menu->getChildren())
        );
    }

    public function testAnItemAnotherSubscriberAddedKeepsItsPlace(): void
    {
        $menu = $this->menu([self::ORDERS, self::SHOPPING_LISTS, 'app.quick_order', self::CHANGE_PASSWORD, self::LOGOUT]);

        $this->subscriber(true)->onConfigure(new ConfigureMenuEvent($menu, []));

        self::assertSame(
            [self::ORDERS, self::SHOPPING_LISTS, self::SETTINGS, 'app.quick_order', self::CHANGE_PASSWORD, self::LOGOUT],
            array_keys($menu->getChildren())
        );
    }

    public function testAnAnonymousVisitorGetsNoSettingsItem(): void
    {
        $menu = $this->menu([self::ORDERS, self::SHOPPING_LISTS, self::CHANGE_PASSWORD, self::LOGOUT]);

        $this->subscriber(false)->onConfigure(new ConfigureMenuEvent($menu, []));

        self::assertSame(
            [self::ORDERS, self::SHOPPING_LISTS, self::CHANGE_PASSWORD, self::LOGOUT],
            array_keys($menu->getChildren())
        );
    }

    public function testAsksForTheSameCheckAsTheHeader(): void
    {
        $checker = $this->createMock(AuthorizationCheckerInterface::class);
        $checker->expects(self::once())->method('isGranted')->with('IS_AUTHENTICATED_REMEMBERED')->willReturn(false);

        (new AccountMenuSubscriber($this->itemFactory(), $checker))
            ->onConfigure(new ConfigureMenuEvent($this->menu([self::ORDERS]), []));
    }

    /**
     * @param list<string> $names
     */
    private function menu(array $names): MenuItem
    {
        $menu = new MenuItem('root', new MenuFactory());
        foreach ($names as $name) {
            $menu->addChild($name, ['label' => $name]);
        }

        return $menu;
    }

    private function subscriber(bool $signedIn, ?ItemFactoryInterface $factory = null): AccountMenuSubscriber
    {
        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturn($signedIn);

        return new AccountMenuSubscriber($factory ?? $this->itemFactory(), $checker);
    }

    /**
     * Builds real Knp items and records the options each one was created with (the routing extension that would turn
     * `route` into a URI is not part of a bare MenuFactory).
     */
    private function itemFactory(): ItemFactoryInterface
    {
        return new class() implements ItemFactoryInterface {
            /** @var array<string, array<string, mixed>> */
            public array $created = [];

            public function createItem(string $name, array $options = []): ItemInterface
            {
                $this->created[$name] = $options;

                return (new MenuFactory())->createItem($name, ['label' => $options['label'] ?? $name]);
            }
        };
    }
}
