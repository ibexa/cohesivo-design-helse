<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Controller;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\DesignHelse\Commerce\ProductSummary;
use Ibexa\DesignHelse\Styleguide\TokenCatalogue;
use DateTimeImmutable;
use IntlDateFormatter;
use NumberFormatter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * Reference page for sales and partners: every token and component of the design, rendered with the real
 * stylesheet. It is a plain Symfony route (no content, no location), so it sits under the siteaccess URI prefix
 * like any other route, e.g. `/en/_helse/styleguide`, and renders with the active design's pagelayout.
 *
 * The Commerce section shows product cards built from `product_samples`: plain {@see ProductSummary} objects with
 * string prices and no content (every card shows the image placeholder), so it renders without the storefront too.
 * The Accounts and Portal sections are drawn from `account_samples` and `portal_samples` in the same way: plain arrays
 * with translated texts and values formatted here, so neither needs a user, a company or the corporate account bundle.
 * Names, e-mails, order numbers and street addresses are sample data, the same in every locale.
 */
final class StyleguideController
{
    private const CURRENCY = 'EUR';

    public function __construct(
        private readonly Environment $twig,
        private readonly TranslatorInterface $translator,
        private readonly ?ConfigResolverInterface $configResolver = null,
        /** @var array<string, list<string>> `ibexa.design.list`: design name => theme names, in lookup order */
        private readonly array $designList = [],
    ) {
    }

    public function __invoke(): Response
    {
        if (!$this->designHasAHelseTheme()) {
            throw new NotFoundHttpException();
        }

        return new Response($this->twig->render('@ibexadesign/styleguide/index.html.twig', [
            'scales' => TokenCatalogue::scales(),
            'semantic' => TokenCatalogue::semantic(),
            'state' => TokenCatalogue::state(),
            'fonts' => TokenCatalogue::fonts(),
            'type_scale' => TokenCatalogue::typeScale(),
            'radii' => TokenCatalogue::radii(),
            'shadows' => TokenCatalogue::shadows(),
            'space' => TokenCatalogue::space(),
            'sizes' => TokenCatalogue::sizes(),
            'icons' => TokenCatalogue::icons(),
            'product_samples' => $this->productSamples(),
            'account_samples' => $this->accountSamples(),
            'portal_samples' => $this->portalSamples(),
        ]));
    }

    /**
     * The route is whitelisted to `site_group`, but a project can put a siteaccess of its own into that group with
     * another design; the page would then render with a stranger's pagelayout. Unknown (no resolver, no design list)
     * counts as fine, so a bare container still serves it.
     */
    private function designHasAHelseTheme(): bool
    {
        if ($this->configResolver === null || $this->designList === [] || !$this->configResolver->hasParameter('design')) {
            return true;
        }

        $themes = $this->designList[$this->configResolver->getParameter('design')] ?? [];

        return array_filter($themes, static fn (string $theme): bool => str_starts_with($theme, 'helse')) !== [];
    }

    /**
     * One sample per product state, keyed by the state. Names are translated sample texts and prices are formatted in
     * the page's locale, as ProductExtension formats real ones, so the templates only print them.
     *
     * @return array<string, ProductSummary>
     */
    public function productSamples(): array
    {
        $name = fn (string $key): string => $this->translator->trans('styleguide.commerce.sample.' . $key, [], 'helse');

        return [
            'in_stock' => new ProductSummary('SG-IN', $name('inStock'), 'skin_care_product', price: $this->price(24.0), availability: 'in'),
            'low' => new ProductSummary('SG-LOW', $name('low'), 'vitamins', price: $this->price(12.5), availability: 'low', stock: 4),
            'out' => new ProductSummary('SG-OUT', $name('out'), 'vitamins', price: $this->price(18.0), availability: 'out', stock: 0),
            'no_image' => new ProductSummary('SG-NOIMG', $name('noImage'), 'skin_care_product', price: $this->price(32.0), availability: 'in'),
            'no_price' => new ProductSummary('SG-NOPRICE', $name('noPrice'), 'coaching'),
            'variants' => new ProductSummary('SG-VAR', $name('variants'), 'vitamins', price: $this->price(16.0), isFromPrice: true, variantCount: 3, availability: 'in'),
            'discounted' => new ProductSummary('SG-DISC', $name('discounted'), 'skin_care_product', price: $this->price(19.2), originalPrice: $this->price(24.0), availability: 'in'),
        ];
    }

    /**
     * The settings list of the Accounts section, in the shape of the stock `UserSettingsController::listAction`
     * variables: `grouped_settings` (one group with two settings) and `value_definitions` (by setting identifier, each
     * with the `getDisplayValue()` that helse_setting_value() calls).
     *
     * @return array{grouped_settings: list<array<string, mixed>>, value_definitions: array<string, object>}
     */
    public function accountSamples(): array
    {
        $text = fn (string $key): string => $this->translator->trans('styleguide.accounts.sample.' . $key, [], 'helse');
        $display = static fn (string $shown): object => new class($shown) {
            public function __construct(private readonly string $shown)
            {
            }

            public function getDisplayValue(string $storageValue): string
            {
                return htmlspecialchars($this->shown, ENT_QUOTES);
            }
        };

        return [
            'grouped_settings' => [[
                'identifier' => 'sg-preferences',
                'name' => $text('group'),
                'description' => $text('groupDescription'),
                'settings' => [
                    ['identifier' => 'sg-language', 'name' => $text('language'), 'value' => 'en'],
                    ['identifier' => 'sg-date-format', 'name' => $text('dateFormat'), 'value' => 'short'],
                ],
            ]],
            'value_definitions' => [
                'sg-language' => $display($text('languageValue')),
                'sg-date-format' => $display($this->date(new DateTimeImmutable('2026-10-27'))),
            ],
        ];
    }

    /**
     * The Portal section's data: two members (an active company admin, an inactive buyer), one shipping address, the
     * dashboard figures and two orders, with prices and dates formatted in the page's locale.
     *
     * @return array<string, mixed>
     */
    public function portalSamples(): array
    {
        $orders = [
            ['number' => '1043', 'date' => $this->date(new DateTimeImmutable('2026-10-21')), 'status' => 'pending', 'total' => $this->price(186.0)],
            ['number' => '1042', 'date' => $this->date(new DateTimeImmutable('2026-10-02')), 'status' => 'completed', 'total' => $this->price(54.5)],
        ];

        return [
            'members' => [
                ['name' => 'Maria Lind', 'email' => 'maria.lind@example.com', 'role' => 'company_admin', 'active' => true],
                ['name' => 'Jonas Berg', 'email' => 'jonas.berg@example.com', 'role' => 'company_buyer', 'active' => false],
            ],
            'address' => [
                'name' => $this->translator->trans('styleguide.portal.sample.addressName', [], 'helse'),
                'country' => 'NO',
                'fields' => ['street' => 'Karl Johans gate 1', 'postal_code' => '0154', 'locality' => 'Oslo'],
                'email' => 'orders@example.com',
                'phone' => '+47 22 00 00 00',
            ],
            'total' => $this->price(240.5),
            'last_order' => $orders[0]['date'],
            'orders' => $orders,
        ];
    }

    private function date(DateTimeImmutable $date): string
    {
        $formatter = new IntlDateFormatter($this->translator->getLocale(), IntlDateFormatter::MEDIUM, IntlDateFormatter::NONE, 'UTC');

        return (string)$formatter->format($date);
    }

    private function price(float $amount): string
    {
        $formatter = new NumberFormatter($this->translator->getLocale(), NumberFormatter::CURRENCY);

        return (string)$formatter->formatCurrency($amount, self::CURRENCY);
    }
}
