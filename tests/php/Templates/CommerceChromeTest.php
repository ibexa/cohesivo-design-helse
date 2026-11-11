<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\ProductFixtures;
use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;
use Twig\Environment;
use Twig\TwigFilter;

/**
 * The storefront chrome Helse ships in helse_commerce: the header actions (wish list or saved list, account, mini cart),
 * the add to cart component and the shared storefront components the stock pages include.
 */
final class CommerceChromeTest extends TemplateTestCase
{
    private const string ACTIONS = '@ibexadesign/layout/header_actions.html.twig';
    private const string HEADER = '@ibexadesign/layout/header.html.twig';
    private const string MINICART = '@ibexadesign/cart/component/minicart/minicart.html.twig';
    private const string ADD_TO_CART = '@ibexadesign/cart/component/add_to_cart/add_to_cart.html.twig';
    private const string COMPONENTS = '@ibexadesign/storefront/component/';

    protected function configureTwig(Environment $twig): void
    {
        // product-catalog's filter: a Money in, the localized string out. Here the price doubles carry their string.
        $twig->addFilter(new TwigFilter('ibexa_format_price', static fn (?object $money): string => $money === null ? '' : (string)$money->formatted));
    }

    /**
     * @param array<string, callable> $functions
     *
     * @return array<string, callable>
     */
    private static function storefront(array $functions = []): array
    {
        return $functions + [
            'helse_has_storefront' => static fn (): bool => true,
            'helse_has_wishlist' => static fn (): bool => true,
            'helse_has_account_wishlist' => static fn (): bool => true,
            'is_granted' => static fn (string $attribute): bool => false,
            'ibexa_can_be_added_to_cart' => static fn (object $product): bool => true,
        ];
    }

    private function actions(array $functions = []): string
    {
        return $this->render(self::ACTIONS, [], self::storefront($functions));
    }

    public function testAnAnonymousVisitorIsOfferedTheLogin(): void
    {
        $html = $this->actions();

        self::assertMatchesRegularExpression('#<a href="login\?" class="icon-button header-actions__account" aria-label="account.signIn">#', $html);
        self::assertStringNotContainsString('ibexa.storefront.order.list', $html);
    }

    public function testASignedInVisitorGoesToTheOrderList(): void
    {
        $granted = [];
        $html = $this->actions(['is_granted' => static function (string $attribute) use (&$granted): bool {
            $granted[] = $attribute;

            return true;
        }]);

        self::assertMatchesRegularExpression('#<a href="ibexa.storefront.order.list\?" class="icon-button header-actions__account" aria-label="account.myAccount">#', $html);
        self::assertStringNotContainsString('href="login?"', $html);
        self::assertSame(['IS_AUTHENTICATED_REMEMBERED'], $granted, 'the same check as the stock user menu');
    }

    public function testAnAccountWishlistHeartOpensTheWishList(): void
    {
        $html = $this->actions();

        self::assertStringContainsString('href="ibexa.storefront.shopping_list.default?"', $html);
        self::assertStringNotContainsString('helse.saved_list', $html);
        self::assertStringNotContainsString('saved-list-count', $html);
    }

    public function testASignedOutVisitorsHeartOpensSavedProducts(): void
    {
        $html = $this->actions(['helse_has_account_wishlist' => static fn (): bool => false]);

        self::assertStringNotContainsString('ibexa.storefront.shopping_list.default', $html);
        self::assertMatchesRegularExpression('#<a href="helse.saved_list\?" class="icon-button saved-list-link" aria-label="savedList.indicatorAria">#', $html);
        self::assertStringContainsString('data-helse="saved-list-count"', $html);
    }

    public function testASignedInVisitorWithoutTheShoppingListPolicyKeepsSavedProducts(): void
    {
        // An editor or a corporate member: signed in, but helse_has_account_wishlist() is false.
        $html = $this->actions(['is_granted' => static fn (): bool => true, 'helse_has_account_wishlist' => static fn (): bool => false]);

        self::assertStringNotContainsString('shopping_list', $html);
        self::assertStringContainsString('class="icon-button saved-list-link"', $html);
        self::assertStringContainsString('href="ibexa.storefront.order.list?"', $html);
    }

