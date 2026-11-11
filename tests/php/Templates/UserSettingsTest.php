<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\DesignHelse\Twig\HelseExtension;
use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;
use Symfony\Bridge\Twig\Extension\FormExtension;
use Symfony\Bridge\Twig\Form\TwigRendererEngine;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormRenderer;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\FormView;
use Twig\Environment;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;
use Twig\TwigFilter;

/**
 * The user settings list and update pages of `en` (the auth-style card) and of the storefront siteaccess (the account
 * layout), both built on the same body partials (which the portal variants of Task 9 reuse).
 */
final class UserSettingsTest extends TemplateTestCase
{
    private const string LIST = '@ibexadesign/user/settings/list.html.twig';
    private const string UPDATE = '@ibexadesign/user/settings/update.html.twig';
    private const string SITE_LIST = '@ibexadesign/storefront/user_settings_list.html.twig';
    private const string SITE_UPDATE = '@ibexadesign/storefront/user_settings_update.html.twig';
    private const string PORTAL_LIST = '@ibexadesign/customer_portal/account/settings/list.html.twig';
    private const string PORTAL_UPDATE = '@ibexadesign/customer_portal/account/settings/update.html.twig';

    protected function configureTwig(Environment $twig): void
    {
        $loader = $twig->getLoader();
        self::assertInstanceOf(ChainLoader::class, $loader);
        $loader->addLoader(new FilesystemLoader(dirname(__DIR__, 3) . '/vendor/symfony/twig-bridge/Resources/views/Form'));
        $twig->addExtension(new FormExtension());
        $twig->addFilter(new TwigFilter('desc', static fn (string $text): string => $text));
        $engine = new TwigRendererEngine(['form_div_layout.html.twig'], $twig);
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([FormRenderer::class => static fn (): FormRenderer => new FormRenderer($engine)]));
    }

    /**
     * @param array<string, mixed> $context
     */
    private function page(string $template, array $context = []): string
    {
        return $this->render($template, $context, [
            'csrf_token' => static fn (): string => 'csrf',
            'helse_setting_value' => static fn (?object $definition, string $value): ?string => (new HelseExtension(false, false))->settingValue($definition, $value),
            // layout_with_menu (the portal variants) renders the content's view when a page has content: these have none.
            'ibexa_render_content' => static fn (): string => '',
            'knp_menu_get' => static fn (): string => 'menu',
            'knp_menu_render' => static fn (): string => '<ul class="menu-stub"></ul>',
        ]);
    }

    private static function setting(string $identifier, string $name, string $value, string $description = ''): \stdClass
    {
        return (object) ['identifier' => $identifier, 'name' => $name, 'description' => $description, 'value' => $value];
    }

    /**
     * @return array<string, mixed>
     */
    private static function listContext(bool $canChangePassword = true, int $groups = 2): array
    {
        $all = [
            (object) ['identifier' => 'location', 'name' => 'Location group', 'description' => 'Where you are.', 'settings' => [
                self::setting('timezone', 'Time zone', 'Europe/Warsaw'),
            ]],
            (object) ['identifier' => 'language', 'name' => 'Language group', 'description' => '', 'settings' => [
                self::setting('language', 'Language', 'pl'),
                self::setting('character_counter', 'Character counter', 'enabled'),
            ]],
        ];
        $definition = new class() {
            public function getDisplayValue(string $value): string
            {
                return 'shown:' . $value;
            }
        };

        return [
            'grouped_settings' => array_slice($all, 0, $groups),
            'value_definitions' => ['timezone' => $definition, 'language' => $definition, 'character_counter' => $definition],
            'can_change_password' => $canChangePassword,
        ];
    }

    private static function form(): FormView
    {
        $builder = Forms::createFormFactoryBuilder()->getFormFactory()->createNamedBuilder('user_setting_update', FormType::class);
        $builder->add('identifier', HiddenType::class);
        foreach (['timezone', 'language'] as $identifier) {
            $sub = $builder->create($identifier, FormType::class);
            $sub->add('value', ChoiceType::class, ['choices' => ['A' => 'a', 'B' => 'b'], 'label' => 'forms.stock.label']);
            $builder->add($sub);
        }
        $builder->add('update', SubmitType::class);

        return $builder->getForm()->createView();
    }

    /**
     * @return array<string, mixed>
     */
    private static function updateContext(): array
    {
        return [
            'form' => self::form(),
            'title' => 'Regional',
            'user_setting_group' => (object) ['identifier' => 'location', 'name' => 'Regional', 'description' => '', 'settings' => [
                self::setting('timezone', 'Time zone', 'Europe/Warsaw'),
                self::setting('language', 'Language', 'pl'),
            ]],
        ];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function listPages(): iterable
    {
        yield 'en' => [self::LIST];
        yield 'site' => [self::SITE_LIST];
        yield 'portal' => [self::PORTAL_LIST];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function updatePages(): iterable
    {
        yield 'en' => [self::UPDATE];
        yield 'site' => [self::SITE_UPDATE];
        yield 'portal' => [self::PORTAL_UPDATE];
    }

    /**
     * @dataProvider listPages
     */
    public function testTwoGroupsAreTwoSectionsWithEditLinks(string $template): void
    {
        $html = $this->page($template, self::listContext());

        self::assertSame(2, substr_count($html, 'class="settings-group"'));
        self::assertStringContainsString('Location group', $html);
        self::assertStringContainsString('Language group', $html);
        self::assertStringContainsString('Where you are.', $html);
        self::assertMatchesRegularExpression('#<a[^>]*href="ibexa\.user_settings\.update\?identifier=location"#', $html);
        self::assertMatchesRegularExpression('#<a[^>]*href="ibexa\.user_settings\.update\?identifier=language"#', $html);
        self::assertSame(3, substr_count($html, '<dt'));
        self::assertStringContainsString('Time zone', $html);
        self::assertStringContainsString('shown:Europe/Warsaw', $html);
        self::assertStringContainsString('shown:pl', $html);
        self::assertStringContainsString('settings.edit', $html);
    }

    /**
     * @dataProvider listPages
     */
    public function testASettingTheUserMayNotReadShowsADashInsteadOfFailing(string $template): void
    {
        $context = self::listContext();
        $context['value_definitions']['timezone'] = new class() {
            public function getDisplayValue(string $value): string
            {
                throw new \Ibexa\Core\Base\Exceptions\UnauthorizedException('content', 'read', ['locationId' => 70]);
            }
        };
        unset($context['value_definitions']['character_counter']);

        $html = $this->page($template, $context);

        self::assertStringContainsString('<dd class="settings-list__value">-</dd>', $html);
        self::assertStringContainsString('shown:pl', $html);
        self::assertSame(2, substr_count($html, '<dd class="settings-list__value">-</dd>'));
    }

    /**
     * @dataProvider listPages
     */
    public function testTheChangePasswordLinkFollowsTheRight(string $template): void
    {
        $with = $this->page($template, self::listContext(true));
        $without = $this->page($template, self::listContext(false));

        self::assertMatchesRegularExpression('#<a[^>]*href="ibexa\.user_profile\.change_password\?"#', $with);
        self::assertStringNotContainsString('ibexa.user_profile.change_password', $without);
    }

    /**
     * @dataProvider listPages
     */
    public function testNoGroupsStillRenders(string $template): void
    {
        $html = $this->page($template, self::listContext(false, 0));

        self::assertStringNotContainsString('settings-group"', $html);
        self::assertStringContainsString('settings.empty', $html);
    }

    /**
     * @dataProvider updatePages
     */
    public function testTheUpdatePageRendersTheValueFieldsOnceAndTheSubmit(string $template): void
    {
        $html = $this->page($template, self::updateContext());

        foreach (['user_setting_update[timezone][value]', 'user_setting_update[language][value]', 'user_setting_update[update]', 'user_setting_update[identifier]'] as $name) {
            self::assertSame(1, substr_count($html, 'name="' . $name . '"'), $name);
        }
        self::assertMatchesRegularExpression('#<form[^>]*method="post"#', $html);
        self::assertStringContainsString('Regional', $html);
        self::assertStringContainsString('Time zone', $html);
        self::assertStringContainsString('settings.save', $html);
        self::assertMatchesRegularExpression('#<a[^>]*href="ibexa\.user_settings\.list\?"#', $html);
        // The stock label of the `forms` domain is never shown; the setting's own name is.
        self::assertStringNotContainsString('forms.stock.label', $html);
        self::assertStringNotContainsString('ibexa-btn', $html);
    }

    public function testTheUpdatePagesDoNotIncludeTheAdminTableHeader(): void
    {
        $source = '';
        foreach (['helse/user/settings/update.html.twig', 'helse/user/settings/update_body.html.twig', 'helse_commerce/storefront/user_settings_update.html.twig'] as $file) {
            $path = dirname(__DIR__, 3) . '/src/bundle/Resources/views/themes/' . $file;
            self::assertFileExists($path);
            $source .= (string) file_get_contents($path);
        }

        self::assertStringNotContainsString('table_header', $source);
    }

    public function testTheSiteVariantsSitInTheAccountLayoutAndEnInTheCard(): void
    {
        self::assertStringContainsString('menu-stub', $this->page(self::SITE_LIST, self::listContext()));
        self::assertStringContainsString('account-page', $this->page(self::SITE_UPDATE, self::updateContext()));
        $en = $this->page(self::LIST, self::listContext());
        self::assertStringContainsString('class="auth-card"', $en);
        self::assertStringNotContainsString('menu-stub', $en);
    }

    /**
     * The corporate siteaccess (`user_settings.templates.list` and the `user_settings_update_view` rule): the portal
     * frame, with the portal menu, the settings title as the h1 and the shared body in a card.
     */
    public function testThePortalVariantsSitInThePortalFrame(): void
    {
        $list = $this->page(self::PORTAL_LIST, self::listContext());
        self::assertStringContainsString('class="portal__menu"', $list);
        self::assertMatchesRegularExpression('#<h1 class="portal__title">settings\.title</h1>#', $list);
        self::assertMatchesRegularExpression('#<div class="portal-card portal-card--narrow">\s*<div class="settings">#', $list);
        self::assertStringNotContainsString('auth-card', $list);

        $update = $this->page(self::PORTAL_UPDATE, self::updateContext());
        self::assertStringContainsString('class="portal__menu"', $update);
        self::assertMatchesRegularExpression('#<h1 class="portal__title">Regional</h1>#', $update);
        self::assertStringContainsString('<title>Regional · ', $update);
        self::assertStringContainsString('class="helse-form settings-form"', $update);
    }
}
