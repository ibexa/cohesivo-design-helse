<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\CartValue;
use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;
use Pagerfanta\Adapter\ArrayAdapter;
use Pagerfanta\Pagerfanta;
use Symfony\Bridge\Twig\Extension\FormExtension;
use Symfony\Bridge\Twig\Form\TwigRendererEngine;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormRenderer;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\FormView;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;
use Twig\TwigFilter;

/**
 * The account pages (helse_commerce storefront/account_layout.html.twig) and the order history: the list
 * (storefront/order/list.html.twig, with the storefront ListController's `orders` Pagerfanta, `search_form` and
 * `can_be_reordered_map`) and the detail (storefront/order/detail.html.twig, with the DetailController's `order`,
 * `product_map`, `can_be_cancelled`, `cancel_form`, `shipment`, `payment` and `can_be_reordered`).
 *
 * Doubles: orders, items, shipments and payments are {@see CartValue}s (getters over properties); prices are Money
 * doubles carrying their formatted string. The status colour functions answer a hex value, so a template that printed
 * them would fail the "no hex colour" assertions.
 *
 * Translator: keys come back with their parameters (`order.detailTitle[%identifier%=ORD-1]`).
 */
final class OrdersTest extends TemplateTestCase
{
    private const string LIST = '@ibexadesign/storefront/order/list.html.twig';
    private const string DETAIL = '@ibexadesign/storefront/order/detail.html.twig';
    private const string BADGE = '@ibexadesign/order_management/component/status_badge.html.twig';
    private const string ACCOUNT_MENU = '@ibexadesign/storefront/knp_menu/account_menu.html.twig';

    /** A pagelayout stand-in with the blocks the account layout fills. */
    private const string LAYOUT = '<nav>{% block breadcrumbs %}{% endblock %}</nav><main>{% block content %}{% endblock %}</main>'
        . '<footer>{% block footer_scripts_custom %}{% endblock %}</footer>';

