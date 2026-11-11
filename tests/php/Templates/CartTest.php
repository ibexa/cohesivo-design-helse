<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\CartDoubles;
use Ibexa\Tests\DesignHelse\Twig\CartValue;
use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;
use Symfony\Bridge\Twig\Extension\FormExtension;
use Symfony\Bridge\Twig\Form\TwigRendererEngine;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormRenderer;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;
use Twig\TwigFilter;

/**
 * The cart page (helse_commerce cart/view.html.twig and its maincart and summary components) and the quick order page,
 * with the variables the stock controllers pass: `cart` (CartView) and `form` (QuickOrderView).
 *
 * The storefront cart script renders each cart line from the `data-item-template` of the items container
 * (cart/component/maincart/maincart_item.html.twig), replacing these tokens, which the template must print verbatim:
 * - Maincart::renderItem (ibexa/cart): `{{ cart_entry_identifier }}`, `{{ cart_entry_quantity }}`;
 * - StorefrontMaincart::renderItem (ibexa/storefront): `{{ product_name }}`, `{{ product_code }}`,
 *   `{{ product_price_net }}`, `{{ product_image_url }}`, `{{ subtotal_price }}`, `{{ product_price_original_net }}`,
 *   `{{ product_price_original_subtotal }}`, `{{ discount_badge }}` (the last three only with discounts enabled).
 * The other `data-*` templates and their tokens:
 * - maincart `data-net-price-template` and summary `data-net-price-template`: `{{ price }}`;
 * - items container `data-entry-violation-status-template`: `{{ content }}`;
 * - summary `data-tax-item-template`: `{{ label }}`, `{{ value }}`; `data-tax-item-label-template`: `{{ percentage }}`;
 * - coupon `data-coupon-badge-template`: `{{ coupon_code }}`;
 * - `data-discount-info-template`: `{{ badge_content }}`, `{{ label }}`, `{{ description }}`.
 * The stock maincart also passes `{{ discount_name }}`, which the stock item template never prints.
 *
 * Translator: keys come back with their parameters (`cart.netPrice[%price%={{ price }}]`).
 */
final class CartTest extends TemplateTestCase
{
    use CartDoubles;

    private const string VIEW = '@ibexadesign/cart/view.html.twig';
    private const string MAINCART = '@ibexadesign/cart/component/maincart/maincart.html.twig';
    private const string ITEM = '@ibexadesign/cart/component/maincart/maincart_item.html.twig';
    private const string SUMMARY = '@ibexadesign/cart/component/summary/summary.html.twig';
    private const string QUICK_ORDER_PAGE = '@ibexadesign/storefront/quick_order.html.twig';
    private const string QUICK_ORDER_FIELDS = '@ibexadesign/cart/component/quick_order/quick_order_form_fields.html.twig';

    /** A pagelayout stand-in with the blocks the pages fill. */
    private const string LAYOUT = '{% block content %}{% endblock %}<footer>{% block footer_scripts_custom %}{% endblock %}</footer>';

    private const array TOKENS = [
        '{{ cart_entry_identifier }}',
        '{{ cart_entry_quantity }}',
        '{{ product_name }}',
        '{{ product_code }}',
        '{{ product_price_net }}',
        '{{ product_image_url }}',
        '{{ subtotal_price }}',
        '{{ product_price_original_net }}',
        '{{ product_price_original_subtotal }}',
        '{{ discount_badge }}',
    ];

