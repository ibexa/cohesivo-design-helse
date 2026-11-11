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
 * `embed` and `embed-inline` content views. Cohesivo's rich text embed templates pass the editor's embed settings to the
 * view as `objectParameters` (the `config`, e.g. `size`) and `linkParameters` (the `link`: href, target, title…).
 */
final class EmbedTest extends TemplateTestCase
{
    private const DOWNLOAD = ['prototype_get_binary_download_url_by_content' => [self::class, 'downloadUrl']];

    public static function downloadUrl(object $content, string $field): string
    {
        return '/content/download/' . $content->id . '/' . $field;
    }

    private static function image(): array
    {
        return ['type' => 'ibexa_image', 'value' => (object)['id' => 'img']];
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function cardEmbeds(): iterable
    {
        // The embed card is in resolved mode: the eyebrow is `sectionEyebrow.<identifier>`, which the identity translator
        // leaves as the key, so the humanised identifier shows.
        foreach (['article' => 'Article', 'blog_post' => 'Blog post', 'news' => 'News', 'person' => 'Person',
            'job_post' => 'Job post', 'store' => 'Store', 'folder' => 'Folder', 'qualifio_campaign' => 'Qualifio campaign', 'default' => 'Event'] as $template => $eyebrow) {
            yield $template => [$template, $eyebrow];
        }
    }

    /**
     * @dataProvider cardEmbeds
     */
    public function testContentEmbedsAreAWideCardOutsideTheProse(string $template, string $eyebrow): void
    {
        $type = 'default' === $template ? 'event' : $template;
        $content = FakeContent::create($type, ['image' => self::image()], ['name' => 'Embedded item', 'id' => 7, 'locationId' => 42]);
        $html = $this->render('@ibexadesign/embed/' . $template . '.html.twig', ['content' => $content, 'location' => (object)['id' => 42]]);

        self::assertStringContainsString('<div class="embed not-prose">', $html);
        self::assertStringContainsString('card--wide', $html);
        self::assertMatchesRegularExpression('#' . preg_quote($eyebrow, '#') . '\s*</span>#', $html);
        self::assertStringContainsString('href="/location/42"', $html);
        self::assertSame(1, substr_count($html, '<a '));
    }

    public function testALinkParameterWrapsTheCardInsteadOfItsOwnLink(): void
    {
        $content = FakeContent::create('article', [], ['name' => 'Linked', 'id' => 7, 'locationId' => 42]);
        $html = $this->render('@ibexadesign/embed/article.html.twig', [
            'content' => $content,
            'location' => (object)['id' => 42],
            'linkParameters' => ['href' => 'https://example.org/promo', 'target' => '_blank', 'title' => 'Promo', 'wrapped' => false],
        ]);

        self::assertStringContainsString('<a class="embed__link" href="https://example.org/promo" target="_blank" rel="noopener noreferrer" title="Promo">', $html);
        self::assertSame(1, substr_count($html, '<a '), 'no nested link');
        self::assertStringNotContainsString('/location/42', $html);
    }

    public function testAHostileLinkParameterIsDropped(): void
    {
        $content = FakeContent::create('article', [], ['name' => 'Linked', 'id' => 7, 'locationId' => 42]);
        $html = $this->render('@ibexadesign/embed/article.html.twig', [
            'content' => $content,
            'location' => (object)['id' => 42],
            'linkParameters' => ['href' => 'javascript:alert(1)'],
        ]);

        self::assertStringNotContainsStringIgnoringCase('javascript', $html);
        self::assertStringContainsString('href="/location/42"', $html, 'the card keeps its own link');
    }

    public function testAnEmbedWithoutALocationRendersAnUnlinkedCard(): void
    {
        $content = FakeContent::create('news', [], ['name' => 'Orphan', 'id' => 7]);
        $html = $this->render('@ibexadesign/embed/news.html.twig', ['content' => $content]);

        self::assertStringContainsString('>Orphan</h3>', $html);
        self::assertStringNotContainsString('<a ', $html);
    }

    public function testImageEmbedIsAFigureAtTheHeroSizeWithItsCaption(): void
    {
        $content = FakeContent::create('image', [
            'name' => ['value' => 'Clinic'],
            'image' => self::image(),
            'caption' => ['type' => 'ibexa_richtext', 'value' => (object)['xml' => '<p>Our clinic.</p>'], 'html' => '<div class="prose"><p>Our clinic.</p></div>'],
        ], ['name' => 'Clinic', 'id' => 9]);
        $html = $this->render('@ibexadesign/embed/image.html.twig', ['content' => $content, 'objectParameters' => ['size' => 'medium']]);

        self::assertStringContainsString('<figure class="embed-image embed-image--medium">', $html);
        self::assertStringContainsString('src="/img/image/helse_hero"', $html);
        self::assertStringContainsString('<figcaption class="embed-image__caption"><div class="prose"><p>Our clinic.</p></div></figcaption>', $html);
    }

    public function testImageEmbedHonoursItsLink(): void
    {
        $content = FakeContent::create('image', ['image' => self::image()], ['name' => 'Clinic', 'id' => 9]);
        $html = $this->render('@ibexadesign/embed/image.html.twig', ['content' => $content, 'linkParameters' => ['href' => '/en/clinics']]);

        self::assertMatchesRegularExpression('#<a class="embed__link" href="/en/clinics">\s*<img#', $html);
    }

    public function testImageEmbedWithoutAnImageRendersNothing(): void
    {
        foreach ([
            FakeContent::create('image', ['image' => ['type' => 'ibexa_image', 'value' => null], 'caption' => ['type' => 'ibexa_richtext', 'value' => null]], ['name' => 'Empty']),
            FakeContent::create('image', [], ['name' => 'No field']),
        ] as $content) {
            self::assertSame('', trim($this->render('@ibexadesign/embed/image.html.twig', ['content' => $content])));
        }
    }

    public function testImageEmbedOfAnUnavailableAssetRendersNothing(): void
    {
        $content = FakeContent::create('image', ['image' => ['type' => 'ibexa_image_asset', 'value' => (object)['destinationContentId' => 3]]], ['name' => 'Gone']);
        $html = $this->render('@ibexadesign/embed/image.html.twig', ['content' => $content], ['helse_image_value' => static fn (): ?object => null]);

        self::assertSame('', trim($html));
    }

    public function testPdfEmbedIsAnAttachmentRow(): void
    {
        $content = FakeContent::create('pdf', [
            'title' => ['value' => 'Toner sheet'],
            'thumbnail' => self::image(),
            'file' => ['type' => 'ibexa_binaryfile', 'value' => (object)['fileName' => 'toner.pdf', 'fileSize' => 2411724]],
        ], ['name' => 'Toner', 'id' => 7, 'locationId' => 42]);
        $html = $this->render('@ibexadesign/embed/pdf.html.twig', ['content' => $content, 'location' => (object)['id' => 42]], self::DOWNLOAD);

        // The visible text names the link (WCAG 2.5.3): no aria-label, and the Download pill is not hidden.
        self::assertStringContainsString('<a class="embed-file not-prose" href="/content/download/7/file" download>', $html);
        self::assertMatchesRegularExpression('#<span class="embed-file__pill">.*<span class="embed-file__pill-label">field\.download</span>#s', $html);
        self::assertStringContainsString('src="/img/thumbnail/helse_thumb"', $html);
        self::assertMatchesRegularExpression('#embed-file__eyebrow">.*eyebrow\.pdf\s*</span>#s', $html);
        self::assertStringContainsString('<span class="embed-file__title">Toner sheet</span>', $html);
        self::assertStringContainsString('<span class="embed-file__meta">toner.pdf · 2.3 file.unit.mb</span>', $html);
        self::assertStringContainsString('embed-file__pill', $html);
    }

    public function testPdfEmbedWithoutAFileLinksToTheItemAndSaysSo(): void
    {
        $content = FakeContent::create('pdf', ['file' => ['type' => 'ibexa_binaryfile', 'value' => null]], ['name' => 'Toner', 'id' => 7, 'locationId' => 42]);
        $html = $this->render('@ibexadesign/embed/pdf.html.twig', ['content' => $content, 'location' => (object)['id' => 42]], self::DOWNLOAD);

        self::assertStringContainsString('href="/location/42"', $html);
        self::assertStringNotContainsString(' download', $html);
        self::assertStringContainsString('card.pdfNoFile', $html);
        self::assertStringContainsString('<span class="embed-file__title">Toner</span>', $html);
        self::assertStringContainsString('image-placeholder', $html);
    }

    public function testAudioEmbedIsATitleAndANativePlayer(): void
    {
        $content = FakeContent::create('audio', [
            'name' => ['value' => 'Morning breathing'],
            'file' => ['type' => 'ibexa_binaryfile', 'value' => (object)['fileName' => 'breathing.mp3', 'mimeType' => 'audio/mpeg']],
        ], ['name' => 'Breathing', 'id' => 5]);
        $html = $this->render('@ibexadesign/embed/audio.html.twig', ['content' => $content], self::DOWNLOAD);

        self::assertStringContainsString('<p class="embed-audio__title">Morning breathing</p>', $html);
        self::assertStringContainsString('<audio class="embed-audio__player" controls preload="none" src="/content/download/5/file"></audio>', $html);
    }

    public function testAudioEmbedWithoutAFileRendersNothing(): void
    {
        $content = FakeContent::create('audio', ['file' => ['type' => 'ibexa_binaryfile', 'value' => null]], ['name' => 'Silent']);

        self::assertSame('', trim($this->render('@ibexadesign/embed/audio.html.twig', ['content' => $content], self::DOWNLOAD)));
    }

    public function testChartEmbedIsAnAccessibleTable(): void
    {
        $row = static fn (string $label, ?string $one, ?string $two): object => (object)['cells' => ['x_axis_labels' => $label, 'series_1' => $one, 'series_2' => $two, 'series_3' => null]];
        $content = FakeContent::create('chart', [
            'title' => ['value' => 'Visits per year'],
            'label_series_1' => ['value' => 'Oslo'],
            'label_series_2' => ['value' => 'Bergen'],
            'label_series_3' => ['value' => ''],
            'data' => ['type' => 'ibexa_matrix', 'value' => (object)['rows' => [$row('2024', '120', '80'), $row('2025', '150', null)]]],
        ], ['name' => 'Visits', 'id' => 5]);
        $html = $this->render('@ibexadesign/embed/chart.html.twig', ['content' => $content]);

        self::assertStringContainsString('<figure class="embed-chart not-prose">', $html);
        self::assertStringContainsString('<caption class="embed-chart__title">Visits per year</caption>', $html);
        self::assertMatchesRegularExpression('#<thead>\s*<tr>\s*<td></td>\s*<th scope="col">Oslo</th>\s*<th scope="col">Bergen</th>\s*</tr>#', $html);
        self::assertMatchesRegularExpression('#<tr>\s*<th scope="row">2024</th>\s*<td>120</td>\s*<td>80</td>\s*</tr>#', $html);
        self::assertMatchesRegularExpression('#<tr>\s*<th scope="row">2025</th>\s*<td>150</td>\s*<td></td>\s*</tr>#', $html);
        self::assertStringNotContainsString('<script', $html);
    }

    public function testChartEmbedWithoutDataRendersNothing(): void
    {
        foreach ([
            FakeContent::create('chart', ['data' => ['type' => 'ibexa_matrix', 'value' => (object)['rows' => []]]], ['name' => 'Empty']),
            FakeContent::create('chart', [], ['name' => 'Bare']),
        ] as $content) {
            self::assertSame('', trim($this->render('@ibexadesign/embed/chart.html.twig', ['content' => $content])));
        }
    }

    public function testFormEmbedIsTheFormCardNamedAfterTheForm(): void
    {
        $content = FakeContent::create('form', ['form' => ['type' => 'ibexa_form', 'value' => (object)['formId' => 1], 'html' => '<form>fields</form>']], ['name' => 'Contact']);
        $html = $this->render('@ibexadesign/embed/form.html.twig', ['content' => $content]);

        // Headless FormBlock: a max-w-xl section labelled with the form's name, holding the bordered card.
        self::assertMatchesRegularExpression('#<section class="embed embed-form not-prose" aria-label="Contact">\s*<div class="form-card"><form>fields</form></div>\s*</section>#', $html);
        self::assertSame('', trim($this->render('@ibexadesign/embed/form.html.twig', ['content' => FakeContent::create('form', [], ['name' => 'Bare'])])));
    }

    public function testInlineEmbedIsALinkWithTheContentName(): void
    {
        $content = FakeContent::create('article', [], ['name' => 'Heart health', 'id' => 7, 'locationId' => 42]);

        self::assertSame(
            '<a class="embed-inline" href="/location/42">Heart health</a>',
            trim($this->render('@ibexadesign/embed_inline/default.html.twig', ['content' => $content, 'location' => (object)['id' => 42]])),
        );
        self::assertSame(
            '<a class="embed-inline" href="/en/promo" target="_blank" rel="noopener noreferrer">Heart health</a>',
            trim($this->render('@ibexadesign/embed_inline/default.html.twig', ['content' => $content, 'linkParameters' => ['href' => '/en/promo', 'target' => '_blank']])),
        );
    }

    public function testInlineEmbedWithoutAPlaceOrNameStaysText(): void
    {
        $content = FakeContent::create('article', [], ['name' => '', 'id' => 7]);

        self::assertSame('<span class="embed-inline">richtext.viewItem</span>', trim($this->render('@ibexadesign/embed_inline/default.html.twig', ['content' => $content])));
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function deniedEmbeds(): iterable
    {
        yield 'content' => ['content_denied', 'ibexa_http_cache_tag_relation_ids', true];
        yield 'location' => ['location_denied', 'ibexa_http_cache_tag_relation_location_ids', true];
        yield 'content inline' => ['content_inline_denied', 'ibexa_http_cache_tag_relation_ids', false];
        yield 'location inline' => ['location_inline_denied', 'ibexa_http_cache_tag_relation_location_ids', false];
    }

    /**
     * @dataProvider deniedEmbeds
     */
    public function testAForbiddenEmbedKeepsItsCacheTagAndNeverPrintsCoreText(string $template, string $tagFunction, bool $showsNote): void
    {
        $html = $this->render('@ibexadesign/ibexa_richtext/embed/' . $template . '.html.twig', ['embedParams' => ['id' => 83, 'viewType' => 'embed']], [
            $tagFunction => static fn (array $ids): string => '<tag:' . implode(',', $ids) . '>',
        ]);

        self::assertStringContainsString('<tag:83>', $html);
        self::assertStringNotContainsString('permission', $html);
        self::assertStringNotContainsString('83:', $html);
        $showsNote
            ? self::assertStringContainsString('<p class="embed-unavailable">richtext.embedUnavailable</p>', $html)
            : self::assertSame('<tag:83>', trim($html));
    }
}
