<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;
use Symfony\Bridge\Twig\Extension\FormExtension;
use Symfony\Bridge\Twig\Form\TwigRendererEngine;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormRenderer;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\ParameterBag;
use Twig\Environment;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

/**
 * The registration pages (four configured paths, their confirmations) and the content-form theme
 * (`form/content_form_fields.html.twig`) they render the content-forms `fieldsData` with. The forms are built like
 * ibexa/content-forms builds them: the root holds `fieldsData`, whose children (one per field of the content type) hold
 * the typed `value`, labelled with the field definition's name.
 */
final class RegistrationTest extends TemplateTestCase
{
    private const string SECURITY = '@ibexadesign/security/register.html.twig';
    private const string USER = '@ibexadesign/user/register.html.twig';
    private const string STOREFRONT = '@ibexadesign/storefront/security/register.html.twig';
    private const string PORTAL = '@ibexadesign/customer_portal/account/register/index.html.twig';

    private const string ROOT = 'ezplatform_content_forms_user_register';
    private const array STOCK_FIELDS = ['first_name', 'last_name', 'billing_address', 'user_account'];

    /** @var list<array{string, string|null}> */
    private array $translations = [];

    protected function configureTwig(Environment $twig): void
    {
        $loader = $twig->getLoader();
        self::assertInstanceOf(ChainLoader::class, $loader);
        $loader->addLoader(new FilesystemLoader(dirname(__DIR__, 3) . '/vendor/symfony/twig-bridge/Resources/views/Form'));
        $twig->addExtension(new FormExtension());
        // Compiled into the storefront form theme's price filter, which the registration never renders.
        $twig->addFilter(new \Twig\TwigFilter('currency_symbol', static fn (string $currency): string => $currency));
        $engine = new TwigRendererEngine(['form_div_layout.html.twig'], $twig);
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([FormRenderer::class => static fn (): FormRenderer => new FormRenderer($engine)]));
    }

    /**
     * @param list<string> $fields
     * @param array<string, list<string>> $errors field identifier => messages, put on the `fieldsData` child
     */
    private static function form(array $fields = self::STOCK_FIELDS, array $errors = []): FormView
    {
        $data = new class() {
            public object $contentType;

            public string $mainLanguageCode = 'eng-GB';

            /** @var list<object> */
            public array $parentGroups = [];

            public function __construct()
            {
                $this->contentType = (object)['identifier' => 'customer'];
                $this->parentGroups = [(object)['versionInfo' => (object)['contentInfo' => (object)['mainLocationId' => 64]]]];
            }

            public function getParentGroups(): array
            {
                return $this->parentGroups;
            }
        };

        $root = Forms::createFormFactoryBuilder()->getFormFactory()->createNamedBuilder(self::ROOT, FormType::class, $data);
        $root->add('fieldsData', FormType::class, ['mapped' => false]);
        foreach ($fields as $identifier) {
            [$type, $label] = match ($identifier) {
                'first_name' => [StubTextValueType::class, 'First name'],
                'last_name' => [StubTextValueType::class, 'Last name'],
                'phone' => [StubTextValueType::class, 'Phone number'],
                'billing_address' => [StubAddressType::class, 'Billing address'],
                'user_account', 'user' => [StubUserAccountType::class, 'Account'],
                'newsletter' => [StubCheckboxValueType::class, 'Send me the newsletter'],
                'country' => [StubSelectionValueType::class, 'Preferred language'],
            };
            // Errors stay on the field here; in Symfony a compound field's errors bubble to the root, which the pages list too.
            $root->get('fieldsData')->add($identifier, StubContentFieldType::class, ['value_type' => $type, 'value_label' => $label, 'mapped' => false, 'error_bubbling' => false]);
        }
        $root->add('redirectUrlAfterPublish', HiddenType::class, ['mapped' => false]);
        $root->add('register', SubmitType::class, ['label' => 'user.register_button']);
        $root->add('_token', HiddenType::class, ['mapped' => false, 'data' => 'csrf-token']);

        $form = $root->getForm();
        foreach ($errors as $identifier => $messages) {
            foreach ($messages as $message) {
                $form->get('fieldsData')->get($identifier)->addError(new FormError($message));
            }
        }

        return $form->createView();
    }

    /**
     * @param array<string, callable> $functions
     */
    private function page(string $template, ?FormView $form = null, array $functions = [], bool $storefront = false): string
    {
        $context = ['form' => $form ?? self::form()];
        $stubs = [
            'helse_has_storefront' => static fn (): bool => $storefront,
            'encore_entry_script_tags' => static fn (string $entry): string => '<script data-entry="' . $entry . '"></script>',
            'csrf_token' => static fn (): string => 'csrf-token',
        ];
        if ($storefront) {
            // What the storefront's meta tags and footer scripts (layout/commerce_head, commerce_foot) call.
            $stubs += [
                'render_esi' => static fn (): string => '',
                'ibexa_current_user' => static fn (): object => (object)['userId' => 10],
                'ibexa_storefront_get_active_currency' => static fn (): object => (object)['code' => 'GBP'],
                'ibexa_get_anonymous_user_id' => static fn (): int => 10,
            ];
            $context['app'] = (object)['flashes' => [], 'request' => new class() {
                public string $locale = 'en';

                public string $baseUrl = '';

                public string $pathInfo = '/site/register';

                public string $uri = 'https://example.test/site/register';

                public function hasPreviousSession(): bool
                {
                    return false;
                }

                public ParameterBag $attributes;

                public function __construct()
                {
                    $this->attributes = new ParameterBag(['siteaccess' => (object)['name' => 'site']]);
                }
            }];
        }

        return $this->render($template, $context, $functions + $stubs);
    }

    protected function translator(): \Symfony\Contracts\Translation\TranslatorInterface
    {
        $calls = &$this->translations;

        return new class($calls) extends \Symfony\Component\Translation\IdentityTranslator {
            /** @param list<array{string, string|null}> $calls */
            public function __construct(private array &$calls)
            {
            }

            public function trans(?string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
            {
                $this->calls[] = [(string)$id, $domain];

                return parent::trans($id, $parameters, $domain, $locale);
            }
        };
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function formPages(): iterable
    {
        yield 'security/register (en)' => [self::SECURITY];
        yield 'user/register (import)' => [self::USER];
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function allPages(): iterable
    {
        yield 'security/register' => [self::SECURITY, false];
        yield 'user/register' => [self::USER, false];
        yield 'storefront/security/register' => [self::STOREFRONT, true];
    }

    /**
     * @dataProvider formPages
     */
    public function testEveryStockInputNameAndTheTokenArePosted(string $template): void
    {
        $html = $this->page($template);
        $names = [
            '[fieldsData][first_name][value]',
            '[fieldsData][last_name][value]',
            '[fieldsData][billing_address][value][name]',
            '[fieldsData][billing_address][value][country]',
            '[fieldsData][billing_address][value][fields][email]',
            '[fieldsData][billing_address][value][fields][locality]',
            '[fieldsData][billing_address][value][fields][phone_number]',
            '[fieldsData][billing_address][value][fields][postal_code]',
            '[fieldsData][billing_address][value][fields][region]',
            '[fieldsData][billing_address][value][fields][street]',
            '[fieldsData][user_account][value][username]',
            '[fieldsData][user_account][value][email]',
            '[fieldsData][user_account][value][password][first]',
            '[fieldsData][user_account][value][password][second]',
            '[redirectUrlAfterPublish]',
            '[register]',
            '[_token]',
        ];
        foreach ($names as $name) {
            self::assertStringContainsString('name="' . self::ROOT . $name . '"', $html, $name);
        }
        self::assertStringContainsString('<form name="' . self::ROOT . '"', $html);
        self::assertMatchesRegularExpression('#<input[^>]*name="' . preg_quote(self::ROOT, '#') . '\[_token\]"[^>]*value="csrf-token"#', $html);
    }

    /**
     * @dataProvider formPages
     */
    public function testThePasswordsComeAsAPairWithShowHideToggles(string $template): void
    {
        $html = $this->page($template);

        self::assertSame(2, substr_count($html, 'data-helse="password-toggle"'));
        self::assertSame(2, substr_count($html, 'autocomplete="new-password"'));
        self::assertMatchesRegularExpression('#<input type="password"[^>]*name="' . preg_quote(self::ROOT, '#') . '\[fieldsData\]\[user_account\]\[value\]\[password\]\[first\]"#', $html);
        self::assertMatchesRegularExpression('#<input type="password"[^>]*name="' . preg_quote(self::ROOT, '#') . '\[fieldsData\]\[user_account\]\[value\]\[password\]\[second\]"#', $html);
        self::assertStringContainsString('auth.password', $html);
        self::assertStringContainsString('auth.confirmPassword', $html);
    }

    /**
     * @dataProvider formPages
     */
    public function testEachFieldHasOneLabelFromItsFieldDefinitionName(string $template): void
    {
        $html = $this->page($template);

        foreach (['First name', 'Last name'] as $name) {
            self::assertSame(1, preg_match_all('#<label[^>]*>\s*' . $name . '\b#', $html), $name);
        }
        // The address and the account are groups: one legend each.
        self::assertSame(1, preg_match_all('#<legend[^>]*>\s*Billing address\b#', $html));
        self::assertSame(1, preg_match_all('#<legend[^>]*>\s*Account\b#', $html));
        // A content type's field name is content, not UI text: it is never put through the translator.
        self::assertNotContains(['First name', 'ibexa_content_forms_content'], $this->translations);
        self::assertNotContains(['Account', 'ibexa_content_forms_content'], $this->translations);
    }

    /**
     * @dataProvider formPages
     */
    public function testErrorsOnTheAccountRenderUnderIt(string $template): void
    {
        $html = $this->page($template, self::form(errors: ['user_account' => ['The username is taken.'], 'last_name' => ['Last name is too long.']]));

        self::assertMatchesRegularExpression('#<legend[^>]*>\s*Account.*?role="alert"[^>]*>The username is taken\.</p>.*?name="[^"]*\[user_account\]\[value\]\[username\]"#s', $html);
        self::assertMatchesRegularExpression('#Last name is too long\.</p>#', $html);
        self::assertSame(1, substr_count($html, 'The username is taken.'));
    }

    /**
     * @dataProvider formPages
     */
    public function testAGroupErrorDescribesItsFieldset(string $template): void
    {
        $html = $this->page($template, self::form(errors: ['user_account' => ['The username is taken.']]));

        self::assertMatchesRegularExpression('#<fieldset[^>]*id="([^"]+)_group"[^>]*aria-describedby="\\1_field_error1"[^>]*>\s*<legend[^>]*>\s*Account#', $html);
        self::assertMatchesRegularExpression('#<p id="[^"]+_field_error1"[^>]*role="alert"[^>]*>The username is taken\.</p>#', $html);
        self::assertSame(1, preg_match_all('#<fieldset[^>]*aria-describedby=#', $html));
    }

    public function testErrorsThatBubbledToTheFormAreListedAboveTheFields(): void
    {
        $form = Forms::createFormFactoryBuilder()->getFormFactory()->createNamedBuilder(self::ROOT, FormType::class)->getForm();
        $form->addError(new FormError('The registration could not be saved.'));
        $view = self::form();
        $view->vars['errors'] = $form->getErrors();

        $html = $this->page(self::SECURITY, $view);

        self::assertMatchesRegularExpression('#<form[^>]*>\s*<p[^>]*role="alert"[^>]*>The registration could not be saved\.</p>#', $html);
    }

    public function testAPasswordErrorIsListedUnderItsField(): void
    {
        $form = self::form();
        $form->children['fieldsData']->children['user_account']->children['value']->children['password']->children['first']->vars['errors'] = new \Symfony\Component\Form\FormErrorIterator(
            $this->createStub(\Symfony\Component\Form\FormInterface::class),
            [new FormError('The password is too short.')],
        );

        $html = $this->page(self::SECURITY, $form);

        self::assertMatchesRegularExpression('#name="[^"]*\[password\]\[first\]".*?role="alert"[^>]*>The password is too short\.</p>#s', $html);
        self::assertMatchesRegularExpression('#<input type="password"[^>]*aria-invalid="true"#', $html);
    }

    /**
     * @dataProvider allPages
     */
    public function testTheCardCarriesTheTitleTheSubmitAndTheLoginLink(string $template, bool $storefront): void
    {
        $html = $this->page($template, null, [], $storefront);

        self::assertMatchesRegularExpression('#<h1[^>]*>\s*auth\.register\.title\s*</h1>#', $html);
        self::assertStringContainsString('auth.register.lead', $html);
        self::assertMatchesRegularExpression('#<button type="submit"[^>]*name="' . preg_quote(self::ROOT, '#') . '\[register\]"[^>]*>\s*auth\.register\.submit\s*</button>#', $html);
        self::assertStringNotContainsString('user.register_button', $html);
        self::assertMatchesRegularExpression('#<a href="login\?">\s*account\.signIn\s*</a>#', $html);
        self::assertStringContainsString('<meta name="robots" content="noindex">', $html);
        self::assertStringContainsString('class="auth-card"', $html);
        self::assertStringNotContainsString('ibexa-btn', $html);
    }

    public function testTheStorefrontRegisterKeepsTheAddressHooksAndLoadsTheAddressScript(): void
    {
        $html = $this->page(self::STOREFRONT, null, [], true);

        self::assertStringContainsString('class="ibexa-store-address', $html);
        self::assertMatchesRegularExpression('#class="ibexa-store-address__fields-wrapper"#', $html);
        foreach ([
            'data-content-type-identifier="customer"',
            'data-field-identifier="billing_address"',
            'data-language-code="eng-GB"',
            'data-form-name="' . self::ROOT . '"',
            'data-parent-location-id="64"',
        ] as $attribute) {
            self::assertStringContainsString($attribute, $html);
        }
        // The script reads the country select by this class.
        self::assertMatchesRegularExpression('#<select[^>]*class="[^"]*\bibexa-store-select\b[^"]*"[^>]*name="[^"]*\[billing_address\]\[value\]\[country\]"|<select[^>]*name="[^"]*\[billing_address\]\[value\]\[country\]"[^>]*class="[^"]*\bibexa-store-select\b#', $html);
        self::assertStringContainsString('<script data-entry="ibexa-storefront-security-js"></script>', $html);
    }

    public function testTheUserRegisterAlsoGetsTheAddressHooksAndScriptWithTheStorefront(): void
    {
        $html = $this->page(self::USER, null, [], true);

        self::assertStringContainsString('ibexa-store-address__fields-wrapper', $html);
        self::assertStringContainsString('data-parent-location-id="64"', $html);
        self::assertStringContainsString('ibexa-storefront-security-js', $html);
    }

    /**
     * @dataProvider formPages
     */
    public function testWithoutTheStorefrontThereIsNoAddressScriptAndNoStorefrontMarkup(string $template): void
    {
        $html = $this->page($template);

        self::assertStringNotContainsString('ibexa-storefront', $html);
        self::assertStringNotContainsString('ibexa-store-', $html);
        self::assertStringNotContainsString('data-parent-location-id', $html);
        // The address still renders: name, country and the fields of the chosen country.
        self::assertStringContainsString('[billing_address][value][fields][street]', $html);
    }

    public function testTheStorefrontThemeLabelsAreHelseKeys(): void
    {
        $html = $this->page(self::STOREFRONT, null, [], true);

        foreach (['address.name', 'address.country', 'address.street', 'address.postalCode', 'address.locality', 'address.region', 'address.phone', 'address.email'] as $key) {
            self::assertStringContainsString($key, $html, $key);
        }
        self::assertStringNotContainsString('ibexa.address', $html);
    }

    /**
     * @dataProvider allPages
     */
    public function testTheLoginLinkIsTheOnlyLinkOutOfTheForm(string $template, bool $storefront): void
    {
        $html = $this->page($template, null, [], $storefront);

        self::assertSame(1, preg_match_all('#<a href="login\?">#', $html));
    }

    public function testThePortalRegisterShowsTheMemberFieldsAndNoAddress(): void
    {
        $html = $this->page(self::PORTAL, self::form(['first_name', 'last_name', 'phone', 'user']));

        foreach (['first_name', 'last_name', 'phone', 'user'] as $identifier) {
            self::assertStringContainsString('name="' . self::ROOT . '[fieldsData][' . $identifier . '][value]', $html, $identifier);
        }
        self::assertStringContainsString('[user][value][password][first]', $html);
        self::assertSame(2, substr_count($html, 'data-helse="password-toggle"'));
        self::assertStringNotContainsString('billing_address', $html);
        self::assertStringNotContainsString('ibexa-store-', $html);
        self::assertMatchesRegularExpression('#<h1[^>]*>\s*auth\.register\.title\s*</h1>#', $html);
        self::assertMatchesRegularExpression('#<button type="submit"[^>]*class="[^"]*\bibexa-ca-login__btn--register\b#', $html);
        self::assertStringContainsString('name="' . self::ROOT . '[_token]"', $html);
    }

    public function testASelectionACheckboxAndAPhoneFieldRenderAsHelseFormRows(): void
    {
        $html = $this->page(self::SECURITY, self::form(['phone', 'newsletter', 'country']));

        self::assertMatchesRegularExpression('#<label[^>]*>\s*Phone number\b#', $html);
        self::assertMatchesRegularExpression('#<input[^>]*type="checkbox"[^>]*name="[^"]*\[newsletter\]\[value\]"#', $html);
        self::assertMatchesRegularExpression('#helse-form__field--check#', $html);
        self::assertMatchesRegularExpression('#<select[^>]*name="[^"]*\[country\]\[value\]"[^>]*>\s*<option value="" selected="selected">field\.select</option>#', $html);
    }

    /**
     * @dataProvider confirmations
     */
    public function testTheConfirmationSaysTheAccountIsCreatedAndLinksToSignIn(string $template): void
    {
        $html = $this->render($template);

        self::assertMatchesRegularExpression('#<h1[^>]*>\s*auth\.register\.done\.title\s*</h1>#', $html);
        self::assertStringContainsString('auth.register.done.lead', $html);
        self::assertMatchesRegularExpression('#<a [^>]*href="login\?"[^>]*>\s*account\.signIn\s*</a>#', $html);
        self::assertStringContainsString('<meta name="robots" content="noindex">', $html);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function confirmations(): iterable
    {
        yield 'security' => ['@ibexadesign/security/register_confirmation.html.twig'];
        yield 'user' => ['@ibexadesign/user/register/register_confirmation.html.twig'];
        yield 'portal' => ['@ibexadesign/customer_portal/account/register/register_confirmation.html.twig'];
    }
}

/** A content field (`fieldsData` child): a `value` typed by the field type, labelled with the field definition's name. */
final class StubContentFieldType extends AbstractType
{
    public function getBlockPrefix(): string
    {
        return 'ezplatform_content_forms_content_field';
    }

    public function configureOptions(\Symfony\Component\OptionsResolver\OptionsResolver $resolver): void
    {
        $resolver->setRequired(['value_type', 'value_label']);
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('value', $options['value_type'], ['label' => $options['value_label'], 'mapped' => false]);
    }
}

final class StubTextValueType extends AbstractType
{
    public function getParent(): string
    {
        return TextType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'ezplatform_fieldtype_ezstring';
    }
}

final class StubCheckboxValueType extends AbstractType
{
    public function getParent(): string
    {
        return CheckboxType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'ezplatform_fieldtype_ezboolean';
    }

    public function configureOptions(\Symfony\Component\OptionsResolver\OptionsResolver $resolver): void
    {
        $resolver->setDefault('required', false);
    }
}

final class StubSelectionValueType extends AbstractType
{
    public function getParent(): string
    {
        return ChoiceType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'ezplatform_fieldtype_ezselection';
    }

    public function configureOptions(\Symfony\Component\OptionsResolver\OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['choices' => ['English' => 'en', 'Norwegian' => 'no'], 'required' => false]);
    }
}

/** ibexa/content-forms' user account value: username, repeated password, e-mail. */
final class StubUserAccountType extends AbstractType
{
    public function getBlockPrefix(): string
    {
        return 'ezplatform_fieldtype_ibexa_user';
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('username', TextType::class, ['label' => 'content.field_type.ibexa_user.username', 'required' => true, 'mapped' => false])
            ->add('password', RepeatedType::class, [
                'type' => PasswordType::class,
                'required' => true,
                'mapped' => false,
                'first_options' => ['label' => 'content.field_type.ibexa_user.password'],
                'second_options' => ['label' => 'content.field_type.ibexa_user.password_confirm'],
            ])
            ->add('email', EmailType::class, ['label' => 'content.field_type.ibexa_user.email', 'required' => true, 'mapped' => false]);
    }
}

/** ibexa/fieldtype-address' value: a name, a country and the `fields` of that country. */
final class StubAddressType extends AbstractType
{
    public function getBlockPrefix(): string
    {
        return 'ibexa_fieldtype_address';
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'ibexa.address.name', 'required' => false, 'mapped' => false])
            ->add('country', ChoiceType::class, ['label' => 'ibexa.address.country', 'choices' => ['Norway' => 'NO', 'United Kingdom' => 'GB'], 'required' => false, 'mapped' => false])
            ->add('fields', StubAddressFieldsType::class, ['label' => false, 'mapped' => false]);
    }
}

final class StubAddressFieldsType extends AbstractType
{
    public function getBlockPrefix(): string
    {
        return 'address_fields';
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        foreach (['region', 'locality', 'street', 'postal_code', 'email', 'phone_number'] as $field) {
            $builder->add($field, TextType::class, ['label' => 'ibexa.address.fields.' . $field, 'required' => false, 'mapped' => false]);
        }
    }
}