    public function testTheActionsAreTheWishListTheAccountAndTheMiniCartInThatOrder(): void
    {
        $html = $this->actions();

        self::assertMatchesRegularExpression('#<div class="header-actions" data-helse="header-actions">#', $html);
        self::assertMatchesRegularExpression('#href="ibexa.storefront.shopping_list.default\?"[^>]*aria-label="account.wishlist".*href="login\?".*href="ibexa.cart.view\?"#s', $html);
        self::assertSame(3, substr_count($html, 'class="icon-button'));
    }

    public function testWithoutTheWishListTheSavedListLinkTakesItsPlace(): void
    {
        $html = $this->actions(['helse_has_wishlist' => static fn (): bool => false, 'helse_has_account_wishlist' => static fn (): bool => false]);

        self::assertStringNotContainsString('shopping_list', $html);
        self::assertMatchesRegularExpression('#<a href="helse.saved_list\?" class="icon-button saved-list-link" aria-label="savedList.indicatorAria">#', $html);
        self::assertMatchesRegularExpression('#<span class="saved-list-link__count" data-helse="saved-list-count" hidden></span>#', $html);
    }

    public function testWithoutTheStorefrontTheActionsAreEmpty(): void
    {
        self::assertSame('', trim($this->render(self::ACTIONS)));
    }

    public function testTheMiniCartCounterIsALiteralZeroForTheCartScriptToFill(): void
    {
        $html = $this->render(self::MINICART, [], self::storefront());

        self::assertMatchesRegularExpression('#<a href="ibexa.cart.view\?" class="icon-button ibexa-store-minicart ibexa-crt-minicart minicart">#', $html);
        self::assertMatchesRegularExpression('#<span class="minicart__counter ibexa-crt-minicart__counter ibexa-store-minicart__counter" data-helse="minicart-count" data-count="0">0</span>#', $html);
        self::assertMatchesRegularExpression('#<span class="sr-only">cart.title</span>#', $html);
        self::assertStringContainsString('ibexa-store-minicart__image', $html);
    }

    public function testTheMiniCartCountIsZeroWhateverTheContextSays(): void
    {
        $html = $this->render(self::MINICART, ['count' => 7, 'cart' => (object)['identifier' => 'x']], self::storefront());

        self::assertMatchesRegularExpression('#data-count="0">0</span>#', $html);
        self::assertStringNotContainsString('>7<', $html);
    }

    /**
     * Below 40rem the header bar hides its account icon (`_commerce-header.scss`), so the mobile slide-over's foot carries
     * the same link: login for a visitor, the order list once signed in, on the same security check.
     */
    public function testTheMobileMenuOffersTheLoginToAnAnonymousVisitor(): void
    {
        $html = $this->render(self::HEADER, [], self::storefront());

        self::assertSame(1, preg_match('#<div class="mobile-nav__foot">\s*<div class="mobile-nav__actions">(.*?)</div>#s', $html, $m));
        self::assertMatchesRegularExpression('#<a href="login\?" class="mobile-nav__link mobile-nav__account" data-helse="mobile-nav-account">#', $m[1]);
        self::assertStringContainsString('<span>account.signIn</span>', $m[1]);
        self::assertStringNotContainsString('ibexa.storefront.order.list', $m[1]);
    }

    public function testTheMobileMenuOffersTheOrderListOnceSignedIn(): void
    {
        $granted = [];
        $html = $this->render(self::HEADER, [], self::storefront(['is_granted' => static function (string $attribute) use (&$granted): bool {
            $granted[] = $attribute;

            return true;
        }]));

        self::assertMatchesRegularExpression('#<a href="ibexa.storefront.order.list\?" class="mobile-nav__link mobile-nav__account" data-helse="mobile-nav-account">\s*<svg[^>]*>.*?</svg>\s*<span>account.myAccount</span>#s', $html);
        self::assertStringNotContainsString('class="mobile-nav__link mobile-nav__account" data-helse="mobile-nav-account">login', $html);
        self::assertSame(['IS_AUTHENTICATED_REMEMBERED'], array_values(array_unique($granted)));
    }

