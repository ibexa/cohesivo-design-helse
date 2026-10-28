<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\CartValue;
use Ibexa\Tests\DesignHelse\Twig\ProductFixtures;
use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;
use Pagerfanta\Adapter\ArrayAdapter;
use Pagerfanta\Pagerfanta;
use Symfony\Bridge\Twig\Extension\FormExtension;
use Symfony\Bridge\Twig\Form\TwigRendererEngine;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Csrf\CsrfExtension;
use Symfony\Component\Form\FormRenderer;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\FormView;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Security\Csrf\TokenGenerator\UriSafeTokenGenerator;
use Symfony\Component\Security\Csrf\TokenStorage\TokenStorageInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;
use Twig\TwigFilter;
use Twig\TwigTest;

/**
 * The shopping lists (the native wish list): the list page, a list's page, its edit and create pages, the "no wish list
 * yet" page, the products table they share, the add-to-list control (the Save pill, its popup and the modal's lists),
 * the delete confirmation and the no-JS "add to a list" page.
 *
 * Doubles: shopping lists, entries and products are {@see CartValue}s (getters over properties); an entry collection
 * is iterable, countable and answers the stock lookups by product code. The product summary is
 * {@see ProductFixtures::summary()} built from the entry's product. Translator: keys come back with their parameters.
 */
final class ShoppingListTest extends TemplateTestCase
{
    private const string VIEWS = '@ibexadesign/shopping_list/';
    private const string ADD_TO_LIST = self::VIEWS . 'component/add_to_shopping_list/add_to_shopping_list.html.twig';

    /** A pagelayout stand-in with the blocks the account layout fills. */
    private const string LAYOUT = '<nav>{% block breadcrumbs %}{% endblock %}</nav><main>{% block content %}{% endblock %}</main>'
        . '<footer>{% block footer_scripts_custom %}{% endblock %}</footer>';

