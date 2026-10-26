<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\FakeContent;
use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;

final class MatrixBlocksTest extends TemplateTestCase
{
    private const SIDE_BY_SIDE = '@ibexadesign/blocks/matrix/two_line/teaser_text_left_right_image_bottom.html.twig';
    private const MATRIX = '@ibexadesign/blocks/matrix/matrix_text_top_image_bottom.html.twig';

    private static function image(int $id): FakeContent
    {
        return FakeContent::create('image', ['image' => ['type' => 'ibexa_image', 'value' => (object)['width' => 1500, 'height' => 1000]]], ['id' => $id, 'name' => 'Photo ' . $id, 'locationId' => $id * 10]);
    }

    /**
     * @param list<int> $hidden ids `helse_content_from_id()` refuses (deleted, hidden or not readable)
     *
     * @return array<string, callable>
     */
    private static function functions(array $hidden = [], array &$tags = []): array
    {
        return [
            'helse_content_from_id' => static fn (mixed $id): ?object => in_array((int)$id, $hidden, true) || !in_array((int)$id, [30, 31], true) ? null : self::image((int)$id),
            'ibexa_http_cache_tag_relation_ids' => static function (mixed $ids) use (&$tags): string {
                $tags[] = $ids;

                return '';
            },
        ];
    }

    public function testSideBySideRendersEyebrowTwoColumnsImageAndCta(): void
    {
        $tags = [];
        $html = $this->render(self::SIDE_BY_SIDE, [
            'block_id' => 1, 'subtitle' => 'Care', 'document_left' => '<p>Left copy</p>', 'document_right' => '<p>Right copy</p>',
            'image' => '30', 'label' => 'Book now', 'link' => '/book',
        ], self::functions([], $tags));

        self::assertStringContainsString('block--teaser_text_left_right_image_bottom', $html);
        self::assertStringContainsString('>Care</p>', $html);
        self::assertSame(2, substr_count($html, 'class="prose'));
        self::assertStringContainsString('matrix__columns--2', $html);
        self::assertStringContainsString('/img/image/helse_hero', $html);
        self::assertSame(1, preg_match('#<a class="btn[^"]*" href="/book">\s*Book now#', $html));
        self::assertSame([30], $tags);
    }

    public function testSideBySideWithOnlyAnImageHasNoEmptyProse(): void
    {
        $html = $this->render(self::SIDE_BY_SIDE, ['block_id' => 1, 'document_left' => null, 'document_right' => null, 'image' => '30'], self::functions());

        self::assertStringContainsString('<img', $html);
        self::assertStringNotContainsString('prose', $html);
        self::assertStringNotContainsString('matrix__columns', $html);
    }

    public function testSideBySideWithOneDocumentIsASingleColumn(): void
    {
        $html = $this->render(self::SIDE_BY_SIDE, ['block_id' => 1, 'document_left' => null, 'document_right' => '<p>Only</p>'], self::functions());

        self::assertSame(1, substr_count($html, 'class="prose'));
        self::assertStringContainsString('matrix__columns--1', $html);
    }

    public function testSideBySideEvilLinkGivesNoCta(): void
    {
        foreach (['//evil.example', "java\tscript:alert(1)", 'javascript:alert(1)'] as $link) {
            $html = $this->render(self::SIDE_BY_SIDE, ['block_id' => 1, 'document_left' => '<p>Hi</p>', 'label' => 'Go', 'link' => $link], self::functions());

            self::assertStringNotContainsString('<a ', $html, $link);
            self::assertStringNotContainsString('evil', $html);
            self::assertStringNotContainsString('btn', $html, $link);
        }
    }

    public function testSideBySideLinkWithoutLabelUsesTheDefaultLabel(): void
    {
        $html = $this->render(self::SIDE_BY_SIDE, ['block_id' => 1, 'link' => 'https://example.com/x', 'label' => ''], self::functions());

        self::assertStringContainsString('href="https://example.com/x"', $html);
        self::assertStringContainsString('target="_blank"', $html);
        self::assertStringContainsString('landing.cta', $html);
    }

    public function testSideBySideMissingImageLeavesTheTextAlone(): void
    {
        foreach ([[[], '99'], [[30], '30'], [[], null]] as [$hidden, $image]) {
            $html = $this->render(self::SIDE_BY_SIDE, ['block_id' => 1, 'document_left' => '<p>Text</p>', 'image' => $image], self::functions($hidden));

            self::assertStringContainsString('Text', $html);
            self::assertStringNotContainsString('<img', $html);
            self::assertStringNotContainsString('image-placeholder', $html);
            self::assertStringNotContainsString('matrix__image', $html);
        }
    }