    public function testWithoutTheStorefrontTheMobileMenuHasNoAccountLink(): void
    {
        $html = $this->render(self::HEADER, [], self::storefront(['helse_has_storefront' => static fn (): bool => false, 'helse_has_wishlist' => static fn (): bool => false]));

        self::assertStringNotContainsString('mobile-nav-account', $html);
        self::assertStringNotContainsString('mobile-nav__actions', $html);
    }

    public function testTheHeaderNeverPrintsTheUserName(): void
    {
        $user = (object)['userId' => 14, 'login' => 'jane.customer', 'name' => 'Jane Customer'];
        $html = $this->render(self::HEADER, ['app' => (object)[
            'request' => (object)['locale' => 'en', 'baseUrl' => '', 'pathInfo' => '/en/', 'uri' => 'https://example.test/en/'],
            'user' => (object)['getAPIUser' => $user],
        ]], self::storefront([
            'is_granted' => static fn (): bool => true,
            'ibexa_current_user' => static fn (): object => $user,
        ]));

        self::assertStringContainsString('data-helse="header-actions"', $html);
        self::assertStringContainsString('account.myAccount', $html);
        self::assertStringNotContainsString('Jane', $html);
        self::assertStringNotContainsString('jane.customer', $html);
    }

    public function testAddToCartKeepsTheStockHooksAndRendersTheStepperAndTheButton(): void
    {
        $html = $this->render(self::ADD_TO_CART, [
            'product' => ProductFixtures::product('SOAP287859'),
            'product_code' => 'SOAP287859',
            'is_product_with_variants' => true,
            'attr' => ['class' => 'product-hero__cart'],
        ], self::storefront());

        self::assertMatchesRegularExpression('#<div class="add-to-cart ibexa-store-add-to-cart ibexa-crt-add-to-cart ibexa-store-product__add-to-cart--variant product-hero__cart" data-product-code="SOAP287859">#', $html);
        self::assertMatchesRegularExpression('#<div class="quantity-stepper" data-helse="quantity-stepper">\s*<button type="button" class="quantity-stepper__button" data-step="-1" aria-label="cart.decrease">.*?</button>\s*<input #s', $html);
        self::assertMatchesRegularExpression('#<input class="quantity-stepper__input ibexa-store-input ibexa-store-input--number ibexa-store-add-to-cart__quantity-input ibexa-crt-add-to-cart__quantity-input" name="quantity" type="number" min="1" value="1" id="(add-to-cart-quantity-\d+)" inputmode="numeric" />#', $html);
        self::assertMatchesRegularExpression('#<label class="sr-only ibexa-store-add-to-cart__quantity-input-label" for="add-to-cart-quantity-\d+">cart.quantity</label>#', $html);
        self::assertMatchesRegularExpression('#data-step="1" aria-label="cart.increase"#', $html);
        self::assertMatchesRegularExpression('#<button class="btn btn--primary btn--md add-to-cart__button ibexa-store-btn ibexa-store-btn--primary ibexa-store-add-to-cart__add-to-cart-btn ibexa-crt-add-to-cart__add-to-cart-btn" type="button">\s*<svg[^>]*>.*?</svg>\s*cart.addToCart\s*</button>#s', $html);
        self::assertStringNotContainsString('disabled', $html);
        self::assertStringNotContainsString('--disabled', $html);
    }

    public function testAddToCartIsDisabledWhenTheCallerSaysSo(): void
    {
        $html = $this->render(self::ADD_TO_CART, [
            'product' => ProductFixtures::product('SOAP287859'),
            'product_code' => 'SOAP287859',
            'is_disabled' => true,
        ], self::storefront());

        self::assertStringContainsString('ibexa-crt-add-to-cart--disabled', $html);
        self::assertStringContainsString('add-to-cart--disabled', $html);
        self::assertMatchesRegularExpression('#<button class="btn btn--primary[^"]*" type="button" disabled="disabled">#', $html);
        self::assertMatchesRegularExpression('#<input [^>]*disabled="disabled"#', $html);
        self::assertSame(2, substr_count($html, 'class="quantity-stepper__button" data-step'));
        self::assertSame(2, preg_match_all('#<button type="button" class="quantity-stepper__button" data-step="-?1" aria-label="[^"]+" disabled>#', $html));
    }

