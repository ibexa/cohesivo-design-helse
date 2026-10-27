<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;

/**
 * prototype-base's ExceptionSubscriber renders these with no variables at all, so every test uses an empty context
 * (strict_variables is on in the harness).
 */
final class ErrorPagesTest extends TemplateTestCase
{
    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function pages(): iterable
    {
        yield '404' => ['404', '404', 'notFound', 'brand'];
        yield '403' => ['403', '403', 'forbidden', 'brand'];
        yield 'general' => ['general', '500', 'error.generic', 'danger'];
    }

    /**
     * @dataProvider pages
     */
    public function testRendersWithAnEmptyContext(string $template, string $code, string $keyPrefix, string $tone): void
    {
        $html = $this->render('@ibexadesign/exceptions/' . $template . '.html.twig');

        self::assertStringContainsString('<p class="error-page__code" aria-hidden="true">' . $code . '</p>', $html);
        self::assertStringContainsString('error-page--' . $tone, $html);
        self::assertStringContainsString($keyPrefix . '.eyebrow', $html);
        self::assertMatchesRegularExpression('#<h1 class="error-page__title">' . preg_quote($keyPrefix, '#') . '\.heading</h1>#', $html);
        self::assertStringContainsString($keyPrefix . '.message', $html);
        self::assertSame(2, substr_count($html, 'class="error-page__blob '));
    }

    /**
     * @dataProvider pages
     */
    public function testIsNotIndexedAndNamedInTheTitle(string $template, string $code, string $keyPrefix): void
    {
        $html = $this->render('@ibexadesign/exceptions/' . $template . '.html.twig');

        self::assertSame(1, substr_count($html, '<meta name="robots" content="noindex">'));
        // The pagelayout's meta takes `page_title` when there is no content.
        self::assertMatchesRegularExpression('#<title>' . preg_quote($keyPrefix, '#') . '\.heading · #', $html);
        self::assertStringContainsString('<main id="main"', $html, 'inside the Helse pagelayout');
    }

    public function testNotFoundHasTwoButtonsHomeAndSearch(): void
    {
        $html = $this->render('@ibexadesign/exceptions/404.html.twig');

        self::assertSame(2, substr_count($html, 'class="btn btn--'));
        self::assertStringContainsString('notFound.heading', $html);
        self::assertMatchesRegularExpression('#<a class="btn btn--primary btn--lg" href="/location/2">notFound\.home</a>#', $html);
        self::assertMatchesRegularExpression('#<a class="btn btn--secondary btn--lg" href="base\.search\?">notFound\.search</a>#', $html);
    }

    public function testForbiddenOffersTheLoginRoute(): void
    {
        $html = $this->render('@ibexadesign/exceptions/403.html.twig');

        self::assertMatchesRegularExpression('#<a class="btn btn--primary btn--lg" href="/location/2">forbidden\.home</a>#', $html);
        self::assertMatchesRegularExpression('#<a class="btn btn--secondary btn--lg" href="login\?">forbidden\.login</a>#', $html);
    }

    public function testGeneralRetriesTheRequestUriAndOffersHome(): void
    {
        $html = $this->render('@ibexadesign/exceptions/general.html.twig');

        self::assertMatchesRegularExpression('#<a class="btn btn--primary btn--lg" href="https://example\.test/en/listing">error\.retry</a>#', $html);
        self::assertMatchesRegularExpression('#<a class="btn btn--secondary btn--lg" href="/location/2">error\.home</a>#', $html);
    }

    public function testRequestUriIsEscapedInTheRetryLink(): void
    {
        $html = $this->render('@ibexadesign/exceptions/general.html.twig', [
            'app' => (object)['request' => (object)['locale' => 'en', 'uri' => 'https://example.test/en/x?a="><script>alert(1)</script>']],
        ]);

        self::assertStringNotContainsString('<script>alert(1)', $html);
        self::assertStringContainsString('&quot;&gt;&lt;script&gt;', $html);
    }

    public function testSecondaryButtonIsOptional(): void
    {
        $html = $this->render('@ibexadesign/exceptions/_error_page.html.twig', [
            'code_label' => '418', 'eyebrow' => 'e', 'heading' => 'h', 'message' => 'm',
            'primary' => ['href' => '/p', 'label' => 'go'], 'secondary' => null,
        ]);

        self::assertSame(1, substr_count($html, 'class="btn btn--'));
        self::assertStringContainsString('error-page--brand', $html, 'brand is the default tone');
    }

    /**
     * The 403 page is what a visitor who cannot read a page sees, so it must not need the site root either.
     *
     * @dataProvider pages
     */
    public function testHomeButtonFallsBackToTheSiteaccessHomeWithoutARootLocation(string $template, string $code, string $keyPrefix): void
    {
        $html = $this->render('@ibexadesign/exceptions/' . $template . '.html.twig', [], [
            'helse_root_location' => static fn (): ?object => null,
            'helse_siteaccess_path' => static fn (string $path): string => '/en' . $path,
        ]);

        $key = $template === 'general' ? 'error.home' : $keyPrefix . '.home';
        self::assertMatchesRegularExpression('#<a class="btn btn--(primary|secondary) btn--lg" href="/en/">' . preg_quote($key, '#') . '</a>#', $html);
        self::assertDoesNotMatchRegularExpression('#href=""#', $html);
    }
}
