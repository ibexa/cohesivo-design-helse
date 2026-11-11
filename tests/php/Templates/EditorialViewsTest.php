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
 * The editorial full views: article, article_with_image_variations, blog_post and news.
 */
final class EditorialViewsTest extends TemplateTestCase
{
    private const VIEWS = '@ibexadesign/full/';

    private static function richtext(string $html): array
    {
        return ['type' => 'ibexa_richtext', 'value' => (object)['xml' => $html]];
    }

    private static function image(): array
    {
        return ['type' => 'ibexa_image_asset', 'value' => (object)['id' => 'img']];
    }

    private static function article(array $extra = []): FakeContent
    {
        return FakeContent::create('article', $extra + [
            'title' => ['value' => 'Cardio care'],
            'short_title' => ['value' => 'Heart'],
            'intro' => self::richtext('<p>Five habits.</p>'),
            'body' => self::richtext('<p>Walk daily.</p>'),
            'author' => ['type' => 'ibexa_author', 'value' => (object)['authors' => [(object)['name' => 'Ann Lee'], (object)['name' => 'Bo Ek']]]],
        ], ['name' => 'Cardio care', 'id' => 10]);
    }

    private static function blogPost(array $extra = []): FakeContent
    {
        return FakeContent::create('blog_post', $extra + [
            'title' => ['value' => 'Leaders'],
            'intro' => self::richtext('<p>Intro.</p>'),
            'description' => self::richtext('<p>The story.</p>'),
            'author_title' => ['value' => 'CEO'],
            'author' => ['type' => 'ibexa_author', 'value' => (object)['authors' => [(object)['name' => 'Ann Lee']]]],
            'publish_date' => ['type' => 'ibexa_datetime', 'value' => (object)['value' => new \DateTimeImmutable('2026-03-04')]],
        ], ['name' => 'Leaders', 'id' => 10]);
    }

    private static function news(array $extra = []): FakeContent
    {
        return FakeContent::create('news', $extra + [
            'title' => ['value' => 'Earnings'],
            'short_title' => ['value' => 'Q3'],
            'intro' => self::richtext('<p>Summary.</p>'),
            'body' => self::richtext('<p>Details.</p>'),
            'date' => ['type' => 'ibexa_date', 'value' => (object)['date' => new \DateTimeImmutable('2026-02-01')]],
        ], ['name' => 'Earnings', 'id' => 10]);
    }

    /**
     * @param list<int> $contentIds content ids of the sibling hits
     */
    private static function siblings(array $contentIds): object
    {
        return (object)['searchHits' => array_map(
            static fn (int $id): object => (object)['valueObject' => (object)['id' => 100 + $id, 'contentInfo' => (object)['id' => $id]]],
            $contentIds,
        )];
    }

    /**
     * @param array<string, mixed> $context
     * @param array<string, callable> $functions
     */
    private function view(string $template, FakeContent $content, array $context = [], array $functions = []): string
    {
        return $this->render(self::VIEWS . $template . '.html.twig', ['content' => $content, 'location' => (object)['id' => 42]] + $context, [
            'helse_reading_minutes' => static fn (): int => 3,
        ] + $functions);
    }

    public function testArticleRendersTheHeroAndBody(): void
    {
        $html = $this->view('article', self::article());

        self::assertMatchesRegularExpression('#<h1 class="editorial-hero__title">\s*Cardio care\s*</h1>#', $html);
        self::assertMatchesRegularExpression('#editorial-hero__eyebrow">\s*Heart\s*</p>#', $html, 'short_title is the kicker');
        self::assertMatchesRegularExpression('#<div class="prose prose-lead editorial-hero__intro"><p>Five habits.</p></div>#', $html);
        self::assertMatchesRegularExpression('#<div class="prose prose-dropcap"><p>Walk daily.</p></div>#', $html);
        self::assertStringContainsString('editorial.minRead', $html);
        self::assertStringContainsString('card.byPrefix', $html);
        self::assertStringContainsString('<main', $html, 'rendered inside the pagelayout');
    }

    public function testArticleKickerFallsBackToTheEyebrow(): void
    {
        $html = $this->view('article', self::article(['short_title' => ['value' => '']]));

        self::assertMatchesRegularExpression('#editorial-hero__eyebrow">\s*eyebrow\.article\s*</p>#', $html);
    }

    public function testArticleWithoutAnImageHasNoImageAndNoFigure(): void
    {
        $html = $this->view('article', self::article());

        self::assertStringNotContainsString('<img', $html);
        self::assertStringNotContainsString('<figure', $html);
    }

    public function testArticleImageUsesTheHeroVariation(): void
    {
        $html = $this->view('article', self::article(['image' => self::image()]));

        self::assertStringContainsString('<figure class="editorial-hero__image', $html);
        self::assertStringContainsString('src="/img/image/helse_hero"', $html);
    }