    /**
     * helse/components/product_hero passes `is_disabled: false` (helse/ cannot call the cart bundle's function), so the
     * component must ask the cart itself, as the stock one does.
     */
    public function testAddToCartIsDisabledWhenTheCartCannotTakeTheProduct(): void
    {
        $asked = [];
        $html = $this->render(self::ADD_TO_CART, [
            'product' => ProductFixtures::product('VIT1987612-2'),
            'product_code' => 'VIT1987612-2',
            'is_disabled' => false,
        ], self::storefront(['ibexa_can_be_added_to_cart' => static function (object $product) use (&$asked): bool {
            $asked[] = $product->getCode();

            return false;
        }]));

        self::assertSame(['VIT1987612-2'], $asked);
        self::assertStringContainsString('ibexa-crt-add-to-cart--disabled', $html);
        self::assertMatchesRegularExpression('#type="button" disabled="disabled">#', $html);
    }

    public function testAddToCartKeepsTheCallersInputAndButtonAttributes(): void
    {
        $html = $this->render(self::ADD_TO_CART, [
            'product' => ProductFixtures::product('A'),
            'product_code' => 'A',
            'quantity_input_attr' => ['class' => 'extra-input', 'max' => '5', 'id' => 'qty'],
            'add_to_cart_btn_attr' => ['class' => 'extra-btn'],
        ], self::storefront());

        self::assertMatchesRegularExpression('#<input class="quantity-stepper__input [^"]* extra-input"[^>]* max="5" id="qty"#', $html);
        self::assertStringContainsString('for="qty"', $html);
        self::assertMatchesRegularExpression('#<button class="btn btn--primary [^"]* extra-btn" type="button">#', $html);
    }

    public function testANoticeCardTakesItsTone(): void
    {
        $warning = $this->render(self::COMPONENTS . 'notice_card/notice_card.html.twig', ['type' => 'warning', 'content' => 'Mind the stock']);

        self::assertMatchesRegularExpression('#<div class="notice notice--warning ibexa-store-notice-card ibexa-store-notice-card--warning" role="status">#', $warning);
        self::assertMatchesRegularExpression('#<div class="notice__content ibexa-store-notice-card__content">\s*Mind the stock\s*</div>#', $warning);
        self::assertMatchesRegularExpression('#<button type="button" class="notice__close ibexa-store-btn ibexa-store-notice-card__close-btn" aria-label="search.kbdClose">#', $warning);

        $success = $this->render(self::COMPONENTS . 'notice_card/notice_card.html.twig', ['type' => 'success']);
        self::assertStringContainsString('notice notice--success ibexa-store-notice-card ibexa-store-notice-card--success', $success);
    }

    public function testTheNotificationTemplateKeepsThePlaceholdersTheScriptReplaces(): void
    {
        $html = $this->render(self::COMPONENTS . 'notifications/notification.html.twig', ['label' => '{{ label }}', 'message' => '{{ message }}']);

        self::assertSame(1, substr_count($html, '{{ label }}'));
        self::assertSame(1, substr_count($html, '{{ message }}'));
        self::assertStringContainsString('class="notification ibexa-store-notification"', $html);
    }

    public function testTheModalOpensOnlyThroughTheStateClassAndClosesWithALabelledButton(): void
    {
        $html = $this->render(self::COMPONENTS . 'modal/modal.html.twig', ['title' => 'Delete list', 'is_closable' => true, 'attr' => ['id' => 'm1']]);

        self::assertMatchesRegularExpression('#<div id="m1" class="modal ibexa-store-modal ibexa-store-modal--closable">#', $html);
        self::assertMatchesRegularExpression('#<div class="modal__dialog ibexa-store-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="m1-title">#', $html);
        self::assertMatchesRegularExpression('#<h2 class="modal__title ibexa-store-modal-dialog__title" id="m1-title">Delete list</h2>#', $html);
        self::assertMatchesRegularExpression('#<button type="button" class="icon-button icon-button--sm modal__close ibexa-store-btn ibexa-store-btn--ghost ibexa-store-btn--small ibexa-store-modal-dialog__close-btn" aria-label="search.kbdClose">#', $html);
    }