    public function testSideBySideWithNothingRendersTheWrapperOnly(): void
    {
        $html = $this->render(self::SIDE_BY_SIDE, ['block_id' => 1, 'subtitle' => ' '], self::functions());

        self::assertStringContainsString('block--teaser_text_left_right_image_bottom', $html);
        self::assertStringNotContainsString('matrix', str_replace('block--', '', $html));
    }

    public function testMatrixRendersTwoRowsFreeTextAndCta(): void
    {
        $tags = [];
        $html = $this->render(self::MATRIX, [
            'block_id' => 2, 'document_row1' => '<h3>One</h3>', 'document_row2' => '<h3>Two</h3>', 'text_free_row3' => '<p>Free</p>',
            'image_row_1' => '30', 'image_row_2' => '31', 'link' => '/more',
        ], self::functions([], $tags));

        self::assertStringContainsString('block--matrix_image_bottom', $html);
        self::assertSame(2, substr_count($html, 'class="matrix__row"'));
        self::assertSame(2, substr_count($html, '<img'));
        self::assertStringContainsString('matrix__free', $html);
        self::assertStringContainsString('href="/more"', $html);
        self::assertStringContainsString('landing.cta', $html);
        self::assertSame([30, 31], $tags);
    }

    public function testMatrixWithNullSecondImageHasTextOnlyInSecondColumn(): void
    {
        $html = $this->render(self::MATRIX, [
            'block_id' => 2, 'document_row1' => '<p>One</p>', 'document_row2' => '<p>Two</p>', 'image_row_1' => '30', 'image_row_2' => null,
        ], self::functions());

        self::assertSame(2, substr_count($html, 'class="matrix__row"'));
        self::assertSame(1, substr_count($html, '<img'));
        self::assertStringContainsString('Two', $html);
        self::assertStringNotContainsString('image-placeholder', $html);
    }

    public function testMatrixHiddenImageIsLeftOut(): void
    {
        $html = $this->render(self::MATRIX, ['block_id' => 2, 'document_row1' => '<p>One</p>', 'image_row_1' => '30'], self::functions([30]));

        self::assertStringContainsString('One', $html);
        self::assertStringNotContainsString('<img', $html);
    }

    public function testMatrixRowWithNothingIsDroppedAndSingleRowIsOneColumn(): void
    {
        $html = $this->render(self::MATRIX, ['block_id' => 2, 'document_row1' => null, 'document_row2' => '<p>Two</p>', 'image_row_1' => null], self::functions());

        self::assertSame(1, substr_count($html, 'class="matrix__row"'));
        self::assertStringContainsString('matrix__columns--1', $html);
        self::assertStringNotContainsString('matrix__free', $html);
    }

    public function testMatrixFreeTextHasNoTopBorderClassWithoutRows(): void
    {
        $html = $this->render(self::MATRIX, ['block_id' => 2, 'text_free_row3' => '<p>Free</p>'], self::functions());

        self::assertStringContainsString('matrix__free', $html);
        self::assertStringNotContainsString('matrix__free--ruled', $html);
        self::assertStringNotContainsString('matrix__columns', $html);
    }

    public function testMatrixEvilLinkGivesNoCta(): void
    {
        $html = $this->render(self::MATRIX, ['block_id' => 2, 'document_row1' => '<p>One</p>', 'link' => '//evil.example'], self::functions());

        self::assertStringNotContainsString('<a ', $html);
        self::assertStringNotContainsString('evil', $html);
    }

    public function testMatrixWithNothingRendersTheWrapperOnly(): void
    {
        $html = $this->render(self::MATRIX, ['block_id' => 2], self::functions());

        self::assertStringContainsString('block--matrix_image_bottom', $html);
        self::assertStringNotContainsString('matrix__', $html);
    }

    public function testRelativeCtaStaysInTheTabAndAbsoluteOpensANewOneInBothMatrixViews(): void
    {
        foreach ([[self::MATRIX, ['document_row1' => '<p>One</p>']], [self::SIDE_BY_SIDE, ['document_left' => '<p>Hi</p>']]] as [$template, $context]) {
            $relative = $this->render($template, ['block_id' => 1, 'link' => '/en/more'] + $context, self::functions());
            $absolute = $this->render($template, ['block_id' => 1, 'link' => 'HTTPS://example.com/x'] + $context, self::functions());
            $host = $this->render($template, ['block_id' => 1, 'link' => 'httpd/page'] + $context, self::functions());

            self::assertStringNotContainsString('target="_blank"', $relative, $template);
            self::assertStringContainsString('target="_blank"', $absolute, $template);
            self::assertStringNotContainsString('target="_blank"', $host, $template);
        }
    }
}
