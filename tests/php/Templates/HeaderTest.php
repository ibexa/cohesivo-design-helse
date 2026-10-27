<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;

final class HeaderTest extends TemplateTestCase
{
    private const MENU_CONTROLLER = 'Ibexa\\Prototype\\Bundle\\Base\\Controller\\MenuController::getChildNodesAction';

    private static function location(int $id, string $name, int $depth = 2): object
    {
        return (object)[
            'id' => $id,
            'depth' => $depth,
            'pathString' => '/1/2/' . $id . '/',
            'contentInfo' => (object)['name' => $name],
        ];
    }

    /**
     * A `render` stub that plays MenuController: it renders the requested template with the children registered
     * for `parentLocationId`, the way getChildNodesAction groups them under `menuItems.topMenu`.
     *
     * @param array<int, list<object>> $children
     * @param list<array<string, mixed>> $calls
     */
    private function menuRenderer(array $children, array &$calls = []): callable
    {
        return function (array $ref) use ($children, &$calls): string {
            $calls[] = $ref;
            $items = $children[$ref['params']['parentLocationId'] ?? 0] ?? [];

            return $this->render($ref['params']['template'], $items ? ['menuItems' => ['topMenu' => $items]] : ['menuItems' => []]);
        };
    }

    public function testTopItemWithChildrenRendersDropdown(): void
    {
        $calls = [];
        $html = $this->render('@ibexadesign/navigation/top.html.twig', [
            'menuItems' => ['topMenu' => [self::location(10, 'About'), self::location(11, 'Contact')]],
        ], ['render' => $this->menuRenderer([10 => [self::location(20, 'Our team', 3)]], $calls)]);

        self::assertMatchesRegularExpression(
            '#<li class="site-nav__item site-nav__item--has-children">\s*<a [^>]*href="/location/10".*?</a>\s*'
            . '<div class="site-nav__dropdown">\s*<a class="site-nav__dropdown-link" href="/location/20">Our team</a>\s*</div>\s*</li>#s',
            $html
        );
        self::assertMatchesRegularExpression('#<li class="site-nav__item">\s*<a [^>]*href="/location/11"#', $html);
        self::assertSame(1, substr_count($html, 'site-nav__dropdown"'));
        self::assertStringNotContainsString('aria-haspopup', $html);

        self::assertSame(self::MENU_CONTROLLER, $calls[0]['controller']);
        self::assertSame('@ibexadesign/navigation/sub.html.twig', $calls[0]['params']['template']);
        self::assertSame('/1/2/10/', $calls[0]['params']['pathString']);
        self::assertSame(3, $calls[0]['params']['maxLocationDepth']);
        self::assertFalse($calls[0]['params']['useContentTreeRootLocationIdAsParentLocationId']);
    }

    public function testMobileTopRendersNestedList(): void
    {
        $html = $this->render('@ibexadesign/navigation/mobile_top.html.twig', [
            'menuItems' => ['topMenu' => [self::location(10, 'About')]],
        ], ['render' => $this->menuRenderer([10 => [self::location(20, 'Our team', 3)]])]);

        self::assertMatchesRegularExpression('#href="/location/10"[^>]*>\s*About.*<ul class="mobile-nav__sublist">.*Our team#s', $html);
    }

    public function testNavigationTemplatesRenderNothingWithoutItems(): void
    {
        foreach (['top', 'sub', 'mobile_top', 'mobile_sub'] as $name) {
            self::assertSame('', trim($this->render('@ibexadesign/navigation/' . $name . '.html.twig', ['menuItems' => []])), $name);
        }
    }

    public function testHeaderRequestsTopMenusFromContentTreeRoot(): void
    {
        $calls = [];
        $this->render('@ibexadesign/layout/header.html.twig', [], ['render' => $this->menuRenderer([], $calls)]);

        $templates = array_map(static fn (array $c): string => $c['params']['template'], $calls);
        self::assertSame(['@ibexadesign/navigation/top.html.twig', '@ibexadesign/navigation/mobile_top.html.twig'], $templates);
        foreach ($calls as $call) {
            self::assertSame(self::MENU_CONTROLLER, $call['controller']);
            self::assertTrue($call['params']['useContentTreeRootLocationIdAsParentLocationId']);
            self::assertFalse($call['params']['mergeContentTypes']);
        }
    }

    /**
     * MenuController filters by parent Location only when neither pathString nor maxLocationDepth is set; a bare
     * maxLocationDepth turns the top-level call into a repository-wide Depth query. Mobile must ask for exactly
     * what desktop asks for (children come from per-item sub-requests in both).
     */
    public function testMobileTopMenuCallHasSameScopeAsDesktop(): void
    {
        $calls = [];
        $this->render('@ibexadesign/layout/header.html.twig', [], ['render' => $this->menuRenderer([], $calls)]);

        self::assertCount(2, $calls);
        [$desktop, $mobile] = array_map(static function (array $c): array {
            unset($c['params']['template']);

            return $c['params'];
        }, $calls);
        self::assertSame($desktop, $mobile);
        self::assertArrayNotHasKey('maxLocationDepth', $mobile);
        self::assertArrayNotHasKey('pathString', $mobile);
    }

