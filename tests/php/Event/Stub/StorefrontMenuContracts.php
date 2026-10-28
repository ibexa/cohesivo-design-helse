<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

// ibexa/storefront is a suggestion, not a dev dependency: stand-ins for the two menu contracts the account menu
// subscriber uses, declared only when the real ones are not installed (same names and the members the subscriber calls).

namespace Ibexa\Contracts\Storefront\Menu {
    use Knp\Menu\ItemInterface;

    if (!interface_exists(ItemFactoryInterface::class)) {
        interface ItemFactoryInterface
        {
            /**
             * @param array<string, mixed> $options
             */
            public function createItem(string $name, array $options = []): ItemInterface;
        }
    }
}

namespace Ibexa\Contracts\Storefront\Menu\Event {
    use Knp\Menu\ItemInterface;

    if (!class_exists(ConfigureMenuEvent::class)) {
        final class ConfigureMenuEvent
        {
            /**
             * @param array<string, mixed> $options
             */
            public function __construct(private readonly ItemInterface $menu, private readonly array $options = [])
            {
            }

            public function getMenu(): ItemInterface
            {
                return $this->menu;
            }

            /**
             * @return array<string, mixed>
             */
            public function getOptions(): array
            {
                return $this->options;
            }
        }
    }
}