    public function testAPriceIsFormattedAndAMissingOneIsLeftOut(): void
    {
        $html = $this->render(self::COMPONENTS . 'price/price.html.twig', ['price' => (object)['formatted' => '£66.00']]);
        self::assertMatchesRegularExpression('#<span class="price ibexa-store-price">\s*<span class="price__amount ibexa-store-price__price">£66.00</span>\s*</span>#', $html);

        self::assertSame('', trim($this->render(self::COMPONENTS . 'price/price.html.twig', ['price' => null])));
    }

    public function testAvailabilityIsTheHelseBadgeOnTheStockStatus(): void
    {
        $in = $this->render(self::COMPONENTS . 'product_availability/product_availability.html.twig', ['is_available' => true]);
        $out = $this->render(self::COMPONENTS . 'product_availability/product_availability.html.twig', ['is_available' => false, 'attr' => ['class' => 'x']]);

        self::assertMatchesRegularExpression('#<span class="availability-badge availability-badge--in ibexa-store-product-status ibexa-store-product-status--success ibexa-store-product-availability ibexa-store-product-availability--in">\s*<span class="availability-badge__dot" aria-hidden="true"></span>\s*product.inStock\s*</span>#', $in);
        self::assertStringContainsString('availability-badge availability-badge--out ibexa-store-product-status ibexa-store-product-status--error ibexa-store-product-availability ibexa-store-product-availability--out x', $out);
        self::assertStringContainsString('product.outOfStock', $out);
    }

    public function testAStatusTakesItsToneFromItsType(): void
    {
        $html = $this->render(self::COMPONENTS . 'product_status/product_status.html.twig', ['type' => 'error', 'content' => 'Not enough stock']);

        self::assertMatchesRegularExpression('#<span class="status-badge status-badge--danger ibexa-store-product-status ibexa-store-product-status--error">\s*Not enough stock\s*</span>#', $html);
    }

    public function testTheCurrencySwitcherNeedsTwoCurrencies(): void
    {
        $menu = static fn (int $children): object => new class($children) {
            public function __construct(private readonly int $children)
            {
            }

            /** @return list<int> */
            public function getChildren(): array
            {
                return range(1, $this->children);
            }
        };
        $functions = static fn (object $menu): array => [
            'knp_menu_get' => static fn (): object => $menu,
            'knp_menu_render' => static fn (object $menu, array $options): string => '<ul data-template="' . $options['template'] . '"></ul>',
            'ibexa_storefront_get_active_currency' => static fn (): object => (object)['code' => 'GBP'],
        ];

        self::assertSame('', trim($this->render(self::COMPONENTS . 'currency_switcher.html.twig', [], $functions($menu(1)))));

        $html = $this->render(self::COMPONENTS . 'currency_switcher.html.twig', [], $functions($menu(2)));
        self::assertMatchesRegularExpression('#<div class="currency-switcher ibexa-store-currency-switcher">\s*<div class="popup-menu popup-menu--compact ibexa-store-popup-menu ibexa-store-popup-menu--collapsed">#', $html);
        self::assertStringContainsString('currency.label', $html);
        self::assertStringContainsString('data-template="@ibexadesign/storefront/knp_menu/popup_menu.html.twig"', $html);
    }

    public function testTheUserMenuShowsNoUserName(): void
    {
        $user = (object)['name' => 'Jane Customer', 'thumbnail' => (object)['mimeType' => 'image/png', 'resource' => '/jane.png']];
        $html = $this->render(self::COMPONENTS . 'user_menu.html.twig', ['app' => (object)['user' => new class($user) {
            public function __construct(private readonly object $user)
            {
            }

            public function getAPIUser(): object
            {
                return $this->user;
            }
        }]], self::storefront([
            'is_granted' => static fn (): bool => true,
            'knp_menu_get' => static fn (): object => (object)[],
            'knp_menu_render' => static fn (): string => '<ul></ul>',
            'ibexa_storefront_has_login_access' => static fn (): bool => true,
            'ibexa_storefront_has_register_access' => static fn (): bool => true,
        ]));

        self::assertStringContainsString('ibexa-store-user-menu', $html);
        self::assertStringContainsString('account.myAccount', $html);
        self::assertStringNotContainsString('Jane', $html);
        self::assertStringNotContainsString('jane.png', $html);
    }

