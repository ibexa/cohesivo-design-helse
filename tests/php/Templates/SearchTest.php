<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;
use Pagerfanta\Adapter\FixedAdapter;
use Pagerfanta\Pagerfanta;
use Symfony\Bridge\Twig\Extension\FormExtension;
use Symfony\Bridge\Twig\Form\TwigRendererEngine;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormRenderer;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\FormView;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

/**
 * The search page (`full/search.html.twig`) with the variables prototype-base's SearchController passes: a GET form
 * named `search`, a list of Content and a Pagerfanta. The form is a real Symfony form so the Helse form theme runs.
 */
final class SearchTest extends TemplateTestCase
{
    private const VIEW = '@ibexadesign/full/search.html.twig';

    protected function configureTwig(Environment $twig): void
    {
        $loader = $twig->getLoader();
        self::assertInstanceOf(ChainLoader::class, $loader);
        $loader->addLoader(new FilesystemLoader(dirname(__DIR__, 3) . '/vendor/symfony/twig-bridge/Resources/views/Form'));

        $twig->addExtension(new FormExtension());
        $engine = new TwigRendererEngine(['form_div_layout.html.twig'], $twig);
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([FormRenderer::class => static fn (): FormRenderer => new FormRenderer($engine)]));
    }

    /**
     * Keys come back with their parameters (`search.noResults[%q%=…]`), so a test sees what reaches each sink.
     */
    protected function translator(): TranslatorInterface
    {
        return new class() implements TranslatorInterface {
            public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
            {
                $out = $id;
                foreach ($parameters as $name => $value) {
                    $out .= '[' . $name . '=' . $value . ']';
                }

                return $out;
            }

            public function getLocale(): string
            {
                return 'en';
            }
        };
    }

    private static function form(string $query = ''): FormView
    {
        return Forms::createFormFactoryBuilder()->getFormFactory()
            ->createNamedBuilder('search', FormType::class, ['query' => $query, 'page' => 1, 'limit' => 10], ['method' => 'GET'])
            ->add('query', TextType::class, ['required' => false])
            ->add('page', HiddenType::class)
            ->add('limit', HiddenType::class)
            ->getForm()
            ->createView();
    }

    /**
     * @param list<string> $types content type identifier of each result
     *
     * @return list<object>
     */
    private static function results(array $types, ?int $withoutLocation = null): array
    {
        $results = [];
        foreach ($types as $i => $type) {
            $results[] = (object)[
                'id' => 500 + $i,
                'contentInfo' => (object)[
                    'mainLocationId' => $i === $withoutLocation ? null : 100 + $i,
                    'contentType' => (object)['identifier' => $type],
                ],
            ];
        }

        return $results;
    }

    private static function pager(int $page = 1, int $total = 4): Pagerfanta
    {
        $pager = new Pagerfanta(new FixedAdapter($total, []));
        $pager->setMaxPerPage(10);
        $pager->setCurrentPage($page);

        return $pager;
    }

    /**
     * @param array<string, mixed> $context
     * @param list<array<string, mixed>> $cards
     */
    private function view(array $context, array &$cards = []): string
    {
        return $this->render(self::VIEW, $context, [
            'render' => static function (array $reference) use (&$cards): string {
                if (!isset($reference['params']['locationId'])) {
                    return ''; // the header renders sub-requests too
                }
                $cards[] = $reference['params'];

                return '<div class="card-stub"></div>';
            },
        ]);
    }

    public function testWithoutAQueryItShowsTheFormAndThePrompt(): void
    {
        $html = $this->view(['form' => self::form()]);

        self::assertStringContainsString('search.noQueryHeading', $html);
        self::assertStringContainsString('search.noQueryBody', $html);
        self::assertStringContainsString('search.h1Fallback', $html);
        self::assertStringNotContainsString('search.h1Prefix', $html);
        self::assertStringNotContainsString('count.results', $html);
        self::assertStringNotContainsString('search-groups', $html);
        self::assertMatchesRegularExpression('#<form name="search" method="get" class="search-form" role="search" aria-label="search.formLabel"#', $html);
        self::assertMatchesRegularExpression('#<input type="search" id="search_query" name="search\[query\]" class="helse-form__input search-form__input"#', $html, 'the Helse form theme styles the field');
        self::assertMatchesRegularExpression('#<input type="search" id="search_query" name="search\[query\]"[^>]*minlength="2"[^>]*placeholder="search.placeholder"#', $html);
        self::assertStringContainsString('aria-label="search.pageQueryLabel"', $html);
        self::assertMatchesRegularExpression('#<button type="submit" class="btn btn--primary[^"]*">\s*search.submit\s*</button>#', $html, 'a plain submit, no script needed');
        self::assertStringNotContainsString('name="search[page]"', $html, 'a new search starts on page 1');
    }

    public function testResultsAreGroupedBySizeWithOneCardEachAndStaggeredReveal(): void
    {
        $cards = [];
        $html = $this->view([
            'form' => self::form('helse'),
            'results' => self::results(['person', 'article', 'article', 'article']),
            'pager' => self::pager(),
        ], $cards);

        self::assertSame(4, substr_count($html, 'card-stub'));
        self::assertSame([101, 102, 103, 100], array_column($cards, 'locationId'), 'the articles, then the person');
        self::assertSame(['card'], array_unique(array_column($cards, 'viewType')));
        self::assertLessThan(strpos($html, 'sectionEyebrow.person'), strpos($html, 'sectionEyebrow.article'), 'the larger group comes first');
        self::assertStringContainsString('section.article', $html);
        self::assertStringContainsString('section.person', $html);
        self::assertMatchesRegularExpression('#<section class="search-group reveal" style="--reveal-delay: 0ms">.*sectionEyebrow\.article.*<section class="search-group reveal" style="--reveal-delay: 80ms">.*sectionEyebrow\.person#s', $html);
        self::assertStringNotContainsString('listing-grid__item reveal', $html, 'the group reveals, not each card');
        self::assertStringContainsString('count.results', $html);
        self::assertStringContainsString('search.forPrefix', $html);
    }

    public function testGroupsOfTheSameSizeAreOrderedByTypeIdentifier(): void
    {
        $html = $this->view(['form' => self::form('helse'), 'results' => self::results(['news', 'article', 'person']), 'pager' => self::pager()]);

        self::assertLessThan(strpos($html, 'sectionEyebrow.news'), strpos($html, 'sectionEyebrow.article'));
        self::assertLessThan(strpos($html, 'sectionEyebrow.person'), strpos($html, 'sectionEyebrow.news'));
    }

    public function testATypeWithoutKeysFallsBackToTheDefaultHeading(): void
    {
        $html = $this->view(['form' => self::form('helse'), 'results' => self::results(['event', 'product']), 'pager' => self::pager(1, 2)]);

        self::assertStringContainsString('sectionEyebrow.default', $html);
        self::assertStringNotContainsString('section.event', $html);
        self::assertStringContainsString('section.product', $html, 'a base_search type has its own keys');
    }

    public function testRevealDelayStopsAtTheFourthStep(): void
    {
        $types = ['a', 'b', 'c', 'd', 'e', 'f'];
        $html = $this->view(['form' => self::form('helse'), 'results' => self::results($types), 'pager' => self::pager(1, 6)]);

        foreach ([0, 80, 160, 240, 320] as $delay) {
            self::assertStringContainsString('--reveal-delay: ' . $delay . 'ms', $html);
        }
        self::assertSame(2, substr_count($html, '--reveal-delay: 320ms'), 'the 5th and 6th group');
        self::assertStringNotContainsString('--reveal-delay: 400ms', $html);
    }

    public function testAResultWithoutAMainLocationIsSkipped(): void
    {
        $cards = [];
        $html = $this->view(['form' => self::form('helse'), 'results' => self::results(['article', 'article'], 0), 'pager' => self::pager()], $cards);

        self::assertSame([101], array_column($cards, 'locationId'));
        self::assertSame(1, substr_count($html, 'card-stub'));
    }

    public function testOnlyResultsWithoutALocationShowTheNoResultsState(): void
    {
        $html = $this->view(['form' => self::form('helse'), 'results' => self::results(['article'], 0), 'pager' => self::pager()]);

        self::assertStringContainsString('search.noResults', $html);
        self::assertStringNotContainsString('search-group', $html);
    }

    public function testNoResultsShowsTheEmptyStateAndKeepsTheQueryInTheInput(): void
    {
        $html = $this->view(['form' => self::form('zzzz'), 'results' => [], 'pager' => self::pager(1, 0)]);

        self::assertStringContainsString('empty-state', $html);
        self::assertStringContainsString('search.noResults', $html);
        self::assertStringNotContainsString('search-group', $html);
        self::assertStringContainsString('value="zzzz"', $html);
        self::assertStringContainsString('search.h1Prefix', $html);
    }

    public function testAnInvalidFormShowsThePromptAndNeverSearches(): void
    {
        $form = self::form();
        $html = $this->view(['form' => $form, 'results' => null]);

        self::assertStringContainsString('search.noQueryHeading', $html);
    }

    public function testTheErrorStateUsesItsOwnKeys(): void
    {
        $html = $this->view(['form' => self::form('helse'), 'error' => true]);

        self::assertStringContainsString('search.errorHeading', $html);
        self::assertStringContainsString('search.errorBody', $html);
        self::assertStringNotContainsString('search.noResults', $html);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function hostileQueries(): iterable
    {
        yield 'script' => ['<script>alert(1)</script>'];
        yield 'quotes' => ['"\' onfocus=alert(1) x="'];
        yield 'wildcard' => ['*'];
        yield 'one character' => ['a'];
        yield 'long' => [str_repeat('x', 500)];
        yield 'markup in attribute' => ['"><img src=x onerror=alert(1)>'];
    }

    /**
     * @dataProvider hostileQueries
     */
    public function testAHostileQueryIsEscapedEverywhere(string $query): void
    {
        foreach ([[], self::results(['article'])] as $results) {
            $html = $this->view(['form' => self::form($query), 'results' => $results, 'pager' => self::pager(1, $results === [] ? 0 : 1)]);

            if (htmlspecialchars($query) !== $query) {
                self::assertStringNotContainsString($query, $html, 'only the escaped form may appear');
            }
            self::assertStringContainsString('search-hero__query', $html);
        }
    }

    public function testTheQueryIsEscapedInTheHeading(): void
    {
        $html = $this->view(['form' => self::form('<script>'), 'results' => [], 'pager' => self::pager(1, 0)]);

        self::assertMatchesRegularExpression('#<h1 class="search-hero__title">\s*search.h1Prefix\s*<span class="search-hero__query">&ldquo;&lt;script&gt;&rdquo;</span>#', $html);
    }

    public function testPaginationKeepsTheQuery(): void
    {
        $html = $this->view(['form' => self::form('a&b c'), 'results' => self::results(['article']), 'pager' => self::pager(2, 25)]);

        self::assertStringContainsString('href="/en/listing?search%5Bquery%5D=a%26b%20c&amp;search%5Bpage%5D=3" rel="next"', $html);
        self::assertStringContainsString('href="/en/listing?search%5Bquery%5D=a%26b%20c" rel="prev"', $html);
    }

    public function testTheTitleNamesTheSearchAndEscapesTheQuery(): void
    {
        self::assertStringContainsString('<title>search.metaTitle · meta.site_name_fallback</title>', $this->view(['form' => self::form()]));
        self::assertStringContainsString('<title>search.metaTitlePrefix[%q%=helse] · meta.site_name_fallback</title>', $this->view(['form' => self::form('helse'), 'results' => [], 'pager' => self::pager(1, 0)]));
        $hostile = $this->view(['form' => self::form('</title><script>x</script>'), 'results' => [], 'pager' => self::pager(1, 0)]);
        self::assertStringContainsString('[%q%=&lt;/title&gt;&lt;script&gt;x&lt;/script&gt;]', $hostile);
        self::assertStringNotContainsString('</title><script>x', $hostile);
    }

    public function testTheMessagesCarryTheQueryEscaped(): void
    {
        $results = $this->view(['form' => self::form('<script>x</script>'), 'results' => [], 'pager' => self::pager(1, 0)]);
        self::assertStringContainsString('search.noResults[%q%=&lt;script&gt;x&lt;/script&gt;]', $results);
        $error = $this->view(['form' => self::form('<script>x</script>'), 'error' => true]);
        self::assertStringContainsString('search.errorBody[%q%=&lt;script&gt;x&lt;/script&gt;]', $error);
    }
}