    public function testArticleWithAnUnavailableImageAssetHasNoFigure(): void
    {
        $html = $this->view('article', self::article(['image' => self::image()]), [], ['helse_image_value' => static fn (): ?object => null]);

        self::assertStringNotContainsString('<figure', $html);
    }

    public function testArticleWithOnlyATitleHasNoEmptyWrappers(): void
    {
        $html = $this->view('article', FakeContent::create('article', ['title' => ['value' => 'Bare']], ['name' => 'Bare']));

        self::assertStringContainsString('Bare', $html);
        self::assertStringNotContainsString('class="prose', $html);
        self::assertStringNotContainsString('editorial__body', $html);
        self::assertStringNotContainsString('editorial__tags', $html);
        self::assertSame(0, preg_match('#<p[^>]*>\s*</p>#', $html), 'empty <p>');
    }

    public function testEmptyRichTextLeavesNoWrapper(): void
    {
        $html = $this->view('article', self::article(['body' => self::richtext('<p></p>')]));

        self::assertStringNotContainsString('prose-dropcap', $html);
    }

    public function testArticleShowsTagsOnlyWhenAssigned(): void
    {
        self::assertStringNotContainsString('editorial__tags', $this->view('article', self::article()));

        $html = $this->view('article', self::article(['tags' => ['type' => 'ibexa_taxonomy_entry_assignment', 'value' => (object)['x' => 1], 'html' => '<ul class="tag-list"></ul>']]));
        self::assertStringContainsString('editorial__tags', $html);
        self::assertStringContainsString('<ul class="tag-list"></ul>', $html);
    }

    public function testTagsFieldThatRendersNothingLeavesNoWrapper(): void
    {
        // An assignment with no entries is not empty to Cohesivo; the field block then prints nothing (v6d articles).
        $tags = ['tags' => ['type' => 'ibexa_taxonomy_entry_assignment', 'value' => (object)['x' => 1], 'html' => "\n  "]];
        foreach (['article', 'blog_post', 'news', 'person'] as $view) {
            self::assertStringNotContainsString('editorial__tags', $this->view($view, self::article($tags)), $view);
        }
    }

    public function testTagsBandWrapsTheRenderedTagsInEveryView(): void
    {
        $tags = ['tags' => ['type' => 'ibexa_taxonomy_entry_assignment', 'value' => (object)['x' => 1], 'html' => "\n <ul class=\"tag-list\"></ul>\n"]];
        foreach (['article', 'blog_post', 'news', 'person'] as $view) {
            self::assertMatchesRegularExpression(
                '#<div class="container editorial__tags">\s*<div class="editorial__column"><ul class="tag-list"></ul></div>\s*</div>#',
                $this->view($view, self::article($tags)),
                $view
            );
        }
    }

    public function testImageVariationsArticleRendersLikeAnArticle(): void
    {
        $html = $this->view('article_with_image_variations', self::article());

        self::assertStringContainsString('prose-dropcap', $html);
        self::assertStringContainsString('Cardio care', $html);
    }

    public function testNoLayoutRendersTheContentBlockOnly(): void
    {
        $html = $this->render(self::VIEWS . 'article.html.twig', ['content' => self::article(), 'no_layout' => true, 'view_base_layout' => 'frag.html.twig'], [
            'helse_reading_minutes' => static fn (): int => 3,
        ], ['frag.html.twig' => '[{% block content %}{% endblock %}]']);

        self::assertStringStartsWith('[', trim($html));
        self::assertStringNotContainsString('<html', $html);
        self::assertStringContainsString('prose-dropcap', $html);
    }

    public function testBlogPostBylineHasAuthorTitleAndDate(): void
    {
        $html = $this->view('blog_post', self::blogPost());

        self::assertStringContainsString('card.byPrefix', $html);
        self::assertStringContainsString('2026-03-04', $html);
        self::assertStringContainsString('editorial.minRead', $html);
        self::assertStringContainsString('<p>The story.</p>', $html, 'the body is the description field');
        self::assertMatchesRegularExpression('#editorial-hero__eyebrow">\s*eyebrow\.stories\s*</p>#', $html);
    }

    public function testBlogPostShowsThreeOtherSiblingsAsCards(): void
    {
        $calls = [];
        $html = $this->view('blog_post', self::blogPost(), ['siblings' => self::siblings([10, 11, 12, 13])], [
            'render' => static function (array $reference) use (&$calls): string {
                if (!isset($reference['params']['locationId'])) {
                    return ''; // the header renders sub-requests too
                }
                $calls[] = $reference['params']['locationId'];

                return '<div class="card-stub"></div>';
            },
        ]);

        self::assertSame(3, substr_count($html, 'card-stub'));
        self::assertSame([111, 112, 113], $calls, 'the current post (content 10) is skipped');
        self::assertStringContainsString('eyebrow.keepReading', $html);
        self::assertStringContainsString('heading.moreStories', $html);
        self::assertStringContainsString('editorial-band', $html);
    }

