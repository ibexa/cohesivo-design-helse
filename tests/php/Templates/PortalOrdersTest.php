<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;
use Pagerfanta\Adapter\ArrayAdapter;
use Pagerfanta\Pagerfanta;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Twig\Environment;
use Twig\TwigFilter;

/**
 * The portal's orders pages (past, pending and the legacy pending page, with corporate-account's `orders` Pagerfanta of
 * OrderInterface and `company`) and the Page Builder `orders` block (order-management's orders and `columns`).
 */
final class PortalOrdersTest extends TemplateTestCase
{
    private const string PAST = '@ibexadesign/customer_portal/orders/past_orders.html.twig';
    private const string PENDING = '@ibexadesign/customer_portal/orders/pending_orders.html.twig';
    private const string LEGACY = '@ibexadesign/customer_portal/pending_orders.html.twig';
    private const string BLOCK = '@ibexadesign/page_builder/blocks/orders.html.twig';

    protected function configureTwig(Environment $twig): void
    {
        $twig->addFilter(new TwigFilter('ibexa_format_price', static fn (object $money): string => 'EUR ' . $money->amount));
        $twig->addFilter(new TwigFilter('ibexa_short_datetime', static fn (\DateTimeInterface $date): string => $date->format('d/m/Y')));
        $twig->addFilter(new TwigFilter('ibexa_full_datetime', static fn (\DateTimeInterface $date): string => $date->format('d/m/Y H:i')));
        $twig->addFilter(new TwigFilter('ibexa_corporate_account_render_order_status', static fn (string $state): string => 'label:' . $state));
        $twig->addFilter(new TwigFilter('ibexa_order_status_label', static fn (object $order): string => 'label:' . $order->getStatus()));
    }

    /**
     * @return array<string, callable>
     */
    private static function portal(): array
    {
        return [
            'helse_is_portal' => static fn (): bool => true,
            'is_granted' => static fn (): bool => true,
            'ibexa_render_content' => static fn (): string => '',
            'knp_menu_get' => static fn (string $name): object => (object)['name' => $name],
            'knp_menu_render' => static fn (object $menu): string => '<ul data-menu="' . $menu->name . '"></ul>',
        ];
    }

    /**
     * The storefront's functions: the detail link of an order exists, and the commerce head renders.
     *
     * @return array<string, callable>
     */
    private static function storefront(): array
    {
        return [
            'helse_has_storefront' => static fn (): bool => true,
            'render_esi' => static fn (): string => '',
            'ibexa_current_user' => static fn (): object => (object)['userId' => 10],
            'ibexa_storefront_get_active_currency' => static fn (): object => (object)['code' => 'GBP'],
            'ibexa_get_anonymous_user_id' => static fn (): int => 10,
        ];
    }

    /**
     * @param list<object> $orders
     *
     * @return array<string, mixed>
     */
    private static function pageContext(array $orders, int $perPage = 25): array
    {
        $pager = new Pagerfanta(new ArrayAdapter($orders));
        $pager->setMaxPerPage($perPage);

        return [
            'orders' => $pager,
            'company' => (object)['name' => 'Willbur & Smith LTD'],
            'app' => (object)[
                'request' => (object)['locale' => 'en', 'baseUrl' => '', 'pathInfo' => '/corporate/customer-portal/past-orders', 'uri' => 'https://example.test/corporate/customer-portal/past-orders', 'query' => new \Symfony\Component\HttpFoundation\InputBag([])],
                'flashes' => [],
                'user' => (object)['APIUser' => (object)['name' => 'Anna Admin']],
            ],
        ];
    }

