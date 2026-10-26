<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Controller;

use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\SearchService;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\Content\Query;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\Criterion;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * JSON suggestions for the ⌘K search overlay (layout/search_overlay.html.twig, modules/search-overlay.js), the Twig
 * counterpart of the headless `/api/search` route.
 *
 * A plain invokable class on purpose: prototype-base's SearchController extends the AdminUi controller, whose access
 * check sends anonymous visitors to the login page. Nothing here checks access beyond the repository itself, so an
 * anonymous visitor gets suggestions, and SearchService still filters them by the visitor's read permissions.
 *
 * It always answers 200 with JSON (an `error` flag on failure), so the overlay never handles a rejected fetch for a
 * server problem. The answer depends on the visitor's permissions, hence `private, no-store`.
 */
final class SearchSuggestController
{
    public const int MIN_QUERY_LENGTH = 2;
    /** The endpoint is public: a URL-length query would hand the search engine thousands of terms. The overlay input has the same maxlength. */
    public const int MAX_QUERY_LENGTH = 200;
    public const int LIMIT = 8;
    public const int SNIPPET_LENGTH = 160;

    private const string SNIPPET_ELLIPSIS = '…';

    /** Field types the snippet is read from, in field order: the first non-empty one wins. */
    private const array SNIPPET_FIELD_TYPES = ['ibexa_text', 'ibexa_richtext'];

    /**
     * DocBook and HTML block elements. Their tags become a space so paragraphs do not run together ("one.Two");
     * inline tags (emphasis, link) are removed without one so "<emphasis>word</emphasis>." stays "word.".
     */
    private const string BLOCK_TAG = '#</?(?:para|title|section|itemizedlist|orderedlist|listitem|blockquote|table|thead|tbody|tr|td|th|'
        . 'programlisting|literallayout|ezembed|ezembedinline|eztemplate|eztemplateinline|p|div|ul|ol|li|h[1-6]|br)\b[^>]*>#i';

    /**
     * DocBook elements that hold settings, not text: embed and custom tag parameters (`<ezvalue key="size">medium`, a
     * video id) and custom attributes. They are removed with their contents before the tags are stripped.
     */
    private const string CONFIG_ELEMENT = '#<(ezconfig|ezattribute)\b[^>]*>.*?</\1>|<(?:ezconfig|ezattribute)\b[^>]*/>#s';

    private readonly LoggerInterface $logger;

    public function __construct(
        private readonly SearchService $searchService,
        private readonly ContentTypeService $contentTypeService,
        private readonly LocationService $locationService,
        private readonly ConfigResolverInterface $configResolver,
        private readonly UrlGeneratorInterface $urlGenerator,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function __invoke(Request $request): JsonResponse
    {
        // all() rather than get(): `?q[]=x` must not become a 400 from InputBag.
        $q = $request->query->all()['q'] ?? '';
        $q = is_string($q) ? trim(mb_substr(trim($q), 0, self::MAX_QUERY_LENGTH)) : '';

        if (mb_strlen($q) < self::MIN_QUERY_LENGTH) {
            return self::respond(['hits' => [], 'totalCount' => 0]);
        }

        try {
            return self::respond($this->suggest($q));
        } catch (\Throwable $e) {
            // Throwable, not Exception: a TypeError from unexpected repository data must still answer the overlay with JSON.
            $this->logger->error('Search suggestions failed: {message}', ['message' => $e->getMessage(), 'exception' => $e]);

            return self::respond(['hits' => [], 'totalCount' => 0, 'error' => true]);
        }
    }

    /**
     * @return array{hits: list<array{id: int, name: string, typeLabel: string, snippet: string|null, href: string}>, totalCount: int}
     */
    private function suggest(string $q): array
    {
        $languages = $this->configResolver->getParameter('languages');

        $result = $this->searchService->findContent($this->query($q), [
            'languages' => $languages,
            'useAlwaysAvailable' => true,
        ]);

        $typeNames = [];
        $hits = [];
        foreach ($result->searchHits as $searchHit) {
            $content = $searchHit->valueObject;
            if (!$content instanceof Content) {
                continue;
            }

            $info = $content->getContentInfo();
            if ($info->mainLocationId === null) {
                continue;
            }

            $typeNames[$info->contentTypeId] ??= (string)$this->contentTypeService
                ->loadContentType($info->contentTypeId, $languages)
                ->getName();

            $hits[] = [
                'id' => $content->getId(),
                'name' => (string)$content->getName(),
                'typeLabel' => $typeNames[$info->contentTypeId],
                'snippet' => self::snippet($content),
                'href' => $this->urlGenerator->generate('ibexa.url.alias', ['locationId' => $info->mainLocationId]),
            ];
        }

        return ['hits' => $hits, 'totalCount' => (int)$result->totalCount];
    }

    private function query(string $q): Query
    {
        // The same content types as the search page, read the way prototype-base's SearchController reads them.
        $contentTypeIdentifiers = $this->configResolver->getParameter('base_search.content_type_identifiers');
        $treeRoot = $this->locationService->loadLocation(
            (int)$this->configResolver->getParameter('content.tree_root.location_id')
        );

        $criteria = [new Criterion\FullText($q)];
        // An empty list means "all types" on the search page too; an empty ContentTypeIdentifier would match nothing.
        if (!empty($contentTypeIdentifiers)) {
            $criteria[] = new Criterion\ContentTypeIdentifier($contentTypeIdentifiers);
        }
        $criteria[] = new Criterion\Subtree($treeRoot->pathString);
        $criteria[] = new Criterion\Visibility(Criterion\Visibility::VISIBLE);

        $query = new Query();
        $query->query = new Criterion\LogicalAnd($criteria);
        $query->limit = self::LIMIT;

        return $query;
    }

    private static function snippet(Content $content): ?string
    {
        foreach ($content->getFieldsByLanguage() as $field) {
            if (!in_array($field->fieldTypeIdentifier, self::SNIPPET_FIELD_TYPES, true) || $field->value === null) {
                continue;
            }

            $text = (string)$field->value;
            // A text block is plain text and stays as typed (strip_tags would cut it at a literal "<"); the overlay
            // inserts it with textContent. Rich text is DocBook XML: settings out, tags out, entities decoded.
            if ($field->fieldTypeIdentifier === 'ibexa_richtext') {
                $text = (string)preg_replace(self::CONFIG_ELEMENT, ' ', $text);
                $text = html_entity_decode(strip_tags((string)preg_replace(self::BLOCK_TAG, ' ', $text)), ENT_QUOTES | ENT_XML1, 'UTF-8');
            }

            $text = trim((string)preg_replace('/\s+/u', ' ', $text));
            if ($text !== '') {
                return self::truncate($text);
            }
        }

        return null;
    }

    private static function truncate(string $text): string
    {
        if (mb_strlen($text) <= self::SNIPPET_LENGTH) {
            return $text;
        }

        // One character more than the limit: a space right after the limit means the last word is whole.
        $head = mb_substr($text, 0, self::SNIPPET_LENGTH + 1);
        $space = mb_strrpos($head, ' ');
        $cut = $space !== false && $space > 0 ? mb_substr($head, 0, $space) : mb_substr($head, 0, self::SNIPPET_LENGTH);

        // A regex, not rtrim(): rtrim() works on bytes and would split a multibyte character.
        return preg_replace('/[\s,;:.\-–—]+$/u', '', $cut) . self::SNIPPET_ELLIPSIS;
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function respond(array $data): JsonResponse
    {
        $response = new JsonResponse($data);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
