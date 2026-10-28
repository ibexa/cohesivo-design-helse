<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;

final class PagelayoutTest extends TemplateTestCase
{
    private const CHILD = 'child.html.twig';

    private function renderChild(string $blocks, array $functions = [], array $context = [], array $templates = []): string
    {
        return $this->render(
            self::CHILD,
            $context,
            $functions,
            [self::CHILD => "{% extends '@ibexadesign/pagelayout.html.twig' %}" . $blocks] + $templates
        );
    }

    public function testChildFillingContentIsRendered(): void
    {
        $html = $this->renderChild('{% block content %}<p>hello-content</p>{% endblock %}');

        self::assertStringStartsWith('<!doctype html>', ltrim($html));
        self::assertMatchesRegularExpression('#<main[^>]*>.*hello-content.*</main>#s', $html);
    }

    public function testNoFoucScriptPrecedesTheStylesheet(): void
    {
        $html = $this->renderChild('', [
            'encore_entry_link_tags' => static fn (string $entry): string => '<link rel="stylesheet" href="/build/' . $entry . '.css">',
        ]);

        $script = strpos($html, "localStorage.getItem('helse-theme')");
        $styles = strpos($html, 'helse-styles.css');
        self::assertNotFalse($script);
        self::assertNotFalse($styles);
        self::assertLessThan($styles, $script);
    }

    public function testAProspectThemeAddsItsStylesheetAfterHelsesEvenWhenAPageOverridesTheStyles(): void
    {
        $prospect = ['@ibexadesign/layout/head_extra.html.twig' => '<link rel="stylesheet" href="/prospect.css">'];
        $styles = ['encore_entry_link_tags' => static fn (string $entry): string => '<link rel="stylesheet" href="/build/' . $entry . '.css">'];

        $html = $this->renderChild('', $styles, [], $prospect);
        self::assertLessThan(strpos($html, '/prospect.css'), strpos($html, 'helse-styles.css'));
        self::assertLessThan(strpos($html, '</head>'), strpos($html, '/prospect.css'));

        $html = $this->renderChild('{% block header_styles %}<link rel="stylesheet" href="/page.css">{% endblock %}', $styles, [], $prospect);
        self::assertStringContainsString('/prospect.css', $html);
    }

    public function testTheHeadExtensionPointIsEmptyInHelse(): void
    {
        $source = (string)file_get_contents(dirname(__DIR__, 3) . '/src/bundle/Resources/views/themes/helse/layout/head_extra.html.twig');

        self::assertSame('', trim((string)preg_replace('/\{#.*?#\}/s', '', $source)));
    }

