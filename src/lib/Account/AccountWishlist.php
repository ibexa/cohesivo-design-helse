<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Account;

use Ibexa\Contracts\ProductCatalog\PermissionResolverInterface;
use Ibexa\Contracts\ShoppingList\Permission\Policy\ShoppingList\Edit;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Whether the visitor has a shopping list of their own: signed in and allowed to edit shopping lists. A signed-in user
 * without the policy (an editor, a corporate member) has none and keeps the browser's saved list. The check is the one
 * the storefront's PermissionsViewSubscriber makes for `can_edit_shopping_list`. Memoised for the request (kernel.reset).
 */
final class AccountWishlist
{
    private ?bool $available = null;

    public function __construct(
        private readonly AuthorizationCheckerInterface $authorizationChecker,
        private readonly PermissionResolverInterface $permissionResolver,
    ) {
    }

    public function isAvailable(): bool
    {
        return $this->available ??= $this->authorizationChecker->isGranted('IS_AUTHENTICATED_REMEMBERED')
            && $this->permissionResolver->canUser(new Edit());
    }

    public function reset(): void
    {
        $this->available = null;
    }
}
