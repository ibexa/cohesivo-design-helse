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
use Symfony\Bridge\Twig\Extension\FormExtension;
use Symfony\Bridge\Twig\Form\TwigRendererEngine;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormRenderer;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\FormView;
use Twig\Environment;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

/**
 * The portal's address book, the billing and shipping address edit pages, and the business-account application (the
 * form and its confirmation and wait pages).
 */
final class PortalAddressesTest extends TemplateTestCase
{
    private const string BOOK = '@ibexadesign/customer_portal/address_book/address_book.html.twig';
    private const string BILLING = '@ibexadesign/customer_portal/edit/billing_address.html.twig';
    private const string SHIPPING = '@ibexadesign/customer_portal/edit/shipping_address.html.twig';
    private const string CREATE = '@ibexadesign/corporate_account/shipping_address/create/create_shipping_address.html.twig';
    private const string EDIT = '@ibexadesign/corporate_account/shipping_address/edit/edit_shipping_address.html.twig';
    private const string APPLY = '@ibexadesign/customer_portal/registration/registration.html.twig';
    private const string APPLY_CREATE = '@ibexadesign/customer_portal/corporate_account_application/create/create_corporate_account_application.html.twig';
    private const string DONE = '@ibexadesign/customer_portal/registration/registration_confirmation.html.twig';
    private const string WAIT = '@ibexadesign/customer_portal/registration/registration_wait.html.twig';

