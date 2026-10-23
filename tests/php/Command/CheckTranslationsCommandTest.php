<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Command;

use Ibexa\DesignHelse\Command\CheckTranslationsCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

final class CheckTranslationsCommandTest extends TestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/helse-check-translations-' . bin2hex(random_bytes(4));
        mkdir($this->tmp . '/views/helse', 0777, true);
        mkdir($this->tmp . '/translations', 0777, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->tmp);
    }

    public function testFailsWhenAUsedKeyIsMissingFromALocaleAndPassesOnceAdded(): void
    {
        $this->template('header.html.twig', "{% trans_default_domain 'helse' %}<a>{{ 'header.search'|trans }}</a>");
        foreach (CheckTranslationsCommand::LOCALES as $locale) {
            $this->catalogue($locale, $locale === 'pl' ? [] : ['header.search' => 'Search ' . $locale]);
        }

        $tester = $this->check();
        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertMatchesRegularExpression('/header\.search.*\bpl\b/', $tester->getDisplay());

        $this->catalogue('pl', ['header.search' => 'Szukaj']);
        $tester = $this->check();
        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
    }

    public function testFailsWhenAnEnglishKeyIsMissingFromAnotherLocale(): void
    {
        $this->template('header.html.twig', "{% trans_default_domain 'helse' %}{{ 'header.search'|trans }}");
        foreach (CheckTranslationsCommand::LOCALES as $locale) {
            $messages = ['header.search' => 'Search'];
            if ($locale !== 'it') {
                $messages['footer.extra'] = 'Extra';
            }
            $this->catalogue($locale, $messages);
        }

        $tester = $this->check();
        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertMatchesRegularExpression('/footer\.extra.*\bit\b/', $tester->getDisplay());
    }

    public function testWarnsOnUnusedEnglishKeysWithoutFailing(): void
    {
        $this->template('header.html.twig', "{% trans_default_domain 'helse' %}{{ 'header.search'|trans }}");
        foreach (CheckTranslationsCommand::LOCALES as $locale) {
            $this->catalogue($locale, ['header.search' => 'Search', 'orphan.key' => 'Orphan']);
        }

        $tester = $this->check();
        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('orphan.key', $tester->getDisplay());
    }

    public function testKeysPassedToIncludedTemplatesAsTextArgumentsAreExtracted(): void
    {
        $this->template('search.html.twig', "{% trans_default_domain 'helse' %}{% include 'x' with { label: 'search.placeholder', other: 'not.a.key' } %}");
        foreach (CheckTranslationsCommand::LOCALES as $locale) {
            $this->catalogue($locale, $locale === 'pl' ? [] : ['search.placeholder' => 'Search']);
        }

        $tester = $this->check();
        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertMatchesRegularExpression('/search\.placeholder.*\bpl\b/', $tester->getDisplay());
        self::assertStringNotContainsString('not.a.key', $tester->getDisplay());
    }

    public function testUnknownTagsDoNotAbortExtractionOfTheRestOfTheFile(): void
    {
        $this->template('x.html.twig', "{% trans_default_domain 'helse' %}{% ibexa_unknown_tag foo %}{{ 'x.one'|trans }}{% endibexa_unknown_tag %}{{ ibexa_unknown_fn() }}");
        foreach (CheckTranslationsCommand::LOCALES as $locale) {
            $this->catalogue($locale, $locale === 'pl' ? [] : ['x.one' => 'One']);
        }

        $tester = $this->check();
        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertMatchesRegularExpression('/x\.one.*\bpl\b/', $tester->getDisplay());
        self::assertStringNotContainsString('does not parse', $tester->getDisplay());
    }

    public function testKeysBuiltFromALiteralPrefixCountAsUsed(): void
    {
        $this->template('footer.html.twig', "{% trans_default_domain 'helse' %}{{ ('footer.social.' ~ network)|trans }}");
        foreach (CheckTranslationsCommand::LOCALES as $locale) {
            $this->catalogue($locale, ['footer.social.x' => 'X']);
        }

        $tester = $this->check();
        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringNotContainsString('footer.social.x', $tester->getDisplay());
    }

    public function testFailsWhenATemplateTranslatesOutsideTheHelseDomain(): void
    {
        $this->template('header.html.twig', "{{ 'header.search'|trans }}");
        foreach (CheckTranslationsCommand::LOCALES as $locale) {
            $this->catalogue($locale, ['header.search' => 'Search']);
        }

        $tester = $this->check();
        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('messages', $tester->getDisplay());
    }

    public function testFailsWhenATemplateDoesNotParse(): void
    {
        $this->template('broken.html.twig', "{% trans_default_domain 'helse' %}{% if %}");
        foreach (CheckTranslationsCommand::LOCALES as $locale) {
            $this->catalogue($locale, []);
        }

        $tester = $this->check();
        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('broken.html.twig', $tester->getDisplay());
    }

    /** Replaces the former TranslationKeysTest: the shipped templates and catalogues pass the gate. */
    public function testShippedTemplatesAndCataloguesPass(): void
    {
        $tester = new CommandTester(new CheckTranslationsCommand());
        $tester->execute([]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
    }

    private function check(): CommandTester
    {
        $tester = new CommandTester(new CheckTranslationsCommand($this->tmp . '/views', $this->tmp . '/translations'));
        $tester->execute([]);

        return $tester;
    }

    private function template(string $name, string $source): void
    {
        file_put_contents($this->tmp . '/views/helse/' . $name, $source);
    }

    /**
     * @param array<string, string> $messages
     */
    private function catalogue(string $locale, array $messages): void
    {
        $units = '';
        foreach ($messages as $key => $text) {
            $units .= sprintf('<trans-unit id="%1$s" resname="%1$s"><source>%1$s</source><target>%2$s</target></trans-unit>', $key, $text);
        }
        file_put_contents(
            sprintf('%s/translations/helse.%s.xlf', $this->tmp, $locale),
            sprintf('<?xml version="1.0" encoding="UTF-8"?><xliff xmlns="urn:oasis:names:tc:xliff:document:1.2" version="1.2"><file source-language="en" target-language="%s" datatype="plaintext" original="helse.%1$s.xlf"><body>%s</body></file></xliff>', $locale, $units)
        );
    }
}
