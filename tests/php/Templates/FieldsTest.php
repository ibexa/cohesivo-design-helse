<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\FakeContent;
use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;

/**
 * Each field type block is rendered the way Cohesivo does: block name `<fieldtype>_field`, with `field`, `content`,
 * `versionInfo`, `fieldSettings` and `parameters` in scope. The harness template imports the blocks with `use`.
 */
final class FieldsTest extends TemplateTestCase
{
    private const HARNESS = '{% use "@ibexadesign/fields/content_fields.html.twig" %}{{ block(block_name) }}';

    private string $locale;

    protected function setUp(): void
    {
        // Number and country formatting follow PHP's default locale, which Symfony sets per request.
        $this->locale = \Locale::getDefault();
        \Locale::setDefault('en_US');
    }

    protected function tearDown(): void
    {
        \Locale::setDefault($this->locale);
    }

    /**
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $parameters
     * @param array<string, callable> $functions
     * @param array<string, array<string, mixed>> $otherFields
     */
    private function block(string $type, mixed $value, array $settings = [], array $parameters = [], array $functions = [], array $otherFields = [], ?bool $empty = null): string
    {
        $fields = ['f' => ['type' => $type, 'value' => $value] + ($empty === null ? [] : ['empty' => $empty])] + $otherFields;
        $content = FakeContent::create('article', $fields, ['name' => 'Cardio care', 'id' => 57, 'locationId' => 42]);

        $functions += ['ibexa_path' => static fn (mixed $route): string => (string)$route];

        return $this->render('harness.html.twig', [
            'block_name' => $type . '_field',
            'field' => $content->getField('f'),
            'content' => $content,
            'versionInfo' => (object)['versionNo' => 3],
            'fieldSettings' => $settings,
            'parameters' => $parameters,
        ], $functions, ['harness.html.twig' => self::HARNESS]);
    }

    public function testStringIsEscapedText(): void
    {
        self::assertSame('Cardio &amp; care', trim(strip_tags($this->block('ibexa_string', (object)['text' => 'Cardio & care']))));
    }

    public function testTextBecomesParagraphsWithLineBreaks(): void
    {
        $html = $this->block('ibexa_text', "First<b>\nsecond line\n\nSecond paragraph\r\n\r\n\r\nThird");

        self::assertSame(3, substr_count($html, '<p>'));
        self::assertStringContainsString("First&lt;b&gt;<br />\nsecond line</p>", $html);
        self::assertStringContainsString('<p>Second paragraph</p>', $html);
    }

    public function testRichTextIsAProseDiv(): void
    {
        $html = $this->block('ibexa_richtext', (object)['xml' => '<p>Hello</p>']);

        self::assertMatchesRegularExpression('#<div class="prose">\s*<p>Hello</p>\s*</div>#', $html);
    }

    /**
     * Cohesivo's empty rich text document is not "empty" to ibexa_field_is_empty but renders as `<p></p>` (or nothing).
     * Same guard as helpers.prose(): no empty prose wrapper.
     */
    public function testRichTextThatRendersNoTextLeavesNoProseWrapper(): void
    {
        foreach (['<p></p>', "\n  <p></p>\n", '<p></p><p></p>', '  '] as $xml) {
            self::assertStringNotContainsString('prose', $this->block('ibexa_richtext', (object)['xml' => $xml], empty: false), json_encode($xml));
        }
    }

    public function testRichTextThatRendersNoTextShowsTheEmptyTextWhenAsked(): void
    {
        $html = $this->block('ibexa_richtext', (object)['xml' => '<p></p>'], parameters: ['show_empty' => true], empty: false);

        self::assertStringNotContainsString('prose', $html);
        self::assertStringContainsString('class="field-empty"', $html);
    }

    public function testImageRendersAFigureWithTheImagePartial(): void
    {
        $html = $this->block('ibexa_image', (object)['id' => 'x']);

        self::assertStringContainsString('<figure class="field-image">', $html);
        self::assertStringContainsString('src="/img/f/helse_card"', $html);
        self::assertStringContainsString('alt="alt"', $html);
    }

    public function testImageAliasParameterIsPassedOn(): void
    {
        $html = $this->block('ibexa_image', (object)['id' => 'x'], parameters: ['alias' => 'helse_hero']);

        self::assertStringContainsString('src="/img/f/helse_hero"', $html);
    }

