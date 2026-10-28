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
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormRenderer;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\FormView;
use Twig\Environment;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Forgot, reset and change password pages (en/site/portal variants), the forgot-password mail on Helse's mail base.
 * The forms are built with the stock field names (inventory A3).
 */
final class PasswordPagesTest extends TemplateTestCase
{
    private const string FORGOT = '@ibexadesign/user/forgot_password/index.html.twig';
    private const string WITH_LOGIN = '@ibexadesign/user/forgot_password/with_login.html.twig';
    private const string SUCCESS = '@ibexadesign/user/forgot_password/success.html.twig';
    private const string RESET = '@ibexadesign/user/reset_password/index.html.twig';
    private const string INVALID = '@ibexadesign/user/reset_password/invalid_link.html.twig';
    private const string RESET_DONE = '@ibexadesign/user/reset_password/success.html.twig';
    private const string CHANGE = '@ibexadesign/security/change_password.html.twig';
    private const string CHANGE_DONE = '@ibexadesign/security/change_password_success.html.twig';
    private const string SITE_CHANGE = '@ibexadesign/storefront/user/change_password.html.twig';
    private const string PORTAL = '@ibexadesign/customer_portal/account/';
    private const string MAIL = '@IbexaUser/forgot_password/mail/forgot_user_password.html.twig';

    private ?Environment $twig = null;

