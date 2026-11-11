<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\FakeContent;
use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;

final class CardViewsTest extends TemplateTestCase
{
    private const VIEW_VARIANTS = ['card' => 'default', 'line' => 'rail', 'widget' => 'rail'];

    private static function image(): array
    {
        return ['type' => 'ibexa_image', 'value' => (object)['id' => 'img']];
    }

    private static function richtext(string $text): array
    {
        return ['type' => 'ibexa_richtext', 'value' => (object)['xml' => $text]];
    }

    private static function date(string $iso): array
    {
        return ['type' => 'ibexa_date', 'value' => (object)['date' => new \DateTimeImmutable($iso)]];
    }

    /**
     * @return array<string, array{FakeContent, string, string, string, list<string>}>
     *     content, template name (without view type), eyebrow key, accent, meta strings
     */
    public static function fullContent(): array
    {
        $author = ['type' => 'ibexa_author', 'value' => (object)['authors' => [(object)['name' => 'Ann Lee']]]];
        $locationId = ['name' => 'Item', 'id' => 7, 'locationId' => 42];

        return [
            'article' => [FakeContent::create('article', [
                'title' => ['value' => 'Cardio care'], 'intro' => self::richtext('<p>Five habits.</p>'), 'image' => self::image(), 'author' => $author,
            ], $locationId), 'article', 'eyebrow.article', 'brand', ['card.byPrefix']],
            'blog_post' => [FakeContent::create('blog_post', [
                'title' => ['value' => 'Leaders'], 'intro' => self::richtext('<p>Intro.</p>'), 'image' => self::image(), 'author' => $author, 'publish_date' => self::date('2026-03-04'),
            ], $locationId), 'blog_post', 'eyebrow.blog', 'accent', ['2026-03-04', 'Ann Lee']],
            'news' => [FakeContent::create('news', [
                'title' => ['value' => 'Long title'], 'short_title' => ['value' => 'Earnings'], 'intro' => self::richtext('<p>Intro.</p>'), 'image' => self::image(), 'date' => self::date('2026-02-01'),
            ], $locationId), 'news', 'eyebrow.news', 'ink', ['2026-02-01']],
            'person' => [FakeContent::create('person', [
                'first_name' => ['value' => 'Theodore'], 'last_name' => ['value' => 'Olson'], 'position' => ['value' => 'Head of Research'],
                'email' => ['value' => 'T.Olson@Helse.test'], 'bio' => self::richtext('<p>Bio.</p>'), 'image' => self::image(),
            ], $locationId), 'person', 'eyebrow.team', 'brand', ['Head of Research', 't.olson@helse.test', 'card.viewProfile']],
            'job_post' => [FakeContent::create('job_post', [
                'title' => ['value' => 'Data Scientist'], 'description' => self::richtext('<p>Join us.</p>'),
                'location' => ['type' => 'ibexa_country', 'value' => (object)['countries' => ['FR' => ['Name' => 'France'], 'DE' => ['Name' => 'Germany']]]],
                'posted_on' => self::date('2026-01-20'),
            ], $locationId), 'job_post', 'eyebrow.careers', 'accent', ['FR, DE', 'card.postedPrefix']],
            'store' => [FakeContent::create('store', [
                'name' => ['value' => 'Helse Paris'], 'city' => ['value' => 'Paris'], 'description' => self::richtext('<p>Shop.</p>'), 'image' => self::image(),
                'country' => ['type' => 'ibexa_country', 'value' => (object)['countries' => ['FR' => ['Name' => 'France']]]],
            ], $locationId), 'store', 'eyebrow.store', 'brand', ['Paris, FR']],
            'pdf' => [FakeContent::create('pdf', [
                'title' => ['value' => 'Toner sheet'], 'thumbnail' => self::image(),
                'file' => ['type' => 'ibexa_binaryfile', 'value' => (object)['fileName' => 'toner.pdf', 'fileSize' => 2411724]],
            ], $locationId), 'pdf', 'eyebrow.pdf', 'ink', ['toner.pdf', '2.3 file.unit.mb']],
        ];
    }

    /**
     * @return iterable<string, array{string, FakeContent, string, string, string, list<string>}>
     */
    public static function everyViewOfEveryType(): iterable
    {
        foreach (self::fullContent() as $type => [$content, $template, $eyebrow, $accent, $meta]) {
            foreach (self::VIEW_VARIANTS as $view => $variant) {
                if ('widget' === $view && in_array($type, ['store', 'pdf'], true)) {
                    continue; // v6d has no widget view for them
                }
                yield $view . '/' . $type => [$view . '/' . $template . '.html.twig', $content, $variant, $eyebrow, $accent, $meta];
            }
        }
    }