    public function testImageAssetUsesTheDestinationImage(): void
    {
        $html = $this->block('ibexa_image_asset', (object)['destinationContentId' => 205]);

        self::assertStringContainsString('<figure class="field-image">', $html);
        self::assertStringContainsString('src="/img/f/helse_card"', $html);
    }

    public function testImageAssetToUnavailableContentRendersNothingAndNoWrapper(): void
    {
        $unavailable = ['helse_image_value' => static fn (): ?object => null];

        self::assertSame('', trim($this->block('ibexa_image_asset', (object)['destinationContentId' => 205], functions: $unavailable)));
        self::assertStringContainsString(
            'field.imageUnavailable',
            $this->block('ibexa_image_asset', (object)['destinationContentId' => 205], parameters: ['show_empty' => true], functions: $unavailable)
        );
    }

    public function testRelationListRendersACardPerAvailableTarget(): void
    {
        $views = [];
        $html = $this->block(
            'ibexa_object_relation_list',
            (object)['destinationContentIds' => [11, 12, 13]],
            parameters: ['available' => [11 => true, 12 => true, 13 => false]],
            functions: ['render' => static function (array $reference) use (&$views): string {
                $views[] = $reference;

                return '<card-' . $reference['params']['contentId'] . '>';
            }],
        );

        self::assertSame([11, 12], array_column(array_column($views, 'params'), 'contentId'));
        self::assertSame(['card', 'card'], array_column(array_column($views, 'params'), 'viewType'));
        self::assertSame('ibexa_content::viewAction', $views[0]['controller']);
        self::assertStringContainsString('<card-11>', $html);
        self::assertStringNotContainsString('<card-13>', $html);
        self::assertStringContainsString('field-relations--cols-2', $html);
    }

    /**
     * @dataProvider relationColumns
     *
     * @param list<int> $ids
     */
    public function testRelationColumnsFollowTheCount(array $ids, int $columns): void
    {
        $html = $this->block(
            'ibexa_object_relation_list',
            (object)['destinationContentIds' => $ids],
            parameters: ['available' => array_fill_keys($ids, true)],
        );

        self::assertStringContainsString('field-relations--cols-' . $columns, $html);
    }

    /**
     * @return iterable<string, array{list<int>, int}>
     */
    public static function relationColumns(): iterable
    {
        yield 'one' => [[1], 1];
        yield 'two' => [[1, 2], 2];
        yield 'three' => [[1, 2, 3], 3];
        yield 'five' => [[1, 2, 3, 4, 5], 3];
    }

    public function testRelationListToOnlyUnavailableTargetsSaysSoWithoutThrowing(): void
    {
        $html = $this->block(
            'ibexa_object_relation_list',
            (object)['destinationContentIds' => [11, 12]],
            parameters: ['available' => [11 => false]],
            functions: ['render' => static fn (): string => throw new \LogicException('no card may be rendered')],
        );

        self::assertStringContainsString('field.relationUnavailable', $html);
        self::assertStringNotContainsString('field-relations', $html);
    }

    public function testHiddenRelationTargetsGetNoCardAndNoWrapperWhenNoneRemain(): void
    {
        $asked = [];
        $functions = [
            'helse_visible_content_ids' => static function (array $ids) use (&$asked): array {
                $asked[] = $ids;

                return array_values(array_diff($ids, [12, 13]));
            },
            'render' => static fn (array $reference): string => '<card-' . $reference['params']['contentId'] . '>',
        ];

        $some = $this->block('ibexa_object_relation_list', (object)['destinationContentIds' => [11, 12]], parameters: ['available' => [11 => true, 12 => true]], functions: $functions);
        self::assertStringContainsString('<card-11>', $some);
        self::assertStringNotContainsString('<card-12>', $some);
        self::assertStringContainsString('field-relations--cols-1', $some);

        $none = $this->block('ibexa_object_relation_list', (object)['destinationContentIds' => [12, 13]], parameters: ['available' => [12 => true, 13 => true]], functions: $functions);
        self::assertStringContainsString('field.relationUnavailable', $none);
        self::assertStringNotContainsString('field-relations', $none);
        self::assertSame([[11, 12], [12, 13]], $asked);

        $single = $this->block('ibexa_object_relation', (object)['destinationContentId' => 12], parameters: ['available' => true], functions: $functions);
        self::assertStringContainsString('field.relationUnavailable', $single);
        self::assertStringNotContainsString('<card', $single);
    }

