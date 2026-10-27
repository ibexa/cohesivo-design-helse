<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\FakeContent;
use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;
use Knp\Menu\ItemInterface;
use Knp\Menu\Matcher\Matcher;
use Knp\Menu\Matcher\Voter\VoterInterface;
use Knp\Menu\MenuFactory;
use Symfony\Bridge\Twig\Extension\FormExtension;
use Symfony\Bridge\Twig\Form\TwigRendererEngine;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormRenderer;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\FormView;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Contracts\Translation\TranslatorTrait;
use Twig\Environment;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;
use Twig\TwigFilter;

/**
 * The customer portal frame: `customer_portal/layout` (the bridge that puts stock portal pages in the Helse chrome),
 * `layout_with_menu` (the portal menu beside the page), `menu` (the KnpMenu template of `customer_portal.menu.main`),
 * `edit_layout` (a form card on the menu frame) and the header's account link on the portal.
 */
final class PortalChromeTest extends TemplateTestCase
{
    private const string LAYOUT = '@ibexadesign/customer_portal/layout.html.twig';
    private const string WITH_MENU = '@ibexadesign/customer_portal/layout_with_menu.html.twig';
    private const string MENU = '@ibexadesign/customer_portal/menu.html.twig';
    private const string EDIT = '@ibexadesign/customer_portal/edit_layout.html.twig';
    private const string ACTIONS = '@ibexadesign/layout/header_actions.html.twig';
    private const string HEADER = '@ibexadesign/layout/header.html.twig';
    private const string CUSTOMER_CENTER = 'ibexa.corporate_account.customer_portal.customer_center';