    public function testMobileToggleIsSrOnlyCheckboxWithLabels(): void
    {
        $html = $this->render('@ibexadesign/layout/header.html.twig');

        self::assertMatchesRegularExpression('#<input type="checkbox" id="mobile-nav-toggle" class="sr-only"#', $html);
        self::assertMatchesRegularExpression('#<label for="mobile-nav-toggle"[^>]*aria-label="nav.openMenu"#', $html);
        self::assertMatchesRegularExpression('#<label for="mobile-nav-toggle"[^>]*aria-label="nav.closeMenu"#', $html);
    }

    public function testJsHooksAreRendered(): void
    {
        $html = $this->render('@ibexadesign/layout/header.html.twig');

        self::assertMatchesRegularExpression('#<input type="checkbox" id="mobile-nav-toggle"[^>]*data-helse="mobile-nav"#', $html);
        self::assertMatchesRegularExpression('#<label for="mobile-nav-toggle" tabindex="-1" data-helse="mobile-nav-open"#', $html);
        self::assertStringContainsString('data-helse="theme-toggle"', $html);
    }

    public function testBackdropAndPanelAreSiblingsOfHeader(): void
    {
        $html = $this->render('@ibexadesign/layout/header.html.twig');
        $headerEnd = strpos($html, '</header>');

        self::assertNotFalse($headerEnd);
        self::assertGreaterThan($headerEnd, strpos($html, 'class="mobile-nav-backdrop"'));
        self::assertGreaterThan($headerEnd, strpos($html, 'class="mobile-nav"'));
    }

    public function testHeaderHasSearchLinkHomeLinkAndToggle(): void
    {
        $html = $this->render('@ibexadesign/layout/header.html.twig');

        self::assertMatchesRegularExpression('#<a href="base.search\?"[^>]*aria-label="search.link"#', $html);
        self::assertMatchesRegularExpression('#<a href="/location/2"[^>]*aria-label="nav.logoHome"#', $html);
        self::assertStringContainsString('aria-label="nav.primary"', $html);
        self::assertStringContainsString('theme-toggle', $html);
    }

    /**
     * Without JavaScript the trigger is a plain link to the search page; the overlay script only hooks onto it.
     */
    public function testSearchTriggerIsALinkToTheSearchPageWithTheOverlayHook(): void
    {
        $html = $this->render('@ibexadesign/layout/header.html.twig');

        self::assertSame(1, preg_match_all('#<a [^>]*data-helse="search-open"[^>]*>#', $html, $m));
        self::assertStringContainsString('href="base.search?"', $m[0][0]);
        self::assertStringContainsString('aria-keyshortcuts="Meta+K Control+K"', $m[0][0]);
        self::assertStringContainsString('aria-label="search.link"', $m[0][0]);
    }

    public function testOverridingHeaderActionsKeepsTheSearchTrigger(): void
    {
        $html = $this->render('@ibexadesign/layout/header.html.twig', [], [], [
            '@ibexadesign/layout/header_actions.html.twig' => '',
        ]);

        self::assertStringContainsString('data-helse="search-open"', $html);
    }

    public function testSearchOverlayIsAModalComboboxWithItsTextsInDataAttributes(): void
    {
        $html = $this->render('@ibexadesign/layout/search_overlay.html.twig');

        self::assertMatchesRegularExpression('#<dialog class="search-overlay" data-helse="search-overlay" aria-labelledby="search-overlay-title"#', $html);
        self::assertMatchesRegularExpression('#<h2 id="search-overlay-title" class="sr-only">search.dialogTitle</h2>#', $html);
        foreach ([
            'data-suggest-url="helse.search_suggest?"',
            'data-search-url="base.search?"',
            'data-hint="search.hint"',
            'data-empty="search.empty"',
            'data-error="search.error"',
            'data-view-all="search.viewAll"',
        ] as $attribute) {
            self::assertStringContainsString($attribute, $html);
        }

        self::assertMatchesRegularExpression('#<input [^>]*role="combobox" aria-expanded="false" aria-controls="search-overlay-listbox" aria-autocomplete="list"[^>]*aria-label="search.queryLabel" placeholder="search.placeholder"#s', $html);
        self::assertMatchesRegularExpression('#<ul id="search-overlay-listbox"[^>]*role="listbox"#', $html);
        self::assertMatchesRegularExpression('#<input [^>]*maxlength="200"#', $html, 'SearchSuggestController::MAX_QUERY_LENGTH');
        self::assertMatchesRegularExpression('#role="status" aria-live="polite">search.hint</p>#', $html);
        self::assertMatchesRegularExpression('#<template data-helse="search-overlay-view-all">\s*<a class="search-overlay__view-all"#', $html);
        self::assertMatchesRegularExpression('#<button type="button"[^>]*data-helse="search-overlay-close" aria-label="search.close"#', $html);
        self::assertSame(4, substr_count($html, 'search-overlay__skeleton-row'));
        foreach (['search.navigate', 'search.open', 'search.kbdClose', 'search.kbdEsc'] as $key) {
            self::assertStringContainsString($key, $html);
        }
    }