    public function testImageAssetHonoursCoresAvailabilityFlag(): void
    {
        $html = $this->block('ibexa_image_asset', (object)['destinationContentId' => 205], parameters: ['available' => false]);
        self::assertSame('', trim($html));

        $html = $this->block('ibexa_image_asset', (object)['destinationContentId' => 205], parameters: ['available' => false, 'show_empty' => true]);
        self::assertStringContainsString('field.imageUnavailable', $html);
        self::assertStringNotContainsString('<img', $html);

        self::assertStringContainsString('<figure class="field-image">', $this->block('ibexa_image_asset', (object)['destinationContentId' => 205], parameters: ['available' => true]));
    }

    public function testSingleRelationRendersOneCard(): void
    {
        $views = [];
        $html = $this->block(
            'ibexa_object_relation',
            (object)['destinationContentId' => 11],
            parameters: ['available' => true],
            functions: ['render' => static function (array $reference) use (&$views): string {
                $views[] = $reference['params'];

                return '<card>';
            }],
        );

        self::assertSame([['contentId' => 11, 'viewType' => 'card', 'layout' => false]], $views);
        self::assertStringContainsString('field-relations--cols-1', $html);

        $gone = $this->block('ibexa_object_relation', (object)['destinationContentId' => 11], parameters: ['available' => false]);
        self::assertStringContainsString('field.relationUnavailable', $gone);
    }

    public function testTaxonomyAssignmentListsEntryNames(): void
    {
        $entries = [
            (object)['name' => 'Cardiology', 'names' => []],
            (object)['name' => 'Sleep', 'names' => []],
        ];
        $html = $this->block('ibexa_taxonomy_entry_assignment', (object)['taxonomyEntries' => $entries]);

        self::assertStringContainsString('class="tag-list"', $html);
        self::assertStringContainsString('Cardiology', $html);
        self::assertStringContainsString('Sleep', $html);
    }

    public function testATagLinksToItsTagPageAndAProductCategoryStaysAChip(): void
    {
        $entries = [
            (object)['name' => 'Cardiology', 'names' => [], 'identifier' => 'cardiology', 'taxonomy' => 'tags'],
            (object)['name' => 'Vitamins', 'names' => [], 'identifier' => 'vitamins', 'taxonomy' => 'product_categories'],
        ];
        $html = $this->block('ibexa_taxonomy_entry_assignment', (object)['taxonomyEntries' => $entries]);

        self::assertStringContainsString('<li><a class="tag tag--link" href="helse.tag?identifier=cardiology"><span class="tag__dot" aria-hidden="true"></span>Cardiology</a></li>', $html);
        self::assertStringContainsString('<li><span class="tag"><span class="tag__dot" aria-hidden="true"></span>Vitamins</span></li>', $html);
    }

    public function testTaxonomyAssignmentReadsEntriesThroughTheGetter(): void
    {
        // Cohesivo's real value keeps the entries in a private property behind getTaxonomyEntries().
        $value = new class() {
            private array $taxonomyEntries;

            public function __construct()
            {
                $this->taxonomyEntries = [(object)['name' => 'Cardiology', 'names' => []]];
            }

            public function getTaxonomyEntries(): array
            {
                return $this->taxonomyEntries;
            }
        };
        $html = $this->block('ibexa_taxonomy_entry_assignment', $value, empty: false);

        self::assertStringContainsString('Cardiology', $html);
    }

    public function testKeywordsAreChips(): void
    {
        $html = $this->block('ibexa_keyword', (object)['values' => ['heart', 'diet & health']]);

        self::assertSame(2, substr_count($html, 'class="tag"'));
        self::assertStringContainsString('diet &amp; health', $html);
    }