    protected function configureTwig(Environment $twig): void
    {
        // product-catalog's filter: a Money in, the localized string out. Here the money doubles carry their string.
        $twig->addFilter(new TwigFilter('ibexa_format_price', static fn (?object $money): string => $money === null ? '' : (string)$money->formatted));
        // Compiled into the storefront form theme's price filter, which the quick order page never renders.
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

    /**
     * @return array{CartValue, CartValue} the cart and its summary, with 0 to 2 entries
     */
    private function cart(int $entries): array
    {
        return $this->cartWith(array_slice([['SOAP287859', 'Luminous Face Cream', 2], ['VIT13649130', 'Multi Vitamins', 1]], 0, $entries));
    }

    /**
     * @param array<string, list<string>> $flashes
     */
    private static function app(array $flashes = [], string $uri = '/en/cart'): object
    {
        return new class($flashes, Request::create($uri)) {
            /** @param array<string, list<string>> $flashes */
            public function __construct(private array $flashes, public Request $request)
            {
            }

            /** @return list<string> */
            public function flashes(string $type): array
            {
                $messages = $this->flashes[$type] ?? [];
                unset($this->flashes[$type]);

                return $messages;
            }
        };
    }

    /**
     * @param array<string, callable> $functions
     *
     * @return array<string, callable>
     */
    private function functions(?object $summary, array $functions = []): array
    {
        // The real cart functions over the doubles: no summary is a factory that fails. VIT13649130 is out of stock.
        $extension = $this->cartExtension(static fn (object $cart): object => $summary ?? throw new \RuntimeException('no summary'), ['VIT13649130']);

        return $functions + [
            // Wrapped: Twig would take a first-class callable of the extension's method for the extension's own.
            'helse_cart_summary' => static fn (?object $cart): ?object => $extension->summary($cart),
            'helse_cart_lines' => static fn (?object $cart, ?object $summary = null): array => $extension->lines($cart, $summary),
            'helse_has_storefront' => static fn (): bool => true,
            'helse_has_wishlist' => static fn (): bool => true,
            'helse_has_account_wishlist' => static fn (): bool => true,
            'ibexa_storefront_are_discounts_enabled' => static fn (): bool => true,
            'ibexa_get_product_catalog_root' => static fn (): object => (object)['id' => 60],
            // Compiled into the storefront form theme's price filter, which the quick order page never renders.
            'ibexa_storefront_get_active_currency' => static fn (): ?object => null,
        ];
    }

    /**
     * @param array<string, list<string>> $flashes
     * @param array<string, callable> $functions
     */
    private function view(int $entries, array $flashes = [], string $uri = '/en/cart', array $functions = []): string
    {
        [$cart, $summary] = $this->cart($entries);

        return $this->render(self::VIEW, ['cart' => $cart, 'app' => self::app($flashes, $uri)], $this->functions($summary, $functions), [
            '@ibexadesign/pagelayout.html.twig' => self::LAYOUT,
        ]);
    }

    private static function itemTemplate(string $html): string
    {
        self::assertMatchesRegularExpression('/\bdata-item-template="([^"]*)"/', $html);
        preg_match('/\bdata-item-template="([^"]*)"/', $html, $match);

        return html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5);
    }

    public function testTwoEntriesGiveTheItemTemplateAndASummaryWithASubtotalAndATotal(): void
    {
        $html = $this->view(2);

        $template = self::itemTemplate($html);
        self::assertStringContainsString('ibexa-crt-maincart__item', $template);
        self::assertMatchesRegularExpression('#<div class="[^"]*\bibexa-crt-summary__item--subtotal\b[^"]*">.*?<div class="[^"]*\bibexa-crt-summary__item-value\b[^"]*">\s*cart\.netPrice\[%price%=€40\.00\]\s*</div>#s', $html);
        self::assertMatchesRegularExpression('#<div class="[^"]*\bibexa-crt-summary__item--total\b[^"]*">.*?<div class="[^"]*\bibexa-crt-summary__item-value\b[^"]*">\s*€49\.20\s*</div>#s', $html);
        self::assertMatchesRegularExpression('#<div class="[^"]*\bibexa-crt-summary__item--tax\b[^"]*">.*?cart\.tax\[%percentage%=23\].*?€9\.20#s', $html);
        self::assertStringNotContainsString('ibexa-store-maincart__summary-wrapper--hidden', $html);
        self::assertMatchesRegularExpression('/class="[^"]*\bibexa-store-maincart__empty-cart-container--hidden\b/', $html);
        self::assertMatchesRegularExpression('#<span class="[^"]*\bibexa-store-maincart__items-counter-value\b[^"]*">2</span>#', $html);
        self::assertMatchesRegularExpression('#<h1 class="[^"]*\bibexa-store-maincart__headline\b[^"]*">\s*cart\.title#', $html);
    }