    /**
     * @param list<string> $meta
     *
     * @dataProvider everyViewOfEveryType
     */
    public function testMapsTheContentToTheCardShell(string $template, FakeContent $content, string $variant, string $eyebrow, string $accent, array $meta): void
    {
        $html = $this->render('@ibexadesign/' . $template, ['content' => $content, 'location' => (object)['id' => 42]]);

        self::assertStringContainsString('card--accent-' . $accent, $html);
        self::assertStringContainsString('card__eyebrow--' . $accent, $html);
        self::assertMatchesRegularExpression('#' . preg_quote($eyebrow, '#') . '\s*</span>#', $html);
        self::assertStringContainsString('href="/location/42"', $html);
        self::assertSame('default' === $variant ? 0 : 1, substr_count($html, 'card--rail'));
        foreach ($meta as $part) {
            self::assertStringContainsString($part, $html);
        }
        self::assertSame(0, preg_match('#<p[^>]*>\s*</p>#', $html), 'empty <p>');
    }

    public function testTitlesFollowHeadless(): void
    {
        $html = fn (string $key): string => $this->render('@ibexadesign/card/' . self::fullContent()[$key][1] . '.html.twig', ['content' => self::fullContent()[$key][0]]);

        self::assertStringContainsString('>Cardio care</a>', $html('article'));
        self::assertStringContainsString('>Earnings</a>', $html('news'), 'short_title wins on news');
        self::assertStringContainsString('>Theodore Olson</a>', $html('person'));
        self::assertStringContainsString('>Helse Paris</a>', $html('store'));
        self::assertStringContainsString('<p class="card__snippet">Five habits.</p>', $html('article'));
    }

    public function testPersonUsesAnAvatarAndTheProfileCta(): void
    {
        $html = $this->render('@ibexadesign/card/person.html.twig', ['content' => self::fullContent()['person'][0]]);

        self::assertStringContainsString('class="card__avatar card__avatar--brand"', $html);
        self::assertStringNotContainsString('card__media', $html);
        self::assertMatchesRegularExpression('#card-cta[^>]*>card\.viewProfile#', $html);
        self::assertStringContainsString('src="/img/image/helse_thumb"', $html);
    }

    public function testPersonCardShowsTheRoleAndTheEmailOnTwoLines(): void
    {
        $html = $this->render('@ibexadesign/card/person.html.twig', ['content' => self::fullContent()['person'][0]]);

        self::assertMatchesRegularExpression('#<span class="card__role">Head of Research</span>#', $html);
        self::assertMatchesRegularExpression('#<span class="card__email"><svg[^>]*card__email-icon.*?<span class="card__email-text">t\.olson@helse\.test</span>#s', $html);
        self::assertStringNotContainsString('Head of Research · ', $html);

        // A rail card stays one line.
        $rail = $this->render('@ibexadesign/card/person.html.twig', ['content' => self::fullContent()['person'][0], 'variant' => 'rail']);
        self::assertStringContainsString('Head of Research · t.olson@helse.test', $rail);
        self::assertStringNotContainsString('card__contact', $rail);
    }

    public function testJobPostHasTheJobIconAndNoImage(): void
    {
        $html = $this->render('@ibexadesign/card/job_post.html.twig', ['content' => self::fullContent()['job_post'][0]]);

        self::assertStringContainsString('card__eyebrow-icon', $html);
        self::assertStringContainsString('image-placeholder', $html);
        self::assertStringNotContainsString('<img', $html);
    }

    public function testPdfLinksToTheBinaryDownload(): void
    {
        $html = $this->render('@ibexadesign/card/pdf.html.twig', [
            'content' => self::fullContent()['pdf'][0],
            'location' => (object)['id' => 42],
        ], ['prototype_get_binary_download_url_by_content' => static fn (object $content, string $field): string => '/content/download/7/' . $field]);

        self::assertStringContainsString('href="/content/download/7/file"', $html);
        self::assertStringNotContainsString('card.pdfNoFile', $html);
        self::assertStringContainsString('src="/img/thumbnail/helse_card"', $html);
    }

    public function testPdfWithoutAFileSaysSoAndLinksToTheItem(): void
    {
        $content = FakeContent::create('pdf', ['title' => ['value' => 'Empty'], 'file' => ['type' => 'ibexa_binaryfile', 'value' => null]], ['name' => 'Empty']);
        $html = $this->render('@ibexadesign/card/pdf.html.twig', ['content' => $content, 'location' => (object)['id' => 42]]);

        self::assertStringContainsString('<p class="card__snippet">card.pdfNoFile</p>', $html);
        self::assertStringContainsString('href="/location/42"', $html);
    }

