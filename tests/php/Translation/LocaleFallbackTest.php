<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Translation;

use Ibexa\DesignHelse\Command\CheckTranslationsCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\XliffFileLoader;
use Symfony\Component\Translation\Translator;

/**
 * Cohesivo turns a siteaccess language into the request locale through `ibexa.locale.conversion_map`
 * (`fre-FR` → `fr_FR`, `nor-NO` → `no_NO`); Symfony then falls back region → language → `en`.
 * Helse ships language-only catalogues, so every regional locale must land on its language file.
 * Projects that remap `nor-NO` to `nb_NO` still get Norwegian: Symfony's parent-locale data maps `nb` to `no`.
 */
final class LocaleFallbackTest extends TestCase
{
    private const TRANSLATIONS = __DIR__ . '/../../../src/bundle/Resources/translations';

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideLocales(): iterable
    {
        yield 'fr_FR → fr' => ['fr_FR', 'Accueil'];
        yield 'no_NO (Cohesivo nor-NO) → no' => ['no_NO', 'Hjem'];
        yield 'nb_NO → nb → no' => ['nb_NO', 'Hjem'];
        yield 'de_DE → de' => ['de_DE', 'Startseite'];
        yield 'pl_PL → pl' => ['pl_PL', 'Strona główna'];
        yield 'en_GB → en' => ['en_GB', 'Home'];
        yield 'unknown → en' => ['xx_XX', 'Home'];
    }

    /**
     * @dataProvider provideLocales
     */
    public function testRegionalLocalesResolveToTheLanguageCatalogue(string $locale, string $expected): void
    {
        $translator = new Translator('en');
        $translator->setFallbackLocales(['en']);
        $translator->addLoader('xlf', new XliffFileLoader());
        foreach (CheckTranslationsCommand::LOCALES as $catalogueLocale) {
            $translator->addResource('xlf', sprintf('%s/helse.%s.xlf', self::TRANSLATIONS, $catalogueLocale), $catalogueLocale, 'helse');
        }

        self::assertSame($expected, $translator->trans('nav.home', [], 'helse', $locale));
    }
}
