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

    private function price(float $amount): string
    {
        $formatter = new NumberFormatter($this->translator->getLocale(), NumberFormatter::CURRENCY);

        return (string)$formatter->formatCurrency($amount, self::CURRENCY);
    }
}
