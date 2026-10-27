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
 * The faq and faq_topic full views: native <details> items that work without JavaScript.
 */
final class FaqTest extends TemplateTestCase
{
    private const VIEWS = '@ibexadesign/full/';

    private static function rich(string $html): array
    {
        return ['type' => 'ibexa_richtext', 'value' => (object)['xml' => $html]];
    }

    private static function faq(): FakeContent
    {
        return FakeContent::create('faq', [
            'short_name' => ['value' => 'Help'],
            'short_description' => self::rich('<p>Quick answers.</p>'),
        ], ['name' => 'Patient questions', 'id' => 5]);
    }

    /**
     * @param array<string, array<string, mixed>> $extra
     */
    private static function topic(string $question, array $extra = []): FakeContent
    {
        return FakeContent::create('faq_topic', ['question' => ['value' => $question]] + $extra, ['name' => $question]);
    }

    /**
     * @param list<FakeContent> $topics
     */
    private static function results(array $topics): object
    {
        return (object)['searchHits' => array_map(static fn (FakeContent $topic): object => (object)['valueObject' => (object)['id' => 100 + $topic->id, 'content' => $topic]], $topics)];
    }

    private function view(string $template, array $context): string
    {
        return $this->render(self::VIEWS . $template . '.html.twig', $context + ['location' => (object)['id' => 5]]);
    }

    public function testEveryTopicIsADetailsElementWithItsQuestionInTheSummary(): void
    {
        $html = $this->view('faq', ['content' => self::faq(), 'children' => self::results([
            self::topic('How do I book?', ['answer' => self::rich('<p>Call us.</p>')]),
            self::topic('Where are you?', ['answer' => self::rich('<p>Downtown.</p>')]),
        ])]);

        self::assertSame(2, substr_count($html, '<details class="faq__item" data-helse="accordion-item">'));
        self::assertMatchesRegularExpression('#<summary class="faq__summary">\s*<h3 class="faq__question">How do I book\?</h3>#', $html);
        self::assertMatchesRegularExpression('#<summary[^>]*>\s*<h3[^>]*>Where are you\?</h3>#', $html);
        self::assertStringNotContainsString('<details class="faq__item" data-helse="accordion-item" open', $html, 'closed until opened');
        self::assertStringContainsString('<p>Call us.</p>', $html);
        self::assertStringContainsString('icon', $html, 'the chevron');
        self::assertMatchesRegularExpression('#listing-header__eyebrow">\s*Help\s*</p>#', $html);
        self::assertMatchesRegularExpression('#<h1 class="listing-header__title">\s*Patient questions\s*</h1>#', $html);
        self::assertStringContainsString('<p>Quick answers.</p>', $html);
        self::assertStringNotContainsString('empty.faq', $html);
    }

    public function testHeaderFallsBackToTheFaqEyebrowWhenThereIsNoShortName(): void
    {
        $content = FakeContent::create('faq', [], ['name' => 'Patient questions']);
        $html = $this->view('faq', ['content' => $content, 'children' => self::results([self::topic('Q?', ['answer' => self::rich('<p>A.</p>')])])]);

        self::assertMatchesRegularExpression('#listing-header__eyebrow">\s*eyebrow\.faq\s*</p>#', $html);
        self::assertStringNotContainsString('listing-header__lead', $html, 'no empty lead wrapper');
    }

    public function testShortAnswerIsUsedWhenThereIsNoAnswer(): void
    {
        $html = $this->view('faq', ['content' => self::faq(), 'children' => self::results([
            self::topic('How do I book?', ['short_answer' => self::rich('<p>Just call.</p>')]),
        ])]);

        self::assertStringContainsString('<p>Just call.</p>', $html);
        self::assertStringNotContainsString('empty.faqAnswer', $html);
    }

    public function testATopicWithoutAnyAnswerShowsTheEmptyAnswerText(): void
    {
        $html = $this->view('faq', ['content' => self::faq(), 'children' => self::results([self::topic('Q?')])]);

        self::assertStringContainsString('empty.faqAnswer', $html);
    }

