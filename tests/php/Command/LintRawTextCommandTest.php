<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Command;

use Ibexa\DesignHelse\Command\LintRawTextCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

final class LintRawTextCommandTest extends TestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/helse-lint-raw-text-' . bin2hex(random_bytes(4));
        mkdir($this->tmp, 0777, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->tmp);
    }

    public function testFlagsRawTextNodes(): void
    {
        $tester = $this->lint("{% trans_default_domain 'helse' %}\n<div>\n    <span>Search</span>\n</div>");

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('t.html.twig:3', $tester->getDisplay());
        self::assertStringContainsString('Search', $tester->getDisplay());
    }

    public function testFlagsRawAccessibleAttributes(): void
    {
        $tester = $this->lint('<button aria-label="Close" class="{{ cls }}"></button>');

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('aria-label="Close"', $tester->getDisplay());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideCleanTemplates(): iterable
    {
        yield 'translated text' => ["{% trans_default_domain 'helse' %}<span>{{ 'header.search'|trans }}</span>"];
        yield 'translated attribute' => [<<<'TWIG'
            <a href="{{ path('x') }}" aria-label="{{ 'header.search'|trans }}" title="{{ name }}">{{ name }}</a>
            TWIG];
        yield 'exempted line' => ['<span class="logo__wordmark">HELSE</span>{# helse:raw-ok #}'];
        yield 'twig comments and code' => ["{# Some comment text #}\n{% set label = 'Not output' %}{% if a %}{{ a }}{% endif %}"];
        yield 'inline script' => ["<script>(function(){try{var t=localStorage.getItem('helse-theme');}catch(e){}})();</script>"];
        yield 'inline style' => ['<noscript><style>.reveal { opacity: 1 !important; }</style></noscript>'];
        yield 'svg markup' => ['<svg viewBox="0 0 24 24" class="icon" aria-hidden="true"><path d="M12 2L2 7l10 5 10-5-10-5z" stroke-linecap="round"/></svg>'];
        yield 'class, data and html comment' => ["<div class=\"page-transition reveal\" data-theme-toggle data-label=\"Open\"><!-- note text --></div>"];
        yield 'entities and punctuation' => ['<span>&nbsp;&copy; · — {{ year }}</span>'];
        yield 'tag split by an expression' => ['<{{ tag }} class="card"{% if href %} href="{{ href }}"{% endif %} data-x="{{ y }}">{{ title }}</{{ tag }}>'];
        yield 'multi-line tag' => ["<a\n    href=\"{{ href }}\"\n    class=\"x\"\n>{{ label }}</a>"];
    }

    /**
     * @dataProvider provideCleanTemplates
     */
    public function testPassesTemplatesWithoutRawText(string $source): void
    {
        $tester = $this->lint($source);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
    }

    public function testFlagsLiteralTextMixedIntoAnAttribute(): void
    {
        $tester = $this->lint('<img src="{{ src }}" alt="{{ name }} photo">');

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
    }

    public function testShippedTemplatesPass(): void
    {
        $tester = new CommandTester(new LintRawTextCommand());
        $tester->execute([]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
    }

    private function lint(string $source): CommandTester
    {
        file_put_contents($this->tmp . '/t.html.twig', $source);
        $tester = new CommandTester(new LintRawTextCommand());
        $tester->execute(['--path' => [$this->tmp]]);

        return $tester;
    }
}
