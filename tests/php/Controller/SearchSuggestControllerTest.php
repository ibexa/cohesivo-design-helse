<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Controller;

use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\SearchService;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\Field;
use Ibexa\Contracts\Core\Repository\Values\Content\Query;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\Criterion;
use Ibexa\Contracts\Core\Repository\Values\Content\Search\SearchHit;
use Ibexa\Contracts\Core\Repository\Values\Content\Search\SearchResult;
use Ibexa\Contracts\Core\Repository\Values\ContentType\ContentType;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Core\FieldType\TextBlock\Value as TextBlockValue;
use Ibexa\Core\Repository\Values\Content\Location;
use Ibexa\DesignHelse\Controller\SearchSuggestController;
use Ibexa\FieldTypeRichText\FieldType\RichText\Value as RichTextValue;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class SearchSuggestControllerTest extends TestCase
{
    private const TYPES = ['article', 'folder', 'person'];

    /** @var list<array{0: Query, 1: array<string, mixed>}> */
    private array $searchCalls = [];

    /** @var list<array{level: mixed, message: string, context: array<mixed>}> */
    private array $logged = [];

    /**
     * @param list<Content> $contents
     */
    private function controller(array $contents = [], int $totalCount = 0, ?\Throwable $failure = null): SearchSuggestController
    {
        $searchService = $this->createStub(SearchService::class);
        $searchService->method('findContent')->willReturnCallback(
            function (Query $query, array $languageFilter = []) use ($contents, $totalCount, $failure): SearchResult {
                $this->searchCalls[] = [$query, $languageFilter];
                if ($failure !== null) {
                    throw $failure;
                }

                return new SearchResult([
                    'searchHits' => array_map(static fn (Content $c): SearchHit => new SearchHit(['valueObject' => $c]), $contents),
                    'totalCount' => $totalCount,
                ]);
            }
        );

        $contentTypeService = $this->createStub(ContentTypeService::class);
        $contentTypeService->method('loadContentType')->willReturnCallback(
            function (int $id, array $languages = []): ContentType {
                self::assertSame(['eng-GB', 'nor-NO'], $languages, 'the type name is loaded in the siteaccess languages');
                $type = $this->createStub(ContentType::class);
                $type->method('getName')->willReturn('Type ' . $id);

                return $type;
            }
        );

        $locationService = $this->createStub(LocationService::class);
        $locationService->method('loadLocation')->willReturnCallback(
            static fn (int $id): Location => new Location(['id' => $id, 'pathString' => '/1/' . $id . '/'])
        );

        $config = $this->createStub(ConfigResolverInterface::class);
        $config->method('getParameter')->willReturnCallback(static fn (string $name): mixed => [
            'base_search.content_type_identifiers' => self::TYPES,
            'languages' => ['eng-GB', 'nor-NO'],
            'content.tree_root.location_id' => 2,
        ][$name]);

        $router = $this->createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturnCallback(
            static fn (string $route, array $params = []): string => $route === 'ibexa.url.alias' ? '/en/location-' . $params['locationId'] : '/unexpected'
        );

        $logger = new class($this->logged) extends AbstractLogger {
            /** @param list<array<string, mixed>> $logged */
            public function __construct(private array &$logged)
            {
            }

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->logged[] = ['level' => $level, 'message' => (string)$message, 'context' => $context];
            }
        };

        return new SearchSuggestController($searchService, $contentTypeService, $locationService, $config, $router, $logger);
    }

    /**
     * @param array<string, Field> $fields
     */
    private function content(int $id, string $name, array $fields = [], int $typeId = 7): Content
    {
        $content = $this->createStub(Content::class);
        $content->method('getId')->willReturn($id);
        $content->method('getName')->willReturn($name);
        $content->method('getContentInfo')->willReturn(new ContentInfo([
            'id' => $id,
            'contentTypeId' => $typeId,
            'mainLocationId' => $id + 100,
        ]));
        $content->method('getFieldsByLanguage')->willReturn($fields);

        return $content;
    }

    private static function field(string $identifier, string $type, object $value): Field
    {
        return new Field(['fieldDefIdentifier' => $identifier, 'fieldTypeIdentifier' => $type, 'value' => $value]);
    }

    private static function richText(string $body): RichTextValue
    {
        $document = new \DOMDocument();
        $document->loadXML(
            '<?xml version="1.0" encoding="UTF-8"?><section xmlns="http://docbook.org/ns/docbook" version="5.0-variant ezpublish-1.0">'
            . $body . '</section>'
        );

        return new RichTextValue($document);
    }

    /**
     * @return array<string, mixed>
     */
    private static function json(JsonResponse $response): array
    {
        return json_decode((string)$response->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    private static function request(mixed $q): Request
    {
        return new Request(['q' => $q]);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function tooShortQueries(): array
    {
        return [
            'empty' => [''],
            'one character' => ['a'],
            'one character padded with spaces' => ['  a  '],
            'one multibyte character' => ['ø'],
            'a lone wildcard' => ['*'],
            'not a string' => [['a', 'b']],
        ];
    }

    /**
     * @dataProvider tooShortQueries
     */
    public function testShortQueryAnswersEmptyWithoutSearching(mixed $q): void
    {
        $response = $this->controller()(self::request($q));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['hits' => [], 'totalCount' => 0], self::json($response));
        self::assertSame([], $this->searchCalls);
    }

    public function testMissingQueryAnswersEmptyWithoutSearching(): void
    {
        $response = $this->controller()(new Request());

        self::assertSame(['hits' => [], 'totalCount' => 0], self::json($response));
        self::assertSame([], $this->searchCalls);
    }

    public function testQueryIsFullTextInTreeRootVisibleAndOfSearchPageTypes(): void
    {
        $this->controller()(self::request('  helse  '));

        self::assertCount(1, $this->searchCalls);
        [$query, $languageFilter] = $this->searchCalls[0];

        self::assertSame(8, $query->limit);
        self::assertSame(['languages' => ['eng-GB', 'nor-NO'], 'useAlwaysAvailable' => true], $languageFilter);
        self::assertInstanceOf(Criterion\LogicalAnd::class, $query->query);

        $byClass = [];
        foreach ($query->query->criteria as $criterion) {
            $byClass[$criterion::class] = $criterion;
        }

        self::assertSame('helse', $byClass[Criterion\FullText::class]->value, 'the query is trimmed');
        self::assertSame(self::TYPES, $byClass[Criterion\ContentTypeIdentifier::class]->value);
        self::assertSame(['/1/2/'], $byClass[Criterion\Subtree::class]->value);
        self::assertSame([Criterion\Visibility::VISIBLE], $byClass[Criterion\Visibility::class]->value);
    }

    public function testHitShape(): void
    {
        $response = $this->controller([
            $this->content(5, 'Five habits', ['intro' => self::field('intro', 'ibexa_text', new TextBlockValue("Short\n\n  intro."))]),
            $this->content(6, 'No text', [], 9),
        ], 12)(self::request('helse'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([
            'hits' => [
                ['id' => 5, 'name' => 'Five habits', 'typeLabel' => 'Type 7', 'snippet' => 'Short intro.', 'href' => '/en/location-105'],
                ['id' => 6, 'name' => 'No text', 'typeLabel' => 'Type 9', 'snippet' => null, 'href' => '/en/location-106'],
            ],
            'totalCount' => 12,
        ], self::json($response));
    }

    public function testResponseIsPrivateAndNotStored(): void
    {
        foreach (['a', 'helse'] as $q) {
            $response = $this->controller()(self::request($q));

            self::assertSame('application/json', $response->headers->get('Content-Type'));
            // Symfony prints the directives sorted: this is `private, no-store`.
            self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        }
    }

    public function testSnippetSkipsEmptyFieldsAndOtherTypes(): void
    {
        $response = $this->controller([$this->content(5, 'A', [
            'title' => self::field('title', 'ibexa_string', new TextBlockValue('Not a text block')),
            'intro' => self::field('intro', 'ibexa_text', new TextBlockValue("  \n ")),
            'body' => self::field('body', 'ibexa_richtext', self::richText('<para>First <emphasis>para</emphasis>.</para><para>Second&amp;more.</para>')),
        ])], 1)(self::request('helse'));

        self::assertSame('First para. Second&more.', self::json($response)['hits'][0]['snippet'], 'paragraphs are spaced, inline markup is not');
    }

    public function testLongRichTextSnippetIsCutOnAWordBoundary(): void
    {
        $words = trim(str_repeat('lorem ipsum dolor sit amet ', 12)); // ~320 characters
        $response = $this->controller([$this->content(5, 'A', [
            'body' => self::field('body', 'ibexa_richtext', self::richText('<para>' . substr($words, 0, 300) . '</para>')),
        ])], 1)(self::request('helse'));

        $snippet = self::json($response)['hits'][0]['snippet'];

        self::assertLessThanOrEqual(161, mb_strlen($snippet));
        self::assertStringEndsWith('…', $snippet);
        self::assertStringStartsWith(mb_substr($snippet, 0, -1), $words, 'the cut keeps the text as it was');
        self::assertMatchesRegularExpression('/(lorem|ipsum|dolor|sit|amet)…$/', $snippet);
    }

    public function testHostileTextIsReturnedAsEscapedJson(): void
    {
        $response = $this->controller([
            $this->content(5, '<script>alert("x")</script> \'quoted\'', [
                'intro' => self::field('intro', 'ibexa_text', new TextBlockValue('<img src=x onerror=alert(1)> & co')),
            ]),
        ], 1)(self::request('<script>'));

        $raw = (string)$response->getContent();

        self::assertStringNotContainsString('<script>', $raw, 'JsonResponse hex-escapes < and >');
        self::assertStringNotContainsString('<img', $raw);
        $hit = self::json($response)['hits'][0];
        self::assertSame('<script>alert("x")</script> \'quoted\'', $hit['name'], 'names stay plain text; the JS inserts them with textContent');
        self::assertSame('<img src=x onerror=alert(1)> & co', $hit['snippet'], 'a text field is plain text: kept as typed, the JS inserts it with textContent');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function oddQueries(): array
    {
        return [
            'script tag' => ['<script>alert(1)</script>'],
            'quotes' => ['"helse\' OR 1=1 --'],
            'wildcard pair' => ['**'],
            '500 characters' => [str_repeat('helse ', 84)],
        ];
    }

    /**
     * @dataProvider oddQueries
     */
    public function testOddQueriesAreSearchedAsGivenAndAnswer200(string $q): void
    {
        $response = $this->controller()(self::request($q));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['hits' => [], 'totalCount' => 0], self::json($response));
        self::assertSame(trim(mb_substr(trim($q), 0, SearchSuggestController::MAX_QUERY_LENGTH)), $this->searchCalls[0][0]->query->criteria[0]->value);
    }

    public function testLongQueryIsCutBeforeSearching(): void
    {
        $q = str_repeat('ø', 500);
        $response = $this->controller()(self::request($q));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(200, SearchSuggestController::MAX_QUERY_LENGTH);
        self::assertSame(str_repeat('ø', 200), $this->searchCalls[0][0]->query->criteria[0]->value, 'cut by characters, not bytes');
    }

    public function testPlainTextWithALessThanSignIsKeptWhole(): void
    {
        $response = $this->controller([$this->content(5, 'A', [
            'intro' => self::field('intro', 'ibexa_text', new TextBlockValue("Dose <5 mg\n daily, then more.")),
        ])], 1)(self::request('helse'));

        self::assertSame('Dose <5 mg daily, then more.', self::json($response)['hits'][0]['snippet']);
    }

    public function testRichTextConfigurationDoesNotLeakIntoTheSnippet(): void
    {
        $response = $this->controller([$this->content(5, 'A', [
            'body' => self::field('body', 'ibexa_richtext', self::richText(
                '<para>Intro.</para>'
                . '<ezembed xlink:href="ezcontent://57" view="embed" xmlns:xlink="http://www.w3.org/1999/xlink"><ezconfig><ezvalue key="size">medium</ezvalue></ezconfig></ezembed>'
                . '<eztemplate name="youtube"><ezcontent>Caption</ezcontent><ezconfig><ezvalue key="video_url">dQw4w9WgXcQ</ezvalue></ezconfig></eztemplate>'
                . '<para ezxhtml:class="lead" xmlns:ezxhtml="http://ibexa.co/xmlns/dxp/docbook/xhtml"><ezattribute><ezvalue key="data-x">secret</ezvalue></ezattribute>Outro.</para>'
            )),
        ])], 1)(self::request('helse'));

        self::assertSame('Intro. Caption Outro.', self::json($response)['hits'][0]['snippet']);
    }

    public function testATypeErrorAlsoAnswers200WithError(): void
    {
        $response = $this->controller([], 0, new \TypeError('bad value'))(self::request('helse'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['hits' => [], 'totalCount' => 0, 'error' => true], self::json($response));
        self::assertInstanceOf(\TypeError::class, $this->logged[0]['context']['exception']);
    }

    public function testSearchFailureAnswers200WithErrorAndLogs(): void
    {
        $response = $this->controller([], 0, new \RuntimeException('Solr is down'))(self::request('helse'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['hits' => [], 'totalCount' => 0, 'error' => true], self::json($response));
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        self::assertCount(1, $this->logged);
        self::assertSame('error', $this->logged[0]['level']);
        self::assertInstanceOf(\RuntimeException::class, $this->logged[0]['context']['exception']);
    }
}
