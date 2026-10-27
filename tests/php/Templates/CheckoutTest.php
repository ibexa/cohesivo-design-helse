<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\DesignHelse\Commerce\CartLine;
use Ibexa\Tests\DesignHelse\Twig\CartValue;
use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;
use Symfony\Bridge\Twig\Extension\FormExtension;
use Symfony\Bridge\Twig\Form\TwigRendererEngine;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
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
 * The checkout (helse_commerce checkout/layout.html.twig, its six step pages and their components), with the variables
 * the stock step controllers pass (inventory A §1.5) and forms built like the checkout bundle's step forms: the step
 * controller wraps the step type in a root form, so the step's fields are `form.<step>.<field>`.
 *
 * Doubles: `checkout` has the cart identifier `cart-1` and the identifier `chk-1`; `ibexa_checkout_steps` gives the
 * physical workflow (select_address, select_shipping, summary, complete) and `ibexa_checkout_step_path` gives
 * `/checkout/chk-1/step/<step>`; prices are {@see CartValue} Money doubles carrying their formatted string.
 *
 * Translator: keys come back with their parameters (`checkout.stepOf[%number%=2][%total%=4]`).
 */
final class CheckoutTest extends TemplateTestCase
{
    private const string STEPS = '@ibexadesign/checkout/component/steps.html.twig';
    private const string SELECT_ADDRESS = '@ibexadesign/checkout/step/select_address.html.twig';
    private const string SELECT_SHIPPING = '@ibexadesign/checkout/step/select_shipping.html.twig';
    private const string SELECT_BILLING = '@ibexadesign/checkout/step/select_billing_address.html.twig';
    private const string SELECT_PAYMENT = '@ibexadesign/checkout/step/select_payment_method.html.twig';
    private const string SUMMARY = '@ibexadesign/checkout/step/summary.html.twig';
    private const string COMPLETE = '@ibexadesign/checkout/step/complete.html.twig';

    /** A pagelayout stand-in with the blocks the checkout layout fills. */
    private const string LAYOUT = '{% set body_class %}{% block helse_body_class %}{% endblock %}{% endset %}<body class="{{ body_class|trim }}">'
        . '<nav>{% block breadcrumbs %}BREADCRUMBS{% endblock %}</nav>{% block content %}{% endblock %}'
        . '<footer>{% block footer_scripts_custom %}{% endblock %}</footer></body>';

    private const array PHYSICAL_STEPS = ['select_address', 'select_shipping', 'summary', 'complete'];
    private const array VIRTUAL_STEPS = ['select_billing_address', 'select_payment_method', 'summary', 'complete'];