    protected function configureTwig(Environment $twig): void
    {
        $loader = $twig->getLoader();
        self::assertInstanceOf(ChainLoader::class, $loader);
        $loader->addLoader(new FilesystemLoader(dirname(__DIR__, 3) . '/vendor/symfony/twig-bridge/Resources/views/Form'));
        $twig->addExtension(new FormExtension());
        $engine = new TwigRendererEngine(['form_div_layout.html.twig'], $twig);
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([FormRenderer::class => static fn (): FormRenderer => new FormRenderer($engine)]));
    }

    /**
     * @return array<string, callable>
     */
    private static function functions(): array
    {
        return [
            'helse_is_portal' => static fn (): bool => true,
            'is_granted' => static fn (): bool => true,
            'ibexa_render_content' => static fn (): string => '',
            'knp_menu_get' => static fn (string $name, array $path = [], array $options = []): object => (object)['name' => $name],
            'knp_menu_render' => static fn (object $menu, array $options = []): string => '<ul data-menu="' . $menu->name . '"></ul>',
            // The stock field value of a shipping address content item: `address`, `email`, `phone`.
            'ibexa_field_value' => static fn (object $content, string $identifier): object|string => $identifier === 'address'
                ? (object)['name' => $content->name, 'country' => 'NO', 'fields' => ['street' => $content->street, 'postal_code' => '0150', 'locality' => 'Oslo']]
                : $content->{$identifier},
            'encore_entry_script_tags' => static fn (string $entry): string => '<script data-entry="' . $entry . '"></script>',
            'csrf_token' => static fn (): string => 'csrf-token',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function app(): array
    {
        return ['app' => (object)[
            'request' => (object)['locale' => 'en', 'baseUrl' => '', 'pathInfo' => '/corporate/customer-portal/address-book', 'uri' => 'https://example.test/corporate/customer-portal/address-book'],
            'flashes' => [],
            'user' => (object)['APIUser' => (object)['id' => 10, 'name' => 'Anna Admin']],
        ]];
    }

    private static function row(int $id, string $name, string $street): object
    {
        return new class($id, (object)['name' => $name, 'street' => $street, 'email' => $name . '@example.test', 'phone' => '+47 000 ' . $id]) {
            public function __construct(public int $id, private readonly object $content)
            {
            }

            public function getContent(): object
            {
                return $this->content;
            }
        };
    }

    /**
     * @param list<object> $rows
     *
     * @return array<string, mixed> the stock AddressBookView parameters
     */
    private static function bookView(array $rows, ?int $default = null, ?object $billing = null): array
    {
        $factory = Forms::createFormFactoryBuilder()->getFormFactory();
        $delete = $factory->createNamedBuilder('shipping_address_item_delete', FormType::class)
            ->add('address_book_items', CollectionType::class, ['entry_type' => HiddenType::class, 'allow_add' => true, 'label' => false, 'data' => array_map(static fn (object $row): string => (string)$row->id, $rows)])
            ->add('delete', SubmitType::class, ['attr' => ['hidden' => true]])
            ->add('_token', HiddenType::class, ['mapped' => false, 'data' => 'csrf-token'])
            ->getForm();
        $set = $factory->createNamedBuilder('company_update_default_shipping_address', FormType::class)
            ->add('company', HiddenType::class)
            ->add('address', HiddenType::class)
            ->add('update', SubmitType::class, ['attr' => ['hidden' => true]])
            ->getForm();

        return self::app() + [
            'company' => new class($default) {
                public string $name = 'Willbur & Smith LTD';

                public function __construct(private readonly ?int $default)
                {
                }

                public function getName(): string
                {
                    return $this->name;
                }

                public function getDefaultAddressId(): ?int
                {
                    return $this->default;
                }
            },
            'billing_address' => $billing ?? (object)['name' => 'Willbur & Smith LTD', 'country' => 'NO', 'fields' => ['street' => 'Karl Johans gate 1', 'postal_code' => '0154', 'locality' => 'Oslo']],
            'address_list' => new Pagerfanta(new ArrayAdapter($rows)),
            'delete_address_form' => $delete->createView(),
            'default_shipping_form' => $set->createView(),
        ];
    }

    private function book(array $rows, ?int $default = null, ?object $billing = null): string
    {
        return $this->render(self::BOOK, self::bookView($rows, $default, $billing), self::functions());
    }

    // The address book

    public function testNoShippingAddressesShowTheEmptyStateAndTheAddButton(): void
    {
        $html = $this->book([]);

        self::assertStringContainsString('address.empty', $html);
        self::assertMatchesRegularExpression('#<a[^>]*href="ibexa\.corporate_account\.customer_portal\.create_address\?"[^>]*>[^<]*address\.add#', $html);
        self::assertStringNotContainsString('address.default', $html);
        self::assertStringNotContainsString('ibexa-ca-bulk-delete__delete-btn', $html);
        // The billing address still shows, and so does its edit link.
        self::assertStringContainsString('Karl Johans gate 1', $html);
        self::assertStringContainsString('ibexa.corporate_account.customer_portal.edit_billing_address', $html);
    }

    public function testNoBillingAddressShowsTheNoticeNotABlank(): void
    {
        $view = self::bookView([]);
        $view['billing_address'] = null;
        $html = $this->render(self::BOOK, $view, self::functions());

        self::assertStringContainsString('portal.noBillingAddress', $html);
    }

    public function testThreeAddressesWithOneDefaultHaveOneBadgeAndThreeDeleteForms(): void
    {
        $html = $this->book([self::row(5, 'Oslo', 'Street 1'), self::row(6, 'Bergen', 'Street 2'), self::row(7, 'Tromso', 'Street 3')], 6);

        self::assertSame(1, substr_count($html, 'address.default'));
        self::assertSame(3, substr_count($html, 'class="address-card__delete"'));
        self::assertSame(3, substr_count($html, 'class="ibexa-ca-bulk-delete__checkbox'));
        // Each address has its own card with its details and edit link.
        self::assertSame(3, substr_count($html, '<article class="portal-card address-card'));
        self::assertStringContainsString('customer_portal.edit_address?shippingAddressId=6', $html);
        self::assertStringContainsString('Bergen@example.test', $html);
        // A card draws the address lines once: its name is the title, its e-mail and phone are the list below.
        self::assertSame(1, substr_count($html, '>Bergen<'));
        self::assertSame(1, substr_count($html, 'Bergen@example.test'));
        self::assertStringContainsString('+47 000 7', $html);
        self::assertStringNotContainsString('address.empty', $html);
    }

    public function testEachAddressActionNamesItsAddress(): void
    {
        $html = $this->book([self::row(5, 'Oslo', 'Street 1'), self::row(6, '', 'Street 2')], 5);

        // Oslo is the default: Edit and Delete only. The nameless second address is titled "Address" + its index.
        self::assertStringContainsString('checkout.edit<span class="sr-only"> Oslo</span>', $html);
        self::assertStringContainsString('address.delete<span class="sr-only"> Oslo</span>', $html);
        self::assertStringContainsString('address.setDefault<span class="sr-only"> portal.address.untitled</span>', $html);
        self::assertStringContainsString('checkout.edit<span class="sr-only"> portal.address.untitled</span>', $html);
        self::assertStringContainsString('address.delete<span class="sr-only"> portal.address.untitled</span>', $html);
        self::assertStringContainsString('<h3 class="address-card__title">portal.address.untitled</h3>', $html);
        self::assertSame(1, substr_count($html, 'address.setDefault<'));
    }

    public function testEachDeleteFormPostsTheStockFieldOfItsAddressWithTheToken(): void
    {
        $html = $this->book([self::row(5, 'Oslo', 'Street 1'), self::row(6, 'Bergen', 'Street 2')], 5);

        preg_match_all('#<form[^>]*class="address-card__delete"[^>]*>(.*?)</form>#s', $html, $forms);
        self::assertCount(2, $forms[0]);
        self::assertStringContainsString('action="ibexa.corporate_account.customer_portal.address_book_items.delete?"', $forms[0][0]);
        self::assertStringContainsString('name="shipping_address_item_delete[address_book_items][0]" value="5"', $forms[1][0]);
        self::assertStringContainsString('name="shipping_address_item_delete[address_book_items][1]" value="6"', $forms[1][1]);
        self::assertStringContainsString('name="shipping_address_item_delete[_token]" value="csrf-token"', $forms[1][0]);
    }

    public function testTheBulkDeleteKeepsTheStockHooks(): void
    {
        $html = $this->book([self::row(5, 'Oslo', 'Street 1'), self::row(6, 'Bergen', 'Street 2')], 5);

        self::assertMatchesRegularExpression('#<form[^>]*class="ibexa-ca-bulk-delete"[^>]*id="address-bulk-delete"|<form[^>]*id="address-bulk-delete"[^>]*class="ibexa-ca-bulk-delete"#', $html);
        self::assertMatchesRegularExpression('#<button[^>]*form="address-bulk-delete"[^>]*class="[^"]*ibexa-ca-bulk-delete__delete-btn[^"]*"[^>]*disabled#', $html);
        self::assertSame(2, preg_match_all('#<input type="checkbox"[^>]*form="address-bulk-delete"[^>]*class="ibexa-ca-bulk-delete__checkbox#', $html));
        self::assertStringContainsString('name="shipping_address_item_delete[address_book_items][1]" value="6"', $html);
    }

    /**
     * Both deletes ask first through one `<dialog>` (js/modules/portal-actions.js, `data-helse="portal-confirm"`), yet
     * stay plain stock posts: without the script the dialog is never opened and the forms post at once.
     */
    public function testBothDeletesAskForConfirmationAndStillPostTheStockForms(): void
    {
        $html = $this->book([self::row(5, 'Oslo', 'Street 1'), self::row(6, 'Bergen', 'Street 2')], 5);

        preg_match_all('#<form method="post"[^>]*class="address-card__delete"[^>]*>#', $html, $cards);
        self::assertCount(2, $cards[0]);
        foreach ($cards[0] as $form) {
            self::assertStringContainsString('data-helse="portal-confirm"', $form);
            self::assertStringContainsString('data-confirm-dialog="address-delete-dialog"', $form);
            // `%name%` is the card's title (the identity translator prints the bare key).
            self::assertStringContainsString('data-confirm-title="address.delete.confirmOne"', $form);
        }
        self::assertMatchesRegularExpression('#<form[^>]*id="address-bulk-delete"[^>]*data-helse="portal-confirm"[^>]*data-confirm-dialog="address-delete-dialog"[^>]*data-confirm-title="address.delete.confirmSelected"#', $html);
        // A submit button still posts each form directly; the dialog is closed until the script opens it.
        self::assertSame(2, preg_match_all('#<form method="post"[^>]*class="address-card__delete"[^>]*>.*?<button type="submit"#s', $html));
        self::assertMatchesRegularExpression('#<dialog id="address-delete-dialog" class="portal-dialog" data-helse="portal-dialog" aria-labelledby="address-delete-title">\s*<h3 class="portal-dialog__title" id="address-delete-title"></h3>\s*<p class="portal-note">address.delete.confirmNote</p>#', $html);
        self::assertStringNotContainsString('<dialog id="address-delete-dialog" open', $html);
        self::assertMatchesRegularExpression('#<button type="button" class="btn btn--ghost btn--md" data-helse="portal-dialog-close">portal.cancel</button>\s*<button type="button" class="btn btn--danger btn--md" data-helse="portal-confirm-submit">address.delete</button>#', $html);
    }

    public function testWithoutShippingAddressesThereIsNoDeleteDialog(): void
    {
        self::assertStringNotContainsString('address-delete-dialog', $this->book([]));
    }

    public function testSetAsDefaultIsAPerCardButtonPostingTheStockForm(): void
    {
        $html = $this->book([self::row(5, 'Oslo', 'Street 1'), self::row(6, 'Bergen', 'Street 2'), self::row(7, 'Tromso', 'Street 3')], 6);

        // The stock form keeps its name, its hidden address (the hook id) and its route.
        self::assertMatchesRegularExpression('#<form name="company_update_default_shipping_address" method="post" action="ibexa\.corporate_account\.customer_portal\.update_default_shipping_address\?"[^>]*id="default-shipping-form"#', $html);
        self::assertStringContainsString('id="company_update_default_shipping_address_address"', $html);
        // A button for each address that is not the default; it needs no script.
        self::assertSame(1, preg_match_all('#<button type="submit" form="default-shipping-form" name="company_update_default_shipping_address\[address\]" value="5"#', $html));
        self::assertSame(1, preg_match_all('#<button type="submit" form="default-shipping-form" name="company_update_default_shipping_address\[address\]" value="7"#', $html));
        self::assertStringNotContainsString('value="6" class="btn', $html);
        self::assertStringNotContainsString('name="updateDefaultShippingAddress"', $html);
        self::assertSame(2, substr_count($html, 'address.setDefault'));
    }

    // The edit pages

    private static function editForm(string $name, string $save): FormView
    {
        $factory = Forms::createFormFactoryBuilder()->getFormFactory();
        $builder = $factory->createNamedBuilder($name, FormType::class);
        $fields = $builder->create('fieldsData', FormType::class);
        $fields->add('street', TextType::class, ['label' => 'Street']);
        $builder->add($fields);
        // What a content form carries besides its fields: the workflow sub-form and the scheduled publication.
        $builder->add('workflow', FormType::class, ['mapped' => false])->get('workflow')->add('comment', TextType::class);
        $builder->add('date_based_publisher', FormType::class, ['mapped' => false])->get('date_based_publisher')->add('timestamp', HiddenType::class);
        $builder->add($save, SubmitType::class);
        $builder->add('publishAndEdit', SubmitType::class);
        $builder->add('cancel', SubmitType::class);

        return $builder->getForm()->createView();
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function editPages(): iterable
    {
        yield 'billing' => [self::BILLING, 'address.billingEditTitle', 'ibexa.corporate_account.customer_portal.address_book?'];
        yield 'shipping (edit)' => [self::SHIPPING, 'address.editTitle', 'ibexa.corporate_account.customer_portal.address_book?'];
        yield 'create shipping' => [self::CREATE, 'address.createTitle', 'ibexa.corporate_account.customer_portal.address_book?'];
        yield 'edit shipping' => [self::EDIT, 'address.editTitle', 'ibexa.corporate_account.customer_portal.address_book?'];
    }

    /**
     * @dataProvider editPages
     */
    public function testTheEditPagesAreEditLayoutPagesSavedByThePublishButton(string $template, string $title, string $close): void
    {
        $html = $this->render($template, self::app() + [
            'form' => self::editForm('shipping_address_edit', 'publish'),
            'company' => (object)['name' => 'Willbur & Smith LTD'],
            'content_type' => (object)['name' => 'Address'],
            'shipping_address' => (object)['name' => 'Oslo'],
        ], self::functions());

        self::assertMatchesRegularExpression('#<h1 class="portal__title">' . preg_quote($title, '#') . '</h1>#', $html);
        self::assertStringContainsString('class="helse-form portal-edit__form"', $html);
        self::assertSame(1, substr_count($html, 'name="shipping_address_edit[publish]"'));
        self::assertStringNotContainsString('name="shipping_address_edit[cancel]"', $html);
        self::assertStringNotContainsString('name="shipping_address_edit[publishAndEdit]"', $html);
        self::assertStringContainsString('name="shipping_address_edit[fieldsData][street]"', $html);
        self::assertStringNotContainsString('shipping_address_edit[workflow]', $html);
        self::assertStringNotContainsString('Date based publisher', $html);
        self::assertStringContainsString('<a href="' . $close . '" class="btn btn--ghost">portal.cancel</a>', $html);
    }

    /**
     * The create form's data is ibexa/content-forms' ContentCreateData: its Locations are in a private property, which
     * its ValueObject parent reports as set, so reading `locationStructs` through Twig throws. The address field of the
     * storefront's script reads the parent Location from the getter.
     */
    public function testTheAddressFieldReadsTheParentLocationOfACreateFormFromItsGetter(): void
    {
        $data = new class() extends PortalValueObject {
            public object $contentType;

            public string $mainLanguageCode = 'eng-GB';

            private array $locationStructs;

            public function __construct()
            {
                $this->contentType = (object)['identifier' => 'shipping_address'];
                $this->locationStructs = [(object)['parentLocationId' => 77]];
            }

            public function getLocationStructs(): array
            {
                return $this->locationStructs;
            }
        };
        $factory = Forms::createFormFactoryBuilder()->getFormFactory();
        $root = $factory->createNamedBuilder('shipping_address_create', FormType::class, $data);
        $fields = $root->create('fieldsData', FormType::class, ['mapped' => false]);
        $fields->add('address', PortalAddressFieldType::class, ['mapped' => false]);
        $root->add($fields);

        $html = $this->render('page.html.twig', ['form' => $root->getForm()->createView()], ['helse_has_storefront' => static fn (): bool => true], [
            'page.html.twig' => "{% form_theme form '@ibexadesign/form/content_form_fields.html.twig' %}{{ form_row(form.fieldsData.address) }}",
        ]);

        self::assertStringContainsString('data-parent-location-id="77"', $html);
        self::assertStringContainsString('data-content-type-identifier="shipping_address"', $html);
    }

    // The application

    /**
     * @param array<string, list<string>> $groups
     */
    private static function applicationForm(array $groups): FormView
    {
        $factory = Forms::createFormFactoryBuilder()->getFormFactory();
        $builder = $factory->createNamedBuilder('corporate_account_application_create', FormType::class);
        $fields = $builder->create('fieldsData', FormType::class);
        foreach ($groups as $identifiers) {
            foreach ($identifiers as $identifier) {
                $fields->add($identifier, PortalApplicationFieldType::class, ['mapped' => false]);
            }
        }
        $builder->add($fields);
        $builder->add('publish', SubmitType::class);
        $builder->add('publishAndEdit', SubmitType::class);

        return $builder->getForm()->createView();
    }

    private function apply(string $template, bool $submitted = false): string
    {
        $groups = ['Company' => ['name', 'vat'], 'Member' => ['first_name', 'email']];

        return $this->render($template, self::app() + [
            'form' => self::applicationForm($groups),
            'grouped_fields' => $groups,
            'is_submitted' => $submitted,
            'content_type' => (object)['name' => 'Application'],
            'parent_location' => (object)['id' => 5],
            'language' => (object)['languageCode' => 'eng-GB'],
        ], self::functions() + ['helse_has_storefront' => static fn (): bool => false]);
    }

    public function testTheApplicationFormRendersEachGroupAsAFieldsetWithALegend(): void
    {
        $html = $this->apply(self::APPLY);

        self::assertSame(2, preg_match_all('#<fieldset class="helse-form__field helse-form__field--group application-group"[^>]*>\s*<legend[^>]*>([^<]+)</legend>#', $html, $legends));
        self::assertSame(['Company', 'Member'], array_map('trim', $legends[1]));
        self::assertStringContainsString('name="corporate_account_application_create[fieldsData][vat][value]"', $html);
        self::assertStringContainsString('name="corporate_account_application_create[fieldsData][email][value]"', $html);
        self::assertStringContainsString('portal.apply.lead', $html);
    }

    public function testTheApplicationIsInTheWideAuthCardAndPostsTheStockPublishButton(): void
    {
        $html = $this->apply(self::APPLY);

        self::assertStringContainsString('<section class="auth-card auth-card--wide"', $html);
        self::assertStringContainsString('<meta name="robots" content="noindex">', $html);
        self::assertSame(1, substr_count($html, 'name="corporate_account_application_create[publish]"'));
        self::assertStringContainsString('portal.apply.submit', $html);
        self::assertStringNotContainsString('name="corporate_account_application_create[publishAndEdit]"', $html);
        self::assertStringNotContainsString('ibexa-admin-ui-edit-base-js', $html);
    }

    public function testASubmittedApplicationShowsTheConfirmationCopyNotTheForm(): void
    {
        $html = $this->apply(self::APPLY, true);

        self::assertStringContainsString('portal.apply.done.title', $html);
        self::assertStringContainsString('portal.apply.done.lead', $html);
        self::assertStringNotContainsString('<fieldset', $html);
        self::assertStringNotContainsString('<form', $html);
    }

    public function testTheCreateApplicationTemplateIsTheSamePage(): void
    {
        // The logo's clip ids are random.
        $page = static fn (string $html): string => (string)preg_replace('/helse-bar-\d+/', 'helse-bar', $html);
        self::assertSame($page($this->apply(self::APPLY)), $page($this->apply(self::APPLY_CREATE)));
    }

    public function testConfirmationAndWaitPagesAreAuthCards(): void
    {
        $done = $this->render(self::DONE, self::app(), self::functions() + ['helse_has_storefront' => static fn (): bool => false]);
        self::assertStringContainsString('class="auth-card', $done);
        self::assertStringContainsString('portal.apply.done.title', $done);
        self::assertStringContainsString('portal.apply.done.lead', $done);

        $wait = $this->render(self::WAIT, self::app(), self::functions() + ['helse_has_storefront' => static fn (): bool => false]);
        self::assertStringContainsString('class="auth-card', $wait);
        self::assertStringContainsString('portal.apply.wait.title', $wait);
        self::assertStringContainsString('portal.apply.wait.lead', $wait);
    }
}

/** A content field of the application form: a typed `value` labelled with the field's name. */
final class PortalApplicationFieldType extends AbstractType
{
    public function getBlockPrefix(): string
    {
        return 'ezplatform_content_forms_content_field';
    }

    public function buildForm(\Symfony\Component\Form\FormBuilderInterface $builder, array $options): void
    {
        $builder->add('value', TextType::class, ['label' => 'Field', 'mapped' => false]);
    }
}

/** ibexa/core's ValueObject: `isset` is true for any declared property, private ones included, and reading one throws. */
abstract class PortalValueObject
{
    public function __isset(string $name): bool
    {
        return property_exists($this, $name);
    }

    public function __get(string $name): mixed
    {
        return $this->$name;
    }
}

/** ibexa/fieldtype-address' field: the content field wrapping the address value. */
final class PortalAddressFieldType extends AbstractType
{
    public function getBlockPrefix(): string
    {
        return 'ezplatform_content_forms_content_field';
    }

    public function buildForm(\Symfony\Component\Form\FormBuilderInterface $builder, array $options): void
    {
        $builder->add('value', PortalAddressValueType::class, ['label' => 'Address', 'mapped' => false]);
    }
}

final class PortalAddressValueType extends AbstractType
{
    public function getBlockPrefix(): string
    {
        return 'ibexa_fieldtype_address';
    }

    public function buildForm(\Symfony\Component\Form\FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['mapped' => false, 'required' => false])
            ->add('country', TextType::class, ['mapped' => false, 'required' => false])
            ->add('fields', FormType::class, ['mapped' => false, 'label' => false]);
    }
}
