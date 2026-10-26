<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;

final class TextBlocksTest extends TemplateTestCase
{
    private const DOUBLE = '@ibexadesign/blocks/divider/default.html.twig';

    public function testDoubleHeadlineRendersHeadingAndLead(): void
    {
        $html = $this->render(self::DOUBLE, ['block_id' => 5, 'heading' => 'Harmony', 'line' => 'A long lead paragraph.']);

        self::assertStringContainsString('block--double_line_text', $html);
        self::assertSame(1, preg_match('#<h2[^>]*>\s*Harmony\s*</h2>#', $html));
        self::assertSame(1, preg_match('#<p class="double-headline__line">\s*A long lead paragraph\.\s*</p>#', $html));
    }

    public function testDoubleHeadlineWithHeadingOnlyHasNoParagraph(): void
    {
        $html = $this->render(self::DOUBLE, ['block_id' => 5, 'heading' => 'Harmony', 'line' => '']);

        self::assertStringContainsString('<h2', $html);
        self::assertStringNotContainsString('<p', $html);
    }

    public function testDoubleHeadlineWithLineOnlyHasNoHeading(): void
    {
        $html = $this->render(self::DOUBLE, ['block_id' => 5, 'heading' => null, 'line' => 'Only a lead.']);

        self::assertStringNotContainsString('<h2', $html);
        self::assertStringContainsString('Only a lead.', $html);
    }

    public function testDoubleHeadlineWithNothingRendersTheWrapperOnly(): void
    {
        $html = $this->render(self::DOUBLE, ['block_id' => 5, 'heading' => '  ', 'line' => null]);

        self::assertStringContainsString('class="block block--double_line_text"', $html);
        self::assertStringNotContainsString('double-headline', $html);
        self::assertStringNotContainsString('<h2', $html);
    }

    public function testDoubleHeadlineEscapesEditorText(): void
    {
        $html = $this->render(self::DOUBLE, ['block_id' => 5, 'heading' => '<script>x</script>', 'line' => '<b>y</b>']);

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('<b>', $html);
    }

    public function testCodeBlockPrintsTheContentEscapedInsidePreCode(): void
    {
        $html = $this->render('@ibexadesign/blocks/tag.html.twig', ['block_id' => 7, 'content' => '<script>x</script>']);

        self::assertStringContainsString('block--tag', $html);
        self::assertStringNotContainsString('<script>', $html);
        self::assertSame(1, preg_match('#<pre[^>]*><code id="[^"]+">&lt;script&gt;x&lt;/script&gt;</code></pre>#', $html));
    }

    public function testCodeBlockCopyButtonIsHiddenUntilScriptEnablesIt(): void
    {
        $html = $this->render('@ibexadesign/blocks/tag.html.twig', ['block_id' => 7, 'content' => 'x']);

        self::assertSame(1, preg_match('#<button[^>]*data-helse="copy-button"[^>]*>#', $html, $button));
        self::assertStringContainsString(' hidden', $button[0]);
        self::assertSame(1, preg_match('#data-copy-target="([^"]+)"#', $button[0], $target));
        self::assertStringContainsString('id="' . $target[1] . '"', $html);
        self::assertStringContainsString('data-copied-label="code.copied"', $button[0]);
        self::assertStringContainsString('code.copy', $html);
    }

    public function testCodeBlockWithNoContentRendersTheWrapperOnly(): void
    {
        $html = $this->render('@ibexadesign/blocks/tag.html.twig', ['block_id' => 7, 'content' => ' ']);

        self::assertStringContainsString('block--tag', $html);
        self::assertStringNotContainsString('<pre', $html);
        self::assertStringNotContainsString('copy-button', $html);
    }

    public function testRichtextWrapsTheDocumentInProse(): void
    {
        $html = $this->render('@ibexadesign/blocks/richtext.html.twig', ['block_id' => 3, 'document' => '<p>Hello</p>']);

        self::assertStringContainsString('block--richtext', $html);
        self::assertStringContainsString('<div class="prose"><p>Hello</p></div>', $html);
    }

    public function testRichtextWithNullOrEmptyDocumentPrintsNoProse(): void
    {
        foreach ([null, '', '<p></p>'] as $document) {
            $html = $this->render('@ibexadesign/blocks/richtext.html.twig', ['block_id' => 3, 'document' => $document]);

            self::assertStringContainsString('block--richtext', $html);
            self::assertStringNotContainsString('prose', $html, var_export($document, true));
        }
    }

    public function testRssListsItemsWithSafeLinks(): void
    {
        $html = $this->render('@ibexadesign/blocks/rss.html.twig', [
            'block_id' => 9,
            'title' => 'News feed',
            'link' => 'https://example.com/feed',
            // The shape RssBlockListener builds from the ezcFeed items: title, description and links, no date.
            'feeds' => [
                ['title' => 'Good item', 'description' => '<p>Snippet <b>text</b></p>', 'links' => ['https://example.com/a']],
                ['title' => 'Bad item', 'description' => null, 'links' => ['javascript:x']],
            ],
        ]);

        self::assertStringContainsString('block--rss', $html);
        self::assertStringContainsString('News feed', $html);
        self::assertStringContainsString('<a class="rss__link" href="https://example.com/a"', $html);
        self::assertStringNotContainsString('meta-row', $html);
        self::assertStringContainsString('Snippet text', $html);
        self::assertStringNotContainsString('<b>', $html);
        self::assertStringContainsString('Bad item', $html);
        self::assertStringNotContainsString('javascript:', $html);
        self::assertStringNotContainsString('empty-state', $html);
    }

    public function testRssWithNoFeedsShowsTheEmptyState(): void
    {
        $html = $this->render('@ibexadesign/blocks/rss.html.twig', ['block_id' => 9, 'title' => 'News feed', 'link' => 'javascript:x', 'feeds' => []]);

        self::assertStringContainsString('empty-state', $html);
        self::assertStringContainsString('rss.empty', $html);
        self::assertStringNotContainsString('<ul', $html);
        self::assertStringNotContainsString('javascript:', $html);
    }

    public function testRssWithNoTitleAndNullFeedsRendersTheWrapperOnlyWithoutAHeading(): void
    {
        $html = $this->render('@ibexadesign/blocks/rss.html.twig', ['block_id' => 9, 'title' => null, 'link' => null, 'feeds' => null]);

        self::assertStringContainsString('block--rss', $html);
        self::assertStringNotContainsString('section-heading', $html);
    }

    public function testRssHeadingLinksToTheFeedOnlyWhenItsAddressIsSafe(): void
    {
        $safe = $this->render('@ibexadesign/blocks/rss.html.twig', ['block_id' => 9, 'title' => 'News feed', 'link' => 'https://example.com/feed', 'feeds' => []]);
        self::assertMatchesRegularExpression('#<h2[^>]*>\s*<a [^>]*href="https://example.com/feed"[^>]*>News feed</a>#', $safe);

        foreach (['javascript:x', "java\tscript:x", '', null] as $link) {
            $html = $this->render('@ibexadesign/blocks/rss.html.twig', ['block_id' => 9, 'title' => 'News feed', 'link' => $link, 'feeds' => []]);

            self::assertStringContainsString('News feed', $html);
            self::assertStringNotContainsString('script:', $html);
            self::assertDoesNotMatchRegularExpression('#<h2[^>]*>\s*<a #', $html, var_export($link, true));
        }
    }
}
