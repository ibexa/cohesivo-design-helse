<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

// ibexa/shopping-list is not a dev dependency: a stand-in for its `Edit` policy, declared only when the real one is
// not installed (same name, same module and function as the real class).

namespace Ibexa\Contracts\ShoppingList\Permission\Policy\ShoppingList {
    use Ibexa\Contracts\ProductCatalog\Permission\Policy\PolicyInterface;

    if (!class_exists(Edit::class)) {
        final class Edit implements PolicyInterface
        {
            public function __construct(private readonly ?object $shoppingList = null)
            {
            }

            public function getModule(): string
            {
                return 'shopping_list';
            }

            public function getFunction(): string
            {
                return 'edit';
            }

            public function getObject(): ?object
            {
                return $this->shoppingList;
            }

            public function getTargets(): array
            {
                return [];
            }
        }
    }
}