    protected function configureTwig(Environment $twig): void
    {
        $twig->addFilter(new TwigFilter('ibexa_full_datetime', static fn (\DateTimeInterface $date): string => 'full:' . $date->format('Y-m-d H:i')));
        $twig->addFilter(new TwigFilter('currency_symbol', static fn (string $currency): string => $currency));
        $twig->addTest(new TwigTest('ibexa_is_product_variant', static fn (object $product): bool => (bool)($product->variant ?? false)));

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

    private static function product(string $code, string $name): CartValue
    {
        return new CartValue(['code' => $code, 'name' => $name]);
    }

    private static function entry(string $identifier, CartValue $product): CartValue
    {
        return new CartValue(['identifier' => $identifier, 'product' => $product, 'addedAt' => new \DateTimeImmutable('2026-10-20 09:15')]);
    }

    /**
     * @param list<CartValue> $entries
     */
    private static function entries(array $entries): object
    {
        return new class($entries) implements \IteratorAggregate, \Countable {
            /** @param list<CartValue> $entries */
            public function __construct(private readonly array $entries)
            {
            }

            public function getIterator(): \ArrayIterator
            {
                return new \ArrayIterator($this->entries);
            }

            public function count(): int
            {
                return count($this->entries);
            }

            public function getTotalCount(): int
            {
                return count($this->entries);
            }

            public function hasEntryWithProductCode(string $code): bool
            {
                return $this->find($code) !== null;
            }

            public function getEntryWithProductCode(string $code): CartValue
            {
                return $this->find($code) ?? throw new \OutOfBoundsException($code);
            }

            private function find(string $code): ?CartValue
            {
                foreach ($this->entries as $entry) {
                    if ($entry->getProduct()->getCode() === $code) {
                        return $entry;
                    }
                }

                return null;
            }
        };
    }

    /**
     * @param list<CartValue> $entries
     */
    private static function shoppingList(string $identifier, string $name, bool $isDefault = false, array $entries = []): CartValue
    {
        return new CartValue([
            'identifier' => $identifier,
            'name' => $name,
            'default' => $isDefault,
            'entries' => self::entries($entries),
            'updatedAt' => new \DateTimeImmutable('2026-10-21 18:00'),
        ]);
    }

    private static function soapList(): CartValue
    {
        return self::shoppingList('wish-1', 'My Wishlist', true, [
            self::entry('e-1', self::product('SOAP287859', 'Lavender Soap')),
            self::entry('e-2', self::product('VIT1273698-1', 'Vitamin D')),
        ]);
    }

    /**
     * @param list<string> $entryIdentifiers
     */
    private static function entriesForm(string $name, string $submit, array $entryIdentifiers): FormView
    {
        $builder = Forms::createFormFactoryBuilder()->getFormFactory()
            ->createNamedBuilder($name, FormType::class, ['entries' => array_fill_keys($entryIdentifiers, false)])
            ->add('entries', CollectionType::class, ['entry_type' => CheckboxType::class, 'entry_options' => ['required' => false]])
            ->add($submit, SubmitType::class);

        return $builder->getForm()->createView();
    }

    private static function nameForm(string $name, string $submit): FormView
    {
        return Forms::createFormFactoryBuilder()->getFormFactory()
            ->createNamedBuilder($name, FormType::class)
            ->add('name', TextType::class)
            ->add($submit, SubmitType::class)
            ->getForm()
            ->createView();
    }

    private static function deleteForm(): FormView
    {
        return Forms::createFormFactoryBuilder()->getFormFactory()
            ->createNamedBuilder('shopping_list_delete', FormType::class)
            ->add('shoppingList', HiddenType::class, ['data' => 'list-2'])
            ->add('delete', SubmitType::class)
            ->getForm()
            ->createView();
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function filterForm(array $data = []): FormView
    {
        $form = Forms::createFormFactoryBuilder()->getFormFactory()
            ->createNamedBuilder('shopping_list_filter', FormType::class, null, ['method' => 'GET'])
            ->add('name', TextType::class, ['required' => false])
            ->add('createdAt', FormType::class, ['required' => false])
            ->add('updatedAt', FormType::class, ['required' => false])
            ->add('isDefault', ChoiceType::class, ['choices' => ['all' => 'all', 'true' => 'true', 'false' => 'false']])
            ->add('sortField', ChoiceType::class, ['required' => false, 'choices' => ['name' => 'name', 'created_at' => 'created_at']])
            ->add('sortDirection', ChoiceType::class, ['choices' => ['asc' => 'asc', 'desc' => 'desc']])
            ->add('filter', SubmitType::class)
            ->getForm();
        $form->submit($data + ['isDefault' => 'all', 'sortDirection' => 'asc']);

        return $form->createView();
    }

    /**
     * @param array<string, callable> $functions
     *
     * @return array<string, callable>
     */
    private function functions(array $functions = []): array
    {
        return $functions + [
            'is_granted' => static fn (): bool => true,
            'helse_has_storefront' => static fn (): bool => true,
            'helse_has_wishlist' => static fn (): bool => true,
            'knp_menu_get' => static fn (string $name): string => $name,
            'knp_menu_render' => static fn (): string => '<ul data-menu></ul>',
            // Compiled into the storefront form theme's price filter, which these forms never render.
            'ibexa_storefront_get_active_currency' => static fn (): ?object => null,
            'helse_product_summary' => static fn (object $product): object => ProductFixtures::summary([
                'code' => $product->getCode(),
                'name' => $product->getName(),
                'price' => '£12.00',
                'originalPrice' => $product->getCode() === 'SOAP287859' ? '£15.00' : null,
            ]),
            'ibexa_get_products_that_can_be_added_to_cart' => static fn (iterable $products): array => ['SOAP287859' => true],
            'ibexa_get_product_catalog_root' => static fn (): object => (object)['id' => 60],
            'encore_entry_script_tags' => static fn (string $entry): string => '<script src="/build/' . $entry . '.js"></script>',
        ];
    }

    /**
     * @param array<string, mixed> $context
     * @param array<string, callable> $functions
     */
    private function page(string $template, array $context, array $functions = []): string
    {
        return $this->render(self::VIEWS . $template, $context + [
            'can_view_shopping_list' => true,
            'can_edit_shopping_list' => true,
            'can_delete_shopping_list' => true,
            'can_create_shopping_list' => true,
            'shopping_list.list_limit' => 10,
        ], $this->functions($functions), ['@ibexadesign/pagelayout.html.twig' => self::LAYOUT]);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function update(CartValue $list, array $context = []): string
    {
        $identifiers = array_map(static fn (CartValue $entry): string => $entry->getIdentifier(), iterator_to_array($list->getEntries()));

        return $this->page('update.html.twig', $context + [
            'shopping_list' => $list,
            'form' => self::nameForm('shopping_list_update', 'update'),
            'selected_entries_form' => self::entriesForm('selected_shopping_list_entries', 'add_selected_to_cart', $identifiers),
            'remove_entries_form' => self::entriesForm('shopping_list_remove_entries', 'remove_selected', $identifiers),
            'shopping_list_collection' => new CartValue(['shoppingLists' => [$list, self::shoppingList('list-2', 'Gifts')]]),
        ]);
    }

    private static function rows(string $html): int
    {
        return preg_match_all('#<tr class="table__row shopping-list-table__row ibexa-store-table__body-row">#', $html);
    }

    public function testAListWithTwoEntriesHasTwoRowsAndTheBulkActions(): void
    {
        $html = $this->update(self::soapList());

        self::assertSame(2, self::rows($html));
        self::assertStringContainsString('ibexa-store-shopping-list-update__products-bulk-checkbox', $html);
        self::assertSame(2, substr_count($html, 'class="checkbox ibexa-store-shopping-list-update__product-bulk-checkbox"'));
        self::assertMatchesRegularExpression('#ibexa-store-shopping-list-update__add-to-cart-selected-products-btn"\s+data-click="\#shopping_list_selected_entries_add_selected_to_cart"\s+disabled#', $html);
        self::assertStringContainsString('shoppingList.addSelectedToCart', $html);
        self::assertStringContainsString('id="shopping_list_selected_entries_add_selected_to_cart"', $html);
        self::assertStringContainsString('ibexa-store-shopping-list-update__delete-selected-products-btn', $html);
        // The hidden forms the account script submits: selected entries, and the entry removal.
        self::assertMatchesRegularExpression('#<form name="selected_shopping_list_entries" method="post" hidden="hidden"[ >]#', $html);
        self::assertMatchesRegularExpression('#<form name="shopping_list_remove_entries" method="post" hidden="hidden"[ >]#', $html);
        self::assertStringContainsString('name="shopping_list_remove_entries[entries][e-2]"', $html);
        // Each row: the per-row add to cart, the row menu with Remove, the add-to-list modal with the user's lists.
        self::assertMatchesRegularExpression('#ibexa-store-shopping-list__add-product-to-cart-btn"\s+data-shopping-list-entry-identifier="e-1"\s+>#', $html);
        self::assertMatchesRegularExpression('#ibexa-store-shopping-list__add-product-to-cart-btn"\s+data-shopping-list-entry-identifier="e-2"\s+disabled#', $html, 'a product that cannot be added to the cart');
        self::assertStringContainsString('class="tucked-menu__action ibexa-store-tucked-menu__popup-menu-item-content ibexa-store-shopping-list__delete-shopping-list-entry-btn" data-shopping-list-entry-identifier="e-2"', $html);
        self::assertStringContainsString('id="ibexa-add-to-shopping-list-modal--SOAP287859"', $html);
        self::assertStringContainsString('data-modal-id="ibexa-add-to-shopping-list-modal--SOAP287859" data-current-shopping-list-identifier="wish-1" data-product-code="SOAP287859"', $html);
        // Prices from the summary; the original struck through.
        self::assertMatchesRegularExpression('#<s class="shopping-list-table__original ibexa-store-shopping-list-products__original-price">.*£15\.00</s>#s', $html);
        self::assertStringContainsString('<span class="shopping-list-table__price ibexa-store-shopping-list-products__price">£12.00</span>', $html);
        self::assertStringContainsString('ibexa-storefront-notice-card-js', $html);
    }

    public function testTheDefaultListCannotBeRenamedAndSaysWhy(): void
    {
        $html = $this->update(self::soapList());

        self::assertStringContainsString('shoppingList.defaultNotice', $html);
        self::assertStringContainsString('ibexa-store-shopping-list-create__wishlist-edit-notice', $html);
        self::assertMatchesRegularExpression('#<input type="text" id="shopping_list_update_name" name="shopping_list_update\[name\]" disabled="disabled"#', $html);
        self::assertMatchesRegularExpression('#<button type="submit" id="shopping_list_update_update"[^>]*disabled="disabled"#', $html);
    }

    public function testTheModalListsTheUserListsWithTheProductsMembership(): void
    {
        $html = $this->update(self::soapList());

        preg_match('#<div class="save-menu ibexa-sl-add-to-shopping-list[^"]*" data-product-code="SOAP287859" data-shopping-lists-related-entry-map="([^"]*)"#', $html, $menu);
        self::assertNotEmpty($menu, 'the simple control with the stock hooks');
        self::assertStringContainsString('ibexa-store-add-to-shopping-list--simple', $html);
        self::assertSame(['wish-1' => 'e-1'], json_decode(html_entity_decode($menu[1]), true));
        self::assertStringContainsString('data-initial-selection="[&quot;wish-1&quot;]"', $html);
        self::assertStringContainsString('&quot;identifier&quot;:&quot;list-2&quot;,&quot;name&quot;:&quot;Gifts&quot;,&quot;isDefault&quot;:false', $html);
        self::assertStringContainsString('data-can-create-shopping-list="data-can-create-shopping-list"', $html);
        self::assertStringContainsString('data-shopping-list-limit="10"', $html);
    }

    public function testWithoutEditRightsThereAreNoRemoveActions(): void
    {
        $html = $this->update(self::soapList(), ['can_edit_shopping_list' => false]);

        self::assertSame(2, self::rows($html));
        self::assertStringNotContainsString('ibexa-store-shopping-list__delete-shopping-list-entry-btn', $html);
        self::assertStringNotContainsString('ibexa-store-shopping-list-update__delete-selected-products-btn', $html);
        self::assertStringNotContainsString('ibexa-store-shopping-list__add-to-shopping-list-btn', $html);
        self::assertStringNotContainsString('shoppingList.remove', $html);
        self::assertStringContainsString('ibexa-store-shopping-list__add-product-to-cart-btn', $html, 'adding to the cart is still possible');
    }

    public function testAnEmptyDefaultListShowsTheSavedListEmptyStateWithTheCatalogLink(): void
    {
        $list = self::shoppingList('wish-1', 'My Wishlist', true);
        $html = $this->page('view.html.twig', [
            'shopping_list' => $list,
            'delete_form' => self::deleteForm(),
            'selected_entries_form' => self::entriesForm('selected_shopping_list_entries', 'add_selected_to_cart', []),
            'remove_entries_form' => self::entriesForm('shopping_list_remove_entries', 'remove_selected', []),
            'shopping_list_collection' => new CartValue(['shoppingLists' => [$list]]),
        ]);

        self::assertSame(0, self::rows($html));
        self::assertStringNotContainsString('<table', $html);
        self::assertMatchesRegularExpression('#<div class="empty-state shopping-list-products__empty[^"]*">\s*<span class="empty-state__icon">\s*<svg[^>]*>.*?</svg>\s*</span>#s', $html);
        self::assertStringContainsString('savedList.empty', $html);
        self::assertStringContainsString('<a class="btn btn--primary btn--md" href="/location/60">savedList.emptyCta</a>', $html);
        // The list actions: nothing to add to the cart, and the default list cannot be deleted.
        self::assertMatchesRegularExpression('#ibexa-store-btn--primary"\s+disabled>#', $html);
        self::assertMatchesRegularExpression('#ibexa-store-shopping-list-view__delete-shopping-list-btn"\s+disabled\s*>#', $html);
        self::assertStringContainsString('ibexa-store-delete-shopping-list-confirmation-modal', $html);
    }

    public function testTheViewHasTheAddAllFormTheDeleteFormAndTheRowsWithoutBulkActions(): void
    {
        $list = self::shoppingList('list-2', 'Gifts', false, [self::entry('e-9', self::product('SOAP287859', 'Lavender Soap'))]);
        $html = $this->page('view.html.twig', [
            'shopping_list' => $list,
            'delete_form' => self::deleteForm(),
            'selected_entries_form' => self::entriesForm('selected_shopping_list_entries', 'add_selected_to_cart', ['e-9']),
            'remove_entries_form' => self::entriesForm('shopping_list_remove_entries', 'remove_selected', ['e-9']),
            'shopping_list_collection' => new CartValue(['shoppingLists' => [$list]]),
        ]);

        self::assertSame(1, self::rows($html));
        self::assertStringNotContainsString('ibexa-store-shopping-list-update__product-bulk-checkbox', $html);
        self::assertStringContainsString('<form method="post" action="ibexa.storefront.shopping_list.add_to_cart?identifier=list-2">', $html);
        self::assertMatchesRegularExpression('#<form name="shopping_list_delete" method="post" class="shopping-list-page__delete"[ >]#', $html);
        self::assertMatchesRegularExpression('#ibexa-store-shopping-list-view__delete-shopping-list-btn"\s*>#', $html, 'a list that is not the default can be deleted');
        self::assertMatchesRegularExpression('#<form name="shopping_list_remove_entries" method="post" hidden="hidden"[ >]#', $html);
        self::assertStringContainsString('<time class="ibexa-store-shopping-list-view__updated-date" datetime="2026-10-21T18:00:00', $html);
    }

    public function testNoDefaultListShowsTheSavedListEmptyState(): void
    {
        $html = $this->page('no_default_list.html.twig', []);

        self::assertStringContainsString('shoppingList.defaultName', $html);
        self::assertStringContainsString('savedList.empty', $html);
        self::assertStringContainsString('href="/location/60">savedList.emptyCta</a>', $html);
        self::assertSame(3, substr_count($html, ' disabled>'), 'add all, edit and delete wait for a list');
    }

    public function testTheListPageShowsTheDefaultListFirstAndAPlaceholderWithoutOne(): void
    {
        $lists = [self::shoppingList('list-2', 'Gifts', false, [self::entry('e-9', self::product('SOAP287859', 'Lavender Soap'))])];
        $html = $this->page('list.html.twig', [
            'shopping_lists' => new Pagerfanta(new ArrayAdapter($lists)),
            'default_shopping_list' => null,
            'filter_form' => self::filterForm(),
            'bulk_delete_form' => self::entriesForm('shopping_list_bulk_delete', 'bulk_delete', ['list-2']),
            'shopping_list_total_count' => 1,
        ]);

        self::assertMatchesRegularExpression('#shoppingList\.title\s*<span class="counter-title__count ibexa-store-counter-title__counter">2</span>#', $html, 'the wish list counts before it exists');
        self::assertSame(2, substr_count($html, '<tr class="table__row ibexa-store-table__body-row'));
        self::assertMatchesRegularExpression('#ibexa-store-table__body-row--default">.*href="ibexa\.storefront\.shopping_list\.default\?">shoppingList\.defaultName</a>\s*<span class="status-badge status-badge--accent shopping-lists-table__badge ibexa-store-shopping-lists__default-badge">#s', $html);
        self::assertStringContainsString('<a class="shopping-lists-table__link ibexa-store-shopping-lists__shopping-list-table-link" href="ibexa.shopping_list.view?identifier=list-2">Gifts</a>', $html);
        // The placeholder's menu does nothing; a real list's Edit is a link and Delete opens the modal.
        self::assertMatchesRegularExpression('#<a class="tucked-menu__action ibexa-store-tucked-menu__popup-menu-item-content" href="ibexa\.shopping_list\.update\?identifier=list-2">#', $html);
        self::assertStringContainsString('data-delete-shopping-list-identifier="list-2"', $html);
        self::assertStringNotContainsString('<a disabled', $html);
        self::assertStringContainsString('ibexa-store-shopping-list-list__filters-sort-field-with-direction-field', $html);
        self::assertStringContainsString('<option value="name_asc">shoppingList.sort.name_asc</option>', $html);
        self::assertMatchesRegularExpression('#<form name="shopping_list_bulk_delete" method="post" hidden="hidden" class="ibexa-store-shopping-list-list__delete-form"[ >]#', $html);
        self::assertMatchesRegularExpression('#href="ibexa\.shopping_list\.create\?"\s+class="btn btn--primary btn--md ibexa-store-btn ibexa-store-btn--primary ibexa-store-shopping-lists__create-action"\s*>#', $html, 'under the limit, the link is followed');
    }

    public function testTheListPageBlocksCreatingAtTheLimitAndReportsAnEmptySearch(): void
    {
        $html = $this->page('list.html.twig', [
            'shopping_lists' => new Pagerfanta(new ArrayAdapter([])),
            'default_shopping_list' => self::shoppingList('wish-1', 'My Wishlist', true),
            'filter_form' => self::filterForm(['name' => 'nothing']),
            'bulk_delete_form' => self::entriesForm('shopping_list_bulk_delete', 'bulk_delete', []),
            'shopping_list_total_count' => 10,
        ]);

        self::assertStringContainsString('data-block-click="shoppingList.limitReached"', $html);
        self::assertStringNotContainsString('<table', $html);
        self::assertStringContainsString('shoppingList.emptyFiltered', $html);
        self::assertStringContainsString('href="ibexa.shopping_list.list?"', $html);
    }

    public function testTheCreatePageHasTheNameFieldAndSave(): void
    {
        $html = $this->page('create.html.twig', ['form' => self::nameForm('shopping_list_create', 'create')]);

        self::assertStringContainsString('shoppingList.createTitle', $html);
        self::assertMatchesRegularExpression('#<label for="shopping_list_create_name"[^>]*>\s*shoppingList\.name#', $html);
        self::assertMatchesRegularExpression('#<button type="submit" id="shopping_list_create_create" name="shopping_list_create\[create\]" class="[^"]*btn--md[^"]*">shoppingList\.save</button>#', $html);
    }

    public function testTheNoJsAddPageIsAPostFormWithTheListsAsRadiosAndACsrfToken(): void
    {
        $lists = [
            new CartValue(['identifier' => 'list-2', 'name' => 'Gifts', 'default' => false]),
            new CartValue(['identifier' => 'wish-1', 'name' => 'My Wishlist', 'default' => true]),
        ];
        // A token store in memory: the native one would start a PHP session.
        $storage = new class() implements TokenStorageInterface {
            /** @var array<string, string> */
            private array $tokens = [];

            public function getToken(string $tokenId): string
            {
                return $this->tokens[$tokenId] ?? throw new \OutOfBoundsException($tokenId);
            }

            public function setToken(string $tokenId, #[\SensitiveParameter] string $token): void
            {
                $this->tokens[$tokenId] = $token;
            }

            public function removeToken(string $tokenId): ?string
            {
                $token = $this->tokens[$tokenId] ?? null;
                unset($this->tokens[$tokenId]);

                return $token;
            }

            public function hasToken(string $tokenId): bool
            {
                return isset($this->tokens[$tokenId]);
            }
        };
        $factory = Forms::createFormFactoryBuilder()->addExtension(new CsrfExtension(new CsrfTokenManager(new UriSafeTokenGenerator(), $storage)))->getFormFactory();
        $form = $factory->createNamedBuilder('product_quick_add', FormType::class, ['productCode' => 'SOAP287859'])
            ->add('productCode', HiddenType::class)
            ->add('shoppingList', ChoiceType::class, [
                'choices' => $lists,
                'choice_value' => static fn (?CartValue $list): string => $list?->getIdentifier() ?? '',
                'choice_label' => static fn (?CartValue $list): string => $list?->getName() ?? '',
                'placeholder' => 'shopping_list.select_list.placeholder',
            ])
            ->add('add', SubmitType::class)
            ->getForm();
        // The success flash after a redirect: the account frame reads the bag once and shows it above the page.
        $app = new class() {
            public object $request;

            public function __construct()
            {
                $this->request = new class() {
                    public string $locale = 'en';

                    public string $baseUrl = '';

                    public string $pathInfo = '/en/shopping-list/add';

                    public function hasPreviousSession(): bool
                    {
                        return true;
                    }
                };
            }

            /** @return array<string, list<string>> */
            public function getFlashes(): array
            {
                return ['success' => ['Product added to shopping list.']];
            }
        };

        $html = $this->page('add.html.twig', [
            'app' => $app,
            'products' => [self::product('SOAP287859', 'Lavender Soap')],
            'forms' => ['SOAP287859' => $form->createView()],
        ]);

        self::assertMatchesRegularExpression('#<form name="product_quick_add" method="post" action="ibexa\.shopping_list\.add\?" class="shopping-list-add__form">#', $html);
        self::assertMatchesRegularExpression('#<input type="hidden" id="product_quick_add__token" name="product_quick_add\[_token\]" value="[^"]+"#', $html);
        self::assertStringContainsString('<input type="hidden" id="shopping-list-add-1-code" name="product_quick_add[productCode]" value="SOAP287859"', $html);
        self::assertStringContainsString('<input type="radio" name="product_quick_add[shoppingList]" value="list-2" required>', $html);
        self::assertStringContainsString('<input type="radio" name="product_quick_add[shoppingList]" value="wish-1" required checked>', $html, 'the default list is preselected');
        self::assertStringNotContainsString('<select', $html);
        self::assertStringContainsString('shoppingList.addProduct', $html);
        self::assertSame(1, substr_count($html, 'Product added to shopping list.'));
        self::assertMatchesRegularExpression('#<div class="flashes">.*notice--success.*Product added to shopping list\..*shopping-list-add__products#s', $html);
    }

    public function testTheBarePillHasAriaPressedAndNoMembershipWithoutTheCollection(): void
    {
        $html = $this->render(self::ADD_TO_LIST, ['product_code' => 'SOAP287859', 'product_name' => 'Lavender Soap', 'is_simple' => true, 'size' => 'card'], $this->functions());

        self::assertMatchesRegularExpression('#<button[^>]* class="save-pill save-pill--card" data-helse="shopping-list-pill" data-product-code="SOAP287859"[^>]* aria-pressed="false" aria-label="savedList\.addAria\[%name%=Lavender Soap\]" disabled="disabled">#', $html);
        self::assertStringContainsString('data-label-added="savedList.added"', $html);
        self::assertMatchesRegularExpression('#<span class="save-pill__label sr-only" data-save-label>savedList\.add</span>#', $html);
        self::assertStringNotContainsString('ibexa-store-add-to-shopping-list', $html, 'the stock script does not boot on the bare pill');
    }

    public function testTheBarePillShowsTheDefaultListMembershipWhenThePageHasIt(): void
    {
        $html = $this->render(self::ADD_TO_LIST, [
            'product_code' => 'SOAP287859',
            'is_simple' => true,
            'size' => 'page',
            'shopping_list_collection' => new CartValue(['shoppingLists' => [self::soapList()]]),
        ], $this->functions());

        self::assertStringContainsString('aria-pressed="true"', $html);
        self::assertMatchesRegularExpression('#<span class="save-pill__label" data-save-label>savedList\.added</span>#', $html);
    }

    public function testTheBarePillIsNotRenderedForAnonymousVisitors(): void
    {
        $html = $this->render(self::ADD_TO_LIST, ['product_code' => 'SOAP287859', 'is_simple' => true], $this->functions(['is_granted' => static fn (): bool => false]));

        self::assertSame('', trim($html));
    }

    public function testThePopupPillHasTheStockTogglerAndPopup(): void
    {
        $html = $this->render(self::ADD_TO_LIST, ['product_code' => 'SOAP287859', 'product_name' => 'Lavender Soap', 'can_view_shopping_list' => true, 'can_edit_shopping_list' => true], $this->functions());

        self::assertMatchesRegularExpression('#<div class="save-menu ibexa-sl-add-to-shopping-list ibexa-store-add-to-shopping-list ibexa-store-add-to-shopping-list--collapsed" data-helse="shopping-list-menu" data-product-code="SOAP287859" data-shopping-lists-related-entry-map="\[\]"#', $html);
        self::assertMatchesRegularExpression('#<button[^>]* class="save-pill save-pill--page ibexa-store-btn ibexa-store-btn--secondary ibexa-store-add-to-shopping-list__toggler-btn" aria-pressed="false"[^>]* aria-haspopup="true" aria-expanded="false">#', $html);
        self::assertStringContainsString('ibexa-store-add-to-shopping-list__toggler-btn-label', $html);
        self::assertStringContainsString('<div class="save-menu__popup ibexa-store-add-to-shopping-list__popup">', $html);
        self::assertStringContainsString('ibexa-sl-shopping-lists-list ibexa-store-shopping-lists-list ibexa-sl-add-to-shopping-list__shopping-lists-list', $html);
        // Without the page's limit the script still gets a number, and creating a list is refused with a message.
        self::assertStringContainsString('data-shopping-list-limit="0"', $html);
        self::assertStringNotContainsString('data-can-create-shopping-list="', $html);
        self::assertStringContainsString('data-can-create-shopping-list-error-message="shoppingList.noCreatePermission"', $html);
    }

    public function testTheListItemTemplateKeepsTheTokensTheScriptReplaces(): void
    {
        $html = $this->render(self::ADD_TO_LIST, ['product_code' => 'SOAP287859', 'is_simple' => true, 'show_lists' => true], $this->functions());

        preg_match('#data-list-item-template="([^"]*)"#', $html, $match);
        self::assertNotEmpty($match);
        $template = html_entity_decode($match[1]);
        self::assertStringContainsString('data-list-item-identifier="{{ identifier }}"', $template);
        self::assertStringContainsString('value="{{ identifier }}"', $template);
        self::assertMatchesRegularExpression('#<label class="[^"]*ibexa-sl-shopping-lists-list__label">\{\{ name \}\}</label>#', $template);
        self::assertStringContainsString('data-wishlist-name="shoppingList.defaultName"', $html);
        self::assertStringContainsString('data-default-badge-text="shoppingList.defaultBadge"', $html);
        self::assertStringContainsString('data-initial-items="[]"', $html);
    }

    public function testTheDeleteModalHasItsQuestionAndButtons(): void
    {
        $html = $this->render(self::VIEWS . 'component/modals/delete_shopping_list_confirmation_modal.html.twig');

        self::assertStringContainsString('shoppingList.deleteTitle', $html);
        self::assertStringContainsString('shoppingList.deleteQuestion', $html);
        self::assertMatchesRegularExpression('#ibexa-store-delete-shopping-list-confirmation-modal__confirm-btn">\s*shoppingList\.delete#', $html);
        self::assertMatchesRegularExpression('#ibexa-store-delete-shopping-list-confirmation-modal__cancel-btn">\s*shoppingList\.cancel#', $html);
    }
}