    public function testTheItemTemplateKeepsEveryTokenTheCartScriptReplaces(): void
    {
        $template = self::itemTemplate($this->view(1));

        foreach (self::TOKENS as $token) {
            self::assertStringContainsString($token, $template, $token);
        }
        self::assertStringContainsString('data-cart-entry-identifier="{{ cart_entry_identifier }}"', $template);
        self::assertMatchesRegularExpression('/<input[^>]*\bclass="[^"]*\bibexa-crt-maincart__quantity-input\b[^"]*"[^>]*\bvalue="\{\{ cart_entry_quantity \}\}"/', $template);
        self::assertMatchesRegularExpression('/<div class="quantity-stepper[^"]*" data-helse="quantity-stepper">/', $template);
        self::assertMatchesRegularExpression('/<button[^>]*class="[^"]*\bibexa-crt-maincart__remove-item-btn\b[^"]*"[^>]*aria-label="cart\.removeItem\[%name%=\{\{ product_name \}\}\]"/', $template);
        self::assertMatchesRegularExpression('/<a [^>]*data-helse="cart-line-link"[^>]*data-product-code="\{\{ product_code \}\}"[^>]*>\s*\{\{ product_name \}\}\s*<\/a>/', $template);
        self::assertMatchesRegularExpression('/<img [^>]*src="\{\{ product_image_url \}\}"/', $template);
        self::assertStringContainsString('ibexa-store-maincart-item__wishlist-btn', $template);
        self::assertStringContainsString('ibexa-store-maincart-item__availability', $template);
        self::assertStringNotContainsString('Luminous', $template, 'the template is the same for every line');
    }

    public function testTheItemTemplateHasNoWishListButtonWithoutAnAccountWishList(): void
    {
        [$cart, $summary] = $this->cart(1);
        // Signed out, or signed in without the shopping-list policy: the bundle is installed, the visitor has no list.
        $html = $this->render(self::MAINCART, ['cart' => $cart, 'checkout_identifier' => null, 'checkout_step' => null], $this->functions($summary, [
            'helse_has_account_wishlist' => static fn (): bool => false,
        ]));

        $template = self::itemTemplate($html);
        self::assertStringNotContainsString('wishlist-btn', $template);
        self::assertStringNotContainsString('disabled', $template);
        self::assertMatchesRegularExpression('#<button[^>]*data-helse="saved-list-toggle" data-code="\{\{ product_code \}\}"#', $template);
        self::assertStringContainsString('save-toggle--card', $template);
        self::assertStringNotContainsString('ibexa-store-maincart__wishlist-btn', $html, 'no "move all" without an account wish list');
    }

    public function testAnAccountWishListKeepsTheStockButtonsWithoutADisabledBranch(): void
    {
        $html = $this->view(1);
        $template = self::itemTemplate($html);

        self::assertMatchesRegularExpression('#<button[^>]*ibexa-store-maincart-item__wishlist-btn[^>]*data-product-code="\{\{ product_code \}\}"#', $template);
        self::assertStringNotContainsString('disabled', $template);
        self::assertStringNotContainsString('saved-list-toggle', $template);
        self::assertStringContainsString('ibexa-store-maincart__wishlist-btn', $html);
    }