    /** A corporate-account OrderInterface. */
    private static function portalOrder(string $id, string $state, string $date, string $amount, ?string $invoiceUrl = null): object
    {
        return new class($id, $state, new \DateTimeImmutable($date), (object)['amount' => $amount], $invoiceUrl) {
            public function __construct(private readonly string $id, private readonly string $state, private readonly \DateTimeImmutable $date, private readonly object $total, private readonly ?string $invoiceUrl)
            {
            }

            public function getInvoice(): ?object
            {
                return $this->invoiceUrl === null ? null : (object)['url' => $this->invoiceUrl, 'symbol' => 'INV-' . $this->id];
            }

            public function getId(): string
            {
                return $this->id;
            }

            public function getDate(): \DateTimeImmutable
            {
                return $this->date;
            }

            public function getTotal(): object
            {
                return $this->total;
            }

            public function getState(): string
            {
                return $this->state;
            }
        };
    }

    /** An order-management order, as the block reads it. */
    private static function blockOrder(string $identifier, string $status, string $amount): object
    {
        $named = static fn (string $name): object => new class($name) {
            public function __construct(private readonly string $name)
            {
            }

            public function getName(): string
            {
                return $this->name;
            }
        };

        return new class($identifier, $status, $amount, $named('Willbur & Smith'), $named('Anna Admin')) {
            public function __construct(
                private readonly string $identifier,
                private readonly string $status,
                private readonly string $amount,
                private readonly object $company,
                private readonly object $user,
            ) {
            }

            public function getId(): int
            {
                return 7;
            }

            public function getIdentifier(): string
            {
                return $this->identifier;
            }

            public function getStatus(): string
            {
                return $this->status;
            }

            public function getCompany(): object
            {
                return $this->company;
            }

            public function getUser(): object
            {
                return $this->user;
            }

            public function getItems(): array
            {
                return [1, 2, 3];
            }

            public function getValue(): object
            {
                return new class($this->amount) {
                    public function __construct(private readonly string $amount)
                    {
                    }

                    public function getTotalGross(): object
                    {
                        return (object)['amount' => $this->amount];
                    }
                };
            }

            public function getCreatedAt(): \DateTimeImmutable
            {
                return new \DateTimeImmutable('2026-10-01 10:00');
            }

            public function getModifiedAt(): \DateTimeImmutable
            {
                return new \DateTimeImmutable('2026-10-02 11:00');
            }
        };
    }

    private function page(string $template, array $orders, int $perPage = 25): string
    {
        return $this->render($template, self::pageContext($orders, $perPage), self::portal() + self::storefront());
    }

    /** @return list<object> */
    private static function two(): array
    {
        return [
            self::portalOrder('ORD-1', 'completed', '2026-10-01', '300.00'),
            self::portalOrder('ORD-2', 'pending', '2026-10-20', '950.00'),
        ];
    }

    public function testTwoOrdersAreTwoRowsWithToneClassesAndLinksToTheStorefrontDetail(): void
    {
        foreach ([self::PAST, self::PENDING] as $template) {
            $html = $this->page($template, self::two());

            self::assertSame(2, substr_count($html, '<tr class="table__row'), $template);
            self::assertStringContainsString('status-badge--success', $html);
            self::assertStringContainsString('status-badge--accent', $html);
            self::assertStringContainsString('href="ibexa.storefront.order.detail?orderIdentifier=ORD-1"', $html);
            self::assertStringContainsString('EUR 950.00', $html);
            self::assertStringContainsString('data-label="order.statusLabel"', $html);
            self::assertStringContainsString('class="portal__menu"', $html);
        }
    }

    public function testTheOrdersPageShowsTheInvoiceLinkWhenTheOrderHasOne(): void
    {
        foreach ([self::PAST, self::PENDING] as $template) {
            $html = $this->page($template, [
                self::portalOrder('ORD-1', 'completed', '2026-10-01', '300.00', '/invoice/ORD-1'),
                self::portalOrder('ORD-2', 'pending', '2026-10-20', '950.00'),
            ]);

            self::assertSame(1, substr_count($html, 'class="order-table__invoice"'), $template);
            self::assertStringContainsString('<a class="order-table__invoice" href="/invoice/ORD-1">order.invoice</a>', $html);
            // The identifier still goes to the order detail.
            self::assertStringContainsString('href="ibexa.storefront.order.detail?orderIdentifier=ORD-1"', $html);
        }
    }