    protected function configureTwig(Environment $twig): void
    {
        $loader = $twig->getLoader();
        self::assertInstanceOf(ChainLoader::class, $loader);
        $loader->addLoader(new FilesystemLoader(dirname(__DIR__, 3) . '/vendor/symfony/twig-bridge/Resources/views/Form'));
        $twig->addExtension(new FormExtension());
        // Compiled into the storefront form theme's price filter, which no edit page renders.
        $twig->addFilter(new TwigFilter('currency_symbol', static fn (string $currency): string => $currency));
        $engine = new TwigRendererEngine(['form_div_layout.html.twig'], $twig);
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([FormRenderer::class => static fn (): FormRenderer => new FormRenderer($engine)]));
    }

    /**
     * @param list<string> $buttons SubmitType children, as the stock edit forms have (`update`, `cancel`)
     */
    private static function form(array $buttons = []): FormView
    {
        $builder = Forms::createFormFactoryBuilder()->getFormFactory()->createNamedBuilder('probe', FormType::class, null, ['action' => '/save']);
        $builder->add('name', TextType::class, ['label' => 'Name']);
        $builder->add('token', HiddenType::class, ['data' => 'csrf']);
        foreach ($buttons as $button) {
            $builder->add($button, SubmitType::class);
        }

        return $builder->getForm()->createView();
    }

    /**
     * Translates corporate-account's menu keys in `ibexa_menu` to `[ibexa_menu]key`, so a test sees the domain a label was
     * translated in; any other id comes back as is (a portal page's content name has no translation).
     */
    protected function translator(): TranslatorInterface
    {
        return new class() implements TranslatorInterface {
            use TranslatorTrait {
                trans as private identity;
            }

            public function trans(?string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
            {
                return $domain === 'ibexa_menu' && str_starts_with((string)$id, 'customer_portal__') ? '[ibexa_menu]' . $id : $this->identity($id, $parameters, $domain, $locale);
            }
        };
    }

    /**
     * The corporate-account menu as DynamicCustomerPortalMenuBuilder builds it for a member: the portal's own pages,
     * then the groups. Labels are translation keys in `ibexa_menu` (the admin-ui item factory's default domain).
     */
    private static function menu(): ItemInterface
    {
        $factory = new MenuFactory();
        $root = $factory->createItem('root');
        $extras = ['extras' => ['translation_domain' => 'ibexa_menu']];
        $root->addChild('407', ['uri' => '/corporate/home', 'label' => 'Home'] + $extras);
        $orders = $root->addChild('customer_portal__order_management', ['label' => 'customer_portal__order_management'] + $extras);
        $orders->addChild('pending', ['uri' => '/corporate/customer-portal/pending-orders', 'label' => 'customer_portal__order_management__pending_orders'] + $extras);
        $orders->addChild('past', ['uri' => '/corporate/customer-portal/past-orders', 'label' => 'customer_portal__order_management__past_orders'] + $extras);
        $organization = $root->addChild('customer_portal__organization', ['label' => 'customer_portal__organization'] + $extras);
        $organization->addChild('members', ['uri' => '/corporate/customer-portal/members', 'label' => 'customer_portal__organization__members'] + $extras);
        $hidden = $organization->addChild('hidden', ['uri' => '/hidden', 'label' => 'hidden'] + $extras);
        $hidden->setDisplay(false);

        return $root;
    }

    private static function matcher(string $currentUri): Matcher
    {
        return new Matcher([new class($currentUri) implements VoterInterface {
            public function __construct(private readonly string $uri)
            {
            }

            public function matchItem(ItemInterface $item): ?bool
            {
                return $item->getUri() === $this->uri ? true : null;
            }
        }]);
    }

    private function menuHtml(string $currentUri = '/corporate/customer-portal/members'): string
    {
        return $this->render(self::MENU, ['item' => self::menu(), 'options' => ['depth' => 2], 'matcher' => self::matcher($currentUri)]);
    }

    /**
     * @param array<string, callable> $functions
     *
     * @return array<string, callable>
     */
    private static function portal(array $functions = [], bool $signedIn = true): array
    {
        return $functions + [
            'helse_is_portal' => static fn (): bool => true,
            'is_granted' => static fn (): bool => $signedIn,
            'ibexa_render_content' => static fn (): string => '',
            'knp_menu_get' => static fn (string $name, array $path = [], array $options = []): object => (object)['name' => $name],
            'knp_menu_render' => static fn (object $menu, array $options = []): string => sprintf('<ul data-menu="%s" data-template="%s"></ul>', $menu->name, $options['template'] ?? ''),
        ];
    }

    // Menu

    public function testTheMenuListsThePagesAndTheGroupsWithTheirLinks(): void
    {
        $html = $this->menuHtml();

        self::assertMatchesRegularExpression('#<a href="/corporate/home" class="portal-menu__link">\s*Home\s*</a>#', $html);
        self::assertMatchesRegularExpression('#<span class="portal-menu__group-title">\s*\[ibexa_menu\]customer_portal__order_management\s*</span>#', $html);
        self::assertMatchesRegularExpression('#href="/corporate/customer-portal/pending-orders"[^>]*>\s*\[ibexa_menu\]customer_portal__order_management__pending_orders\s*<#', $html);
        self::assertSame(4, substr_count($html, 'class="portal-menu__link'));
        self::assertStringNotContainsString('/hidden', $html);
    }

    public function testTheCurrentItemIsMarked(): void
    {
        $html = $this->menuHtml();

        self::assertMatchesRegularExpression('#<a href="/corporate/customer-portal/members" class="portal-menu__link portal-menu__link--current" aria-current="page">#', $html);
        self::assertSame(1, substr_count($html, 'aria-current'));
    }

    public function testLabelsAreTheMenusOwnTranslations(): void
    {
        $html = $this->menuHtml();

        // Translated in the item's domain (`ibexa_menu`, where corporate-account's labels live), never in Helse's.
        self::assertStringContainsString('[ibexa_menu]customer_portal__organization__members', $html);
        self::assertStringNotContainsString('>customer_portal__organization__members', $html);
    }

    // Frame

    public function testLayoutWithMenuRendersTheMainMenuBesideThePage(): void
    {
        $html = $this->render('page.html.twig', [], self::portal(), ['page.html.twig' => <<<'TWIG'
            {% extends '@ibexadesign/customer_portal/layout_with_menu.html.twig' %}
            {% block portal_title %}Members{% endblock %}
            {% block portal_actions %}<a href="/invite">Invite</a>{% endblock %}
            {% block portal_content %}<p class="probe">members table</p>{% endblock %}
            TWIG]);

        self::assertMatchesRegularExpression('#<nav class="portal__menu" aria-label="portal.menu">\s*<ul data-menu="customer_portal.menu.main" data-template="@ibexadesign/customer_portal/menu.html.twig"></ul>#', $html);
        self::assertMatchesRegularExpression('#<h1 class="portal__title">Members</h1>#', $html);
        self::assertMatchesRegularExpression('#<div class="portal__actions">\s*<a href="/invite">Invite</a>#', $html);
        self::assertMatchesRegularExpression('#<main id="main"[^>]*>.*portal__menu.*<p class="probe">members table</p>.*</main>#s', $html);
        self::assertMatchesRegularExpression('#<title>Members · #', $html);
    }

    public function testWithoutActionsThereIsNoActionsRow(): void
    {
        $html = $this->render('page.html.twig', [], self::portal(), ['page.html.twig' => "{% extends '@ibexadesign/customer_portal/layout_with_menu.html.twig' %}{% block portal_title %}T{% endblock %}"]);

        self::assertStringNotContainsString('portal__actions', $html);
    }

    public function testTheDefaultContentIsTheContentViewAsStock(): void
    {
        $content = (object)['name' => 'Price list', 'id' => 5];
        $html = $this->render(self::WITH_MENU, ['content' => $content], self::portal([
            'ibexa_render_content' => static fn (object $content): string => '<div class="probe-embed">' . $content->name . '</div>',
        ]));

        self::assertStringContainsString('<div class="probe-embed">Price list</div>', $html);
        self::assertMatchesRegularExpression('#<h1 class="portal__title">Price list</h1>#', $html);
    }

    public function testTheTitleIsEscapedOnce(): void
    {
        $html = $this->render('page.html.twig', ['name' => 'Terms & <conditions>'], self::portal(), ['page.html.twig' => "{% extends '@ibexadesign/customer_portal/layout_with_menu.html.twig' %}{% block portal_title %}\n    {{ name }}\n{% endblock %}"]);

        self::assertStringContainsString('<h1 class="portal__title">Terms &amp; &lt;conditions&gt;</h1>', $html);
        self::assertStringContainsString('<title>Terms &amp; &lt;conditions&gt; · ', $html);
    }

    public function testAStockPageWithItsOwnTitleGetsNoSecondH1(): void
    {
        // corporate-account's full/landing_page: the content's page, with the stock page title in `header`.
        $html = $this->render('page.html.twig', ['content' => (object)['name' => 'Home', 'id' => 5]], self::portal(), ['page.html.twig' => <<<'TWIG'
            {% extends '@ibexadesign/customer_portal/layout_with_menu.html.twig' %}
            {% block header %}<h1 class="probe-title">Home</h1>{% endblock %}
            {% block content %}<div class="probe-page"></div>{% endblock %}
            TWIG]);

        self::assertSame(1, substr_count($html, '<h1'));
        self::assertStringNotContainsString('portal__title', $html);
    }

    public function testAStockPageFillingTheStockBlocksRendersInTheHelseChrome(): void
    {
        $encore = [];
        $spy = static function (string $entry) use (&$encore): string {
            $encore[] = $entry;

            return '';
        };
        // corporate-account's my_profile, reduced: it fills the stock blocks and calls parent() where stock pages do.
        $page = <<<'TWIG'
            {% extends '@ibexadesign/customer_portal/layout_with_menu.html.twig' %}
            {% block body_class %}{{ parent() }} probe-body{% endblock %}
            {% block title %}My profile{% endblock %}
            {% block breadcrumbs %}<ol class="probe-crumbs"><li>My profile</li></ol>{% endblock %}
            {% block context_menu %}<div class="probe-context"></div>{% endblock %}
            {% block header %}<h1 class="probe-title">My profile</h1>{% endblock %}
            {% block content %}<div class="ibexa-ca-my-profile">profile</div>{% endblock %}
            {% block javascripts %}{{ parent() }}{{ encore_entry_script_tags('ibexa-admin-ui-change-user-password-js', null, 'ibexa') }}{{ encore_entry_script_tags('ibexa-admin-ui-edit-base-js', null, 'ibexa') }}{% endblock %}
            {% block stylesheets %}{{ parent() }}{{ encore_entry_link_tags('ibexa-customer-portal-css', null, 'ibexa') }}{{ encore_entry_link_tags('ibexa-corporate-account-css', null, 'ibexa') }}{% endblock %}
            TWIG;
        $html = $this->render('page.html.twig', [], self::portal(['encore_entry_link_tags' => $spy, 'encore_entry_script_tags' => $spy]), ['page.html.twig' => $page]);

        // Helse chrome: header, menu, footer; the stock blocks inside <main>, in stock order.
        self::assertMatchesRegularExpression('#<header[^>]*class="[^"]*site-header#', $html);
        self::assertMatchesRegularExpression('#<main id="main".*class="probe-crumbs".*class="probe-context".*class="probe-title".*class="ibexa-ca-my-profile".*</main>#s', $html);
        self::assertStringContainsString('data-menu="customer_portal.menu.main"', $html);
        self::assertMatchesRegularExpression('#<footer#', $html);
        self::assertSame(1, substr_count($html, 'probe-crumbs'), 'the breadcrumbs render once');
        self::assertMatchesRegularExpression('#<title>My profile · #', $html);
        // body_class is declared for parent() calls but printed nowhere (no stock CSS styles it).
        self::assertStringNotContainsString('probe-body', $html);

        // Only Helse's own entries: the stock layout's portal and admin-ui entries (parent()) and the page's own banned ones
        // (`ibexa-customer-portal-css` here; contact adds `ibexa-corporate-account-css`, registration
        // `ibexa-admin-ui-edit-base-js`, change password `ibexa-admin-ui-change-user-password-js`) are all swallowed.
        self::assertSame(['helse-styles', 'helse-js'], $encore);
    }

    /**
     * Helse's own frame requests no admin-ui or portal stock entry: the bridge prints neither `javascripts` nor
     * `stylesheets`, so a page's only entries are Helse's.
     */
    public function testTheFrameRequestsNoAdminUiOrPortalCssEntry(): void
    {
        foreach ([self::LAYOUT, self::WITH_MENU, self::EDIT] as $template) {
            $encore = [];
            $spy = static function (string $entry) use (&$encore): string {
                $encore[] = $entry;

                return '';
            };
            $this->render($template, ['form' => self::form(), 'title' => 'Edit', 'close_href' => '/back'], self::portal([
                'encore_entry_link_tags' => $spy,
                'encore_entry_script_tags' => $spy,
            ]));

            foreach ($encore as $entry) {
                self::assertDoesNotMatchRegularExpression('/^ibexa-admin-ui-|^ibexa-customer-portal-css$|^ibexa-corporate-account-css$/', $entry, $template);
            }
            self::assertSame(['helse-styles', 'helse-js'], $encore, $template);
        }
    }

    public function testAStockPageOnTheBareLayoutRendersInTheHelseChromeWithoutTheMenu(): void
    {
        $html = $this->render('page.html.twig', [], self::portal(), ['page.html.twig' => "{% extends '@ibexadesign/customer_portal/layout.html.twig' %}{% block header %}<h1>Apply</h1>{% endblock %}{% block content %}<form class=\"probe\"></form>{% endblock %}"]);

        self::assertMatchesRegularExpression('#<main id="main".*<h1>Apply</h1>.*<form class="probe"></form>.*</main>#s', $html);
        self::assertStringNotContainsString('portal__menu', $html);
    }

    /**
     * The corporate group's catch-all `embed.non_portal_page` names `%ibexa.default_view_templates.content.embed%`
     * (`default/content/embed`): Helse answers it with its generic embed card, as on the site.
     */
    public function testTheDefaultContentEmbedIsTheHelseEmbedCard(): void
    {
        $content = FakeContent::create('event', ['image' => ['type' => 'ibexa_image', 'value' => (object)['id' => 'img']]], ['name' => 'Price list', 'id' => 7, 'locationId' => 42]);
        $context = ['content' => $content, 'location' => (object)['id' => 42]];

        $html = $this->render('@ibexadesign/default/content/embed.html.twig', $context);

        self::assertStringContainsString('<div class="embed not-prose">', $html);
        self::assertStringContainsString('card--wide', $html);
        self::assertStringContainsString('href="/location/42"', $html);
        self::assertSame($this->render('@ibexadesign/embed/default.html.twig', $context), $html);
    }

    // Edit layout

    public function testTheEditLayoutIsAFormCardWithSubmitAndCancel(): void
    {
        $html = $this->render(self::EDIT, ['form' => self::form(), 'title' => 'Edit address', 'close_href' => '/corporate/customer-portal/address-book'], self::portal());

        self::assertMatchesRegularExpression('#<h1 class="portal__title">Edit address</h1>#', $html);
        self::assertMatchesRegularExpression('#<title>Edit address · #', $html);
        self::assertStringContainsString('data-menu="customer_portal.menu.main"', $html);
        self::assertMatchesRegularExpression('#<div class="portal-card portal-edit">\s*<form name="probe" method="post" action="/save"[^>]*>.*name="probe\[name\]".*name="probe\[token\]".*</form>#s', $html);
        self::assertMatchesRegularExpression('#<button type="submit" class="btn btn--primary">portal.save</button>#', $html);
        self::assertMatchesRegularExpression('#<a href="/corporate/customer-portal/address-book" class="btn btn--ghost">portal.cancel</a>#', $html);
    }

    /** The edit card: from its opening tag to the end of the form. */
    private static function card(string $html): string
    {
        self::assertSame(1, preg_match('#<div class="portal-card portal-edit">.*?</form>#s', $html, $match));

        return $match[0];
    }

    /**
     * The stock controllers save only when one of the form's own buttons was clicked (`getClickedButton()`), and go back
     * through the `cancel` one: Save is the stock button, Cancel a link, and the stock cancel button is not drawn.
     */
    public function testSaveIsTheFormsOwnButtonAndTheStockCancelIsNotDrawn(): void
    {
        $html = $this->render(self::EDIT, ['form' => self::form(['cancel', 'update']), 'title' => 'Edit', 'close_href' => '/back'], self::portal());

        self::assertMatchesRegularExpression('#<button type="submit" id="probe_update" name="probe\[update\]" class="btn btn--primary[^"]*">portal.save</button>#', $html);
        self::assertStringNotContainsString('probe[cancel]', $html);
        self::assertSame(1, substr_count(self::card($html), '<button'));
        self::assertMatchesRegularExpression('#<a href="/back" class="btn btn--ghost">portal.cancel</a>#', $html);
    }

    public function testAPageNamesTheSaveButtonWhenTheFormHasSeveral(): void
    {
        $html = $this->render(self::EDIT, ['form' => self::form(['saveDraft', 'publish', 'cancel']), 'title' => 'Edit', 'close_href' => '/back', 'submit_name' => 'publish'], self::portal());

        self::assertMatchesRegularExpression('#name="probe\[publish\]"[^>]*>portal.save</button>#', $html);
        self::assertStringNotContainsString('probe[saveDraft]', $html);
        self::assertSame(1, substr_count(self::card($html), '<button'));
    }

    public function testAnEditPageCanReplaceTheFieldsAndTheButtons(): void
    {
        $html = $this->render('page.html.twig', ['form' => self::form(), 'title' => 'Edit', 'close_href' => '/back'], self::portal(), ['page.html.twig' => <<<'TWIG'
            {% extends '@ibexadesign/customer_portal/edit_layout.html.twig' %}
            {% block edit_fields %}{{ form_row(form.name, {label: 'Probe label'}) }}{% endblock %}
            {% block edit_buttons %}<button type="submit" class="probe-submit">Go</button>{% endblock %}
            TWIG]);

        self::assertStringContainsString('Probe label', $html);
        self::assertStringContainsString('class="probe-submit"', $html);
        self::assertStringNotContainsString('portal.save', $html);
        self::assertStringContainsString('name="probe[token]"', $html, 'form_end renders the rest');
    }

    public function testTheEditLayoutUsesTheHelseContentFormTheme(): void
    {
        $source = (string)file_get_contents(dirname(__DIR__, 3) . '/src/bundle/Resources/views/themes/helse/customer_portal/edit_layout.html.twig');

        self::assertMatchesRegularExpression("#\\{%\\s*form_theme form '@ibexadesign/form/content_form_fields.html.twig'\\s*%\\}#", $source);
    }

    // Header

    /**
     * The helse theme's own partial: the test loader serves helse_commerce first, as an install with the storefront does.
     *
     * @param array<string, callable> $functions
     */
    private function helsePartial(string $partial, array $functions): string
    {
        $source = (string)file_get_contents(dirname(__DIR__, 3) . '/src/bundle/Resources/views/themes/helse/layout/' . $partial);

        return $this->render('partial.html.twig', [], $functions, ['partial.html.twig' => $source]);
    }

    public function testOnThePortalASignedInMemberGoesToTheCustomerCenter(): void
    {
        $storefront = ['helse_has_storefront' => static fn (): bool => true, 'helse_has_wishlist' => static fn (): bool => true];
        $pages = [
            'helse header' => $this->helsePartial('header_actions.html.twig', self::portal()),
            'helse mobile' => $this->helsePartial('mobile_nav_actions.html.twig', self::portal()),
            'helse_commerce' => $this->render(self::HEADER, [], self::portal($storefront)),
        ];

        $header = '#<a href="' . preg_quote(self::CUSTOMER_CENTER) . '\?" class="icon-button header-actions__account" aria-label="portal.customerCenter">#';
        $mobile = '#<a href="' . preg_quote(self::CUSTOMER_CENTER) . '\?" class="mobile-nav__link mobile-nav__account" data-helse="mobile-nav-account">.*?<span>portal.customerCenter</span>#s';
        self::assertMatchesRegularExpression($header, $pages['helse header']);
        self::assertMatchesRegularExpression($mobile, $pages['helse mobile']);
        self::assertMatchesRegularExpression($header, $pages['helse_commerce']);
        self::assertMatchesRegularExpression($mobile, $pages['helse_commerce']);
        self::assertStringNotContainsString('ibexa.storefront.order.list', $pages['helse_commerce']);
    }

    public function testOnThePortalAVisitorIsOfferedTheLogin(): void
    {
        $storefront = ['helse_has_storefront' => static fn (): bool => true, 'helse_has_wishlist' => static fn (): bool => true];
        $html = $this->helsePartial('header_actions.html.twig', self::portal([], false))
            . $this->helsePartial('mobile_nav_actions.html.twig', self::portal([], false))
            . $this->render(self::HEADER, [], self::portal($storefront, false));

        self::assertSame(2, preg_match_all('#<a href="login\?" class="icon-button header-actions__account" aria-label="account.signIn">#', $html));
        self::assertSame(2, preg_match_all('#<a href="login\?" class="mobile-nav__link mobile-nav__account" data-helse="mobile-nav-account">#', $html));
        self::assertStringNotContainsString(self::CUSTOMER_CENTER, $html);
    }

    public function testOffThePortalTheHelsePartialsHaveNoAccountLink(): void
    {
        $functions = ['is_granted' => static fn (): bool => true];

        self::assertStringNotContainsString('header-actions__account', $this->helsePartial('header_actions.html.twig', $functions));
        self::assertSame('', trim($this->helsePartial('mobile_nav_actions.html.twig', $functions)));
    }

    public function testOffThePortalTheStorefrontAccountLinkIsUnchanged(): void
    {
        $html = $this->render(self::ACTIONS, [], ['helse_has_storefront' => static fn (): bool => true, 'is_granted' => static fn (): bool => true]);

        self::assertStringContainsString('href="ibexa.storefront.order.list?"', $html);
        self::assertStringNotContainsString(self::CUSTOMER_CENTER, $html);
    }
}
