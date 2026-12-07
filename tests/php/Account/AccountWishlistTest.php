<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Account;

use Ibexa\Contracts\ProductCatalog\Permission\Policy\PolicyInterface;
use Ibexa\Contracts\ProductCatalog\PermissionResolverInterface;
use Ibexa\Contracts\ShoppingList\Permission\Policy\ShoppingList\Edit;
use Ibexa\DesignHelse\Account\AccountWishlist;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

require_once __DIR__ . '/Stub/ShoppingListPolicy.php';

final class AccountWishlistTest extends TestCase
{
    public function testSignedInWithTheEditPolicyHasAnAccountWishlist(): void
    {
        $resolver = $this->resolver(true);

        self::assertTrue((new AccountWishlist($this->checker(true), $resolver))->isAvailable());
        self::assertCount(1, $resolver->asked);
        self::assertInstanceOf(Edit::class, $resolver->asked[0]);
    }

    public function testSignedOutHasNone(): void
    {
        $resolver = $this->resolver(true);

        self::assertFalse((new AccountWishlist($this->checker(false), $resolver))->isAvailable());
        self::assertSame([], $resolver->asked);
    }

    public function testSignedInWithoutTheEditPolicyHasNone(): void
    {
        self::assertFalse((new AccountWishlist($this->checker(true), $this->resolver(false)))->isAvailable());
    }

    public function testTheAnswerIsMemoisedUntilReset(): void
    {
        $resolver = $this->resolver(true);
        $wishlist = new AccountWishlist($this->checker(true), $resolver);

        $wishlist->isAvailable();
        $wishlist->isAvailable();
        self::assertCount(1, $resolver->asked);

        $wishlist->reset();
        $wishlist->isAvailable();
        self::assertCount(2, $resolver->asked);
    }

    private function checker(bool $signedIn): AuthorizationCheckerInterface
    {
        return new class($signedIn) implements AuthorizationCheckerInterface {
            public function __construct(private readonly bool $signedIn)
            {
            }

            public function isGranted(mixed $attribute, mixed $subject = null, ?\Symfony\Component\Security\Core\Authorization\AccessDecision $accessDecision = null): bool
            {
                return $this->signedIn && $attribute === 'IS_AUTHENTICATED_REMEMBERED';
            }
        };
    }

    private function resolver(bool $can): PermissionResolverInterface
    {
        return new class($can) implements PermissionResolverInterface {
            /** @var list<PolicyInterface> */
            public array $asked = [];

            public function __construct(private readonly bool $can)
            {
            }

            public function canUser(PolicyInterface $policy): bool
            {
                $this->asked[] = $policy;

                return $this->can;
            }

            public function assertPolicy(PolicyInterface $policy): void
            {
            }
        };
    }
}