    public function testTheLinesAreListedWithoutJavaScript(): void
    {
        $html = $this->view(2);

        self::assertMatchesRegularExpression('#<ol class="cart__static-lines" data-helse="cart-static-lines">#', $html);
        preg_match('#<ol class="cart__static-lines".*?</ol>#s', $html, $static);
        $lines = $static[0];
        self::assertSame(2, substr_count($lines, '<li class="cart-line'));
        self::assertMatchesRegularExpression('#<a class="cart-line__name" href="/location/100">\s*Luminous Face Cream\s*</a>#', $lines);
        self::assertStringContainsString('SOAP287859', $lines);
        self::assertStringContainsString('€10.00', $lines);
        self::assertStringContainsString('€20.00', $lines);
        self::assertStringContainsString('cart.lineQuantity[%quantity%=2]', $lines);
        self::assertStringContainsString('availability-badge--in', $lines);
        self::assertStringContainsString('availability-badge--out', $lines);
        self::assertStringNotContainsString('ibexa-crt-maincart__item', $lines, 'the cart script must not take the static lines for its own');
        self::assertStringNotContainsString('data-cart-entry-identifier', $lines);
        // The script's own lines and the product links it cannot know.
        self::assertStringContainsString('data-product-urls="[[&quot;SOAP287859&quot;,&quot;\\/location\\/100&quot;],[&quot;VIT13649130&quot;,&quot;\\/location\\/100&quot;]]"', $html);
    }

    public function testAVariantLinksToItsBaseProductWithTheVariantSelected(): void
    {
        [$cart, $summary] = $this->cart(1);
        $variant = $this->variant('VIT1-2', 'Vitamins 60', 200);
        $cart->entries[0]->product = $variant;
        $summary->entries[0]->product = $variant;
        $html = $this->render(self::MAINCART, ['cart' => $cart, 'checkout_identifier' => null, 'checkout_step' => null], $this->functions($summary));

        self::assertStringContainsString('href="/location/200?variant=VIT1-2"', $html);
    }

    public function testWithoutASummaryTheLinesShowWithoutPrices(): void
    {
        [$cart] = $this->cart(1);
        $html = $this->render(self::MAINCART, ['cart' => $cart, 'checkout_identifier' => null, 'checkout_step' => null], $this->functions(null));

        self::assertStringContainsString('Luminous Face Cream', $html);
        self::assertStringNotContainsString('€', $html);
        self::assertStringNotContainsString('cart.netPrice[%price%=]', $html);
    }

    public function testAProductThatIsGoneLeavesItsLineOutInsteadOfFailingThePage(): void
    {
        [$cart, $summary] = $this->cart(1);
        $cart->entries[] = self::goneEntry('entry-gone');
        $summary->entries[] = self::goneEntry('entry-gone');
        $html = $this->render(self::VIEW, ['cart' => $cart, 'app' => self::app()], $this->functions($summary), [
            '@ibexadesign/pagelayout.html.twig' => self::LAYOUT,
        ]);

        preg_match('#<ol class="cart__static-lines".*?</ol>#s', $html, $static);
        self::assertSame(1, substr_count($static[0], '<li class="cart-line'));
        self::assertStringContainsString('Luminous Face Cream', $static[0]);
        self::assertStringNotContainsString('€', $html, 'a summary that cannot be read is left to the cart script');
        self::assertStringContainsString('data-product-urls="[[&quot;SOAP287859&quot;,&quot;\\/location\\/100&quot;]]"', $html);
        self::assertMatchesRegularExpression('#<span class="[^"]*\bibexa-store-maincart__items-counter-value\b[^"]*">2</span>#', $html, 'the counter is the cart\'s, as the script\'s');
    }

    public function testAProductThatIsGoneWithoutASummaryIsLeftOutToo(): void
    {
        [$cart] = $this->cart(1);
        $cart->entries[] = self::goneEntry('entry-gone');
        $html = $this->render(self::MAINCART, ['cart' => $cart, 'checkout_identifier' => null, 'checkout_step' => null], $this->functions(null));

        self::assertSame(1, substr_count($html, '<li class="cart-line'));
    }