    public function testMatrixIsAZebraTableWithColumnHeaders(): void
    {
        $html = $this->block(
            'ibexa_matrix',
            (object)['rows' => [(object)['cells' => ['dose' => '5 mg', 'form' => 'tablet']], (object)['cells' => ['dose' => '10 mg']]]],
            settings: ['columns' => [['identifier' => 'dose', 'name' => 'Dose'], ['identifier' => 'form', 'name' => 'Form']]],
        );

        self::assertStringContainsString('<table class="field-table">', $html);
        self::assertSame(2, substr_count($html, '<th scope="col">'));
        self::assertStringContainsString('<th scope="col">Dose</th>', $html);
        self::assertSame(2, substr_count($html, '<tr class="field-table__row">'));
        self::assertStringContainsString('<td>5 mg</td>', $html);
        self::assertStringContainsString('<td></td>', $html);
    }

    public function testMapIsAnOpenStreetMapEmbedWithAddressCaption(): void
    {
        $html = $this->block('ibexa_gmap_location', (object)['latitude' => 48.847184, 'longitude' => 2.321916, 'address' => '100 Rue du Cherche-Midi']);

        self::assertStringContainsString(
            'src="https://www.openstreetmap.org/export/embed.html?bbox=2.311916%2C48.837184%2C2.331916%2C48.857184&amp;layer=mapnik&amp;marker=48.847184%2C2.321916"',
            $html
        );
        self::assertStringContainsString('title="field.mapTitle"', $html);
        self::assertStringContainsString('loading="lazy"', $html);
        self::assertStringContainsString('<figcaption class="field-map__caption">100 Rue du Cherche-Midi</figcaption>', $html);
    }

    public function testMapWithoutAddressHasNoCaption(): void
    {
        $html = $this->block('ibexa_gmap_location', (object)['latitude' => 1.5, 'longitude' => 2.5, 'address' => '']);

        self::assertStringContainsString('<iframe', $html);
        self::assertStringNotContainsString('figcaption', $html);
    }

    public function testMapWithoutCoordinatesIsEmpty(): void
    {
        self::assertSame('', trim($this->block('ibexa_gmap_location', (object)['latitude' => null, 'longitude' => null, 'address' => 'Somewhere'], empty: false)));
    }

    public function testExternalUrlOpensInANewTabWithNoopener(): void
    {
        $html = $this->block('ibexa_url', (object)['link' => 'https://example.com/a?b=1&c=2', 'text' => 'Example']);

        self::assertStringContainsString('href="https://example.com/a?b=1&amp;c=2"', $html);
        self::assertStringContainsString('target="_blank" rel="noopener"', $html);
        self::assertStringContainsString('>Example</a>', $html);
    }

    public function testInternalUrlHasNeitherTargetNorRel(): void
    {
        $html = $this->block('ibexa_url', (object)['link' => '/en/about-us', 'text' => '']);

        self::assertStringContainsString('href="/en/about-us"', $html);
        self::assertStringContainsString('>/en/about-us</a>', $html);
        self::assertStringNotContainsString('rel=', $html);
        self::assertStringNotContainsString('target=', $html);
    }