    public function testTheAnonymousUserMenuLinksToLoginAndRegistration(): void
    {
        $html = $this->render(self::COMPONENTS . 'user_menu.html.twig', [], self::storefront([
            'ibexa_storefront_has_login_access' => static fn (): bool => true,
            'ibexa_storefront_has_register_access' => static fn (): bool => true,
            'knp_menu_get' => static fn (): object => (object)[],
            'knp_menu_render' => static fn (): string => '',
        ]));

        self::assertMatchesRegularExpression('#<a href="login\?" class="btn btn--ghost btn--sm ibexa-store-user-menu__login-link">account.signIn</a>#', $html);
        self::assertMatchesRegularExpression('#<a href="ibexa.user.register\?" class="btn btn--secondary btn--sm ibexa-store-user-menu__register-link">account.register</a>#', $html);
    }

    public function testThePlaceholderImageIsAnSvgOfTheAskedSizeWithNoText(): void
    {
        $svg = $this->render(self::COMPONENTS . 'image_placeholder.svg.twig', ['width' => 540, 'height' => 300]);

        self::assertMatchesRegularExpression('#^<svg xmlns="http://www.w3.org/2000/svg" width="540" height="300" viewBox="0 0 540 300"[^>]*>#', trim($svg));
        self::assertStringNotContainsString('<text', $svg);
        self::assertNotFalse(simplexml_load_string(trim($svg)));
    }

    public function testTheTuckedMenuKeepsItsStateClassesAndLabelsItsButton(): void
    {
        $html = $this->render(self::COMPONENTS . 'tucked_menu/tucked_menu.html.twig', ['items' => [
            ['label' => 'Rename', 'action_attr' => ['href' => '/rename']],
            ['label' => 'Delete', 'is_disabled' => true],
        ]]);

        self::assertMatchesRegularExpression('#<button type="button" class="icon-button icon-button--sm tucked-menu__button ibexa-store-btn ibexa-store-btn--ghost ibexa-store-tucked-menu__btn" aria-label="account.moreActions">#', $html);
        self::assertStringContainsString('ibexa-store-tucked-menu__popup-menu ibexa-store-tucked-menu__popup-menu--hidden', $html);
        self::assertMatchesRegularExpression('#<a class="tucked-menu__action ibexa-store-tucked-menu__popup-menu-item-content" href="/rename">\s*Rename\s*</a>#', $html);
        self::assertMatchesRegularExpression('#ibexa-store-tucked-menu__popup-menu-item--disabled">\s*<button type="button" class="tucked-menu__action ibexa-store-tucked-menu__popup-menu-item-content" disabled="disabled">\s*Delete#', $html);
    }

    public function testADisabledTuckedMenuLinkHasNoHrefAndSaysItIsDisabled(): void
    {
        $html = $this->render(self::COMPONENTS . 'tucked_menu/tucked_menu.html.twig', ['items' => [
            ['label' => 'Edit', 'is_disabled' => true, 'action_attr' => ['href' => '/edit']],
        ]]);

        self::assertMatchesRegularExpression('#<a class="tucked-menu__action ibexa-store-tucked-menu__popup-menu-item-content" aria-disabled="true">\s*Edit\s*</a>#', $html);
        self::assertStringNotContainsString('href="/edit"', $html);
        self::assertStringNotContainsString('disabled="disabled"', $html);
    }

    public function testTheCounterTitleShowsAPositiveCountOnly(): void
    {
        $five = $this->render(self::COMPONENTS . 'counter_title/counter_title.html.twig', ['header_tag_size' => 2, 'title' => 'Orders', 'count' => 5]);
        $none = $this->render(self::COMPONENTS . 'counter_title/counter_title.html.twig', ['header_tag_size' => 2, 'title' => 'Orders', 'count' => 0]);

        self::assertMatchesRegularExpression('#<h2 class="counter-title ibexa-store-counter-title">\s*Orders\s*<span class="counter-title__count ibexa-store-counter-title__counter">5</span>\s*</h2>#', $five);
        self::assertMatchesRegularExpression('#<span class="counter-title__count ibexa-store-counter-title__counter"></span>#', $none);
    }

