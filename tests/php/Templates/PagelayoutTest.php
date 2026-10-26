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

    private function renderChild(string $blocks, array $functions = [], array $context = []): string
    {
        return $this->render(
            self::CHILD,
            $context,
            $functions,
            [self::CHILD => "{% extends '@ibexadesign/pagelayout.html.twig' %}" . $blocks]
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
        $html = $this->renderChild('', [], ['app' => (object)['request' => (object)['locale' => 'de_DE']]]);

        self::assertStringContainsString('<html lang="de-DE">', $html);
    }

    public function testPageTransitionAnimatesMainNotBody(): void
    {
        $html = $this->renderChild('');

        // A transform animation on <body> would make it the containing block for the fixed mobile panel.
        self::assertMatchesRegularExpression('#<body>#', $html);
        self::assertMatchesRegularExpression('#<main id="main"[^>]*class="main page-transition"#', $html);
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
        $html = $this->render('@ibexadesign/layout/meta.html.twig', [
            'ibexa' => (object)['rootLocation' => (object)['id' => 2, 'contentInfo' => (object)['name' => 'Root Name']], 'configResolver' => self::configResolver()],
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
}