    public function testBlogPostCardsUseTheCardView(): void
    {
        $views = [];
        $this->view('blog_post', self::blogPost(), ['siblings' => self::siblings([11])], [
            'render' => static function (array $reference) use (&$views): string {
                if (isset($reference['params']['locationId'])) {
                    $views[] = $reference['params']['viewType'];
                }

                return '';
            },
        ]);

        self::assertSame(['card'], $views);
    }

    public function testBlogPostWithoutSiblingsHasNoBand(): void
    {
        self::assertStringNotContainsString('editorial-band', $this->view('blog_post', self::blogPost()));
        self::assertStringNotContainsString('editorial-band', $this->view('blog_post', self::blogPost(), ['siblings' => self::siblings([])]));
        self::assertStringNotContainsString('editorial-band', $this->view('blog_post', self::blogPost(), ['siblings' => self::siblings([10])]), 'only the post itself');
    }

    public function testNewsHasADarkHeroWithAKickerPill(): void
    {
        $html = $this->view('news', self::news());

        self::assertStringContainsString('editorial-hero--dark', $html);
        self::assertMatchesRegularExpression('#editorial-hero__pill">.*?</span>\s*Q3\s*</span>#s', $html);
        self::assertMatchesRegularExpression('#<h1 class="editorial-hero__title editorial-hero__title--dark">\s*Earnings\s*</h1>#', $html);
        self::assertStringContainsString('2026-02-01', $html);
        self::assertStringContainsString('meta-row--dark', $html);
        self::assertMatchesRegularExpression('#<div class="prose prose-lead editorial__intro"><p>Summary.</p></div>#', $html);
    }

    public function testNewsWithoutAKickerShowsTheNewsroomEyebrow(): void
    {
        $html = $this->view('news', self::news(['short_title' => ['value' => '']]));

        self::assertStringNotContainsString('editorial-hero__pill', $html);
        self::assertStringContainsString('eyebrow.newsroom', $html);
    }

    public function testNewsHeroImageIsABackdropNotAFigure(): void
    {
        $html = $this->view('news', self::news(['image' => self::image()]));

        self::assertStringContainsString('class="editorial-hero__backdrop" src="/img/image/helse_hero"', $html);
        self::assertStringNotContainsString('<figure', $html);
        self::assertStringNotContainsString('<img', $this->view('news', self::news()));
    }

    public function testNewsBandsAppearOnlyForFilledRelations(): void
    {
        $none = $this->view('news', self::news());
        self::assertStringNotContainsString('editorial-band', $none);

        $empty = $this->view('news', self::news(['press_contact' => ['type' => 'ibexa_object_relation_list', 'value' => (object)['destinationContentIds' => []], 'empty' => true]]));
        self::assertStringNotContainsString('editorial-band', $empty);

        $press = ['type' => 'ibexa_object_relation_list', 'value' => (object)['destinationContentIds' => [5]], 'html' => '<div class="field-relations"></div>'];
        $html = $this->view('news', self::news(['press_contact' => $press]));
        self::assertSame(1, substr_count($html, 'editorial-band'));
        self::assertStringContainsString('heading.pressContact', $html);
        self::assertStringContainsString('eyebrow.mediaEnquiries', $html);
        self::assertStringNotContainsString('heading.attachments', $html);

        $both = $this->view('news', self::news(['press_contact' => $press, 'attachments' => ['type' => 'ibexa_object_relation_list', 'value' => (object)['destinationContentIds' => [6]]]]));
        self::assertSame(2, substr_count($both, 'editorial-band'));
        self::assertStringContainsString('heading.attachments', $both);
        self::assertStringContainsString('eyebrow.downloads', $both);
    }

    public function testNewsBandIsLeftOutWhenEveryTargetIsHidden(): void
    {
        $press = ['type' => 'ibexa_object_relation_list', 'value' => (object)['destinationContentIds' => [5]]];
        $html = $this->view('news', self::news(['press_contact' => $press]), [], ['helse_visible_content_ids' => static fn (): array => []]);

        self::assertStringNotContainsString('editorial-band', $html);
    }

    public function testNewsWithOnlyATitleHasNoEmptyWrappers(): void
    {
        $html = $this->view('news', FakeContent::create('news', ['title' => ['value' => 'Bare']], ['name' => 'Bare']));

        self::assertStringContainsString('Bare', $html);
        self::assertStringNotContainsString('class="prose', $html);
        self::assertStringNotContainsString('editorial__body', $html);
    }
}