    public function testScriptsEntryIsLoaded(): void
    {
        $html = $this->renderChild('', [
            'encore_entry_script_tags' => static fn (string $entry): string => '<script src="/build/' . $entry . '.js"></script>',
        ]);

        self::assertStringContainsString('/build/helse-js.js', $html);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function blockNames(): iterable
    {
        foreach ([
            'header_meta', 'header_styles', 'header_styles_custom', 'header_scripts', 'header_scripts_custom',
            'navigation', 'content_header', 'content', 'breadcrumbs', 'content_footer', 'footer',
            'footer_styles', 'footer_styles_custom', 'footer_scripts', 'footer_scripts_custom',
        ] as $name) {
            yield $name => [$name];
        }
    }

    /**
     * @dataProvider blockNames
     */
    public function testBlockIsOverridable(string $name): void
    {
        $html = $this->renderChild(sprintf('{%% block %s %%}MARKER-%s{%% endblock %%}', $name, $name));

        self::assertStringContainsString('MARKER-' . $name, $html);
    }

    public function testNavProgressBarIsRenderedOutsideTheNavigationBlock(): void
    {
        $html = $this->render('@ibexadesign/pagelayout.html.twig');

        self::assertStringContainsString('data-helse="nav-progress" data-stage="hidden"', $html);
    }

    public function testSearchOverlayIsIncludedOnceBeforeTheScripts(): void
    {
        $html = $this->renderChild('{% block navigation %}{% endblock %}{% block footer %}{% endblock %}', [
            'encore_entry_script_tags' => static fn (string $entry): string => '<script src="/build/' . $entry . '.js"></script>',
        ]);

        self::assertSame(1, substr_count($html, 'data-helse="search-overlay"'), 'kept when navigation and footer are overridden');
        self::assertLessThan(strpos($html, '/build/helse-js.js'), strpos($html, 'data-helse="search-overlay"'));
    }

    public function testSkipLinkTargetsMain(): void
    {
        $html = $this->renderChild('');

        self::assertMatchesRegularExpression('#<a href="\#main"[^>]*>skipToContent</a>#', $html);
        self::assertMatchesRegularExpression('#<main id="main"[^>]*tabindex="-1"#', $html);
    }

    public function testHtmlLangComesFromRequestLocale(): void
    {
        $html = $this->renderChild('', [], ['app' => (object)['request' => new class() {
            public string $locale = 'de_DE';

            public function hasPreviousSession(): bool
            {
                return false;
            }
        }]]);

        self::assertStringContainsString('<html lang="de-DE">', $html);
    }

    public function testPageTransitionAnimatesMainNotBody(): void
    {
        $html = $this->renderChild('');

        // A transform animation on <body> would make it the containing block for the fixed mobile panel.
        self::assertMatchesRegularExpression('#<body>#', $html);
        self::assertMatchesRegularExpression('#<main id="main"[^>]*class="main page-transition"#', $html);
    }

    public function testAPageCanPutClassesOnTheBody(): void
    {
        $html = $this->renderChild('{% block helse_body_class %} is-checkout {% endblock %}');

        self::assertStringContainsString('<body class="is-checkout">', $html);
    }

    public function testMetaUsesProjectInformation(): void
    {
        $info = ['company' => 'Acme', 'description' => 'Desc', 'favicon' => '/fav.ico'];
        $html = $this->renderChild('', [
            'prototype_project_information_param_exists' => static fn (string $k): bool => isset($info[$k]),
            'prototype_project_information_param' => static fn (string $k): string => $info[$k],
        ]);

        self::assertStringContainsString('<title>Acme</title>', $html);
        self::assertStringContainsString('<meta name="description" content="Desc">', $html);
        self::assertStringContainsString('<link rel="icon" href="/fav.ico">', $html);
    }

    public function testTitleFallsBackToKeyWhenNoProjectInformation(): void
    {
        self::assertStringContainsString('<title>meta.site_name_fallback</title>', $this->renderChild(''));
    }

    public function testTitleFallsBackToRootLocationNameBeforeTheKey(): void
    {
        $html = $this->render('@ibexadesign/layout/meta.html.twig', [], [
            'helse_root_name' => static fn (): ?string => 'Root Name',
            // The name comes from helse_root_name() (resolved with sudo), never from ibexa_content_name(): that one
            // throws for a visitor who cannot read the root.
            'ibexa_content_name' => static fn (): never => throw new \LogicException('ibexa_content_name() must not name the root'),
        ]);

        self::assertStringContainsString('<title>Root Name</title>', $html);
    }

    public function testTitleWithoutContentIsSiteName(): void
    {
        // Some controllers pass `content: null` (e.g. a form for content that does not exist yet).
        $html = $this->render('@ibexadesign/layout/meta.html.twig', ['content' => null], $this->companyStubs());

        self::assertStringContainsString('<title>Acme</title>', $html);
    }

    public function testTitleUsesContentAndSiteName(): void
    {
        $html = $this->render('@ibexadesign/layout/meta.html.twig', ['content' => (object)['name' => 'Cardio Care']], $this->companyStubs());

        self::assertStringContainsString('<title>Cardio Care · Acme</title>', $html);
    }

    public function testDescriptionPrefersTheContentsOwnText(): void
    {
        $html = $this->render('@ibexadesign/layout/meta.html.twig', ['content' => (object)['name' => 'X']], [
            'helse_meta_description' => static fn (): string => 'Own "text"',
        ] + $this->companyStubs());

        self::assertStringContainsString('<meta name="description" content="Own &quot;text&quot;">', $html);
        self::assertStringNotContainsString('content="Desc"', $html);
    }

    public function testDescriptionFallsBackToProjectInformation(): void
    {
        $html = $this->render('@ibexadesign/layout/meta.html.twig', ['content' => (object)['name' => 'X']], [
            'helse_meta_description' => static fn (): string => '',
        ] + $this->companyStubs());

        self::assertStringContainsString('<meta name="description" content="Desc">', $html);
    }

    public function testSeoMetaRendersAfterTheDescription(): void
    {
        $html = $this->render('@ibexadesign/layout/meta.html.twig', ['content' => (object)['name' => 'X']], [
            'helse_seo_meta' => static fn (): string => '<meta name="robots" content="noindex">',
        ] + $this->companyStubs());

        self::assertGreaterThan(strpos($html, 'name="description"'), strpos($html, 'name="robots"'));
    }

    public function testSeoDescriptionReplacesOursAndLeavesOneTag(): void
    {
        $html = $this->render('@ibexadesign/layout/meta.html.twig', ['content' => (object)['name' => 'X']], [
            'helse_seo_meta' => static fn (): string => '<meta name="description" content="From SEO" />',
            'helse_meta_description' => static fn (): string => 'Own text',
        ] + $this->companyStubs());

        self::assertSame(1, substr_count($html, 'name="description"'));
        self::assertStringContainsString('content="From SEO"', $html);
    }

    public function testOurDescriptionStaysWhenSeoOutputHasNone(): void
    {
        $html = $this->render('@ibexadesign/layout/meta.html.twig', ['content' => (object)['name' => 'X']], [
            'helse_seo_meta' => static fn (): string => '<meta property="og:title" content="X" />',
            'helse_meta_description' => static fn (): string => 'Own text',
        ] + $this->companyStubs());

        self::assertSame(1, substr_count($html, 'name="description"'));
        self::assertStringContainsString('content="Own text"', $html);
        self::assertStringContainsString('og:title', $html);
    }

    public function testStorefrontMetaTagsAndFootAreRenderedWhenTheStorefrontIsInstalled(): void
    {
        $html = $this->renderChild('', $this->storefrontStubs(true), $this->storefrontContext(), $this->storefrontTemplates());

        $head = substr($html, 0, (int)strpos($html, '</head>'));
        self::assertStringContainsString('<meta name="CSRF-Token" content="token-for-@ibexadesign/storefront/csrf_token.html.twig" />', $head);
        self::assertStringContainsString('<meta name="SiteAccess" content="en" />', $head);
        self::assertStringContainsString('<meta name="UserId" content="10" />', $head);
        self::assertStringContainsString('<meta name="CartIdentifier" content="" />', $head);
        self::assertStringContainsString('<meta name="ActiveCurrencyCode" content="GBP" />', $head);
        self::assertStringContainsString('<meta name="AnonymousUserId" content="10" />', $head);

        $body = substr($html, (int)strpos($html, '<body'));
        self::assertMatchesRegularExpression('#<div\s+class="ibexa-store-notifications-container"\s+data-notifications="\[\]"\s+data-template="&lt;p&gt;#', $body);
        self::assertStringContainsString('<div class="ibexa-store-modal-wrapper"></div>', $body);
    }

    public function testAFlashIsShownOnceServerSideAndNotHandedToTheStorefrontScript(): void
    {
        $html = $this->renderChild('', $this->storefrontStubs(true), $this->storefrontContext(), $this->storefrontTemplates());

        // One notice, above the page content; the toast container keeps its template for client-side messages only.
        self::assertSame(1, substr_count($html, 'Saved'));
        self::assertMatchesRegularExpression('#<main[^>]*>\s*<div class="flashes">.*notice--success.*Saved.*</main>#s', $html);
        self::assertStringContainsString('data-notifications="[]"', $html);
        self::assertStringContainsString('data-template="', $html);
    }

    public function testFlashesAreShownAboveTheContentWithoutTheStorefront(): void
    {
        $html = $this->renderChild('{% block content %}<p>page-body</p>{% endblock %}', $this->storefrontStubs(false), $this->storefrontContext());

        self::assertMatchesRegularExpression('#notice--success.*Saved.*page-body#s', $html);
    }

    public function testNoFlashesNoContainer(): void
    {
        $html = $this->renderChild('');

        self::assertStringNotContainsString('class="flashes"', $html);
    }

    public function testFlashesAreReadOnce(): void
    {
        $reads = 0;
        $app = new class($this->storefrontContext()['app']->request, function () use (&$reads): array {
            ++$reads;

            return ['success' => ['Saved']];
        }) {
            public function __construct(public readonly object $request, private readonly \Closure $read)
            {
            }

            public function getFlashes(): array
            {
                return ($this->read)();
            }
        };

        $this->renderChild('', $this->storefrontStubs(true), ['app' => $app], $this->storefrontTemplates());

        self::assertSame(1, $reads);
    }

    public function testFlashesAreNotReadWithoutASession(): void
    {
        // Reading the flash bag touches the session, which makes the page private: no session, no flashes to read.
        $app = new class($this->storefrontContext()['app']->request) {
            public function __construct(public readonly object $request)
            {
            }

            public function getFlashes(): array
            {
                throw new \LogicException('app.flashes must not be read without a session');
            }
        };
        $app->request->previousSession = false;

        $html = $this->renderChild('', $this->storefrontStubs(true), ['app' => $app], $this->storefrontTemplates());

        self::assertStringContainsString('data-notifications="[]"', $html);
    }

    public function testCartIdentifierComesFromTheCartOfTheCartPage(): void
    {
        $context = $this->storefrontContext() + ['cart' => new class() {
            public function getIdentifier(): string
            {
                return 'cart-123';
            }
        }];

        $html = $this->renderChild('', $this->storefrontStubs(true), $context, $this->storefrontTemplates());

        self::assertStringContainsString('<meta name="CartIdentifier" content="cart-123" />', $html);
    }

    public function testStorefrontScriptsAreLoadedAndTheStorefrontCssIsNot(): void
    {
        $html = $this->renderChild('', $this->storefrontStubs(true), $this->storefrontContext(), $this->storefrontTemplates());

        foreach (['ibexa-storefront-js', 'ibexa-storefront-cart-js', 'ibexa-storefront-shopping-list-js'] as $entry) {
            self::assertSame(1, substr_count($html, '<script src="/storefront/' . $entry . '.js"></script>'), $entry);
        }
        self::assertStringNotContainsString('ibexa-storefront-css', $html);
        self::assertStringNotContainsString('ibexa-storefront-product-list-js', $html);
        self::assertStringNotContainsString('ibexa-storefront-product-details-js', $html);
        // After Helse's own script, so a page that drops `footer_scripts` still gets them.
        self::assertGreaterThan(strpos($html, '/ibexa/helse-js.js'), strpos($html, '/storefront/ibexa-storefront-js.js'));
    }

    public function testNothingFromTheStorefrontWithoutIt(): void
    {
        $html = $this->renderChild('', $this->storefrontStubs(false), $this->storefrontContext(), $this->storefrontTemplates());

        self::assertStringNotContainsString('CSRF-Token', $html);
        self::assertStringNotContainsString('CartIdentifier', $html);
        self::assertStringNotContainsString('data-notifications', $html);
        self::assertStringNotContainsString('ibexa-store-', $html);
        self::assertStringNotContainsString('ibexa-storefront', $html);
    }

    public function testStorefrontMetaTagsSurviveAChildOverridingHeaderMeta(): void
    {
        $html = $this->renderChild('{% block header_meta %}{% endblock %}', $this->storefrontStubs(true), $this->storefrontContext(), $this->storefrontTemplates());

        self::assertStringContainsString('name="CSRF-Token"', $html);
        self::assertStringContainsString('data-notifications', $html);
    }

    /**
     * A stock storefront page that Helse does not rewrite extends `@ibexadesign/storefront/layout.html.twig`, which Helse
     * answers with a bridge onto the pagelayout.
     */
    public function testStorefrontLayoutBridgesTheStockBlocksOntoThePagelayout(): void
    {
        $page = "{% extends '@ibexadesign/storefront/layout.html.twig' %}"
            . '{% block body_class %}{{ parent() }} stock-body-class{% endblock %}'
            . '{% block stylesheets %}{{ parent() }}<link href="/stock-page.css">{% endblock %}'
            . '{% block javascripts %}{{ parent() }}<script src="/stock-page.js"></script>{% endblock %}'
            . '{% block content %}<p>stock-content</p>{% endblock %}';
        $html = $this->render('page.html.twig', $this->storefrontContext(), $this->storefrontStubs(true), $this->storefrontTemplates() + ['page.html.twig' => $page]);

        self::assertMatchesRegularExpression('#<main[^>]*>(\s*<div class="flashes">.*?</div></div>)?\s*<p>stock-content</p>\s*</main>#s', $html);
        self::assertMatchesRegularExpression('#<link href="/stock-page.css">.*</head>#s', $html);
        self::assertMatchesRegularExpression('#</main>.*<script src="/stock-page.js"></script>.*</body>#s', $html);
        self::assertStringNotContainsString('stock-body-class', $html);
        self::assertStringContainsString('class="site-header', $html);
        self::assertStringNotContainsString('ibexa-storefront-css', $html);
    }

    /**
     * @return array<string, callable>
     */
    private function storefrontStubs(bool $installed): array
    {
        return [
            'helse_has_storefront' => static fn (): bool => $installed,
            // Renders the uncached fragment's template name, so the test sees which template the ESI call asks for.
            'render_esi' => static fn (array $controller): string => '<meta name="CSRF-Token" content="token-for-' . $controller['params']['template'] . '" />',
            'ibexa_current_user' => static fn (): object => (object)['userId' => 10],
            'ibexa_storefront_get_active_currency' => static fn (): object => (object)['code' => 'GBP'],
            'ibexa_get_anonymous_user_id' => static fn (): int => 10,
            'encore_entry_script_tags' => static fn (string $entry, ?string $package = null, string $build = '_default'): string => '<script src="/' . $build . '/' . $entry . '.js"></script>',
            'encore_entry_link_tags' => static fn (string $entry, ?string $package = null, string $build = '_default'): string => '<link rel="stylesheet" href="/' . $build . '/' . $entry . '.css">',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function storefrontContext(): array
    {
        $request = new class() {
            public string $locale = 'en';

            public string $baseUrl = '';

            public string $pathInfo = '/en/';

            public string $uri = 'https://example.test/en/';

            public bool $previousSession = true;

            public function hasPreviousSession(): bool
            {
                return $this->previousSession;
            }

            public function get(string $key): mixed
            {
                return $key === 'siteaccess' ? (object)['name' => 'en'] : null;
            }
        };

        return ['app' => (object)['request' => $request, 'flashes' => ['success' => ['Saved']]]];
    }

    /**
     * @return array<string, string>
     */
    private function storefrontTemplates(): array
    {
        // The stock notification template (storefront theme), which the unit loader does not have.
        return ['@ibexadesign/storefront/component/notifications/notification.html.twig' => '<p>{{ label }}: {{ message }}</p>'];
    }

    /**
     * @return array<string, callable>
     */
    private function companyStubs(): array
    {
        $info = ['company' => 'Acme', 'description' => 'Desc'];

        return [
            'prototype_project_information_param_exists' => static fn (string $k): bool => isset($info[$k]),
            'prototype_project_information_param' => static fn (string $k): string => $info[$k],
        ];
    }

    /**
     * A visitor who may not read the site root (a storefront customer) gets no root location: the page still renders,
     * the home links go to the siteaccess home, the title falls back to the key, and no link is left without a target.
     */
    public function testChromeRendersWithoutARootLocation(): void
    {
        $calls = [];
        $html = $this->renderChild('{% block content %}{{ parent() }}<p>hello-content</p>{% endblock %}', [
            'helse_root_location' => static fn (): ?object => null,
            'helse_siteaccess_path' => static fn (string $path): string => '/en' . $path,
        ] + [
            'prototype_render_breadcrumbs' => static function (object $location) use (&$calls): string {
                $calls[] = $location->id;

                return '<nav class="crumbs-stub"></nav>';
            },
        ], ['location' => (object)['id' => 55]]);

        self::assertStringContainsString('hello-content', $html);
        self::assertMatchesRegularExpression('#<a href="/en/"[^>]*class="site-header__home"#', $html);
        self::assertMatchesRegularExpression('#<a href="/en/"[^>]*class="footer__home"#', $html);
        self::assertStringContainsString('<title>meta.site_name_fallback</title>', $html);
        self::assertSame([55], $calls, 'every location gets its trail when there is no root to compare with');
        self::assertDoesNotMatchRegularExpression('#href=""#', $html);
    }

    public function testTitleSkipsTheRootNameWithoutARootLocation(): void
    {
        $html = $this->render('@ibexadesign/layout/meta.html.twig', [], [
            'helse_root_location' => static fn (): ?object => null,
            'helse_root_name' => static fn (): ?string => null,
        ]);

        self::assertStringContainsString('<title>meta.site_name_fallback</title>', $html);
    }
}