    public function testHeaderActionsPartialIsOverridableByPath(): void
    {
        self::assertSame('', trim($this->render('@ibexadesign/layout/header_actions.html.twig')));

        $html = $this->render('@ibexadesign/layout/header.html.twig', [], [], [
            '@ibexadesign/layout/header_actions.html.twig' => '<a class="cart-slot">CART-SLOT</a>',
        ]);

        self::assertMatchesRegularExpression('#aria-label="search.link".*CART-SLOT.*id="mobile-nav-toggle"#s', $html);
    }

    public function testSingleSiteaccessRendersNoLanguageWrappers(): void
    {
        $html = $this->render('@ibexadesign/layout/header.html.twig', [], [
            'prototype_language_switch' => fn (array $o): string => $this->render($o['template'], ['siteAccessList' => [
                ['name' => 'en', 'uri' => '/en/', 'active' => true],
            ]]),
        ]);

        self::assertStringNotContainsString('mobile-nav__foot', $html);
        self::assertStringNotContainsString('site-header__language', $html);
    }

    public function testTwoSiteaccessesRenderSwitcherInBarAndPanelFooter(): void
    {
        $html = $this->render('@ibexadesign/layout/header.html.twig', [], [
            'prototype_language_switch' => fn (array $o): string => $this->render($o['template'], ['siteAccessList' => [
                ['name' => 'en', 'uri' => '/en/', 'active' => true],
                ['name' => 'fr', 'uri' => '/fr/', 'active' => false],
            ]]),
        ]);

        self::assertMatchesRegularExpression('#<div class="site-header__language">\s*<nav aria-label="nav.language"#', $html);
        self::assertMatchesRegularExpression('#<div class="mobile-nav__foot">\s*<nav aria-label="nav.language"#', $html);
    }

    public function testHeaderDelegatesLanguageSwitcherToPrototypeBase(): void
    {
        $options = [];
        $this->render('@ibexadesign/layout/header.html.twig', [], [
            'prototype_language_switch' => static function (array $o) use (&$options): string {
                $options[] = $o;

                return '';
            },
        ]);

        self::assertCount(1, $options);
        self::assertSame('@ibexadesign/parts/language_switcher.html.twig', $options[0]['template']);
    }

    public function testLanguageSwitcherMarksActiveSiteaccess(): void
    {
        $html = $this->render('@ibexadesign/parts/language_switcher.html.twig', ['siteAccessList' => [
            ['name' => 'en', 'uri' => '/en/about', 'active' => true],
            ['name' => 'fr', 'uri' => '/fr/about', 'active' => false],
        ]]);

        self::assertStringContainsString('aria-label="nav.language"', $html);
        self::assertMatchesRegularExpression('#<a href="/en/about"[^>]*aria-current="true"[^>]*>EN</a>#', $html);
        self::assertMatchesRegularExpression('#<a href="/fr/about"(?![^>]*aria-current)[^>]*>FR</a>#', $html);
    }

    public function testLanguageSwitcherIsEmptyForASingleLanguage(): void
    {
        foreach ([[], [['name' => 'en', 'uri' => '/en/', 'active' => true]]] as $list) {
            self::assertSame('', trim($this->render('@ibexadesign/parts/language_switcher.html.twig', ['siteAccessList' => $list])));
        }
    }

    public function testThemeToggleHasBothIconsAndLabel(): void
    {
        $html = $this->render('@ibexadesign/components/theme_toggle.html.twig');

        self::assertMatchesRegularExpression('#<button type="button"[^>]*aria-label="theme.toggle"#', $html);
        self::assertStringContainsString('data-helse="theme-toggle"', $html);
        self::assertMatchesRegularExpression('#theme-toggle__icon--sun">\s*<svg#', $html);
        self::assertMatchesRegularExpression('#theme-toggle__icon--moon">\s*<svg#', $html);
        self::assertStringContainsString('M20.2 14.4', $html);
    }

    /**
     * The server cannot know the visitor's theme (stored choice, the design's default, the OS), so it states none:
     * theme-toggle.js sets aria-pressed from the theme actually shown when it boots.
     */
    public function testThemeToggleLeavesAriaPressedToTheScript(): void
    {
        $html = $this->render('@ibexadesign/components/theme_toggle.html.twig');

        self::assertStringNotContainsString('aria-pressed', $html);
    }

    public function testHomeLinkFallsBackToTheSiteaccessHomeWithoutARootLocation(): void
    {
        $html = $this->render('@ibexadesign/layout/header.html.twig', [], [
            'helse_root_location' => static fn (): ?object => null,
            'helse_siteaccess_path' => static fn (string $path): string => '/en' . $path,
        ]);

        self::assertMatchesRegularExpression('#<a href="/en/"[^>]*aria-label="nav.logoHome"#', $html);
        self::assertDoesNotMatchRegularExpression('#href=""#', $html);
    }
}
