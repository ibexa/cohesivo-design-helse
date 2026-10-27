<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;

final class LanguageSwitcherTest extends TemplateTestCase
{
    public function testLinksComeFromTheTranslationAwareList(): void
    {
        $html = $this->render('@ibexadesign/parts/language_switcher.html.twig', ['links' => [
            ['siteaccess' => 'en', 'language' => 'eng-GB', 'name' => 'en', 'href' => '/en/our-mission', 'active' => false],
            ['siteaccess' => 'fr', 'language' => 'fre-FR', 'name' => 'fr', 'href' => '/fr/nos-mission', 'active' => true],
            ['siteaccess' => 'de', 'language' => 'ger-DE', 'name' => 'Deutsch', 'href' => '/de/', 'active' => false],
        ]]);

        self::assertStringContainsString('aria-label="nav.language"', $html);
        self::assertMatchesRegularExpression('#<a href="/en/our-mission"(?![^>]*aria-current)[^>]*>EN</a>#', $html);
        self::assertMatchesRegularExpression('#<a href="/fr/nos-mission"[^>]*aria-current="true"[^>]*>FR</a>#', $html);
        self::assertMatchesRegularExpression('#<a href="/de/"[^>]*>Deutsch</a>#', $html);
        self::assertSame(1, substr_count($html, 'aria-current'));
        self::assertStringContainsString('<a href="/fr/nos-mission" hreflang="fre-FR"', $html);
    }

    public function testIsEmptyForASingleLanguage(): void
    {
        foreach ([[], [['siteaccess' => 'en', 'language' => 'eng-GB', 'name' => 'en', 'href' => '/en/', 'active' => true]]] as $links) {
            self::assertSame('', trim($this->render('@ibexadesign/parts/language_switcher.html.twig', ['links' => $links])));
        }
    }
}