    public function testScriptSchemeUrlIsNotALink(): void
    {
        $html = $this->block('ibexa_url', (object)['link' => 'javascript:alert(1)', 'text' => 'Click']);

        self::assertStringNotContainsString('<a ', $html);
        self::assertStringContainsString('Click', $html);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafeUrls(): iterable
    {
        yield 'tab in the scheme' => ["java\tscript:alert(1)"];
        yield 'newline in the scheme' => ["java\nscript:alert(1)"];
        yield 'carriage return in the scheme' => ["java\rscript:alert(1)"];
        yield 'leading control character' => ["\x01javascript:alert(1)"];
        yield 'leading whitespace and a control character' => [" \t\x0Bjavascript:alert(1)"];
        yield 'mixed case' => ['JaVaScRiPt:alert(1)'];
        yield 'vbscript' => ['VBScript:msgbox(1)'];
        yield 'data' => ['data:text/html;base64,PHNjcmlwdD4='];
        yield 'protocol-relative' => ['//evil.example/login'];
        yield 'protocol-relative, backslash' => ['/\\evil.example/login'];
    }

    /**
     * The field goes through the safe_href allow-list (components/_macros): anything a browser could run as script,
     * or read as another host, is text.
     *
     * @dataProvider unsafeUrls
     */
    public function testUnsafeUrlIsTextNotALink(string $link): void
    {
        $html = $this->block('ibexa_url', (object)['link' => $link, 'text' => 'Click']);

        self::assertStringNotContainsString('<a ', $html);
        self::assertStringNotContainsString('href=', $html);
        self::assertMatchesRegularExpression('#<span class="field-string">Click</span>#', $html);
    }

    public function testMixedCaseHttpsUrlOpensInANewTab(): void
    {
        $html = $this->block('ibexa_url', (object)['link' => '  HTTPS://example.com/a  ', 'text' => 'Example']);

        self::assertStringContainsString('href="HTTPS://example.com/a"', $html);
        self::assertStringContainsString('target="_blank" rel="noopener"', $html);
    }

    public function testMailtoUrlIsALinkInTheSameTab(): void
    {
        $html = $this->block('ibexa_url', (object)['link' => 'mailto:care@helse.example', 'text' => 'Write']);

        self::assertStringContainsString('<a class="field-link" href="mailto:care@helse.example">Write</a>', $html);
    }

    public function testEmailIsAMailtoLink(): void
    {
        $html = $this->block('ibexa_email', (object)['email' => 'care@helse.example']);

        self::assertStringContainsString('<a class="field-link" href="mailto:care@helse.example">care@helse.example</a>', $html);
    }

    public function testDateIsATimeElement(): void
    {
        $html = $this->block('ibexa_date', (object)['date' => new \DateTimeImmutable('2026-03-04T00:00:00+00:00')]);

        self::assertStringContainsString('<time datetime="2026-03-04">2026-03-04</time>', $html);
    }

    public function testDateTimeIsATimeElementWithATimestamp(): void
    {
        $html = $this->block('ibexa_datetime', (object)['value' => new \DateTimeImmutable('2026-03-04T10:30:00+00:00')]);

        self::assertStringContainsString('<time datetime="2026-03-04T10:30:00+00:00">2026-03-04</time>', $html);
    }

    public function testNumbersAreFormatted(): void
    {
        self::assertStringContainsString('1,234,567', $this->block('ibexa_integer', (object)['value' => 1234567]));
        self::assertStringContainsString('1,234.5', $this->block('ibexa_float', (object)['value' => 1234.5]));
    }

    public function testZeroIsNotEmpty(): void
    {
        self::assertStringContainsString('>0<', $this->block('ibexa_integer', (object)['value' => 0], empty: false));
    }

    public function testSelectionShowsOptionLabels(): void
    {
        $html = $this->block('ibexa_selection', (object)['selection' => [1]], settings: ['options' => [0 => 'Marketing', 1 => 'R&D']]);

        self::assertStringContainsString('R&amp;D', $html);
        self::assertStringNotContainsString('Marketing', $html);
        self::assertStringNotContainsString('Option', $html);
    }

    public function testCountriesAreShownByName(): void
    {
        $html = $this->block('ibexa_country', (object)['countries' => ['FR' => ['Name' => 'France', 'Alpha2' => 'FR'], 'DE' => ['Name' => 'Germany', 'Alpha2' => 'DE']]]);

        self::assertStringContainsString('France', $html);
        self::assertStringContainsString('Germany', $html);
        self::assertSame(2, substr_count($html, 'class="tag"'));
    }

    public function testAuthorsShowNameAndMailto(): void
    {
        $html = $this->block('ibexa_author', (object)['authors' => [
            (object)['name' => 'Maria Lind', 'email' => 'maria@helse.example'],
            (object)['name' => '', 'email' => 'anon@helse.example'],
            (object)['name' => 'No Mail', 'email' => ''],
        ]]);

        self::assertStringContainsString('Maria Lind - <a class="field-link" href="mailto:maria@helse.example">maria@helse.example</a>', $html);
        self::assertStringContainsString('field.unnamedAuthor - <a', $html);
        self::assertStringContainsString('<li>No Mail</li>', $html);
    }

    public function testBinaryFileIsADownloadPill(): void
    {
        $html = $this->block('ibexa_binaryfile', (object)['fileName' => 'leaflet.pdf', 'fileSize' => 2621440, 'mimeType' => 'application/pdf']);

        self::assertStringContainsString('href="ibexa.content.download?fieldIdentifier=f&version=3"', $html);
        self::assertStringContainsString('class="field-file"', $html);
        self::assertStringContainsString('leaflet.pdf', $html);
        self::assertStringContainsString('application/pdf · 2.5 file.unit.mb', $html);
        self::assertStringContainsString('field.download', $html);
        self::assertStringContainsString('<svg', $html);
    }

    /**
     * @dataProvider fileSizes
     */
    public function testFileSizeUnits(int $bytes, string $expected): void
    {
        self::assertStringContainsString($expected, $this->block('ibexa_media', (object)['fileName' => 'clip.mp4', 'fileSize' => $bytes, 'mimeType' => 'video/mp4']));
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function fileSizes(): iterable
    {
        yield 'bytes' => [512, 'video/mp4 · 512 file.unit.b'];
        yield 'kilobytes' => [1536, 'video/mp4 · 1.5 file.unit.kb'];
        yield 'megabytes' => [5242880, 'video/mp4 · 5.0 file.unit.mb'];
    }

    public function testBooleanIsAYesNoTag(): void
    {
        self::assertMatchesRegularExpression('#class="tag field-boolean field-boolean--yes".*field\.yes#s', $this->block('ibexa_boolean', (object)['bool' => true]));
        self::assertMatchesRegularExpression('#field-boolean--no.*field\.no#s', $this->block('ibexa_boolean', (object)['bool' => false]));
    }

    public function testSeoRendersNothing(): void
    {
        self::assertSame('', trim($this->block('ibexa_seo', (object)['seo' => 'x'], parameters: ['show_empty' => true])));
    }

    /**
     * @dataProvider emptyFields
     */
    public function testEmptyFieldRendersNothing(string $type, mixed $value): void
    {
        $settings = ['columns' => [['identifier' => 'a', 'name' => 'A']], 'options' => []];

        self::assertSame('', trim($this->block($type, $value, settings: $settings, parameters: ['available' => []], empty: true)));
    }

    /**
     * @dataProvider emptyFields
     */
    public function testShowEmptyRendersTheHeadlessEmptyText(string $type, mixed $value, string $key = 'field.notSet'): void
    {
        $html = $this->block($type, $value, settings: ['columns' => [], 'options' => []], parameters: ['show_empty' => true, 'available' => []], empty: true);

        self::assertStringContainsString($key, $html);
        self::assertStringContainsString('class="field-empty"', $html);
    }

    /**
     * @return iterable<string, array{0: string, 1: mixed, 2?: string}>
     */
    public static function emptyFields(): iterable
    {
        yield 'string' => ['ibexa_string', (object)['text' => '']];
        yield 'text' => ['ibexa_text', ''];
        yield 'richtext' => ['ibexa_richtext', (object)['xml' => '']];
        yield 'image' => ['ibexa_image', null];
        yield 'image asset' => ['ibexa_image_asset', null];
        yield 'relation' => ['ibexa_object_relation', (object)['destinationContentId' => null]];
        yield 'relation list' => ['ibexa_object_relation_list', (object)['destinationContentIds' => []]];
        yield 'taxonomy' => ['ibexa_taxonomy_entry_assignment', (object)['taxonomyEntries' => []], 'field.noTags'];
        yield 'keyword' => ['ibexa_keyword', (object)['values' => []]];
        yield 'matrix' => ['ibexa_matrix', (object)['rows' => []]];
        yield 'map' => ['ibexa_gmap_location', (object)['latitude' => null, 'longitude' => null, 'address' => null]];
        yield 'url' => ['ibexa_url', (object)['link' => null, 'text' => null]];
        yield 'email' => ['ibexa_email', (object)['email' => '']];
        yield 'date' => ['ibexa_date', (object)['date' => null]];
        yield 'datetime' => ['ibexa_datetime', (object)['value' => null]];
        yield 'integer' => ['ibexa_integer', (object)['value' => null]];
        yield 'float' => ['ibexa_float', (object)['value' => null]];
        yield 'selection' => ['ibexa_selection', (object)['selection' => []]];
        yield 'country' => ['ibexa_country', (object)['countries' => []]];
        yield 'author' => ['ibexa_author', (object)['authors' => []]];
        yield 'binaryfile' => ['ibexa_binaryfile', (object)['fileName' => null]];
        yield 'media' => ['ibexa_media', (object)['fileName' => null]];
    }
}
