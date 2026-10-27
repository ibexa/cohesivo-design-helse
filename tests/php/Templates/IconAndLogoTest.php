<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;

final class IconAndLogoTest extends TemplateTestCase
{
    private const ICON = '@ibexadesign/components/icon.html.twig';
    private const LOGO = '@ibexadesign/components/logo.html.twig';

    private const NAMES = [
        'search', 'chevron-down', 'chevron-right', 'menu', 'close', 'sun', 'moon', 'bookmark',
        'linkedin', 'instagram', 'facebook', 'x', 'article', 'blog', 'news', 'person', 'mail',
        'job', 'store', 'product', 'pdf', 'default', 'image-placeholder', 'download', 'arrow-right', 'folder',
        'copy', 'cart', 'user', 'plus', 'minus', 'trash', 'check', 'bookmark-filled', 'link', 'share', 'whatsapp', 'print', 'csv',
    ];

    public function testEveryIconRendersA24Svg(): void
    {
        foreach (self::NAMES as $name) {
            $html = $this->render(self::ICON, ['name' => $name]);
            self::assertStringContainsString('<svg', $html, $name);
            self::assertStringContainsString('viewBox="0 0 24 24"', $html, $name);
            self::assertStringContainsString('aria-hidden="true"', $html, $name);
        }
    }

    public function testStrokeIconsUseCurrentColorAndWidth(): void
    {
        foreach (['search', 'menu', 'close', 'sun', 'bookmark', 'article', 'download', 'default'] as $name) {
            $html = $this->render(self::ICON, ['name' => $name]);
            self::assertStringContainsString('stroke="currentColor"', $html, $name);
            self::assertStringContainsString('stroke-width="1.8"', $html, $name);
        }
    }

    public function testUnknownNameRendersDefaultIcon(): void
    {
        self::assertSame(
            $this->render(self::ICON, ['name' => 'default']),
            $this->render(self::ICON, ['name' => 'nope'])
        );
    }

    public function testLabelMakesIconAccessible(): void
    {
        $html = $this->render(self::ICON, ['name' => 'search', 'label' => 'icon.search']);
        self::assertStringContainsString('role="img"', $html);
        self::assertStringContainsString('<title>icon.search</title>', $html);
        self::assertStringNotContainsString('aria-hidden', $html);
    }

    public function testClassIsApplied(): void
    {
        self::assertStringContainsString('class="icon x"', $this->render(self::ICON, ['name' => 'moon', 'class' => 'x']));
    }

    public function testFullLogoHasWordmarkAndTokenFill(): void
    {
        $html = $this->render(self::LOGO, ['variant' => 'full', 'tone' => 'auto']);
        self::assertStringContainsString('HELSE', $html);
        self::assertStringContainsString('var(--logo-cyan)', $html);
        self::assertStringNotContainsString('logo--on-dark', $html);
    }

    public function testMarkVariantHasNoWordmarkButATitle(): void
    {
        $html = $this->render(self::LOGO, ['variant' => 'mark']);
        self::assertStringNotContainsString('HELSE', $html);
        self::assertStringContainsString('<title>logo.title</title>', $html);
    }

    public function testOnDarkToneAddsClass(): void
    {
        self::assertStringContainsString('logo--on-dark', $this->render(self::LOGO, ['tone' => 'on_dark']));
    }

    public function testClipPathIdsAreUniquePerRender(): void
    {
        $ids = [];
        for ($i = 0; $i < 5; ++$i) {
            preg_match('/clipPath id="([^"]+)"/', $this->render(self::LOGO), $m);
            $ids[$m[1]] = true;
        }
        self::assertGreaterThan(1, count($ids));
    }

    public function testCmsSourceDelegatesToPrototypeLogo(): void
    {
        $args = [];
        $html = $this->render(self::LOGO, [], [
            'helse_logo_source' => static fn (): string => 'cms',
            'prototype_logo' => static function (...$a) use (&$args): string {
                $args = $a;

                return '<img class="stub-logo">';
            },
        ]);
        self::assertSame('<img class="stub-logo">', trim($html));
        self::assertSame(['helse-logo'], $args);
    }

    public function testLogoPartRendersLinkedImage(): void
    {
        $html = $this->render('@ibexadesign/parts/logo.html.twig', [
            'location' => (object)['id' => 2],
            'uri' => '/var/logo.png',
            'class' => 'header__logo',
        ]);
        self::assertStringContainsString('<a href="ibexa.url.alias?locationId=2" class="header__logo">', $html);
        self::assertStringContainsString('<img src="/var/logo.png" alt="logo.alt"', $html);
    }
}
