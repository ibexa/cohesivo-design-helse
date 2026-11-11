<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;
use Symfony\Component\HttpFoundation\ParameterBag;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The auth kit (user/auth_layout, components/auth_card, flashes, password_field) and the three login pages built on it.
 */
final class AuthPagesTest extends TemplateTestCase
{
    private const LOGINS = [
        'security/login' => '@ibexadesign/security/login.html.twig',
        'user/login' => '@ibexadesign/user/login.html.twig',
        'portal login' => '@ibexadesign/customer_portal/account/login/index.html.twig',
    ];

    /** @var list<array{string, string|null}> */
    private array $translations = [];

    protected function translator(): TranslatorInterface
    {
        $calls = &$this->translations;

        return new class($calls) extends IdentityTranslator {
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
     * @param array<string, mixed> $context
     * @param array<string, callable> $functions
     */
    private function login(string $template, array $context = [], array $functions = []): string
    {
        return $this->render(
            $template,
            $context + ['last_username' => 'ada', 'error' => null],
            $functions + ['csrf_token' => static fn (string $id): string => 'token-' . $id],
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function logins(): iterable
    {
        foreach (self::LOGINS as $name => $template) {
            yield $name => [$template];
        }
    }

    /**
     * @dataProvider logins
     */
    public function testTheFormPostsTheStockFieldsAndTheCsrfToken(string $template): void
    {
        $html = $this->login($template);

        self::assertMatchesRegularExpression('#<form[^>]*action="login_check\?"[^>]*method="post"#', $html);
        self::assertMatchesRegularExpression('#<input[^>]*name="_username"[^>]*value="ada"#', $html);
        self::assertMatchesRegularExpression('#<input[^>]*type="password"[^>]*name="_password"|<input[^>]*name="_password"[^>]*type="password"#', $html);
        self::assertStringContainsString('name="_csrf_token" value="token-authenticate"', $html);
        self::assertStringContainsString('autocomplete="current-password"', $html);
        self::assertStringContainsString('data-helse="password-toggle"', $html);
    }

    /**
     * @dataProvider logins
     */
    public function testAnErrorShowsTheTranslatedSecurityMessageAndKeepsTheUsername(string $template): void
    {
        $error = new class() {
            public string $messageKey = 'Invalid credentials.';

            public array $messageData = [];
        };
        $html = $this->login($template, ['error' => $error]);

        self::assertMatchesRegularExpression('#role="alert"[^>]*>\s*Invalid credentials\.#', $html);
        self::assertContains(['Invalid credentials.', 'security'], $this->translations);
        self::assertStringContainsString('value="ada"', $html);
    }

    /**
     * @dataProvider logins
     */
    public function testTheLoginErrorDescribesBothInputs(string $template): void
    {
        $error = new class() {
            public string $messageKey = 'Invalid credentials.';

            public array $messageData = [];
        };
        $html = $this->login($template, ['error' => $error]);

        self::assertMatchesRegularExpression('#<p[^>]*id="auth-card-error"[^>]*role="alert"|<p[^>]*role="alert"[^>]*id="auth-card-error"#', $html);
        self::assertMatchesRegularExpression('#<input[^>]*id="username"[^>]*aria-describedby="auth-card-error"#', $html);
        self::assertMatchesRegularExpression('#<input[^>]*type="password"[^>]*id="password"[^>]*aria-describedby="auth-card-error"#', $html);
        self::assertStringNotContainsString('aria-describedby', $this->login($template));
    }

    /**
     * @dataProvider logins
     */
    public function testNoErrorMeansNoAlert(string $template): void
    {
        self::assertStringNotContainsString('role="alert"', $this->login($template));
    }

    /**
     * @dataProvider logins
     */
    public function testTheStockMarkupIsGone(string $template): void
    {
        $html = $this->login($template);

        self::assertStringNotContainsString('ibexa-btn', $html);
        self::assertStringNotContainsString('form-group', $html);
        self::assertStringNotContainsString('alert-danger', $html);
    }

    /**
     * @dataProvider logins
     */
    public function testThePageIsNotIndexedHasNoBreadcrumbsAndIsTitled(string $template): void
    {
        $html = $this->login($template, [], ['prototype_render_breadcrumbs' => static fn (): string => '<nav class="crumbs-stub"></nav>']);

        self::assertStringContainsString('<meta name="robots" content="noindex">', $html);
        self::assertStringNotContainsString('crumbs-stub', $html);
        self::assertStringContainsString('<title>auth.signIn.title · meta.site_name_fallback</title>', $html);
        self::assertMatchesRegularExpression('#<h1[^>]*>\s*auth\.signIn\.title\s*</h1>#', $html);
        self::assertStringContainsString('auth.signIn.lead', $html);
    }

    /**
     * @dataProvider logins
     */
    public function testForgotPasswordIsLinkedOnEveryLogin(string $template): void
    {
        self::assertStringContainsString('href="ibexa.user.forgot_password?"', $this->login($template));
    }

    public function testTheRegisterLinkFollowsTheRouteAndTheStorefrontPermission(): void
    {
        foreach (['@ibexadesign/security/login.html.twig', '@ibexadesign/user/login.html.twig'] as $template) {
            self::assertStringContainsString('href="ibexa.user.register?"', $this->login($template, [], ['helse_route_exists' => static fn (string $name): bool => 'ibexa.user.register' === $name]));
            self::assertStringNotContainsString('ibexa.user.register', $this->login($template, [], ['helse_route_exists' => static fn (): bool => false]));
            // With the storefront, the stock permission check decides (the stock login does the same).
            $storefront = [
                'helse_has_storefront' => static fn (): bool => true,
                'render_esi' => static fn (): string => '',
                'ibexa_current_user' => static fn (): object => (object)['userId' => 10],
                'ibexa_storefront_get_active_currency' => static fn (): object => (object)['code' => 'GBP'],
                'ibexa_get_anonymous_user_id' => static fn (): int => 10,
            ];
            $context = ['app' => (object)['flashes' => [], 'request' => new class() {
                public string $locale = 'en';

                public string $baseUrl = '';

                public string $pathInfo = '/en/login';

                public string $uri = 'https://example.test/en/login';

                public function hasPreviousSession(): bool
                {
                    return false;
                }

                public ParameterBag $attributes;

                public function __construct()
                {
                    $this->attributes = new ParameterBag(['siteaccess' => (object)['name' => 'en']]);
                }
            }]];
            self::assertStringNotContainsString('ibexa.user.register', $this->login($template, $context, $storefront + ['ibexa_storefront_has_register_access' => static fn (): bool => false]));
            self::assertStringContainsString('ibexa.user.register', $this->login($template, $context, $storefront + ['ibexa_storefront_has_register_access' => static fn (): bool => true]));
        }
    }

    public function testThePortalLoginOffersABusinessAccountNotARegistration(): void
    {
        $html = $this->login('@ibexadesign/customer_portal/account/login/index.html.twig');

        self::assertStringContainsString('href="ibexa.corporate_account.customer_portal.corporate_account.register?"', $html);
        self::assertStringContainsString('auth.applyBusiness', $html);
        self::assertStringNotContainsString('ibexa.user.register', $html);
    }

    public function testThePortalLoginKeepsTheCorporateAccountHookClasses(): void
    {
        $html = $this->login('@ibexadesign/customer_portal/account/login/index.html.twig');

        self::assertMatchesRegularExpression('#<input[^>]*class="[^"]*\bibexa-ca-login__input--name\b[^"]*"[^>]*name="_username"#', $html);
        self::assertMatchesRegularExpression('#<input[^>]*class="[^"]*\bibexa-ca-login__input--password\b[^"]*"[^>]*name="_password"#', $html);
        self::assertMatchesRegularExpression('#<button[^>]*type="submit"[^>]*class="[^"]*\bibexa-ca-login__btn--sign-in\b#', $html);
        self::assertStringNotContainsString('ibexa-ca-login__btn--sign-in', $this->login('@ibexadesign/security/login.html.twig'));
    }

    public function testTheAuthLayoutFillsTheCardFromItsBlocks(): void
    {
        $page = "{% extends '@ibexadesign/user/auth_layout.html.twig' %}"
            . '{% set auth_error = "Something failed" %}'
            . '{% block auth_title %}Title<b>!</b>{% endblock %}{% block auth_lead %}Lead text{% endblock %}'
            . '{% block auth_body %}<p class="body-marker">Body</p>{% endblock %}{% block auth_footer %}<a class="footer-marker">F</a>{% endblock %}';
        $html = $this->render('page.html.twig', [], [], ['page.html.twig' => $page]);

        self::assertMatchesRegularExpression('#<section class="auth-card"[^>]*>.*<h1[^>]*>Title<b>!</b></h1>.*Lead text.*role="alert"[^>]*>\s*Something failed.*<p class="body-marker">Body</p>.*<a class="footer-marker">F</a>#s', $html);
        self::assertStringContainsString('<title>Title! · meta.site_name_fallback</title>', $html);
    }

    public function testTextWithAnApostropheIsEscapedOnce(): void
    {
        $page = "{% extends '@ibexadesign/user/auth_layout.html.twig' %}{% block auth_title %}{{ title }}{% endblock %}{% block auth_lead %}{{ lead }}{% endblock %}";
        $html = $this->render('page.html.twig', ['title' => "D'accord", 'lead' => "L'équipe"], [], ['page.html.twig' => $page]);

        self::assertStringContainsString('D&#039;accord</h1>', $html);
        self::assertStringContainsString('L&#039;équipe</p>', $html);
        self::assertStringNotContainsString('&amp;#039;', $html);
    }

    public function testTheCardOmitsWhatItIsNotGiven(): void
    {
        $html = $this->render('@ibexadesign/components/auth_card.html.twig', ['title' => 'T', 'body' => '<p>b</p>']);

        self::assertStringContainsString('<h1', $html);
        self::assertStringNotContainsString('auth-card__lead', $html);
        self::assertStringNotContainsString('role="alert"', $html);
        self::assertStringNotContainsString('auth-card__footer', $html);
        self::assertStringContainsString('aria-labelledby="auth-card-title"', $html);
        self::assertStringContainsString('<h1 class="auth-card__title" id="auth-card-title">T</h1>', $html);
    }

    public function testASecondCardOnAPageTakesItsOwnHeadingLevelAndId(): void
    {
        $html = $this->render('@ibexadesign/components/auth_card.html.twig', ['title' => 'T', 'body' => '', 'heading_level' => 3, 'title_id' => 'sg-auth']);

        self::assertStringContainsString('aria-labelledby="sg-auth"', $html);
        self::assertStringContainsString('<h3 class="auth-card__title" id="sg-auth">T</h3>', $html);
        self::assertStringNotContainsString('<h1', $html);
    }

    public function testFlashesRenderOneNoticePerMessageWithATone(): void
    {
        $html = $this->render('@ibexadesign/components/flashes.html.twig', ['flashes' => [
            'success' => ['Saved', 'Also saved'],
            'error' => ['Broke'],
            'danger' => ['Also broke'],
            'warning' => ['Careful'],
            'info' => ['FYI'],
        ]]);

        self::assertSame(6, substr_count($html, 'role="status"'));
        self::assertMatchesRegularExpression('#notice--success[^>]*>.*Saved.*notice--success[^>]*>.*Also saved#s', $html);
        self::assertMatchesRegularExpression('#notice--danger[^>]*>.*Broke.*notice--danger[^>]*>.*Also broke#s', $html);
        self::assertMatchesRegularExpression('#notice--neutral[^>]*>.*Careful.*notice--neutral[^>]*>.*FYI#s', $html);
    }

    public function testNoFlashesRenderNothing(): void
    {
        self::assertSame('', trim($this->render('@ibexadesign/components/flashes.html.twig', ['flashes' => []])));
    }

    public function testThePasswordFieldIsAPlainInputWithTheToggleLabelsForTheScript(): void
    {
        $html = $this->render('@ibexadesign/components/password_field.html.twig', ['name' => '_password', 'id' => 'pw', 'label' => 'Secret', 'autocomplete' => 'new-password']);

        self::assertMatchesRegularExpression('#<label[^>]*for="pw"[^>]*>\s*Secret\s*</label>#', $html);
        self::assertMatchesRegularExpression('#<input[^>]*type="password"[^>]*id="pw"[^>]*name="_password"[^>]*autocomplete="new-password"#', $html);
        self::assertMatchesRegularExpression('#data-helse="password-toggle"[^>]*data-show-label="auth.showPassword"#', $html);
        // One constant label: `aria-pressed` carries the state, so there is no second "hide" label.
        self::assertStringNotContainsString('data-hide-label', $html);
        self::assertStringNotContainsString('<button', $html);
    }
}