    public function testTheHeaderHasAnEmptyUpdatingStatusForTheCartScript(): void
    {
        $html = $this->view(2);

        self::assertMatchesRegularExpression('#<span class="cart__status" data-helse="cart-status" data-label="cart\.updating" aria-live="polite"></span>#', $html);
    }

    public function testAnEmptyCartShowsTheEmptyStateAndHidesTheSummary(): void
    {
        $html = $this->view(0);

        self::assertMatchesRegularExpression('/class="cart__empty ibexa-store-maincart__empty-cart-container"/', $html);
        self::assertMatchesRegularExpression('/class="[^"]*\bibexa-store-maincart__summary-wrapper ibexa-store-maincart__summary-wrapper--hidden\b/', $html);
        self::assertStringNotContainsString('cart-static-lines', $html);
        self::assertMatchesRegularExpression('#<a href="/location/60" class="[^"]*\bibexa-store-maincart__empty-continue-shopping-link\b[^"]*">\s*cart\.continueShopping\s*</a>#', $html);
        self::assertStringContainsString('cart.emptyTitle', $html);
    }

    /**
     * `ibexa_get_product_catalog_root()` answers null when the catalog root is not set or not readable; the continue
     * shopping links then go home instead of failing in `ibexa_url(null)`.
     */
    public function testWithoutACatalogRootTheContinueShoppingLinksGoHome(): void
    {
        $noRoot = ['ibexa_get_product_catalog_root' => static fn (): ?object => null];

        $empty = $this->view(0, functions: $noRoot);
        self::assertMatchesRegularExpression('#<a href="/location/2" class="[^"]*\bibexa-store-maincart__empty-continue-shopping-link\b[^"]*">\s*cart\.continueShopping\s*</a>#', $empty);

        $full = $this->view(1, functions: $noRoot);
        self::assertMatchesRegularExpression('#<a href="/location/2" class="[^"]*\bcart-summary__continue\b[^"]*">\s*cart\.continueShopping\s*</a>#', $full);
        self::assertStringNotContainsString('/location/60', $full);
    }

    public function testTheCheckoutButtonStartsACheckout(): void
    {
        $html = $this->view(1);

        self::assertMatchesRegularExpression('#<a href="ibexa\.checkout\.init\?cartIdentifier=cart-1" class="[^"]*\bibexa-store-maincart-summary__action--go-to-checkout\b[^"]*">#', $html);
        self::assertStringContainsString('cart.goToCheckout', $html);
    }

    public function testResumingACheckoutGoesBackToItsStep(): void
    {
        $html = $this->view(1, [], '/en/cart?checkout_identifier=chk-9&checkout_step=select_address');

        self::assertMatchesRegularExpression('#<a href="ibexa\.checkout\.step\?identifier=chk-9&amp;step=select_address" class="[^"]*\bibexa-store-maincart-summary__action--go-to-checkout\b#', $html);
        self::assertStringNotContainsString('ibexa.checkout.init', $html);
    }

    public function testAQueryArrayIsNotACheckout(): void
    {
        $html = $this->view(1, [], '/en/cart?checkout_identifier[]=x&checkout_step=y');

        self::assertStringContainsString('ibexa.checkout.init', $html);
    }

    public function testACheckoutErrorIsAWarningNotice(): void
    {
        $html = $this->view(1, ['checkout_errors' => ['First problem', 'Second <problem>']]);

        self::assertMatchesRegularExpression('/<div class="notice notice--warning ibexa-store-notice-card[^"]*"/', $html);
        self::assertStringContainsString('First problem<br/>Second &lt;problem&gt;', $html);
    }

    public function testQuickOrderFlashesAreNotices(): void
    {
        $html = $this->view(1, [
            'quick_order_errors' => ['Bad code'],
            'quick_order_successes' => ['All added'],
            'reorder_errors' => ['Gone'],
            'shopping_list_to_cart_warnings' => ['Partial'],
        ]);

        self::assertSame(3, substr_count($html, 'notice--warning'));
        self::assertSame(1, substr_count($html, 'notice--success'));
    }