    public function testNoTopicsShowsTheEmptyState(): void
    {
        $html = $this->view('faq', ['content' => self::faq(), 'children' => self::results([])]);

        self::assertStringContainsString('empty.faq', $html);
        self::assertStringNotContainsString('<details', $html);
    }

    public function testMissingChildrenAlsoShowsTheEmptyState(): void
    {
        $html = $this->view('faq', ['content' => self::faq()]);

        self::assertStringContainsString('empty.faq', $html);
    }

    public function testTheImageIsShownOnlyWhenTheTopicHasOne(): void
    {
        $withImage = self::topic('With', ['answer' => self::rich('<p>A.</p>'), 'image' => ['type' => 'ibexa_image_asset', 'value' => (object)['id' => 1]]]);
        $emptyImage = self::topic('Without', ['answer' => self::rich('<p>A.</p>'), 'image' => ['type' => 'ibexa_image_asset', 'value' => null]]);
        $html = $this->view('faq', ['content' => self::faq(), 'children' => self::results([$withImage, $emptyImage])]);

        self::assertSame(1, substr_count($html, '<img'));
        self::assertSame(1, substr_count($html, 'class="faq__media"'), 'no empty media wrapper');
        self::assertStringContainsString('/img/image/helse_card', $html);
        self::assertStringNotContainsString('image-placeholder', $html);
    }

    public function testTopicShowsQuestionAsH1ImageAndAnswer(): void
    {
        $html = $this->view('faq_topic', ['content' => self::topic('How do I book?', [
            'answer' => self::rich('<p>Call us.</p>'),
            'short_answer' => self::rich('<p>Short.</p>'),
            'image' => ['type' => 'ibexa_image_asset', 'value' => (object)['id' => 1]],
        ])]);

        self::assertMatchesRegularExpression('#<h1[^>]*>\s*How do I book\?\s*</h1>#', $html);
        self::assertStringContainsString('eyebrow.faq', $html);
        self::assertStringContainsString('/img/image/helse_hero', $html);
        self::assertStringContainsString('<p>Call us.</p>', $html);
        self::assertStringNotContainsString('<p>Short.</p>', $html);
    }

    public function testTopicWithOnlyItsQuestionLeavesOutTheImageAndShowsTheEmptyAnswer(): void
    {
        $html = $this->view('faq_topic', ['content' => self::topic('Q?')]);

        self::assertStringNotContainsString('<img', $html);
        self::assertStringNotContainsString('faq-topic__figure', $html);
        self::assertStringContainsString('empty.faqAnswer', $html);
    }

    public function testTopicFallsBackToShortAnswer(): void
    {
        $html = $this->view('faq_topic', ['content' => self::topic('Q?', ['short_answer' => self::rich('<p>Short.</p>')])]);

        self::assertStringContainsString('<p>Short.</p>', $html);
    }

    public function testNoLayoutRendersTheContentBlockOnly(): void
    {
        $html = $this->render(self::VIEWS . 'faq.html.twig', ['content' => self::faq(), 'location' => (object)['id' => 5], 'no_layout' => true, 'view_base_layout' => 'frag.html.twig'], [], ['frag.html.twig' => '[{% block content %}{% endblock %}]']);

        self::assertStringStartsWith('[', trim($html));
        self::assertStringNotContainsString('<html', $html);
    }

    public function testStyleguideHasTheFaqSectionWithThreeItems(): void
    {
        $html = $this->render('@ibexadesign/styleguide/index.html.twig', [
            'scales' => [], 'semantic' => [], 'state' => [], 'fonts' => [], 'type_scale' => [], 'radii' => [], 'shadows' => [], 'space' => [], 'sizes' => [], 'icons' => [],
        ]);

        self::assertSame(1, preg_match('#<section class="styleguide__section" aria-labelledby="sg-faq">(.*?)</section>#s', $html, $section));
        self::assertSame(3, substr_count($section[1], '<details class="faq__item" data-helse="accordion-item">'));
        self::assertStringContainsString('styleguide.faq.q1', $section[1]);
        self::assertStringContainsString('styleguide.faq.a3', $section[1]);
    }
}
