<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\FakeContent;
use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;
use Symfony\Bridge\Twig\Extension\FormExtension;
use Symfony\Bridge\Twig\Form\TwigRendererEngine;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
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
 * The customer portal's own pages: the dashboard (customer center), my profile and its edit form, the contact page, the
 * portal landing page, the sales rep Page Builder blocks and the user profile card they share.
 */
final class PortalDashboardTest extends TemplateTestCase
{
    private const string DASHBOARD = '@ibexadesign/customer_portal/dashboard/dashboard.html.twig';
    private const string LANDING = '@ibexadesign/customer_portal/full/landing_page.html.twig';
    private const string PROFILE = '@ibexadesign/customer_portal/profile/my_profile.html.twig';
    private const string PROFILE_EDIT = '@ibexadesign/customer_portal/profile/my_profile_edit.html.twig';
    private const string CONTACT = '@ibexadesign/customer_portal/contact/contact.html.twig';
    private const string SALES_REP = '@ibexadesign/customer_portal/page_builder/blocks/sales_rep.html.twig';
    private const string NO_SALES_REP = '@ibexadesign/customer_portal/page_builder/blocks/no_sales_rep_context.html.twig';
    private const string USER_PROFILE = '@ibexadesign/common/user_profile.html.twig';

    protected function configureTwig(Environment $twig): void
    {
        $loader = $twig->getLoader();
        self::assertInstanceOf(ChainLoader::class, $loader);
        $loader->addLoader(new FilesystemLoader(dirname(__DIR__, 3) . '/vendor/symfony/twig-bridge/Resources/views/Form'));
        $twig->addExtension(new FormExtension());
        // Stock Cohesivo filters of the portal's orders: a price, a date, and corporate-account's label of an order state.
        $twig->addFilter(new TwigFilter('ibexa_format_price', static fn (object $money): string => 'EUR ' . $money->amount));
        $twig->addFilter(new TwigFilter('ibexa_short_datetime', static fn (\DateTimeInterface $date): string => $date->format('d/m/Y')));
        $twig->addFilter(new TwigFilter('ibexa_corporate_account_render_order_status', static fn (string $state): string => 'label:' . $state));
        $twig->addFilter(new TwigFilter('ibexa_order_status_label', static fn (mixed $order): string => 'label:' . $order->getStatus()));
        $engine = new TwigRendererEngine(['form_div_layout.html.twig'], $twig);
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([FormRenderer::class => static fn (): FormRenderer => new FormRenderer($engine)]));
    }

    /**
     * Shows the parameters of a translation (`portal.dashboard.title[Anna Admin]`), so a test sees what was substituted.
     */
    protected function translator(): TranslatorInterface
    {
        return new class() implements TranslatorInterface {
            public function trans(?string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
            {
                return $parameters === [] ? (string)$id : $id . '[' . implode('|', $parameters) . ']';
            }

            public function getLocale(): string
            {
                return 'en';
            }
        };
    }

    /**
     * @param array<string, callable> $functions
     *
     * @return array<string, callable>
     */
    private static function portal(array $functions = []): array
    {
        return $functions + [
            'helse_is_portal' => static fn (): bool => true,
            'is_granted' => static fn (): bool => true,
            'ibexa_render_content' => static fn (): string => '',
            'knp_menu_get' => static fn (string $name, array $path = [], array $options = []): object => (object)['name' => $name],
            'knp_menu_render' => static fn (object $menu, array $options = []): string => '<ul data-menu="' . $menu->name . '"></ul>',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function app(): array
    {
        $apiUser = (object)['name' => 'Anna Admin'];

        return ['app' => (object)[
            'request' => (object)['locale' => 'en', 'baseUrl' => '', 'pathInfo' => '/corporate', 'uri' => 'https://example.test/corporate'],
            'flashes' => [],
            'user' => (object)['APIUser' => $apiUser],
        ]];
    }

    /**
     * An Cohesivo User as the templates read it: a name, an e-mail and the fields `contact_number` and `phone_number`.
     *
     * @param array<string, string> $fields
     */
    private static function user(string $name, string $email, array $fields = []): object
    {
        return new class($name, $email, $fields) {
            public string $email;

            /** @param array<string, string> $fields */
            public function __construct(private readonly string $name, string $email, private readonly array $fields)
            {
                $this->email = $email;
            }

            public function getName(): string
            {
                return $this->name;
            }

            public function getFieldValue(string $identifier): ?string
            {
                return $this->fields[$identifier] ?? null;
            }
        };
    }

    private static function order(string $id, string $state, string $date, string $amount, ?string $invoiceUrl = null): object
    {
        return new class($id, $state, new \DateTimeImmutable($date), (object)['amount' => $amount], $invoiceUrl) {
            public function __construct(
                private readonly string $id,
                private readonly string $state,
                private readonly \DateTimeImmutable $date,
                private readonly object $total,
                private readonly ?string $invoiceUrl,
            ) {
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

            public function getInvoice(): ?object
            {
                return $this->invoiceUrl === null ? null : (object)['url' => $this->invoiceUrl, 'symbol' => 'INV-' . $this->id];
            }
        };
    }

    private static function sum(?string $amount = '1250.00'): object
    {
        return new class($amount) {
            public function __construct(private readonly ?string $amount)
            {
            }

            public function getSumMoney(): ?object
            {
                return $this->amount === null ? null : (object)['amount' => $this->amount];
            }
        };
    }

    private static function company(?object $billing = null): object
    {
        return new class($billing) {
            public function __construct(private readonly ?object $billing)
            {
            }

            public function getName(): string
            {
                return 'Willbur & Smith LTD';
            }

            public function getBillingAddress(): ?object
            {
                return $this->billing;
            }
        };
    }

    private static function billing(): object
    {
        return (object)['name' => 'Willbur & Smith', 'country' => 'GB', 'fields' => ['street' => '1 Main Road', 'postal_code' => 'N1 9GU', 'locality' => 'London']];
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    private static function dashboardContext(array $context = []): array
    {
        return $context + self::app() + [
            'company' => self::company(self::billing()),
            'latest_orders' => [
                self::order('1001', 'completed', '2026-10-01', '300.00'),
                self::order('1002', 'pending', '2026-10-20', '950.00', '/invoice/1002'),
                self::order('1003', 'on_hold', '2026-09-03', '10.00'),
            ],
            'orders_sum' => self::sum(),
            'sales_rep' => self::user('Rita Rep', 'rita@example.test', ['contact_number' => '+48 600 700 800']),
        ];
    }

    private function dashboard(array $context = [], array $functions = []): string
    {
        return $this->render(self::DASHBOARD, self::dashboardContext($context), self::portal($functions));
    }

    // Dashboard

    public function testTheDashboardGreetsTheMemberInThePortalFrame(): void
    {
        $html = $this->dashboard();

        self::assertMatchesRegularExpression('#<h1 class="portal__title">portal\.dashboard\.title\[Anna Admin\]</h1>#', $html);
        self::assertStringContainsString('class="portal__menu"', $html);
        self::assertStringContainsString('<title>portal.dashboard.title[Anna Admin] · ', $html);
    }

    public function testTheTilesShowTheOrdersTotalAndTheLatestOrderDate(): void
    {
        $html = $this->dashboard();

        self::assertMatchesRegularExpression('#portal-stat__label">portal\.dashboard\.totalOrdered</p>\s*<p class="portal-stat__value">EUR 1250\.00</p>#', $html);
        self::assertMatchesRegularExpression('#portal-stat__label">portal\.dashboard\.lastOrder</p>\s*<p class="portal-stat__value">20/10/2026</p>#', $html);
    }

    public function testWithoutAnOrdersSumThereIsNoTotalTile(): void
    {
        foreach ([null, self::sum(null)] as $sum) {
            $html = $this->dashboard(['orders_sum' => $sum]);

            self::assertStringNotContainsString('portal.dashboard.totalOrdered', $html);
            self::assertStringNotContainsString('EUR', str_replace('EUR 300.00', '', str_replace('EUR 950.00', '', str_replace('EUR 10.00', '', $html))));
            // The latest order date is still a tile.
            self::assertStringContainsString('portal.dashboard.lastOrder', $html);
        }
    }

    public function testNoOrdersShowTheEmptyStateAndNoTableOrDateTile(): void
    {
        $html = $this->dashboard(['latest_orders' => [], 'orders_sum' => self::sum(null)]);

        self::assertStringContainsString('order.empty', $html);
        self::assertStringNotContainsString('<table', $html);
        self::assertStringNotContainsString('portal.dashboard.lastOrder', $html);
        self::assertStringNotContainsString('portal-stats', $html);
    }

    public function testNoOrdersWithAZeroSumShowNoTotalTile(): void
    {
        // A company with a currency but no orders has an OrdersSum of 0: no orders, no tiles (not "Total ordered 0.00").
        $html = $this->dashboard(['latest_orders' => [], 'orders_sum' => self::sum('0.00')]);

        self::assertStringNotContainsString('portal.dashboard.totalOrdered', $html);
        self::assertStringNotContainsString('EUR 0.00', $html);
        self::assertStringNotContainsString('portal-stats', $html);
        self::assertStringContainsString('order.empty', $html);
    }

    public function testTheLatestOrdersTableHasIdDateStatusPillAndTotal(): void
    {
        $html = $this->dashboard();

        self::assertSame(3, substr_count($html, 'class="table__row'));
        self::assertMatchesRegularExpression('#<th scope="col" class="table__head-cell">order\.number</th>#', $html);
        self::assertMatchesRegularExpression('#data-label="order\.number">\s*1001\s*</td>#', $html);
        self::assertMatchesRegularExpression('#data-label="order\.date">\s*<time datetime="2026-10-01T00:00:00\+00:00">01/10/2026</time>#', $html);
        self::assertMatchesRegularExpression('#data-label="cart\.total">\s*EUR 300\.00\s*</td>#', $html);
        // The Phase 4 tones: completed success, pending accent, anything else neutral. A place of the stock workflow has
        // a Helse label; any other state keeps corporate-account's own.
        self::assertMatchesRegularExpression('#<span class="status-badge status-badge--success[^"]*">order\.status\.completed</span>#', $html);
        self::assertMatchesRegularExpression('#<span class="status-badge status-badge--accent[^"]*">order\.status\.pending</span>#', $html);
        self::assertMatchesRegularExpression('#<span class="status-badge status-badge--neutral[^"]*">label:on_hold</span>#', $html);
        // An order with an invoice links to it.
        self::assertMatchesRegularExpression('#<a class="order-table__invoice" href="/invoice/1002">order\.invoice\[INV-1002\]</a>#', $html);
        self::assertSame(1, substr_count($html, 'href="/invoice/'));
    }

    public function testTheDashboardAndTheOrdersPageRenderTheSameRowMarkup(): void
    {
        $pager = new \Pagerfanta\Pagerfanta(new \Pagerfanta\Adapter\ArrayAdapter([self::order('1002', 'pending', '2026-10-20', '950.00', '/invoice/1002')]));
        $storefront = [
                'helse_has_storefront' => static fn (): bool => true,
                'render_esi' => static fn (): string => '',
                'ibexa_current_user' => static fn (): object => (object)['userId' => 10],
                'ibexa_storefront_get_active_currency' => static fn (): object => (object)['code' => 'GBP'],
                'ibexa_get_anonymous_user_id' => static fn (): int => 10,
            ];
        $rows = static function (string $html): array {
            preg_match_all('#<tr class="table__row">.*?</tr>#s', $html, $found);

            return $found[0];
        };

        $dashboard = $rows($this->dashboard(['latest_orders' => [self::order('1002', 'pending', '2026-10-20', '950.00', '/invoice/1002')]], $storefront));
        $page = $rows($this->render('@ibexadesign/customer_portal/orders/past_orders.html.twig', self::app() + ['orders' => $pager, 'company' => self::company()], self::portal($storefront)));

        self::assertCount(1, $dashboard);
        self::assertSame($dashboard, $page);
        self::assertStringContainsString('href="/invoice/1002"', $page[0]);
        self::assertStringContainsString('href="ibexa.storefront.order.detail?orderIdentifier=1002"', $page[0]);
    }

    public function testTheDashboardAsideIsLabelledByItsFirstHeading(): void
    {
        $html = $this->dashboard();

        self::assertMatchesRegularExpression('#<aside class="portal-dashboard__aside" aria-labelledby="portal-dashboard-rep">#', $html);
        self::assertStringContainsString('id="portal-dashboard-rep"', $html);
    }

    public function testTheSalesRepCardUsesTheUserProfileCard(): void
    {
        $html = $this->dashboard();

        self::assertStringContainsString('portal.salesRep.title', $html);
        self::assertStringContainsString('Rita Rep', $html);
        self::assertStringContainsString('portal.salesRep.role', $html);
        self::assertStringContainsString('href="mailto:rita@example.test"', $html);
        self::assertStringContainsString('href="tel:+48600700800"', $html);
        self::assertStringNotContainsString('portal.salesRep.none', $html);
    }

    public function testWithoutASalesRepThereIsTheNoneNoticeAndNoEmptyCard(): void
    {
        $html = $this->dashboard(['sales_rep' => null]);

        self::assertStringContainsString('portal.salesRep.none', $html);
        self::assertStringNotContainsString('profile-card', $html);
        self::assertStringNotContainsString('mailto:', $html);
    }

    public function testTheCompanyCardShowsTheNameAndTheBillingAddress(): void
    {
        $html = $this->dashboard();

        self::assertStringContainsString('Willbur &amp; Smith LTD', $html);
        self::assertStringContainsString('checkout.billingAddress', $html);
        // Without the storefront: plain lines of the address.
        self::assertStringContainsString('1 Main Road', $html);
        self::assertStringContainsString('N1 9GU London', $html);
        self::assertStringContainsString('United Kingdom', $html);
        self::assertStringNotContainsString('checkout-address', $html);
    }

    public function testWithTheStorefrontTheBillingAddressIsTheCheckoutAddress(): void
    {
        // The partial alone: with the storefront the page chrome also wants its ESI and cart functions.
        $html = $this->render('@ibexadesign/customer_portal/_billing_address.html.twig', ['address' => self::billing()], ['helse_has_storefront' => static fn (): bool => true]);

        self::assertStringContainsString('<address class="checkout-address">', $html);
        self::assertStringNotContainsString('portal-address', $html);
        self::assertStringContainsString('1 Main Road', $html);
    }

    public function testACompanyWithoutABillingAddressShowsANotice(): void
    {
        $html = $this->dashboard(['company' => self::company(null)]);

        self::assertStringContainsString('portal.noBillingAddress', $html);
        self::assertStringNotContainsString('<address', $html);
    }

    // My profile

    public function testMyProfileIsADefinitionListOfTheMembersFields(): void
    {
        $html = $this->render(self::PROFILE, self::app() + ['user' => self::user('Anna Admin', 'anna@example.test')], self::portal());

        self::assertMatchesRegularExpression('#<h1 class="portal__title">portal\.profile\.title</h1>#', $html);
        self::assertMatchesRegularExpression('#<dt class="settings-list__name">address\.name</dt>\s*<dd class="settings-list__value">Anna Admin</dd>#', $html);
        self::assertMatchesRegularExpression('#<dt class="settings-list__name">auth\.email</dt>\s*<dd class="settings-list__value">anna@example\.test</dd>#', $html);
        self::assertStringContainsString('settings.password', $html);
        // The password is never printed, not even its length.
        self::assertStringContainsString('&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;', $html);
        self::assertMatchesRegularExpression('#<a[^>]*href="ibexa\.corporate_account\.customer_portal\.my_profile\.edit\?"#', $html);
        self::assertMatchesRegularExpression('#<a[^>]*href="ibexa\.user_profile\.change_password\?"#', $html);
    }

    public function testBulletsAreHiddenFromAssistiveTechnology(): void
    {
        $html = $this->render(self::PROFILE, self::app() + ['user' => self::user('Anna Admin', 'anna@example.test')], self::portal());

        self::assertMatchesRegularExpression('#<span aria-hidden="true">(&bull;){8}</span>#', $html);
        self::assertSame(0, preg_match('#<dd[^>]*>(&bull;)+</dd>#', $html));
    }

    /**
     * The stock member edit form: the content type's fields in `fieldsData`, then `update` and `cancel`.
     */
    private static function editForm(): FormView
    {
        $factory = Forms::createFormFactoryBuilder()->getFormFactory();
        $builder = $factory->createNamedBuilder('member_edit', FormType::class, null, ['action' => '/corporate/customer-portal/my-profile/edit']);
        $fields = $builder->create('fieldsData', FormType::class);
        $fields->add('first_name', ContentFieldProbeType::class);
        $builder->add($fields);
        $builder->add('role', \Symfony\Component\Form\Extension\Core\Type\ChoiceType::class, ['choices' => ['Admin' => 'admin', 'Buyer' => 'buyer'], 'data' => 'buyer']);
        $builder->add('update', SubmitType::class);
        $builder->add('cancel', SubmitType::class);

        return $builder->getForm()->createView();
    }

    public function testMyProfileEditRendersTheFormThroughTheContentFormTheme(): void
    {
        $html = $this->render(self::PROFILE_EDIT, self::app() + ['form' => self::editForm()], self::portal());

        self::assertMatchesRegularExpression('#<h1 class="portal__title">portal\.profile\.editTitle</h1>#', $html);
        // content_form_fields.html.twig: a content field is a `helse-form__group`, never a stock row.
        self::assertMatchesRegularExpression('#<div id="member_edit_fieldsData_first_name" class="helse-form__group">#', $html);
        self::assertStringContainsString('name="member_edit[fieldsData][first_name][value]"', $html);
        // Save is the stock `update` button (the controller needs the clicked button); Cancel is a link back; the stock
        // cancel button is not drawn.
        // The role is no personal information: no row or label, but the select is still submitted with its value.
        self::assertMatchesRegularExpression('#<select[^>]*name="member_edit\[role\]"[^>]*hidden#', $html);
        self::assertStringNotContainsString('for="member_edit_role"', $html);
        self::assertSame(1, substr_count($html, 'name="member_edit[update]"'));
        self::assertStringNotContainsString('name="member_edit[cancel]"', $html);
        self::assertMatchesRegularExpression('#<a href="ibexa\.corporate_account\.customer_portal\.my_profile\?" class="btn btn--ghost">portal\.cancel</a>#', $html);
    }

    // Contact

    public function testTheContactPageShowsTheCompanyAndItsContactPerson(): void
    {
        $contact = new class(self::user('Cora Contact', 'cora@example.test', ['phone_number' => '+44 20 7946 0000'])) {
            public function __construct(private readonly object $user)
            {
            }

            public function getUser(): object
            {
                return $this->user;
            }
        };
        $html = $this->render(self::CONTACT, self::app() + ['company' => self::company(), 'contact' => $contact, 'billing_address' => self::billing()], self::portal());

        self::assertMatchesRegularExpression('#<h1 class="portal__title">portal\.contact\.title</h1>#', $html);
        self::assertStringContainsString('Willbur &amp; Smith LTD', $html);
        self::assertStringContainsString('1 Main Road', $html);
        self::assertStringContainsString('Cora Contact', $html);
        self::assertStringContainsString('portal.contact.person', $html);
        self::assertStringContainsString('href="mailto:cora@example.test"', $html);
        // The user's own `phone_number` field, as stock.
        self::assertStringContainsString('href="tel:+442079460000"', $html);
        self::assertStringNotContainsString('portal.contact.none', $html);
    }

    public function testWithoutAContactPersonOrAddressTheContactPageSaysSo(): void
    {
        $html = $this->render(self::CONTACT, self::app() + ['company' => self::company(), 'contact' => null, 'billing_address' => null], self::portal());

        self::assertStringContainsString('portal.contact.none', $html);
        self::assertStringContainsString('portal.noBillingAddress', $html);
        self::assertStringNotContainsString('mailto:', $html);
    }

    // Landing page

    public function testTheLandingPageRendersThePageFieldInThePortalFrameWithABreadcrumbTrail(): void
    {
        $content = FakeContent::create('customer_portal_page', ['page' => ['type' => 'ibexa_landing_page', 'value' => (object)[], 'html' => '<div class="probe-page">zones</div>']], ['name' => 'Home', 'id' => 407, 'locationId' => 408]);
        $html = $this->render(self::LANDING, self::app() + ['content' => $content, 'location' => (object)['id' => 408]], self::portal([
            'prototype_render_breadcrumbs' => static fn (object $location, bool $withLinks): string => '<nav class="probe-crumbs" data-location="' . $location->id . '"></nav>',
        ]));

        self::assertMatchesRegularExpression('#<h1 class="portal__title">Home</h1>#', $html);
        self::assertSame(1, substr_count($html, '<h1'));
        self::assertStringContainsString('class="portal__menu"', $html);
        self::assertMatchesRegularExpression('#<main id="main".*class="probe-crumbs" data-location="408".*<h1 class="portal__title">Home</h1>.*<div class="probe-page">zones</div>.*</main>#s', $html);
    }

    // Sales rep blocks

    public function testTheSalesRepBlockIsACardWithInitialsNameAndMailtoLink(): void
    {
        $html = $this->render(self::SALES_REP, ['sales_rep' => self::user('Rita Rep', 'rita@example.test', ['contact_number' => '+48 600 700 800']), 'block_id' => 7], self::portal());

        self::assertStringContainsString('class="block block--sales_rep', $html);
        self::assertMatchesRegularExpression('#<span class="profile-card__avatar" aria-hidden="true">RR</span>#', $html);
        self::assertStringContainsString('Rita Rep', $html);
        self::assertMatchesRegularExpression('#<a[^>]*href="mailto:rita@example\.test"[^>]*>rita@example\.test</a>#', $html);
        self::assertMatchesRegularExpression('#<a[^>]*href="tel:\+48600700800"[^>]*>\+48 600 700 800</a>#', $html);
    }

    public function testTheSalesRepBlockWithoutARepIsEmpty(): void
    {
        $html = $this->render(self::SALES_REP, ['sales_rep' => null, 'block_id' => 7], self::portal());

        self::assertStringNotContainsString('profile-card', $html);
    }

    public function testTheNoSalesRepContextBlockIsForEditorsOnly(): void
    {
        $editor = $this->render(self::NO_SALES_REP, ['sales_rep' => null], self::portal(['helse_is_editorial' => static fn (): bool => true]));
        $visitor = $this->render(self::NO_SALES_REP, ['sales_rep' => null], self::portal(['helse_is_editorial' => static fn (): bool => false]));

        self::assertStringContainsString('portal.salesRep.editorOnly', $editor);
        self::assertSame('', trim($visitor));
    }

    // User profile card

    public function testTheUserProfileCardCarriesTheRolePhoneAndEmailLinks(): void
    {
        $user = self::user('Mary Ann Smith', 'mary@example.test', ['phone_number' => '0123 456']);
        $html = $this->render(self::USER_PROFILE, ['user' => $user, 'role_label' => 'Contact person'], self::portal());

        // Two initials at most.
        self::assertStringContainsString('aria-hidden="true">MA</span>', $html);
        self::assertStringContainsString('Contact person', $html);
        self::assertStringContainsString('href="mailto:mary@example.test"', $html);
        self::assertStringContainsString('href="tel:0123456"', $html);
    }

    public function testTheUserProfileCardLeavesOutWhatIsMissing(): void
    {
        $html = $this->render(self::USER_PROFILE, ['user' => self::user('Zed', '', []), 'role_label' => 'Rep'], self::portal());

        self::assertStringNotContainsString('mailto:', $html);
        self::assertStringNotContainsString('tel:', $html);
        self::assertStringContainsString('aria-hidden="true">Z</span>', $html);
    }

    public function testNamesAreEscaped(): void
    {
        $html = $this->render(self::USER_PROFILE, ['user' => self::user('<b>Evil</b>', 'e@example.test'), 'role_label' => 'Rep'], self::portal());

        self::assertStringNotContainsString('<b>Evil', $html);
        self::assertStringContainsString('&lt;b&gt;Evil&lt;/b&gt;', $html);
    }
}

/**
 * A field of the content type as content-forms builds it: the `ezplatform_content_forms_content_field` block prefix
 * around a typed `value`.
 */
final class ContentFieldProbeType extends AbstractType
{
    public function getBlockPrefix(): string
    {
        return 'ezplatform_content_forms_content_field';
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('value', TextType::class, ['label' => 'First name']);
    }
}