    public function testDefaultGroupShowsTheTypeNameFirstImageAndFirstTextTrimmedTo160(): void
    {
        $long = str_repeat('word ', 60);
        $content = FakeContent::create('pressrelease', [
            'headline' => ['value' => 'Short'],
            'summary' => ['type' => 'ibexa_string', 'value' => 'Not a text field'],
            'lead' => ['type' => 'ibexa_text', 'value' => ''],
            'body' => self::richtext('<p>Fish &amp; chips ' . $long . '</p>'),
            'picture' => ['type' => 'ibexa_image_asset', 'value' => (object)['destinationContentId' => 9]],
        ], ['name' => 'Press release', 'typeName' => 'Press release', 'id' => 3, 'locationId' => 9]);

        foreach (['card/pressrelease', 'card/default', 'line/default', 'widget/default', 'card/folder', 'card/homepage', 'card/job_offer'] as $template) {
            $html = $this->render('@ibexadesign/' . $template . '.html.twig', ['content' => $content, 'location' => (object)['id' => 9]]);

            self::assertStringContainsString('card--accent-brand', $html, $template);
            self::assertMatchesRegularExpression('#Press release\s*</span>#', $html, $template);
            self::assertStringContainsString('src="/img/picture/', $html, $template);
        }

        $html = $this->render('@ibexadesign/card/default.html.twig', ['content' => $content]);
        self::assertSame(1, preg_match('#<p class="card__snippet">(.*?)</p>#s', $html, $m));
        self::assertStringStartsWith('Fish &amp; chips word', $m[1]);
        self::assertStringEndsWith('…', $m[1]);
        self::assertLessThanOrEqual(160, mb_strlen(html_entity_decode(rtrim($m[1], '…'))) + 4, 'cut near 160');
        self::assertStringNotContainsString('<p>', $m[1]);
    }

    public function testASnippetLeavesOutTheSettingsOfEmbedsAndCustomTags(): void
    {
        $content = FakeContent::create('article', [
            'title' => ['value' => 'Cardio care'],
            'intro' => self::richtext('<section><ezembed contentId="5"><ezconfig><ezvalue key="size">medium</ezvalue></ezconfig></ezembed><p>Five habits.</p><eztemplate name="video"><ezattribute key="id">abc123</ezattribute></eztemplate><ezattribute key="x"/></section>'),
        ], ['name' => 'Cardio care', 'id' => 3, 'locationId' => 9]);

        $html = $this->render('@ibexadesign/card/default.html.twig', ['content' => $content]);

        self::assertSame(1, preg_match('#<p class="card__snippet">(.*?)</p>#s', $html, $m));
        self::assertSame('Five habits.', $m[1]);
    }

    public function testASnippetNeverInjectsMarkup(): void
    {
        $content = FakeContent::create('folder', ['note' => ['type' => 'ibexa_text', 'value' => '<script>alert(1)</script> 1 < 2']], ['name' => 'F']);
        $html = $this->render('@ibexadesign/card/folder.html.twig', ['content' => $content]);

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
    }

    public function testAuthorWidgetShowsTheUserNameAndAvatar(): void
    {
        $user = FakeContent::create('user', ['image' => self::image()], ['name' => 'jdoe', 'id' => 14]);
        $html = $this->render('@ibexadesign/widget/author.html.twig', ['content' => $user, 'location' => (object)['id' => 14]], [
            'prototype_get_user_full_name_by_user_id' => static fn (int $id): string => 'Jane Doe ' . $id,
        ]);

        self::assertStringContainsString('>Jane Doe 14</a>', $html);
        self::assertStringContainsString('card__avatar', $html);
        self::assertStringContainsString('card--rail', $html);
        self::assertStringNotContainsString('card__eyebrow', $html);
    }