    protected function configureTwig(Environment $twig): void
    {
        $twig->addFilter(new TwigFilter('ibexa_format_price', static fn (?object $money): string => $money === null ? '' : (string)$money->formatted));
        // ibexa/shipping's filter: the shipping method's cost, formatted. The method doubles carry it.
        $twig->addFilter(new TwigFilter('ibexa_format_shipping_method_cost', static fn (object $method): ?string => $method->cost));
        // Compiled into the storefront form theme's price filter, which the checkout never renders.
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
     * @param array<string, mixed> $context
     */
    private static function checkout(array $context = []): CartValue
    {
        return new CartValue([
            'identifier' => 'chk-1',
            'cartIdentifier' => 'cart-1',
            'context' => new class($context) {
                /** @param array<string, mixed> $context */
                public function __construct(private readonly array $context)
                {
                }

                public function has(string $key): bool
                {
                    return array_key_exists($key, $this->context);
                }

                public function get(string $key): mixed
                {
                    return $this->context[$key] ?? throw new \OutOfBoundsException($key);
                }
            },
        ]);
    }

    private static function money(string $formatted): CartValue
    {
        return new CartValue(['money' => (object)['formatted' => $formatted], 'formatted' => $formatted, 'amount' => $formatted === '£0.00' ? '0' : '1']);
    }

    /**
     * @param list<string> $steps
     * @param array<string, callable> $functions
     *
     * @return array<string, callable>
     */
    private function functions(array $steps = self::PHYSICAL_STEPS, array $functions = []): array
    {
        return $functions + [
            'ibexa_checkout_steps' => static fn (object $checkout): array => $steps,
            'ibexa_checkout_step_path' => static fn (object $checkout, string $step): string => '/checkout/' . $checkout->getIdentifier() . '/step/' . $step,
            'ibexa_checkout_summary_entries' => static fn (object $summary): array => $summary->entries,
            'ibexa_checkout_summary_vat_summaries' => static fn (object $summary): array => $summary->vatSummaries,
            'helse_cart_lines' => static fn (?object $cart, ?iterable $entries = null): array => $entries === null ? [] : array_map(
                static fn (object $entry): CartLine => $entry->line,
                is_array($entries) ? $entries : iterator_to_array($entries),
            ),
            'helse_has_storefront' => static fn (): bool => true,
            'ibexa_storefront_are_discounts_enabled' => static fn (): bool => true,
            'ibexa_get_product_catalog_root' => static fn (): object => (object)['id' => 60],
            'ibexa_storefront_get_active_currency' => static fn (): ?object => null,
            'encore_entry_script_tags' => static fn (string $entry): string => '<script src="/build/' . $entry . '.js"></script>',
        ];
    }

    /**
     * @param array<string, mixed> $context
     * @param array<string, callable> $functions
     */
    private function page(string $template, array $context, array $steps = self::PHYSICAL_STEPS, array $functions = []): string
    {
        return $this->render($template, $context + ['checkout' => self::checkout()], $this->functions($steps, $functions), [
            '@ibexadesign/pagelayout.html.twig' => self::LAYOUT,
        ]);
    }

    /**
     * The root form of a step: the step type is added under the step's name, as AbstractStepController does.
     *
     * @param \Closure(FormBuilderInterface): void $build
     */
    private static function stepForm(string $step, \Closure $build): FormView
    {
        $root = Forms::createFormFactoryBuilder()->getFormFactory()->createNamedBuilder('form', FormType::class);
        $root->add($step, FormType::class);
        $build($root->get($step));

        return $root->getForm()->createView();
    }

    private static function method(string $identifier, string $name, ?string $description, ?string $cost = null): object
    {
        return new class($identifier, $name, $description, $cost) {
            public function __construct(public string $identifier, public string $name, public ?string $description, public ?string $cost)
            {
            }

            public function getIdentifier(): string
            {
                return $this->identifier;
            }

            public function getName(): string
            {
                return $this->name;
            }

            public function getDescription(): ?string
            {
                return $this->description;
            }
        };
    }

    private static function methodChoice(FormBuilderInterface $builder, string $name, array $methods, ?object $selected = null): void
    {
        $builder->add($name, ChoiceType::class, [
            'choices' => $methods,
            'choice_value' => 'identifier',
            // The stock shipping label appends the cost; the card must print the method's own name.
            'choice_label' => static fn (object $method): string => $method->name . ' (label)',
            'expanded' => true,
            'data' => $selected,
        ]);
    }

    private static function shippingForm(): FormView
    {
        return self::stepForm('select_shipping', static function (FormBuilderInterface $step): void {
            self::methodChoice($step, 'shipping_method', [
                self::method('standard', 'Standard delivery', 'Delivered in 3-5 working days.', '£4.99'),
                self::method('pickup', 'Self pickup', 'Self pickup', null),
            ]);
            self::methodChoice($step, 'payment_method', [
                self::method('bank', 'Bank transfer', 'Pay to our account within 7 days.'),
            ]);
            $step->add('submit', SubmitType::class, ['label' => 'ibexa_checkout.ui.go_to_payment_and_summary.label']);
        });
    }

    private static function addressFields(FormBuilderInterface $parent, string $name): void
    {
        $parent->add($name, FormType::class);
        $address = $parent->get($name);
        $address->add('country', ChoiceType::class, ['choices' => ['United Kingdom' => 'GB', 'Norway' => 'NO'], 'required' => true]);
        $address->add('fields', FormType::class);
        $address->get('fields')->add('first_name', TextType::class);
        $address->get('fields')->add('street', TextType::class);
    }

    private static function addressForm(): FormView
    {
        return self::stepForm('select_address', static function (FormBuilderInterface $step): void {
            self::addressFields($step, 'billingAddress');
            self::addressFields($step, 'shippingAddress');
            $step->add('sameForShipping', CheckboxType::class, ['required' => false, 'label' => 'ibexa_checkout.ui.billing_address.same_for_shipping']);
            $step->add('submit', SubmitType::class, ['label' => 'ibexa_checkout.ui.go_to_shipping_and_payment_method.label']);
        });
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function summary(array $overrides = []): string
    {
        $isCartValid = $overrides['is_cart_valid'] ?? true;
        $form = self::stepForm('summary', static fn (FormBuilderInterface $step) => $step->add('pay', SubmitType::class, [
            'label' => $overrides['pay_label'] ?? 'ibexa_checkout.ui.price_summary.place_order_action_btn',
            'disabled' => !$isCartValid,
        ]));
        unset($overrides['pay_label']);
        $line = new CartLine('e-1', 'SOAP287859', 'Luminous Face Cream', 2, true, '/location/100', null, self::money('£66.00'), self::money('£132.00'));
        $address = (object)['name' => 'Home', 'country' => 'GB', 'fields' => [
            'first_name' => 'Ada', 'last_name' => 'Lovelace', 'street' => '1 Main Street', 'locality' => 'London', 'postal_code' => 'SW1A 1AA',
        ]];

        return $this->page(self::SUMMARY, $overrides + [
            'current_step' => 'summary',
            'form' => $form,
            'summary' => new CartValue([
                'entries' => [(object)['line' => $line]],
                'vatSummaries' => [new CartValue(['subtotal' => self::money('£26.40'), 'vatCategory' => new CartValue(['vatValue' => 20])])],
                'totalPrice' => self::money('£132.00'),
            ]),
            'shipping_summary' => new CartValue([
                'shippingCost' => self::money('£4.99'),
                'shippingCostVat' => self::money('£1.00'),
                'vatCategory' => new CartValue(['vatValue' => 20]),
            ]),
            'total_price' => self::money('£164.39'),
            'is_cart_valid' => $isCartValid,
            'are_discounts_valid' => true,
            'billing_address' => $address,
            'shipping_address' => $address,
            // The checkout context's arrays, as Summary\DefaultStep::getViewOptions() passes them.
            'shipping_method' => ['identifier' => 'standard', 'name' => 'Standard delivery'],
            'payment_method' => ['identifier' => 'bank', 'name' => 'Bank transfer'],
        ]);
    }

    /**
     * @return list<string> the step list's <li> elements
     */
    private static function stepItems(string $html): array
    {
        preg_match('#<ol class="[^"]*\bcheckout-steps__list\b[^"]*">(.*?)</ol>#s', $html, $list);
        self::assertNotEmpty($list, 'the steps are an ordered list');
        preg_match_all('#<li\b.*?</li>#s', $list[1], $items);

        return $items[0];
    }

    public function testTheStepsLinkTheDoneStepsAndMarkTheCurrentOne(): void
    {
        $html = $this->render(self::STEPS, ['checkout' => self::checkout(), 'current_step' => 'select_shipping'], $this->functions());

        $items = self::stepItems($html);
        self::assertCount(4, $items);
        self::assertMatchesRegularExpression('#<a [^>]*href="/checkout/chk-1/step/select_address"#', $items[0]);
        self::assertStringContainsString('ibexa-store-checkout-step--done', $items[0]);
        self::assertStringNotContainsString('aria-current', $items[0]);
        self::assertStringContainsString('aria-current="step"', $items[1]);
        self::assertStringContainsString('ibexa-store-checkout-step--active', $items[1]);
        self::assertStringNotContainsString('href=', $items[1]);
        foreach ([$items[2], $items[3]] as $item) {
            self::assertStringNotContainsString('href=', $item);
            self::assertStringNotContainsString('aria-current', $item);
            self::assertStringNotContainsString('--done', $item);
        }
        self::assertStringContainsString('checkout.step.select_address', $items[0]);
        self::assertStringContainsString('checkout.step.complete', $items[3]);
        // Below 40rem only the current step shows, with its position.
        self::assertMatchesRegularExpression('#class="[^"]*\bcheckout-steps__current\b[^"]*"[^>]*>\s*<span[^>]*>\s*checkout\.stepOf\[%number%=2\]\[%total%=4\]\s*</span>\s*<span[^>]*>\s*checkout\.step\.select_shipping#', $html);
    }

    public function testTheStepsAreNotLinksOnceTheOrderIsPlaced(): void
    {
        $html = $this->render(self::STEPS, ['checkout' => self::checkout(), 'current_step' => 'complete', 'disable_step_links' => true], $this->functions());

        $items = self::stepItems($html);
        self::assertStringNotContainsString('href=', implode('', $items));
        self::assertStringContainsString('ibexa-store-checkout-step--done', $items[0]);
        self::assertStringContainsString('aria-current="step"', $items[3]);
    }

    public function testTheLayoutHidesTheBreadcrumbsAndHeaderActionsAndLinksBackToTheCart(): void
    {
        $html = $this->page(self::SELECT_SHIPPING, ['current_step' => 'select_shipping', 'form' => self::shippingForm(), 'previous_step' => 'select_address']);

        self::assertStringContainsString('<body class="is-checkout">', $html);
        self::assertStringNotContainsString('BREADCRUMBS', $html);
        self::assertMatchesRegularExpression('#<a [^>]*href="ibexa\.cart\.view\?identifier=cart-1"[^>]*class="[^"]*\bibexa-store-checkout__link\b[^"]*"[^>]*>.*?checkout\.backToCart#s', $html);
        self::assertStringContainsString('<script src="/build/ibexa-storefront-checkout-js.js"></script>', $html);
        self::assertMatchesRegularExpression('#class="[^"]*\bcheckout__main\b.*class="[^"]*\bcheckout__aside\b#s', $html);
    }

    public function testTheConfirmationHasNoBackToCartLink(): void
    {
        $html = $this->page(self::COMPLETE, ['current_step' => 'complete', 'order_identifier' => 'ORD-7', 'payment' => new CartValue(['status' => 'pending']), 'can_view_order' => true]);

        self::assertStringNotContainsString('checkout.backToCart', $html);
    }

    public function testTheShippingMethodsAreRadioCardsWithTheirFormattedCost(): void
    {
        $html = $this->page(self::SELECT_SHIPPING, ['current_step' => 'select_shipping', 'form' => self::shippingForm(), 'previous_step' => 'select_address']);

        preg_match_all('#<label class="[^"]*\bcheckout-method\b[^"]*"[^>]*>.*?</label>#s', $html, $cards);
        self::assertCount(3, $cards[0], 'two shipping and one payment method');
        $standard = $cards[0][0];
        self::assertMatchesRegularExpression('#<input type="radio" id="form_select_shipping_shipping_method_0" name="form\[select_shipping\]\[shipping_method\]"[^>]*value="standard"#', $standard);
        self::assertMatchesRegularExpression('#class="checkout-method__name">\s*Standard delivery\s*<#', $standard);
        self::assertMatchesRegularExpression('#class="checkout-method__cost">\s*£4\.99\s*<#', $standard);
        self::assertStringContainsString('Delivered in 3-5 working days.', $standard);
        self::assertStringNotContainsString('(label)', $standard, 'the stock label already appends the cost');
        self::assertStringNotContainsString('checkout-method__cost', $cards[0][1], 'no cost, no empty element');
        self::assertStringNotContainsString('checkout-method__description', $cards[0][1]);
        self::assertStringContainsString('Bank transfer', $cards[0][2]);
        self::assertStringNotContainsString('checkout-method__cost', $cards[0][2]);
        self::assertStringContainsString('checkout.shippingMethod', $html);
        self::assertStringContainsString('checkout.paymentMethod', $html);
        // Back to the address step, and the submit button labelled by Helse.
        self::assertMatchesRegularExpression('#<a [^>]*href="/checkout/chk-1/step/select_address"[^>]*>\s*checkout\.back#', $html);
        self::assertMatchesRegularExpression('#<button type="submit"[^>]*class="[^"]*\bibexa-store-btn--primary\b[^"]*"[^>]*>\s*checkout\.next\.select_shipping\s*</button>#', $html);
    }

    public function testShippingAndPaymentErrorsShowAsAWarning(): void
    {
        $html = $this->page(self::SELECT_SHIPPING, [
            'current_step' => 'select_shipping',
            'form' => self::shippingForm(),
            'shipping_and_payment_errors' => ['No shipping to this region.'],
        ]);

        self::assertMatchesRegularExpression('#class="notice notice--warning[^"]*".*?No shipping to this region\.#s', $html);
    }

    public function testTheAddressFormKeepsTheHooksTheCheckoutScriptReads(): void
    {
        $html = $this->page(self::SELECT_ADDRESS, ['current_step' => 'select_address', 'form' => self::addressForm(), 'entries_count' => 3]);

        self::assertMatchesRegularExpression('#<form name="form" method="post" class="[^"]*\bibexa-store-checkout__addresses-form\b[^"]*\bibexa-checkout__addresses-form\b#', $html);
        self::assertMatchesRegularExpression('#<input type="checkbox" id="form_select_address_sameForShipping"[^>]*data-ibexa-address-selector="\#form_select_address_shippingAddress"#', $html);
        self::assertStringContainsString('checkout.sameForShipping', $html);
        self::assertStringContainsString('id="form_select_address_billingAddress_country"', $html);
        self::assertStringContainsString('id="form_select_address_shippingAddress_fields_street"', $html);
        self::assertStringContainsString('checkout.billingAddress', $html);
        self::assertStringContainsString('checkout.shippingAddress', $html);
        // The quick summary: the cart's line count and a link to edit it.
        self::assertMatchesRegularExpression('#class="[^"]*\bibexa-store-checkout-quick-summary\b.*?cart\.lines.*?3.*?href="ibexa\.cart\.view\?identifier=cart-1"[^>]*>\s*checkout\.editCart#s', $html);
        self::assertStringNotContainsString('checkout.back<', $html, 'the first step has nowhere to go back to');
    }

    public function testTheRequiredCountryHasAnEmptyFirstOptionUntilOneIsChosen(): void
    {
        $html = $this->page(self::SELECT_ADDRESS, ['current_step' => 'select_address', 'form' => self::addressForm()]);

        self::assertMatchesRegularExpression('#<select id="form_select_address_billingAddress_country"[^>]*required="required"[^>]*>\s*<option value="" selected="selected">#', $html);
    }

    public function testTheVirtualStepsRenderTheBillingAddressAndPaymentMethod(): void
    {
        $billing = self::stepForm('select_billing_address', static function (FormBuilderInterface $step): void {
            self::addressFields($step, 'billingAddress');
            $step->add('submit', SubmitType::class);
        });
        $html = $this->page(self::SELECT_BILLING, ['current_step' => 'select_billing_address', 'form' => $billing], self::VIRTUAL_STEPS);

        self::assertStringContainsString('ibexa-store-checkout__addresses-form', $html);
        self::assertStringContainsString('id="form_select_billing_address_billingAddress_fields_first_name"', $html);
        self::assertStringNotContainsString('data-ibexa-address-selector', $html, 'no shipping address to copy to');
        self::assertStringContainsString('checkout.next.select_billing_address', $html);

        $payment = self::stepForm('select_payment_method', static function (FormBuilderInterface $step): void {
            self::methodChoice($step, 'payment_method', [self::method('bank', 'Bank transfer', null)]);
            $step->add('submit', SubmitType::class);
        });
        $html = $this->page(self::SELECT_PAYMENT, ['current_step' => 'select_payment_method', 'form' => $payment, 'previous_step' => 'select_billing_address'], self::VIRTUAL_STEPS);

        self::assertMatchesRegularExpression('#<label class="[^"]*\bcheckout-method\b.*?Bank transfer#s', $html);
        self::assertStringContainsString('href="/checkout/chk-1/step/select_billing_address"', $html);
    }

    public function testTheSummaryListsTheLinesTheAddressesTheMethodsAndTheTotals(): void
    {
        $html = $this->summary();

        self::assertMatchesRegularExpression('#class="[^"]*\bibexa-store-checkout-order-summary__item\b.*?Luminous Face Cream.*?SOAP287859.*?cart\.lineQuantity\[%quantity%=2\].*?£132\.00#s', $html);
        self::assertMatchesRegularExpression('#<address[^>]*>.*?Ada Lovelace.*?1 Main Street.*?SW1A 1AA London.*?</address>#s', $html);
        self::assertMatchesRegularExpression('#class="[^"]*\bcheckout-detail__value\b[^"]*">\s*Standard delivery\s*<#', $html);
        self::assertMatchesRegularExpression('#class="[^"]*\bcheckout-detail__value\b[^"]*">\s*Bank transfer\s*<#', $html);
        // Each section links back to its step (the steps above link to them once more).
        preg_match('#class="[^"]*\bibexa-store-checkout-order-summary__data\b.*?</section>#s', $html, $details);
        self::assertSame(2, substr_count($details[0], 'href="/checkout/chk-1/step/select_address"'), 'billing and shipping address');
        self::assertSame(2, substr_count($details[0], 'href="/checkout/chk-1/step/select_shipping"'), 'shipping and payment method');
        self::assertSame(4, substr_count($details[0], 'checkout.edit'));
        // The figures.
        self::assertMatchesRegularExpression('#cart\.subtotal.*?£132\.00#s', $html);
        self::assertMatchesRegularExpression('#cart\.shipping<.*?£4\.99#s', $html);
        self::assertMatchesRegularExpression('#checkout\.shippingTax\[%percentage%=20\].*?£1\.00#s', $html);
        self::assertMatchesRegularExpression('#cart\.tax\[%percentage%=20\].*?£26\.40#s', $html);
        self::assertMatchesRegularExpression('#class="[^"]*\bibexa-store-checkout-price-summary__content-row--total\b.*?cart\.total.*?£164\.39#s', $html);
        // The pay button, enabled, labelled by Helse.
        self::assertMatchesRegularExpression('#<button type="submit" id="form_summary_pay" name="form\[summary\]\[pay\]"(?![^>]*disabled)[^>]*class="btn btn--primary[^"]*"[^>]*>\s*checkout\.placeOrder\s*</button>#', $html);
        self::assertStringNotContainsString('notice--warning', $html);
    }

    public function testAnOnlinePaymentIsOrderAndPay(): void
    {
        $html = $this->summary(['pay_label' => 'ibexa_checkout.ui.price_summary.default_action_btn']);

        self::assertMatchesRegularExpression('#<button type="submit" id="form_summary_pay"[^>]*>\s*checkout\.orderAndPay\s*</button>#', $html);
    }

    public function testAnInvalidCartDisablesThePayButtonAndShowsAWarning(): void
    {
        $html = $this->summary(['is_cart_valid' => false]);

        self::assertMatchesRegularExpression('#<button type="submit" id="form_summary_pay"[^>]*\bdisabled="disabled"#', $html);
        self::assertMatchesRegularExpression('#class="notice notice--warning[^"]*".*?checkout\.cartChanged.*?href="ibexa\.cart\.view\?identifier=cart-1"#s', $html);
    }

    public function testChangedDiscountsDisableThePayButtonToo(): void
    {
        $html = $this->summary(['are_discounts_valid' => false]);

        self::assertMatchesRegularExpression('#<button type="submit" id="form_summary_pay"[^>]*\bdisabled="disabled"#', $html);
        self::assertStringContainsString('checkout.discountsChanged', $html);
    }

    public function testTheSummaryOfAVirtualCartHasNoShipping(): void
    {
        $html = $this->summary(['shipping_summary' => null, 'shipping_address' => null, 'shipping_method' => null]);

        self::assertStringNotContainsString('checkout.shippingAddress', $html);
        self::assertStringNotContainsString('checkout.shippingMethod', $html);
        self::assertStringNotContainsString('cart.shipping<', $html);
    }

    public function testADiscountShowsAsANegativeRow(): void
    {
        $html = $this->summary(['total_discount_value' => self::money('£10.00')]);

        self::assertMatchesRegularExpression('#cart\.discount.*?−£10\.00#s', $html);
    }

    public function testTheConfirmationThanksAndLinksToTheOrderWhenTheCustomerMaySeeIt(): void
    {
        $context = ['current_step' => 'complete', 'order_identifier' => 'ORD-7', 'payment' => new CartValue(['status' => 'pending'])];

        $html = $this->page(self::COMPLETE, $context + ['can_view_order' => true]);
        self::assertStringContainsString('checkout.thankYou', $html);
        self::assertStringContainsString('checkout.orderPlaced[%order%=ORD-7]', $html);
        self::assertStringContainsString('href="ibexa.storefront.order.detail?orderIdentifier=ORD-7"', $html);
        self::assertMatchesRegularExpression('#<a href="/location/60"[^>]*>\s*cart\.continueShopping#', $html);
        self::assertMatchesRegularExpression('#<svg class="icon checkout-confirmation__check"#', $html);

        $html = $this->page(self::COMPLETE, $context + ['can_view_order' => false]);
        self::assertStringNotContainsString('ibexa.storefront.order.detail', $html);
        self::assertStringNotContainsString('checkout.viewOrder', $html);
    }

    public function testAFailedPaymentSaysSo(): void
    {
        $html = $this->page(self::COMPLETE, ['current_step' => 'complete', 'order_identifier' => 'ORD-7', 'payment' => new CartValue(['status' => 'failed']), 'can_view_order' => false]);

        self::assertStringContainsString('checkout.paymentFailed[%order%=ORD-7]', $html);
        self::assertStringNotContainsString('checkout.orderPlaced', $html);
    }
}
