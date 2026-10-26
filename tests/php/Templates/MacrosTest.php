<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;

/**
 * components/_macros.html.twig: the URL allow-list, the embed link attributes and the file size.
 */
final class MacrosTest extends TemplateTestCase
{
    /**
     * @param array<string, mixed> $context
     */
    private function call(string $expression, array $context): string
    {
        return $this->render('probe', $context, [], [
            'probe' => "{% import '@ibexadesign/components/_macros.html.twig' as helpers %}[{{ " . $expression . ' }}]',
        ]);
    }

    /**
     * @return iterable<string, array{mixed, bool, string}>
     */
    public static function hrefs(): iterable
    {
        yield 'https' => ['https://example.org/a?b=1', false, 'https://example.org/a?b=1'];
        yield 'site-relative' => ['/en/promo', false, '/en/promo'];
        yield 'anchor' => ['#top', false, '#top'];
        yield 'mail' => ['mailto:info@helse.test', false, 'mailto:info@helse.test'];
        yield 'relative path' => ['promo/page', false, 'promo/page'];
        yield 'trimmed' => ['  /en  ', false, '/en'];
        yield 'javascript' => ['javascript:alert(1)', false, ''];
        yield 'javascript, mixed case and space' => [' JavaScript:alert(1)', false, ''];
        yield 'tab in the scheme' => ["java\tscript:alert(1)", false, ''];
        yield 'newline in the scheme' => ["java\nscript:alert(1)", false, ''];
        yield 'carriage return in the scheme' => ["java\rscript:alert(1)", false, ''];
        yield 'leading control character' => ["\x01javascript:alert(1)", false, ''];
        yield 'leading whitespace and controls' => [" \t\n\x0Bjavascript:alert(1)", false, ''];
        yield 'mixed case vbscript' => ['VbScRiPt:msgbox(1)', false, ''];
        yield 'data' => ['data:text/html,x', false, ''];
        yield 'protocol-relative' => ['//evil.example/login', false, ''];
        yield 'protocol-relative, backslash' => ['/\\evil.example/login', false, ''];
        yield 'protocol-relative, two backslashes' => ['\\\\evil.example', false, ''];
        yield 'protocol-relative, leading space' => ['  //evil.example', false, ''];
        yield 'protocol-relative, tab between the slashes' => ["/\t/evil.example", false, ''];
        yield 'protocol-relative behind a control character' => ["\x01//evil.example", false, ''];
        yield 'site-relative with a double slash later on' => ['/en//promo', false, '/en//promo'];
        yield 'query only' => ['?page=2', false, '?page=2'];
        yield 'phone' => ['tel:+4712345678', false, 'tel:+4712345678'];
        yield 'null' => [null, false, ''];
        yield 'web only: https' => ['https://x.com/a', true, 'https://x.com/a'];
        yield 'web only: relative' => ['/en/promo', true, ''];
        yield 'web only: no host' => ['https://', true, ''];
        yield 'web only: control character' => ["https://x.com/\x01a", true, ''];
    }

    /**
     * @dataProvider hrefs
     */
    public function testSafeHrefAllowListsUrls(mixed $url, bool $webOnly, string $expected): void
    {
        self::assertSame('[' . $expected . ']', $this->call('helpers.safe_href(url, web_only)', ['url' => $url, 'web_only' => $webOnly]));
    }

    public function testSafeHrefIsEscapedOnceWhereItIsPrinted(): void
    {
        $html = $this->render('probe', ['url' => '/a?x=1&y="2"'], [], [
            'probe' => "{% import '@ibexadesign/components/_macros.html.twig' as helpers %}{% set href = helpers.safe_href(url) ~ '' %}<a href=\"{{ href }}\">",
        ]);

        self::assertSame('<a href="/a?x=1&amp;y=&quot;2&quot;">', $html);
    }

    public function testLinkAttrsPrintsTargetRelAndTitleEscaped(): void
    {
        self::assertSame(
            '[ target="_blank" rel="noopener noreferrer" title="A &quot;b&quot;"]',
            $this->call('helpers.link_attrs(link)', ['link' => ['href' => '/x', 'target' => '_blank', 'title' => 'A "b"']]),
        );
        self::assertSame('[ target="_self"]', $this->call('helpers.link_attrs(link)', ['link' => ['target' => '_self']]));
        self::assertSame('[]', $this->call('helpers.link_attrs(link)', ['link' => null]));
    }

    /**
     * @return iterable<string, array{?int, string}>
     */
    public static function sizes(): iterable
    {
        yield 'zero' => [0, '0 file.unit.b'];
        yield 'bytes' => [512, '512 file.unit.b'];
        yield 'kilobytes, one decimal below 10' => [1536, '1.5 file.unit.kb'];
        yield 'kilobytes, whole above 10' => [20480, '20 file.unit.kb'];
        yield 'megabytes' => [5242880, '5.0 file.unit.mb'];
        yield 'gigabytes' => [13958643712, '13 file.unit.gb'];
        yield 'unknown' => [null, ''];
        yield 'negative' => [-1, ''];
    }

    /**
     * @dataProvider sizes
     */
    public function testFileSizeFollowsHeadlessFormatBytesWithTranslatedUnits(?int $bytes, string $expected): void
    {
        self::assertSame('[' . $expected . ']', $this->call('helpers.file_size(bytes)', ['bytes' => $bytes]));
    }

    /**
     * @return iterable<string, array{mixed, bool}>
     */
    public static function externals(): iterable
    {
        yield 'https' => ['https://example.org/a', true];
        yield 'http, upper case' => ['HTTP://example.org', true];
        yield 'leading space' => [' https://example.org', true];
        yield 'site-relative' => ['/en/promo', false];
        yield 'relative path' => ['promo/page', false];
        yield 'anchor' => ['#top', false];
        yield 'protocol-relative' => ['//example.org', false];
        yield 'mail' => ['mailto:a@b.test', false];
        yield 'a path that merely starts with http' => ['/httpd/x', false];
        yield 'a relative path that starts with http' => ['http-guide/x', false];
        yield 'empty' => ['', false];
        yield 'null' => [null, false];
    }

    /**
     * @dataProvider externals
     */
    public function testIsExternalIsAbsoluteHttpOnly(mixed $url, bool $expected): void
    {
        self::assertSame('[' . ($expected ? 'true' : '') . ']', $this->call('helpers.is_external(url)', ['url' => $url]));
    }
}