    protected function configureTwig(Environment $twig): void
    {
        $this->twig = $twig;
        $loader = $twig->getLoader();
        self::assertInstanceOf(ChainLoader::class, $loader);
        $loader->addLoader(new FilesystemLoader(dirname(__DIR__, 3) . '/vendor/symfony/twig-bridge/Resources/views/Form'));
        // The stock mail (a bundle template Helse cannot override) is rendered against the Helse base it extends.
        $user = new FilesystemLoader();
        $user->addPath(dirname(__DIR__, 3) . '/vendor/ibexa/user/src/bundle/Resources/views', 'IbexaUser');
        $loader->addLoader($user);
        $twig->addExtension(new FormExtension());
        // Ibexa's translation-extraction filter; it returns its subject.
        $twig->addFilter(new TwigFilter('desc', static fn (string $text): string => $text));
        $twig->addFilter(new TwigFilter('currency_symbol', static fn (string $currency): string => $currency));
        $twig->addGlobal('userForgotPasswordReasonMigration', 'migration');
        $engine = new TwigRendererEngine(['form_div_layout.html.twig'], $twig);
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([FormRenderer::class => static fn (): FormRenderer => new FormRenderer($engine)]));
    }

    private static function forgot(): FormView
    {
        $builder = Forms::createFormFactoryBuilder()->getFormFactory()->createNamedBuilder('user_password_forgot', FormType::class);
        $builder->add('email', EmailType::class);
        $builder->add('reset', SubmitType::class);
        $builder->add('_token', \Symfony\Component\Form\Extension\Core\Type\HiddenType::class, ['data' => 'csrf']);

        return $builder->getForm()->createView();
    }

    private static function withLogin(): FormView
    {
        $builder = Forms::createFormFactoryBuilder()->getFormFactory()->createNamedBuilder('user_password_forgot_with_login', FormType::class);
        $builder->add('login', TextType::class);
        $builder->add('reset', SubmitType::class);

        return $builder->getForm()->createView();
    }

    private static function reset(bool $mismatch = false): FormView
    {
        $builder = Forms::createFormFactoryBuilder()->getFormFactory()->createNamedBuilder('user_password_reset', FormType::class);
        $builder->add('new_password', RepeatedType::class, ['type' => PasswordType::class]);
        $builder->add('update', SubmitType::class);
        $form = $builder->getForm();
        if ($mismatch) {
            $form->get('new_password')->addError(new FormError('Passwords do not match.'));
        }

        return $form->createView();
    }

    private static function change(): FormView
    {
        $builder = Forms::createFormFactoryBuilder()->getFormFactory()->createNamedBuilder('user_password_change', FormType::class);
        $builder->add('oldPassword', PasswordType::class);
        $builder->add('newPassword', RepeatedType::class, ['type' => PasswordType::class]);
        $builder->add('change', SubmitType::class);

        return $builder->getForm()->createView();
    }

    /**
     * @param array<string, mixed> $context
     * @param array<string, callable> $functions
     */
    private function page(string $template, array $context = [], array $functions = []): string
    {
        return $this->render($template, $context, $functions + [
            'csrf_token' => static fn (): string => 'csrf',
            // layout_with_menu (the portal variants) renders the content's view when a page has content: these have none.
            'ibexa_render_content' => static fn (): string => '',
            'knp_menu_get' => static fn (): string => 'menu',
            'knp_menu_render' => static fn (): string => '<ul class="menu-stub"></ul>',
        ]);
    }

    /**
     * @return iterable<string, array{string, string, list<string>}>
     */
    public static function formPages(): iterable
    {
        yield 'forgot' => [self::FORGOT, 'forgot', ['user_password_forgot[email]', 'user_password_forgot[reset]']];
        yield 'forgot (portal)' => [self::PORTAL . 'forgot_password/index.html.twig', 'forgot', ['user_password_forgot[email]', 'user_password_forgot[reset]']];
        yield 'with login' => [self::WITH_LOGIN, 'login', ['user_password_forgot_with_login[login]', 'user_password_forgot_with_login[reset]']];
        yield 'with login (portal)' => [self::PORTAL . 'forgot_password/index_with_login.html.twig', 'login', ['user_password_forgot_with_login[login]', 'user_password_forgot_with_login[reset]']];
        yield 'reset' => [self::RESET, 'reset', ['user_password_reset[new_password][first]', 'user_password_reset[new_password][second]', 'user_password_reset[update]']];
        yield 'reset (portal)' => [self::PORTAL . 'reset_password/index.html.twig', 'reset', ['user_password_reset[new_password][first]', 'user_password_reset[new_password][second]', 'user_password_reset[update]']];
        yield 'change' => [self::CHANGE, 'change', ['user_password_change[oldPassword]', 'user_password_change[newPassword][first]', 'user_password_change[newPassword][second]', 'user_password_change[change]']];
        yield 'change (site)' => [self::SITE_CHANGE, 'change', ['user_password_change[oldPassword]', 'user_password_change[newPassword][first]', 'user_password_change[newPassword][second]', 'user_password_change[change]']];
        yield 'change (portal)' => [self::PORTAL . 'change_password/index.html.twig', 'change', ['user_password_change[oldPassword]', 'user_password_change[newPassword][first]', 'user_password_change[newPassword][second]', 'user_password_change[change]']];
    }

    /**
     * @return array<string, mixed>
     */
    private static function context(string $kind): array
    {
        return match ($kind) {
            'forgot' => ['form_forgot_user_password' => self::forgot(), 'reason' => null],
            'login' => ['form_forgot_user_password_with_login' => self::withLogin()],
            'reset' => ['form_reset_user_password' => self::reset()],
            'change' => ['form_change_user_password' => self::change()],
        };
    }

    /**
     * @dataProvider formPages
     *
     * @param list<string> $names
     */
    public function testEveryFormPageRendersTheStockFieldNames(string $template, string $kind, array $names): void
    {
        $html = $this->page($template, self::context($kind));

        foreach ($names as $name) {
            self::assertStringContainsString('name="' . $name . '"', $html, $name);
        }
        self::assertMatchesRegularExpression('#<form[^>]*method="post"#', $html);
        self::assertStringNotContainsString('ibexa-btn', str_replace('ibexa-ca-login__btn', '', $html));
        self::assertStringNotContainsString('form-group', $html);
    }

    /**
     * @dataProvider formPages
     *
     * @param list<string> $names
     */
    public function testThePasswordInputsHaveTheShowToggleAndAutocomplete(string $template, string $kind, array $names): void
    {
        $html = $this->page($template, self::context($kind));

        if (in_array($kind, ['reset', 'change'], true)) {
            self::assertStringContainsString('data-helse="password-toggle"', $html);
            self::assertStringContainsString('autocomplete="new-password"', $html);
        }
        if ($kind === 'change') {
            self::assertStringContainsString('autocomplete="current-password"', $html);
        }
        if ($kind === 'forgot') {
            self::assertStringContainsString('autocomplete="email"', $html);
        }
    }

    /**
     * @dataProvider formPages
     *
     * @param list<string> $names
     */
    public function testNoFieldIsRenderedTwice(string $template, string $kind, array $names): void
    {
        $html = $this->page($template, self::context($kind));

        foreach ($names as $name) {
            self::assertSame(1, substr_count($html, 'name="' . $name . '"'), $name);
        }
    }

    public function testTheMigrationReasonShowsTheNotice(): void
    {
        foreach ([self::FORGOT, self::PORTAL . 'forgot_password/index.html.twig'] as $template) {
            $with = $this->page($template, ['form_forgot_user_password' => self::forgot(), 'reason' => 'migration']);
            $without = $this->page($template, ['form_forgot_user_password' => self::forgot(), 'reason' => null]);

            self::assertStringContainsString('password.migrationNotice', $with, $template);
            self::assertStringNotContainsString('password.migrationNotice', $without, $template);
        }
    }

    public function testThePairMismatchErrorIsListed(): void
    {
        $html = $this->page(self::RESET, ['form_reset_user_password' => self::reset(true)]);

        self::assertMatchesRegularExpression('#role="alert"[^>]*>\s*Passwords do not match\.#', $html);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function successPages(): iterable
    {
        yield 'forgot success' => [self::SUCCESS];
        yield 'forgot success (portal)' => [self::PORTAL . 'forgot_password/confirmation_page.html.twig'];
        yield 'reset success' => [self::RESET_DONE];
        yield 'reset success (portal)' => [self::PORTAL . 'reset_password/confirmation_page.html.twig'];
        yield 'change success' => [self::CHANGE_DONE];
    }

    /**
     * @dataProvider successPages
     */
    public function testSuccessPagesLinkToTheSignIn(string $template): void
    {
        $html = $this->page($template);

        self::assertMatchesRegularExpression('#<a[^>]*href="login\?"[^>]*>\s*password\.backToLogin#', $html);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidPages(): iterable
    {
        yield 'invalid link' => [self::INVALID];
        yield 'invalid link (portal)' => [self::PORTAL . 'reset_password/invalid_link_page.html.twig'];
    }

    /**
     * @dataProvider invalidPages
     */
    public function testTheInvalidLinkPageOffersANewLink(string $template): void
    {
        $html = $this->page($template);

        self::assertStringContainsString('password.invalidLink.title', $html);
        self::assertMatchesRegularExpression('#<a[^>]*href="ibexa\.user\.forgot_password\?"#', $html);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function authPages(): iterable
    {
        yield 'forgot' => [self::FORGOT];
        yield 'success' => [self::SUCCESS];
        yield 'invalid' => [self::INVALID];
        yield 'change success' => [self::CHANGE_DONE];
    }

    /**
     * @dataProvider authPages
     */
    public function testAuthPagesAreNotIndexedAndHaveNoBreadcrumbs(string $template): void
    {
        $html = $this->page($template, ['form_forgot_user_password' => self::forgot(), 'reason' => null]);

        self::assertStringContainsString('<meta name="robots" content="noindex">', $html);
        self::assertStringContainsString('class="auth-card"', $html);
    }

    public function testTheSiteChangePageKeepsTheAccountMenu(): void
    {
        $html = $this->page(self::SITE_CHANGE, ['form_change_user_password' => self::change()]);

        self::assertStringContainsString('menu-stub', $html);
        self::assertStringContainsString('account-page', $html);
    }

    public function testThePortalChangePageSitsInThePortalFrame(): void
    {
        $html = $this->page(self::PORTAL . 'change_password/index.html.twig', ['form_change_user_password' => self::change()]);

        self::assertStringContainsString('class="portal__menu"', $html);
        self::assertMatchesRegularExpression('#<h1 class="portal__title">password\.change\.title</h1>#', $html);
        self::assertMatchesRegularExpression('#<div class="portal-card portal-edit">\s*<form#', $html);
        self::assertStringNotContainsString('auth-card', $html);
        // Cancel goes back to the profile, as the stock page's Cancel did.
        self::assertMatchesRegularExpression('#<a[^>]*href="ibexa\.corporate_account\.customer_portal\.my_profile\?"[^>]*>portal\.cancel</a>#', $html);
    }

    /**
     * The pages behind `security: false` have no token: app.user is null and is_granted throws.
     *
     * @dataProvider authPages
     */
    public function testPagesRenderWithoutATokenWhenIsGrantedThrows(string $template): void
    {
        $throwing = static fn (): never => throw new \LogicException('is_granted called without a token');
        $html = $this->page(
            $template,
            ['app' => (object)['user' => null, 'flashes' => [], 'request' => new class() {
                public string $locale = 'en';

                public string $baseUrl = '';

                public string $pathInfo = '/en/user/forgot-password';

                public string $uri = 'https://example.test/en/user/forgot-password';

                public function hasPreviousSession(): bool
                {
                    return false;
                }
            }], 'form_forgot_user_password' => self::forgot(), 'reason' => null],
            ['is_granted' => $throwing],
        );

        self::assertStringContainsString('auth-card', $html);
    }

    private function twig(): Environment
    {
        $this->render('mail-probe', [], [], ['mail-probe' => '']);

        return $this->twig ?? throw new \LogicException('no environment');
    }

    public function testTheStockMailRendersOnTheHelseMailBase(): void
    {
        $mail = $this->twig()->load(self::MAIL);
        $context = ['hash_key' => 'abc'];

        self::assertNotSame('', trim($mail->renderBlock('subject', $context)));
        self::assertSame('', trim($mail->renderBlock('from', $context)));
        $body = $mail->renderBlock('body', $context);
        self::assertStringContainsString('ibexa.user.reset_password?hashKey=abc', $body);
        self::assertStringContainsString('<a ', $body);
        self::assertStringContainsString('forgot_user_password.mail.message_footer', $body);
        self::assertStringContainsString('style="', $body);
        self::assertStringNotContainsString('<svg', $body);
    }

    /**
     * @dataProvider helseMails
     */
    public function testTheHelseMailsRenderTheResetLinkInHelseWords(string $template): void
    {
        $mail = $this->twig()->load($template);
        $context = ['hash_key' => 'abc'];

        self::assertSame('password.mail.subject', trim($mail->renderBlock('subject', $context)));
        self::assertSame('', trim($mail->renderBlock('from', $context)));
        $body = $mail->renderBlock('body', $context);
        self::assertStringContainsString('ibexa.user.reset_password?hashKey=abc', $body);
        foreach (['password.mail.greeting', 'password.mail.message', 'password.mail.button', 'password.mail.footer'] as $key) {
            self::assertStringContainsString($key, $body, $key);
        }
        self::assertStringNotContainsString('forgot_user_password.mail', $body, 'no stock wording');
    }

    /** @return iterable<string, array{string}> */
    public static function helseMails(): iterable
    {
        yield 'site (user_forgot_password.templates.mail, default scope)' => ['@ibexadesign/user/forgot_password/mail.html.twig'];
        yield 'portal (corporate group)' => [self::PORTAL . 'forgot_password/mail.html.twig'];
    }

    public function testTheMailBaseDeclaresEveryAdminBlock(): void
    {
        $base = $this->twig()->load('@ibexadesign/ui/mail/base_mail_template.html.twig');
        foreach (['subject', 'from', 'body', 'template_DOCTYPE', 'template_head', 'template_body', 'mail_header', 'mail_header_content', 'mail_header_alt_text', 'mail_header_alternative_img_content', 'mail_message_title', 'mail_message_title_content', 'mail_message', 'mail_message_content', 'mail_actions', 'mail_actions_content', 'mail_footer', 'mail_footer_content'] as $block) {
            self::assertTrue($base->hasBlock($block), $block);
        }
    }

    public function testTheMailActionButtonTakesAHrefAndALabel(): void
    {
        $html = $this->twig()->render('@ibexadesign/ui/mail/components/action_btn.html.twig', ['href' => 'https://example.test/x', 'label' => 'Go']);

        self::assertMatchesRegularExpression('#<a[^>]*href="https://example\.test/x"[^>]*>\s*Go\s*</a>#', $html);
    }
}