    public function testAnAuthorWithoutAnImageFieldGetsAPlaceholderAvatar(): void
    {
        $user = FakeContent::create('user', [], ['name' => 'jdoe', 'id' => 14]);
        $html = $this->render('@ibexadesign/widget/author.html.twig', ['content' => $user], [
            'prototype_get_user_full_name_by_user_id' => static fn (): string => ' ',
        ]);

        self::assertStringContainsString('>jdoe</h3>', $html, 'no link without a location; the name falls back');
        self::assertStringContainsString('image-placeholder', $html);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function everyTemplate(): iterable
    {
        $types = ['article', 'blog_post', 'news', 'person', 'job_post', 'store', 'pdf'];
        foreach (['card', 'line', 'widget'] as $view) {
            foreach ($types as $type) {
                if ('widget' === $view && ('store' === $type || 'pdf' === $type)) {
                    continue;
                }
                yield $view . '/' . $type => [$view . '/' . $type, $type];
            }
            foreach (['default', 'folder'] as $name) {
                yield $view . '/' . $name => [$view . '/' . $name, 'folder'];
            }
        }
        foreach (['homepage', 'job_offer', 'pressrelease'] as $name) {
            yield 'card/' . $name => ['card/' . $name, $name];
        }
        yield 'line/qualifio_campaign' => ['line/qualifio_campaign', 'qualifio_campaign'];
        yield 'widget/faq_topic' => ['widget/faq_topic', 'faq_topic'];
    }

    /**
     * @dataProvider everyTemplate
     */
    public function testAnItemWithOnlyANameRendersATitleOnlyCard(string $template, string $type): void
    {
        $content = FakeContent::create($type, [], ['name' => 'Just a name', 'id' => 5]);
        $html = $this->render('@ibexadesign/' . $template . '.html.twig', ['content' => $content]);

        self::assertStringContainsString('Just a name', $html);
        self::assertStringContainsString('<article class="card', $html);
        self::assertSame(0, preg_match('#<p[^>]*>\s*</p>#', $html), 'empty <p>');
        // A pdf with no file says so, as headless does (the rail shows no snippet at all); every other bare item has none.
        'pdf' === $type && str_starts_with($template, 'card/')
            ? self::assertStringContainsString('<p class="card__snippet">card.pdfNoFile</p>', $html)
            : self::assertStringNotContainsString('card__snippet', $html);
        self::assertStringNotContainsString('card__meta', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringNotContainsString('tag-list', $html);
    }

    public function testEmptyOptionalFieldsAreLeftOut(): void
    {
        $content = FakeContent::create('article', [
            'title' => ['value' => ''], 'intro' => self::richtext(''), 'body' => self::richtext(''),
            'image' => ['type' => 'ibexa_image', 'value' => null], 'author' => ['type' => 'ibexa_author', 'value' => (object)['authors' => []]],
        ], ['name' => 'Fallback name']);
        $html = $this->render('@ibexadesign/card/article.html.twig', ['content' => $content]);

        self::assertStringContainsString('Fallback name', $html);
        self::assertStringNotContainsString('card__snippet', $html);
        self::assertStringNotContainsString('card__meta', $html);
        self::assertStringNotContainsString('<img', $html);
    }

    public function testTaxonomyTagsAreShown(): void
    {
        $content = FakeContent::create('article', [
            'tags' => ['type' => 'ibexa_taxonomy_entry_assignment', 'value' => (object)['taxonomyEntries' => [(object)['name' => 'Cardiology'], (object)['name' => 'Sleep']]]],
        ], ['name' => 'Tagged']);
        $html = $this->render('@ibexadesign/card/article.html.twig', ['content' => $content]);

        self::assertSame(2, substr_count($html, 'class="tag"'));
        self::assertStringContainsString('Cardiology', $html);
    }

    public function testTaxonomyTagsShowTheEntryNameInTheFieldLanguage(): void
    {
        // As fields/content_fields does: the entry's name in the field's language, else its main name.
        $entries = [
            (object)['name' => 'Cardiology', 'names' => ['fre-FR' => 'Cardiologie', 'eng-GB' => 'Cardiology']],
            (object)['name' => 'Sleep', 'names' => ['eng-GB' => 'Sleep']],
        ];
        $content = FakeContent::create('article', [
            'tags' => ['type' => 'ibexa_taxonomy_entry_assignment', 'value' => (object)['taxonomyEntries' => $entries], 'languageCode' => 'fre-FR'],
        ], ['name' => 'Tagged']);
        $html = $this->render('@ibexadesign/card/article.html.twig', ['content' => $content]);

        self::assertStringContainsString('Cardiologie', $html);
        self::assertStringNotContainsString('Cardiology', $html);
        self::assertStringContainsString('Sleep', $html);
    }

    public function testTagsOfARealAssignmentValueAreReadThroughItsGetter(): void
    {
        // Cohesivo's TaxonomyEntryAssignment\Value keeps the entries in a private property behind getTaxonomyEntries().
        $assignment = new class() {
            private array $taxonomyEntries;

            public function __construct()
            {
                $this->taxonomyEntries = [(object)['name' => 'Cardiology']];
            }

            public function getTaxonomyEntries(): array
            {
                return $this->taxonomyEntries;
            }
        };
        $content = FakeContent::create('article', ['tags' => ['type' => 'ibexa_taxonomy_entry_assignment', 'value' => $assignment, 'empty' => false]], ['name' => 'Tagged']);
        $html = $this->render('@ibexadesign/card/article.html.twig', ['content' => $content]);

        self::assertStringContainsString('Cardiology', $html);
    }
}