    public function testTheDiscountBadgeOfTheDiscountsBundleIsItsTextOnly(): void
    {
        self::assertSame('<span class="discount-value">-10%</span>', trim($this->render('@ibexadesign/component/discount_badge.html.twig', ['text' => '-10%'])));
        self::assertSame('', trim($this->render('@ibexadesign/component/discount_badge.html.twig', ['text' => ''])));
    }

    public function testTheCsrfTokenIsTheStockMetaTag(): void
    {
        $functions = [
            'csrf_token' => static fn (string $intention): string => 'token-for-' . $intention,
            'ibexa_get_rest_csrf_token_intention' => static fn (): string => 'rest',
        ];

        self::assertSame('<meta name="CSRF-Token" content="abc" />', trim($this->render('@ibexadesign/storefront/csrf_token.html.twig', ['csrf_token' => 'abc'], $functions)));
        self::assertSame('<meta name="CSRF-Token" content="token-for-rest" />', trim($this->render('@ibexadesign/storefront/csrf_token.html.twig', ['csrf_token' => null], $functions)));
    }

    public function testTheVisitorMetaFragmentCarriesTheTokenAndTheVisitorsIds(): void
    {
        $html = $this->render('@ibexadesign/layout/visitor_meta.html.twig', ['csrf_token' => 'abc'], [
            'ibexa_current_user' => static fn (): object => (object)['userId' => 14],
            'ibexa_get_anonymous_user_id' => static fn (): string => 'anon-7',
        ]);

        self::assertStringContainsString('<meta name="CSRF-Token" content="abc" />', $html);
        self::assertStringContainsString('<meta name="UserId" content="14" />', $html);
        self::assertStringContainsString('<meta name="AnonymousUserId" content="anon-7" />', $html);
    }

    public function testTheMoveHookIsPrintedOnlyWithAnAccountWishlist(): void
    {
        $foot = '@ibexadesign/layout/commerce_foot.html.twig';
        $html = $this->render($foot, [], self::storefront());

        self::assertMatchesRegularExpression('#<div class="saved-list-move" data-helse="saved-list-move"#', $html);
        self::assertStringContainsString('data-products-url="helse.saved_list_products?"', $html);
        self::assertStringContainsString('data-entries-url="ibexa.rest.shopping_list.add_to_default_entries?"', $html);
        self::assertStringContainsString('data-list-url="ibexa.storefront.shopping_list.default?"', $html);
        self::assertStringContainsString('data-text-moved="savedList.moved"', $html);
        self::assertStringContainsString('data-text-full="savedList.movedFull"', $html);
        self::assertStringContainsString('data-text-link="savedList.movedLink"', $html);
        // A full list keeps codes in Saved products, which a customer with an account wish list has no header link to.
        self::assertStringContainsString('data-saved-url="helse.saved_list?"', $html);
        self::assertStringContainsString('data-text-saved-link="savedList.movedSavedLink"', $html);
        // The live region is always rendered and never hidden (text written into a hidden region is often not
        // announced); only the card around it is closed, and the dismiss button is hidden until it opens.
        self::assertMatchesRegularExpression('#<div class="[^"]*" data-saved-list-move-card>\s*<div class="[^"]*" data-helse="saved-list-move-status" role="status" aria-live="polite"></div>#', $html);
        self::assertDoesNotMatchRegularExpression('#data-saved-list-move-card[^>]*hidden#', $html);
        self::assertMatchesRegularExpression('#<button type="button" class="[^"]*" data-saved-list-move-dismiss aria-label="savedList.movedDismiss" hidden>#', $html);

        foreach ([['helse_has_account_wishlist' => static fn (): bool => false], ['helse_has_wishlist' => static fn (): bool => false, 'helse_has_account_wishlist' => static fn (): bool => false]] as $functions) {
            self::assertStringNotContainsString('saved-list-move', $this->render($foot, [], self::storefront($functions)));
        }
    }
}