    public function testCodesWithErrorsAreHighlighted(): void
    {
        $html = $this->view(1, ['cart_products_with_errors_codes' => ['SOAP1'], 'reorder_errors_products_codes' => ['VIT2']]);

        self::assertStringContainsString('data-products-to-highlight-codes="[&quot;SOAP1&quot;,&quot;VIT2&quot;]"', $html);
    }

    public function testThePageLoadsTheNoticeCardScript(): void
    {
        $calls = [];
        $this->view(1, [], '/en/cart', ['encore_entry_script_tags' => static function (string $entry, ?string $package = null, ?string $build = null) use (&$calls): string {
            $calls[] = [$entry, $build];

            return '';
        }]);

        self::assertSame([['ibexa-storefront-notice-card-js', 'storefront']], $calls);
    }

    public function testTheSummaryKeepsTheCouponUiWithDiscounts(): void
    {
        $html = $this->view(1);

        self::assertMatchesRegularExpression('/<input[^>]*class="[^"]*\bibexa-store-maincart-summary-coupon__input\b/', $html);
        self::assertStringContainsString('data-error-info-coupon-not-found="cart.couponNotFound"', $html);
        self::assertStringContainsString('data-coupon-badge-template="cart.couponCode[%coupon_code%={{ coupon_code }}]"', $html);
        self::assertStringContainsString('ibexa-store-maincart-summary-coupon__apply-btn', $html);
    }

    public function testTheSummaryHasNoCouponUiWithoutDiscounts(): void
    {
        $html = $this->view(1, [], '/en/cart', ['ibexa_storefront_are_discounts_enabled' => static fn (): bool => false]);

        self::assertStringNotContainsString('ibexa-store-maincart-summary-coupon__input', $html);
        self::assertStringNotContainsString('{{ discount_badge }}', self::itemTemplate($html));
    }

    public function testTheTaxItemTemplateIsTranslated(): void
    {
        [$cart, $summary] = $this->cart(1);
        $html = $this->render(self::SUMMARY, ['cart' => $cart, 'cart_identifier' => 'cart-1', 'checkout_identifier' => null, 'checkout_step' => null], $this->functions($summary));

        self::assertMatchesRegularExpression('/\bdata-tax-item-template="[^"]*\{\{ label \}\}[^"]*\{\{ value \}\}/', $html);
        self::assertStringContainsString('data-tax-item-label-template="cart.tax[%percentage%={{ percentage }}]"', $html);
        self::assertStringContainsString('data-net-price-template="cart.netPrice[%price%={{ price }}]"', $html);
    }

    public function testTheItemTemplateIsAlsoRenderedAlone(): void
    {
        $html = $this->render(self::ITEM, ['is_template' => true], $this->functions(null));

        self::assertStringContainsString('ibexa-crt-maincart__remove-item-btn', $html);
    }

    /**
     * Built like the stock QuickOrderType (the same names, block prefixes and prototype name) from core types, with two
     * empty entries.
     */
    private static function quickOrderForm(): FormView
    {
        $entryType = new class() extends AbstractType {
            public function buildForm(FormBuilderInterface $builder, array $options): void
            {
                $builder->add('code', TextType::class);
                $builder->add('quantity', NumberType::class);
            }

            public function getBlockPrefix(): string
            {
                return 'quick_order_entry';
            }
        };
        $factory = Forms::createFormFactoryBuilder()->addType($entryType)->getFormFactory();
        $builder = $factory->createNamedBuilder('quick_order', FormType::class, ['entries' => [[], []]], ['block_prefix' => 'quick_order']);
        $builder->add('entries', CollectionType::class, [
            'entry_type' => $entryType::class,
            'block_prefix' => 'quick_order_entries',
            'allow_add' => true,
            'prototype_name' => '__entry_index__',
            'required' => false,
            'label' => false,
        ]);
        $builder->add('file', FileType::class, ['block_prefix' => 'quick_order_file', 'required' => false]);

        return $builder->getForm()->createView();
    }