    protected function configureTwig(Environment $twig): void
    {
        $twig->addFilter(new TwigFilter('ibexa_format_price', static fn (?object $money): string => $money === null ? '' : (string)$money->formatted));
        $twig->addFilter(new TwigFilter('ibexa_full_datetime', static fn (\DateTimeInterface $date): string => 'full:' . $date->format('Y-m-d H:i')));
        $twig->addFilter(new TwigFilter('ibexa_order_status_label', static fn (object $order): string => 'stock-label:' . $order->getStatus()));
        // The stock badge filter: it renders the status badge with the label and the workflow colours, as order-management does.
        $twig->addFilter(new TwigFilter(
            'ibexa_order_render_status_badge',
            static fn (Environment $env, object $order): string => $env->render(self::BADGE, ['label' => 'stock-label:' . $order->getStatus(), 'primary_color' => '#2b7283', 'secondary_color' => '#e1f2f5']),
            ['needs_environment' => true, 'is_safe' => ['html']],
        ));
        $twig->addFilter(new TwigFilter('currency_symbol', static fn (string $currency): string => $currency));

        $loader = $twig->getLoader();
        self::assertInstanceOf(ChainLoader::class, $loader);
        $loader->addLoader(new FilesystemLoader(dirname(__DIR__, 3) . '/vendor/symfony/twig-bridge/Resources/views/Form'));
        $twig->addExtension(new FormExtension());
        $engine = new TwigRendererEngine(['form_div_layout.html.twig'], $twig);
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([FormRenderer::class => static fn (): FormRenderer => new FormRenderer($engine)]));
    }

    protected function translator(): TranslatorInterface
    {
        return new class() implements TranslatorInterface {
            public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
            {
                $out = $id;
                foreach ($parameters as $name => $value) {
                    $out .= '[' . $name . '=' . $value . ']';
                }

                return $out;
            }

            public function getLocale(): string
            {
                return 'en';
            }
        };
    }

    private static function money(string $formatted, bool $positive = true): CartValue
    {
        return new CartValue(['formatted' => $formatted, 'positive' => $positive]);
    }

    /**
     * @param array<string, mixed> $values
     */
    private static function map(array $values): object
    {
        return new class($values) {
            /** @param array<string, mixed> $values */
            public function __construct(private readonly array $values)
            {
            }

            public function has(string $key): bool
            {
                return array_key_exists($key, $this->values);
            }

            public function get(string $key): mixed
            {
                return $this->values[$key] ?? throw new \OutOfBoundsException($key);
            }
        };
    }

    /**
     * @param list<CartValue> $items
     * @param array<string, mixed> $context
     */
    private static function order(int $id, string $identifier, string $status, array $items = [], array $context = []): CartValue
    {
        return new CartValue([
            'id' => $id,
            'identifier' => $identifier,
            'status' => $status,
            'createdAt' => new \DateTimeImmutable('2026-07-13 10:30'),
            'items' => $items,
            'value' => new CartValue([
                'totalGross' => self::money('£79.20'),
                'totalNet' => self::money('£66.00'),
                'vat' => self::money('£13.20'),
            ]),
            'context' => self::map($context),
        ]);
    }

    private static function item(string $code, string $name): CartValue
    {
        return new CartValue([
            'product' => new CartValue(['code' => $code, 'name' => $name]),
            'quantity' => 2,
            'context' => null,
            'value' => new CartValue([
                'unitPriceNet' => self::money('£33.00'),
                'unitPriceGross' => self::money('£39.60'),
                'subtotalPriceNet' => self::money('£66.00'),
                'subtotalPriceGross' => self::money('£79.20'),
                'vatRate' => 20,
            ]),
        ]);
    }

    private static function address(string $street): object
    {
        return (object)['country' => null, 'fields' => ['first_name' => 'Tom', 'last_name' => 'Wells', 'street' => $street, 'postal_code' => 'EC1A 1BB', 'locality' => 'London']];
    }

    private static function shipment(): CartValue
    {
        return new CartValue([
            'status' => 'delivered',
            'method' => new CartValue(['name' => 'Standard delivery']),
            'amount' => self::money('£8.00'),
            'context' => self::map(['tracking_number' => 'TRK-123']),
        ]);
    }

    private static function payment(string $status = 'failed'): CartValue
    {
        return new CartValue([
            'status' => $status,
            'method' => new CartValue(['name' => 'Bank transfer']),
            'amount' => self::money('£79.20'),
        ]);
    }

    /**
     * The storefront's OrderSearchType: a GET form named `order_search`.
     *
     * @param array<string, mixed> $data
     */
    private static function searchForm(array $data = []): FormView
    {
        $form = Forms::createFormFactoryBuilder()->getFormFactory()
            ->createNamedBuilder('order_search', FormType::class, null, ['method' => 'GET'])
            ->add('query', TextType::class, ['required' => false])
            ->add('status', ChoiceType::class, [
                'required' => false,
                'placeholder' => 'order.filter.placeholder',
                'choices' => ['Pending' => 'pending', 'Processing' => 'processing', 'Completed' => 'completed', 'Cancelled' => 'cancelled', 'On hold' => 'on_hold'],
            ])
            ->add('created_at_data', FormType::class, ['required' => false])
            ->add('sortClause', ChoiceType::class, ['required' => false, 'choices' => ['created_desc' => 'created_desc', 'created_asc' => 'created_asc']])
            ->add('search', SubmitType::class);
        $form->get('created_at_data')->add('min', IntegerType::class, ['required' => false])->add('max', IntegerType::class, ['required' => false]);
        $built = $form->getForm();
        if ($data !== []) {
            $built->submit($data);
        }

        return $built->createView();
    }

    private static function cancelForm(): FormView
    {
        return Forms::createFormFactoryBuilder()->getFormFactory()
            ->createNamedBuilder('order_transition', FormType::class, null, ['method' => 'POST'])
            ->add('order', HiddenType::class, ['data' => '7'])
            ->getForm()
            ->createView();
    }

    /**
     * @param array<string, callable> $functions
     *
     * @return array<string, callable>
     */
    private function functions(bool $signedIn = true, array $functions = []): array
    {
        return $functions + [
            'is_granted' => static fn (): bool => $signedIn,
            'helse_has_storefront' => static fn (): bool => true,
            'knp_menu_get' => static fn (string $name): string => $name,
            'knp_menu_render' => static fn (string $menu, array $options = []): string => '<ul data-menu="' . $menu . '" data-template="' . ($options['template'] ?? '') . '"></ul>',
            'ibexa_order_are_discounts_enabled' => static fn (): bool => false,
            'ibexa_storefront_are_discounts_enabled' => static fn (): bool => false,
            'ibexa_is_pim_local' => static fn (): bool => true,
            // Compiled into the storefront form theme's price filter, which the order search never renders.
            'ibexa_storefront_get_active_currency' => static fn (): ?object => null,
            'ibexa_shipment_status_label' => static fn (object $shipment): string => 'shipment-label:' . $shipment->getStatus(),
            'ibexa_payment_status_label' => static fn (object $payment): string => 'payment-label:' . $payment->getStatus(),
            'ibexa_shipment_status_primary_color' => static fn (): string => '#00621a',
            'ibexa_shipment_status_secondary_color' => static fn (): string => '#e6f6e9',
            'ibexa_payment_status_primary_color' => static fn (): string => '#976828',
            'ibexa_payment_status_secondary_color' => static fn (): string => '#fdf4e3',
            'encore_entry_script_tags' => static fn (string $entry): string => '<script src="/build/' . $entry . '.js"></script>',
        ];
    }

    /**
     * @param array<string, mixed> $context
     * @param array<string, callable> $functions
     */
    private function page(string $template, array $context, bool $signedIn = true, array $functions = []): string
    {
        return $this->render($template, $context, $this->functions($signedIn, $functions), [
            '@ibexadesign/pagelayout.html.twig' => self::LAYOUT,
        ]);
    }

    /**
     * @param list<CartValue> $orders
     * @param array<int, bool> $reorderable
     */
    private function listPage(array $orders, bool $signedIn = true, array $reorderable = [], ?FormView $form = null): string
    {
        return $this->page(self::LIST, [
            'orders' => new Pagerfanta(new ArrayAdapter($orders)),
            'search_form' => $form ?? self::searchForm(),
            'can_be_reordered_map' => $reorderable,
        ], $signedIn);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function detailPage(array $overrides = []): string
    {
        $order = self::order(7, 'ORD-7', 'processing', [self::item('SOAP287859', 'Luminous face cream')], [
            'billing_address' => self::address('1 Billing Street'),
            'shipping_address' => self::address('2 Shipping Lane'),
        ]);

        return $this->page(self::DETAIL, $overrides + [
            'order' => $order,
            'product_map' => [],
            'can_be_cancelled' => true,
            'cancel_form' => self::cancelForm(),
            'shipment' => self::shipment(),
            'payment' => self::payment(),
            'can_be_reordered' => true,
        ]);
    }

    private static function assertNoHexColour(string $html): void
    {
        self::assertDoesNotMatchRegularExpression('/#[0-9a-f]{6}\b/i', $html);
        self::assertStringNotContainsString('--primary-color', $html);
    }

    // ---- Account layout ----

    public function testAccountLayoutHasTheTitleTheMenuAndTheAccountScript(): void
    {
        $html = $this->listPage([]);

        self::assertMatchesRegularExpression('/<h1[^>]*>\s*account\.myAccount\s*<\/h1>/', $html);
        self::assertStringContainsString('class="account ibexa-store-account-panel"', $html);
        self::assertStringContainsString('data-menu="ibexa_storefront.menu.user" data-template="@ibexadesign/storefront/knp_menu/account_menu.html.twig"', $html);
        self::assertStringContainsString('ibexa-store-account-panel__content', $html);
        self::assertStringContainsString('/build/ibexa-storefront-account-js.js', $html);
    }

    public function testAccountMenuLinksEveryItemAndMarksTheCurrentOne(): void
    {
        $html = $this->accountMenu(true);

        self::assertStringContainsString('ibexa-store-account-menu__list', $html);
        self::assertSame(6, substr_count($html, 'ibexa-store-account-menu__link'));
        self::assertMatchesRegularExpression('/<a href="\/en\/user\/order" class="[^"]*ibexa-store-account-menu__link"\s+aria-current="page">account\.menu\.orders<\/a>/', $html);
        self::assertMatchesRegularExpression('/<a href="\/en\/user\/change-password" class="[^"]*ibexa-store-account-menu__link">account\.menu\.changePassword<\/a>/', $html);
        self::assertMatchesRegularExpression('/<a href="\/en\/logout" class="[^"]*ibexa-store-account-menu__link">account\.menu\.logout<\/a>/', $html);
    }

    public function testAccountMenuLeavesOutChangePasswordAndLogoutForAnAnonymousVisitor(): void
    {
        $granted = [];
        $html = $this->accountMenu(false, $granted);

        self::assertSame(3, substr_count($html, 'ibexa-store-account-menu__link'));
        self::assertStringNotContainsString('account.menu.settings', $html);
        self::assertStringContainsString('>account.menu.orders</a>', $html);
        self::assertStringContainsString('>account.menu.wishlists</a>', $html);
        self::assertStringNotContainsString('account.menu.changePassword', $html);
        self::assertStringNotContainsString('account.menu.logout', $html);
        self::assertSame(['IS_AUTHENTICATED_REMEMBERED'], array_values(array_unique($granted)), 'the same check as the header and the order list');
    }

    public function testAccountMenuPrintsHelseLabelsForTheStockItems(): void
    {
        $html = $this->accountMenu(true);

        foreach (['orders', 'wishlists', 'settings', 'changePassword', 'logout'] as $key) {
            self::assertStringContainsString('>account.menu.' . $key . '</a>', $html);
        }
        foreach (['>Orders<', '>Shopping lists<', '>Settings<', '>Change password<', '>Logout<'] as $stock) {
            self::assertStringNotContainsString($stock, $html, 'the stock label is replaced');
        }
        self::assertStringContainsString('>An app item</a>', $html, 'an item Helse has no label for keeps its own');
    }

    /**
     * The stock menu's four items (`UserMenuBuilder` and the shopping-list subscriber), Orders current.
     *
     * @param list<string> $granted
     */
    private function accountMenu(bool $signedIn, array &$granted = []): string
    {
        $child = static fn (string $name, string $label, string $uri, bool $current): object => new class($name, $label, $uri, $current) {
            public bool $displayed = true;

            public function __construct(public string $name, public string $label, public string $uri, public bool $current)
            {
            }
        };
        $item = (object)[
            'hasChildren' => true,
            'displayChildren' => true,
            'children' => [
                $child('ibexa_storefront.menu.user.orders', 'Orders', '/en/user/order', true),
                $child('ibexa_storefront.menu.user.shopping_lists', 'Shopping lists', '/en/shopping-list', false),
                $child('helse.account_menu.settings', 'Settings', '/en/user/settings/list', false),
                $child('app.extra', 'An app item', '/en/extra', false),
                $child('ibexa_storefront.menu.user.change_password', 'Change password', '/en/user/change-password', false),
                $child('ibexa_storefront.menu.user.logout', 'Logout', '/en/logout', false),
            ],
        ];
        $matcher = new class() {
            public function isCurrent(object $item): bool
            {
                return $item->current;
            }
        };

        return $this->render(self::ACCOUNT_MENU, ['item' => $item, 'matcher' => $matcher, 'options' => []], [
            'is_granted' => static function (string $attribute) use ($signedIn, &$granted): bool {
                $granted[] = $attribute;

                return $signedIn;
            },
        ]);
    }

    // ---- Order list ----

    public function testTwoOrdersAreTwoRowsWithTheirToneBadges(): void
    {
        $html = $this->listPage([self::order(1, 'ORD-1', 'processing'), self::order(2, 'ORD-2', 'cancelled')], true, [1 => true, 2 => false]);

        self::assertSame(2, substr_count($html, 'class="table__row ibexa-store-table__body-row"'));
        self::assertMatchesRegularExpression('/status-badge--accent[^"]*"[^>]*>\s*order\.status\.processing\s*</', $html);
        self::assertMatchesRegularExpression('/status-badge--danger[^"]*"[^>]*>\s*order\.status\.cancelled\s*</', $html);
        self::assertStringContainsString('href="ibexa.storefront.order.detail?orderIdentifier=ORD-1"', $html);
        self::assertStringContainsString('full:2026-07-13 10:30', $html);
        self::assertStringContainsString('£79.20', $html);
        self::assertSame(1, substr_count($html, 'ibexa.checkout.reorder?orderIdentifier='), 'only the reorderable order offers reorder');
        self::assertStringContainsString('ibexa.checkout.reorder?orderIdentifier=ORD-1', $html);
        self::assertStringContainsString('data-label="order.date"', $html);
        self::assertStringNotContainsString('order.empty', $html);
        self::assertNoHexColour($html);
    }

    public function testNoOrdersShowTheEmptyStateAndNoTable(): void
    {
        $html = $this->listPage([]);

        self::assertStringContainsString('order.empty', $html);
        self::assertStringContainsString('order.emptyText', $html);
        self::assertStringNotContainsString('<table', $html);
        self::assertStringContainsString('ibexa-store-order-list__filters-form', $html, 'the filters stay, to clear a search');
    }

    public function testAFilteredSearchWithNoOrdersSaysSo(): void
    {
        $html = $this->listPage([], true, [], self::searchForm(['status' => 'completed']));

        self::assertStringContainsString('order.emptyFiltered', $html);
        self::assertStringNotContainsString('order.emptyText', $html);
    }

    public function testAnAnonymousVisitorSeesTheSignInStateAndNoOrders(): void
    {
        $html = $this->listPage([self::order(1, 'ORD-1', 'processing')], false);

        self::assertStringContainsString('order.signInTitle', $html);
        self::assertStringNotContainsString('order.empty', $html, '"no orders yet" is not what a signed-out visitor needs to read');
        self::assertStringContainsString('order.signInText', $html);
        self::assertStringContainsString('href="login?"', $html);
        self::assertStringNotContainsString('ORD-1', $html);
        self::assertStringNotContainsString('<table', $html);
        self::assertStringNotContainsString('ibexa-store-order-list__filters-form', $html);
    }

    public function testStatusFilterIsPillsOverTheStockSelectHook(): void
    {
        $html = $this->listPage([], true, [], self::searchForm(['status' => 'processing']));

        self::assertMatchesRegularExpression('/class="[^"]*ibexa-store-order-list__filters-status/', $html);
        self::assertMatchesRegularExpression('/class="filter-pills ibexa-store-select"/', $html);
        self::assertSame(6, substr_count($html, 'type="radio" '), 'all, plus one pill per status');
        self::assertMatchesRegularExpression('/<input type="radio" id="[^"]+" name="order_search\[status\]" value="processing" class="[^"]*filter-pill__input" checked/', $html);
        self::assertStringContainsString('filter.all', $html);
        self::assertStringContainsString('order.status.pending', $html);
        self::assertStringContainsString('>On hold</span>', $html, 'a status outside the stock workflow keeps its own label');
        self::assertStringContainsString('ibexa-store-order-list__filters-created-at-min', $html);
        self::assertStringContainsString('name="order_search[created_at_data][min]"', $html);
        self::assertStringContainsString('ibexa-store-order-list__filters-sort-clause', $html);
        self::assertStringContainsString('order.sort.created_desc', $html);
        self::assertMatchesRegularExpression('/<button type="submit"[^>]*name="order_search\[search\]"/', $html);
    }

    public function testListPaginatesWithThePhaseTwoPagination(): void
    {
        $orders = array_map(static fn (int $i): CartValue => self::order($i, 'ORD-' . $i, 'completed'), range(1, 12));
        $pager = new Pagerfanta(new ArrayAdapter($orders));
        $pager->setMaxPerPage(10);

        $html = $this->page(self::LIST, ['orders' => $pager, 'search_form' => self::searchForm(), 'can_be_reordered_map' => []]);

        self::assertStringContainsString('class="ibexa-store-pagination"', $html);
        self::assertStringContainsString('class="pagination"', $html);
        self::assertMatchesRegularExpression('/status-badge--success/', $html);
    }

    // ---- Status badge ----

    public function testBadgeMapsStatusesToTones(): void
    {
        $tones = [
            'pending' => 'accent', 'processing' => 'accent',
            'completed' => 'success', 'delivered' => 'success', 'paid' => 'success',
            'cancelled' => 'danger', 'failed' => 'danger',
            'shipped' => 'neutral', 'on_hold' => 'neutral',
        ];
        foreach ($tones as $status => $tone) {
            $html = $this->render(self::BADGE, ['status' => $status, 'label' => 'L']);

            self::assertStringContainsString('status-badge status-badge--' . $tone . ' ', $html, $status);
            self::assertStringContainsString('ibexa-store-badge', $html);
        }
    }

    public function testBadgeThroughTheStockFilterIsNeutralAndPrintsNoColour(): void
    {
        $html = $this->render('t.html.twig', ['order' => self::order(1, 'ORD-1', 'processing')], [], [
            't.html.twig' => '{{ order|ibexa_order_render_status_badge }}',
        ]);

        self::assertStringContainsString('status-badge--neutral', $html);
        self::assertStringContainsString('stock-label:processing', $html);
        self::assertNoHexColour($html);
    }

    public function testBadgeForAnOrderFallsBackToTheStockLabelForAnUnknownStatus(): void
    {
        $html = $this->render(self::BADGE, ['order' => self::order(1, 'ORD-1', 'on_hold')]);

        self::assertStringContainsString('status-badge--neutral', $html);
        self::assertStringContainsString('stock-label:on_hold', $html);
    }

    // ---- Order detail ----

    public function testDetailHasTheHeaderItemsTotalsAndAddresses(): void
    {
        $html = $this->detailPage();

        self::assertStringContainsString('order.detailTitle[%identifier%=ORD-7]', $html);
        self::assertStringContainsString('order.placedOn[%date%=full:2026-07-13 10:30]', $html);
        self::assertMatchesRegularExpression('/ibexa-store-order-detail__order-status[^>]*>\s*<span class="status-badge status-badge--accent /', $html);
        self::assertStringContainsString('Luminous face cream', $html);
        self::assertStringContainsString('SOAP287859', $html);
        self::assertStringContainsString('order.vatRate[%rate%=20]', $html, 'the rate is a translated string, not a concatenated percent sign');
        self::assertStringContainsString('order.subtotalNet', $html);
        self::assertStringContainsString('£66.00', $html);
        self::assertStringContainsString('order.vat', $html);
        self::assertStringContainsString('£13.20', $html);
        self::assertMatchesRegularExpression('/ibexa-store-order-detail__price-total[\s\S]*£79\.20/', $html);
        self::assertStringContainsString('1 Billing Street', $html);
        self::assertStringContainsString('2 Shipping Lane', $html);
        self::assertStringContainsString('href="ibexa.storefront.order.list?"', $html);
        self::assertNoHexColour($html);
    }

    public function testDetailLeavesOutEmptyAddresses(): void
    {
        // v6d's seeded orders hold `billing_address: []` and no shipping address.
        $order = self::order(7, 'ORD-7', 'processing', [], ['billing_address' => []]);

        $html = $this->detailPage(['order' => $order]);

        self::assertStringNotContainsString('order.addresses', $html);
        self::assertStringNotContainsString('checkout.billingAddress', $html);
        self::assertStringNotContainsString('<address', $html);
    }

    public function testDetailLinksAProductFoundInThePim(): void
    {
        $product = new CartValue(['content' => (object)['id' => 99]]);

        $html = $this->detailPage(['product_map' => ['SOAP287859' => $product]]);

        self::assertMatchesRegularExpression('/<a class="[^"]*ibexa-store-order-detail__product-link" href="\/location\/99">/', $html);
    }

    public function testShipmentAndPaymentPanelUsesToneBadgesAndTracking(): void
    {
        $html = $this->detailPage();

        self::assertStringContainsString('order.shipmentPayment', $html);
        self::assertStringContainsString('checkout.shippingMethod', $html);
        self::assertStringContainsString('Standard delivery', $html);
        self::assertMatchesRegularExpression('/status-badge--success[^"]*"[^>]*>\s*shipment-label:delivered\s*</', $html);
        self::assertStringContainsString('TRK-123', $html);
        self::assertStringContainsString('checkout.paymentMethod', $html);
        self::assertStringContainsString('Bank transfer', $html);
        self::assertMatchesRegularExpression('/status-badge--danger[^"]*"[^>]*>\s*payment-label:failed\s*</', $html);
        self::assertStringContainsString('cart.shipping', $html);
        self::assertStringContainsString('£8.00', $html);
        self::assertNoHexColour($html);
    }

    public function testDetailWithoutAShipmentHasNoShipmentRowsButThePaymentRow(): void
    {
        $html = $this->detailPage(['shipment' => null]);

        self::assertStringContainsString('order.shipmentPayment', $html);
        self::assertStringNotContainsString('checkout.shippingMethod', $html);
        self::assertStringNotContainsString('order.shippingStatus', $html);
        self::assertStringNotContainsString('cart.shipping', $html);
        self::assertStringContainsString('checkout.paymentMethod', $html);
        self::assertStringContainsString('payment-label:failed', $html);
    }

    public function testDetailWithoutShipmentOrPaymentHasNoPanel(): void
    {
        $html = $this->detailPage(['shipment' => null, 'payment' => null]);

        self::assertStringNotContainsString('order.shipmentPayment', $html);
    }

    public function testCancelIsADangerButtonInANativePostForm(): void
    {
        $html = $this->detailPage();

        self::assertMatchesRegularExpression('/<form[^>]*method="post"[^>]*action="ibexa.storefront.order.cancel\?orderIdentifier=ORD-7"|<form[^>]*action="ibexa.storefront.order.cancel\?orderIdentifier=ORD-7"[^>]*method="post"/', $html);
        self::assertMatchesRegularExpression('/<button type="submit" class="btn btn--danger[^"]*ibexa-store-order-detail__cancel"/', $html);
        self::assertStringContainsString('name="order_transition[order]"', $html);
        self::assertStringContainsString('href="ibexa.checkout.reorder?orderIdentifier=ORD-7"', $html);
    }

    public function testNoCancelFormWhenTheOrderCannotBeCancelled(): void
    {
        $html = $this->detailPage(['can_be_cancelled' => false, 'can_be_reordered' => false]);

        self::assertStringNotContainsString('ibexa.storefront.order.cancel', $html);
        self::assertStringNotContainsString('ibexa-store-order-detail__cancel', $html);
        self::assertStringNotContainsString('ibexa.checkout.reorder', $html);
    }

    public function testDetailShowsTheOrderDiscountWhenDiscountsAreOn(): void
    {
        $order = self::order(7, 'ORD-7', 'completed', [], ['total_discount_value' => self::money('£5.00')]);

        $html = $this->render(self::DETAIL, [
            'order' => $order, 'product_map' => [], 'can_be_cancelled' => false, 'cancel_form' => null,
            'shipment' => null, 'payment' => null, 'can_be_reordered' => false,
        ], $this->functions(true, ['ibexa_storefront_are_discounts_enabled' => static fn (): bool => true]), [
            '@ibexadesign/pagelayout.html.twig' => self::LAYOUT,
        ]);

        self::assertStringContainsString('cart.discount', $html);
        self::assertStringContainsString('−£5.00', $html);
    }

    public function testTheAccountHomeCrumbFallsBackToTheSiteaccessHomeWithoutARootLocation(): void
    {
        $html = $this->page(self::LIST, [
            'orders' => new Pagerfanta(new ArrayAdapter([])),
            'search_form' => self::searchForm(),
            'can_be_reordered_map' => [],
        ], true, [
            'helse_root_location' => static fn (): ?object => null,
            'helse_siteaccess_path' => static fn (string $path): string => '/en' . $path,
        ]);

        self::assertMatchesRegularExpression('#<a class="breadcrumbs__link" href="/en/">nav\\.home</a>#', $html);
    }
}