    public function testThePagesHaveTheirOwnTitles(): void
    {
        self::assertStringContainsString('<h1 class="portal__title">', $this->page(self::PAST, self::two()));
        self::assertStringContainsString('portal.orders.pastTitle', $this->page(self::PAST, self::two()));
        self::assertStringContainsString('portal.orders.pendingTitle', $this->page(self::PENDING, self::two()));
        self::assertStringContainsString('portal.orders.pendingTitle', $this->page(self::LEGACY, self::two()));
    }

    public function testNoOrdersIsTheEmptyStateWithoutATable(): void
    {
        foreach ([self::PAST, self::PENDING, self::LEGACY] as $template) {
            $html = $this->page($template, []);

            self::assertStringContainsString('order.empty', $html, $template);
            self::assertStringNotContainsString('<table', $html, $template);
            self::assertStringNotContainsString('<thead', $html, $template);
        }
    }

    public function testPaginationAppearsOnlyWhenOrdersDoNotFitOnOnePage(): void
    {
        self::assertStringContainsString('class="pagination"', $this->page(self::PAST, self::two(), 1));
        self::assertStringNotContainsString('class="pagination"', $this->page(self::PAST, self::two(), 25));
    }

    // The block

    private function block(array $columns, array $orders): string
    {
        return $this->render(self::BLOCK, [
            'orders' => new Pagerfanta(new ArrayAdapter($orders)),
            'columns' => $columns,
            'block_id' => 'b1',
            'block_class' => 'extra',
            'block_style' => 'color: red; position: fixed',
        ]);
    }

    public function testTheBlockDrawsOneRowPerOrderInTheBlockWrapper(): void
    {
        $html = $this->block(['identifier', 'status', 'total_value', 'created_at'], [self::blockOrder('ORD-1', 'completed', '300.00'), self::blockOrder('ORD-2', 'pending', '950.00')]);

        self::assertStringContainsString('block block--orders extra', $html);
        self::assertStringContainsString('id="block-b1"', $html);
        self::assertSame(2, substr_count($html, '<tr class="table__row'));
        self::assertStringContainsString('status-badge--success', $html);
        self::assertStringContainsString('status-badge--accent', $html);
        self::assertStringContainsString('EUR 950.00', $html);
        self::assertStringContainsString('01/10/2026 10:00', $html);
        self::assertStringContainsString('color: red', $html);
        self::assertStringNotContainsString('position', $html);
    }

    public function testAColumnsListWithoutTotalValueHasNoTotalColumn(): void
    {
        $html = $this->block(['identifier', 'status'], [self::blockOrder('ORD-1', 'completed', '300.00')]);

        self::assertStringNotContainsString('cart.total', $html);
        self::assertStringNotContainsString('EUR', $html);
        self::assertSame(2, substr_count($html, '<th '));
    }

    public function testUnknownColumnsAreSkipped(): void
    {
        $html = $this->block(['identifier', 'nonsense', 'status'], [self::blockOrder('ORD-1', 'completed', '300.00')]);

        self::assertSame(2, substr_count($html, '<th '));
        self::assertSame(2, substr_count($html, '<td '));
    }

    public function testTheBlockWithoutOrdersShowsTheEmptyState(): void
    {
        $html = $this->block(['identifier'], []);

        self::assertStringContainsString('order.empty', $html);
        self::assertStringNotContainsString('<table', $html);
    }

    public function testTheBlockTemplateIsNotInTheHelseTheme(): void
    {
        $themes = dirname(__DIR__, 3) . '/src/bundle/Resources/views/themes';

        self::assertFileExists($themes . '/helse_commerce/page_builder/blocks/orders.html.twig');
        self::assertFileDoesNotExist($themes . '/helse/page_builder/blocks/orders.html.twig');
        foreach (['past_orders', 'pending_orders', 'base'] as $name) {
            self::assertFileDoesNotExist($themes . '/helse/customer_portal/orders/' . $name . '.html.twig');
        }
        self::assertFileDoesNotExist($themes . '/helse/customer_portal/pending_orders.html.twig');
    }
}