    public function testTheQuickOrderPageUsesTheFormThemeThatExists(): void
    {
        $source = (string)file_get_contents(dirname(__DIR__, 3) . '/src/bundle/Resources/views/themes/helse_commerce/storefront/quick_order.html.twig');

        self::assertStringContainsString("form_theme form '" . self::QUICK_ORDER_FIELDS . "'", $source);
        self::assertFileExists(dirname(__DIR__, 3) . '/src/bundle/Resources/views/themes/helse_commerce/cart/component/quick_order/quick_order_form_fields.html.twig');
        self::assertStringNotContainsString('storefront/quick_order_form_fields', $source);
    }

    public function testTheQuickOrderPageRendersTheFormWithItsHooks(): void
    {
        $html = $this->render(self::QUICK_ORDER_PAGE, ['form' => self::quickOrderForm(), 'app' => self::app([], '/en/quick-order')], $this->functions(null), [
            '@ibexadesign/pagelayout.html.twig' => self::LAYOUT,
        ]);

        self::assertMatchesRegularExpression('/<div class="quick-order ibexa-store-quick-order">/', $html);
        self::assertMatchesRegularExpression('/<form [^>]*class="[^"]*\bibexa-crt-quick-order\b/', $html);
        self::assertMatchesRegularExpression('/<div class="[^"]*\bibexa-crt-quick-order__entries\b[^"]*"[^>]*data-prototype="/', $html);
        self::assertSame(2, substr_count($html, 'class="quick-order__entry ibexa-store-quick-order__entry ibexa-crt-quick-order__entry"'));
        self::assertStringContainsString('__entry_index__', $html);
        self::assertMatchesRegularExpression('/<input[^>]*class="[^"]*\bibexa-crt-quick-order__code-input\b/', $html);
        self::assertMatchesRegularExpression('/<input[^>]*type="number"[^>]*class="[^"]*\bibexa-crt-quick-order__quantity-input\b[^"]*"[^>]*value="1"/', $html);
        self::assertMatchesRegularExpression('/<input[^>]*type="file"[^>]*class="[^"]*\bibexa-crt-quick-order__file\b/', $html);
        self::assertStringContainsString('data-info-text="cart.quickOrder.fileAdded[%file_name%=__file_name__]"', $html);
        self::assertStringContainsString('cart.quickOrder.codeLabel', $html);
        self::assertStringContainsString('cart.quickOrder.title', $html);
        self::assertStringNotContainsString('>Code<', $html, 'no humanised form label');
    }

    public function testTheHomeCrumbsFallBackToTheSiteaccessHomeWithoutARootLocation(): void
    {
        $noRoot = [
            'helse_root_location' => static fn (): ?object => null,
            'helse_siteaccess_path' => static fn (string $path): string => '/en' . $path,
        ];
        $layout = ['@ibexadesign/pagelayout.html.twig' => '<nav>{% block breadcrumbs %}{% endblock %}</nav>' . self::LAYOUT];
        [$entries, $summary] = $this->cart(1);
        $cart = $this->render(self::VIEW, ['cart' => $entries, 'app' => self::app([], '/en/cart')], $this->functions($summary, $noRoot), $layout);
        $quickOrder = $this->render(self::QUICK_ORDER_PAGE, ['form' => self::quickOrderForm(), 'app' => self::app([], '/en/quick-order')], $this->functions(null, $noRoot), $layout);

        foreach ([$cart, $quickOrder] as $html) {
            self::assertMatchesRegularExpression('#<a class="breadcrumbs__link" href="/en/">nav\\.home</a>#', $html);
        }
    }
}
