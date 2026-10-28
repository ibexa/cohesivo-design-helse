<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Event;

use Ibexa\Contracts\Storefront\Menu\Event\ConfigureMenuEvent;
use Ibexa\Contracts\Storefront\Menu\ItemFactoryInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Adds "Settings" (the user settings list) to the storefront account menu, `ibexa_storefront.menu.user`.
 *
 * The stock menu has Orders, Shopping lists (the storefront's own subscriber, priority 0, which also reorders the
 * four items), Change password and Log out. This runs after it (lower priority) and puts Settings after the wish
 * lists, or after Orders without them, so the order is Orders, Wish lists, Settings, Change password, Log out. The
 * settings page is for a signed-in user (it redirects a visitor to the sign-in page), so a visitor gets no item. The
 * label is the Helse key; the knp template (storefront/knp_menu/account_menu) translates it.
 */
final class AccountMenuSubscriber implements EventSubscriberInterface
{
    public const string ITEM_SETTINGS = 'helse.account_menu.settings';

    private const string ITEM_ORDERS = 'ibexa_storefront.menu.user.orders';
    private const string ITEM_SHOPPING_LISTS = 'ibexa_storefront.menu.user.shopping_lists';
    private const string ITEM_CHANGE_PASSWORD = 'ibexa_storefront.menu.user.change_password';

    public function __construct(
        private readonly ItemFactoryInterface $itemFactory,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return ['ibexa.storefront.user_menu.configure' => ['onConfigure', -10]];
    }

    public function onConfigure(ConfigureMenuEvent $event): void
    {
        if (!$this->authorizationChecker->isGranted('IS_AUTHENTICATED_REMEMBERED')) {
            return;
        }

        $menu = $event->getMenu();
        $menu->addChild($this->itemFactory->createItem(self::ITEM_SETTINGS, [
            'route' => 'ibexa.user_settings.list',
            'label' => 'account.menu.settings',
        ]));

        // reorderChildren() wants every child named, so keep the others where they are and move only Settings.
        $order = array_values(array_diff(array_keys($menu->getChildren()), [self::ITEM_SETTINGS]));
        foreach ([self::ITEM_SHOPPING_LISTS, self::ITEM_ORDERS] as $after) {
            $position = array_search($after, $order, true);
            if ($position !== false) {
                array_splice($order, $position + 1, 0, self::ITEM_SETTINGS);
                $menu->reorderChildren($order);

                return;
            }
        }

        $position = array_search(self::ITEM_CHANGE_PASSWORD, $order, true);
        array_splice($order, $position === false ? count($order) : $position, 0, self::ITEM_SETTINGS);
        $menu->reorderChildren($order);
    }
}
