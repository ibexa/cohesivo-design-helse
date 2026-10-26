<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\DesignHelse\Twig\PageBuilderExtension;
use Ibexa\Tests\DesignHelse\Twig\FakeContent;
use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;

final class MediaBlocksTest extends TemplateTestCase
{
    private const QUICK_IMAGE = '@ibexadesign/blocks/image/quick_image.html.twig';
    private const VIDEO_2 = '@ibexadesign/blocks/video_2/default.html.twig';
    private const VIDEO = '@ibexadesign/blocks/video.html.twig';
    private const GALLERY = '@ibexadesign/blocks/gallery.html.twig';

    private static function image(int $id = 30, int $width = 1500, int $height = 1000): FakeContent
    {
        return FakeContent::create('image', ['image' => ['type' => 'ibexa_image', 'value' => (object)['width' => $width, 'height' => $height]]], ['id' => $id, 'name' => 'Photo ' . $id, 'locationId' => $id * 10]);
    }

    private static function video(int $id = 50, bool $withFile = true): FakeContent
    {
        return FakeContent::create('video', [
            'title' => ['value' => 'Clinic tour'],
            'Video' => $withFile ? ['type' => 'ibexa_binaryfile', 'value' => (object)['fileName' => 'tour.mp4', 'mimeType' => 'video/mp4']] : ['type' => 'ibexa_binaryfile'],
        ], ['id' => $id, 'name' => 'Clinic tour', 'locationId' => $id * 10]);
    }

    /**
     * @param list<int> $hidden ids `helse_content_from_id()` refuses (deleted, hidden or not readable)
     *
     * @return array<string, callable>
     */
    private static function functions(array $hidden = [], array &$tags = []): array
    {
        $contents = [30 => self::image(30), 31 => self::image(31), 50 => self::video(), 51 => self::video(51, false)];

        return [
            'helse_content_from_id' => static fn (mixed $id): ?object => in_array((int)$id, $hidden, true) ? null : ($contents[(int)$id] ?? null),
            'ibexa_http_cache_tag_relation_ids' => static function (mixed $ids) use (&$tags): string {
                $tags[] = $ids;

                return '';
            },
            'prototype_get_binary_download_url_by_content' => static fn (object $c, string $f): string => '/content/download/' . $c->id . '/' . $f,
            // Core's helper, not the stub: the real extension decides what a YouTube link is.
            'helse_youtube_id' => (new PageBuilderExtension())->youtubeId(...),
            'helse_gallery_layout' => (new PageBuilderExtension())->galleryLayout(...),
        ];
    }

    public function testQuickImageDefaultIsFullWidth(): void
    {
        $tags = [];
        $html = $this->render(self::QUICK_IMAGE, ['block_id' => 1, 'image' => self::image(), 'quickstyle' => 'img-fluid w-100'], self::functions([], $tags));

        self::assertStringContainsString('block--quick_image', $html);
        self::assertStringContainsString('media-block--responsive', $html);
        self::assertStringNotContainsString('media-block--thumbnail', $html);
        self::assertStringContainsString('/img/image/helse_hero', $html);
        self::assertSame([30], $tags);
    }

    public function testQuickImageThumbnailIsFramed(): void
    {
        foreach (['img-thumbnail', 'thumbnail', ['img-fluid w-100', 'img-thumbnail']] as $style) {
            $html = $this->render(self::QUICK_IMAGE, ['block_id' => 1, 'image' => self::image(), 'quickstyle' => $style], self::functions());

            self::assertStringContainsString('media-block--thumbnail', $html, json_encode($style));
            self::assertStringNotContainsString('media-block--responsive', $html);
        }
        foreach ([null, '', 'unknown'] as $style) {
            self::assertStringContainsString('media-block--responsive', $this->render(self::QUICK_IMAGE, ['block_id' => 1, 'image' => self::image(), 'quickstyle' => $style], self::functions()), var_export($style, true));
        }
    }

    public function testQuickImageThatIsHiddenOrMissingLeavesTheWrapperOnly(): void
    {
        foreach ([['image' => self::image()], ['image' => null], []] as $i => $context) {
            $html = $this->render(self::QUICK_IMAGE, ['block_id' => 1, 'quickstyle' => 'img-thumbnail'] + $context, self::functions($i === 0 ? [30] : []));

            self::assertStringContainsString('block--quick_image', $html);
            self::assertStringNotContainsString('media-block', $html, (string)$i);
            self::assertStringNotContainsString('<img', $html);
        }
    }

    public function testVideo2EmbedsAYoutubeLinkOnTheNoCookieHost(): void
    {
        foreach (['https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'https://youtu.be/dQw4w9WgXcQ', 'https://www.youtube.com/shorts/dQw4w9WgXcQ'] as $source) {
            $html = $this->render(self::VIDEO_2, ['block_id' => 2, 'video_source' => $source, 'content' => ['image' => self::image()]], self::functions());

            self::assertStringContainsString('block--video_2', $html);
            self::assertSame(1, preg_match('#<iframe[^>]* src="https://www\.youtube-nocookie\.com/embed/dQw4w9WgXcQ"#', $html), $source);
            self::assertStringContainsString('title="richtext.videoTitle"', $html);
            self::assertStringContainsString('loading="lazy"', $html);
            self::assertStringNotContainsString('<video', $html);
        }
    }

    public function testVideo2PlaysAnyOtherSourceNatively(): void
    {
        $tags = [];
        $html = $this->render(self::VIDEO_2, ['block_id' => 2, 'video_source' => 'https://cdn.example.test/tour.mp4', 'content' => ['image' => self::image()]], self::functions([], $tags));

        self::assertSame(1, preg_match('#<video[^>]* controls[^>]* preload="none"[^>]* poster="/img/image/helse_hero"#', $html));
        self::assertStringContainsString('<source src="https://cdn.example.test/tour.mp4">', $html);
        self::assertStringNotContainsString('<iframe', $html);
        self::assertSame([30], $tags);
    }

    public function testVideo2WithAHiddenThumbnailHasNoPoster(): void
    {
        $html = $this->render(self::VIDEO_2, ['block_id' => 2, 'video_source' => '/media/tour.mp4', 'content' => ['image' => self::image()]], self::functions([30]));

        self::assertStringContainsString('<video', $html);
        self::assertStringNotContainsString('poster', $html);
        self::assertStringNotContainsString('<img', $html);
    }

    public function testVideo2WithAnUnsafeOrMissingSourceRendersNothing(): void
    {
        foreach (["java\tscript:x", 'javascript:alert(1)', 'data:text/html,x', '', null] as $source) {
            $html = $this->render(self::VIDEO_2, ['block_id' => 2, 'video_source' => $source, 'content' => ['image' => self::image()]], self::functions());

            self::assertStringContainsString('block--video_2', $html);
            self::assertStringNotContainsString('<video', $html, var_export($source, true));
            self::assertStringNotContainsString('<iframe', $html);
            self::assertStringNotContainsString('<source', $html);
            self::assertStringNotContainsString('script:', $html);
        }
        // No thumbnail attribute at all (the subscriber leaves `content` out).
        self::assertStringContainsString('<video', $this->render(self::VIDEO_2, ['block_id' => 2, 'video_source' => '/a.mp4'], self::functions()));
    }

    public function testVideoPlaysTheContentsFile(): void
    {
        $tags = [];
        $html = $this->render(self::VIDEO, ['block_id' => 3, 'contentId' => 50, 'locationId' => 500], self::functions([], $tags));

        self::assertStringContainsString('block--video', $html);
        self::assertSame(1, preg_match('#<video[^>]* controls[^>]*>\s*<source src="/content/download/50/Video" type="video/mp4">#', $html));
        self::assertMatchesRegularExpression('#<h3 class="media-block__title">\s*Clinic tour\s*</h3>#', $html);
        self::assertSame([50], $tags);
    }

    public function testVideoWithoutAFileHiddenOrMissingContentLeavesTheWrapperOnly(): void
    {
        foreach ([['contentId' => 51], ['contentId' => 50, 'hidden' => [50]], ['contentId' => 99], ['contentId' => null]] as $context) {
            $html = $this->render(self::VIDEO, ['block_id' => 3, 'locationId' => 500] + $context, self::functions($context['hidden'] ?? []));

            self::assertStringContainsString('block--video', $html, json_encode($context));
            self::assertStringNotContainsString('<video', $html, json_encode($context));
            self::assertStringNotContainsString('<h3', $html);
        }
    }

    public function testGalleryOfLandscapeImagesIsAUniformGridOfCompleteRows(): void
    {
        $images = array_map(static fn (int $i): FakeContent => self::image(100 + $i), range(1, 7));
        $html = $this->render(self::GALLERY, ['block_id' => 4, 'contentArray' => $images, 'folder' => 9], self::functions());

        self::assertStringContainsString('block--gallery', $html);
        self::assertStringContainsString('gallery--grid', $html);
        self::assertSame(6, substr_count($html, 'class="gallery__item'));
        self::assertSame(6, substr_count($html, 'loading="lazy"'));
        self::assertStringContainsString('aspect-ratio: 1.5', $html);
        self::assertStringNotContainsString('<a ', $html);
    }

    public function testGalleryWithAPortraitImageIsMasonry(): void
    {
        $images = [...array_map(static fn (int $i): FakeContent => self::image(100 + $i), range(1, 4)), self::image(105, 800, 1200)];
        $html = $this->render(self::GALLERY, ['block_id' => 4, 'contentArray' => $images], self::functions());

        self::assertStringContainsString('gallery--masonry', $html);
        self::assertSame(5, substr_count($html, 'class="gallery__item'));
        self::assertStringNotContainsString('aspect-ratio', $html);
    }

    public function testGalleryWithoutImagesRendersNothingButTheWrapper(): void
    {
        foreach ([[], null] as $images) {
            $html = $this->render(self::GALLERY, ['block_id' => 4, 'contentArray' => $images], self::functions());

            self::assertStringContainsString('block--gallery', $html);
            self::assertStringNotContainsString('gallery__', $html);
        }
        self::assertStringNotContainsString('gallery__', $this->render(self::GALLERY, ['block_id' => 4], self::functions()));
    }

    public function testGalleryTagsEveryImage(): void
    {
        $tags = [];
        $this->render(self::GALLERY, ['block_id' => 4, 'contentArray' => [self::image(30), self::image(31)]], self::functions([], $tags));

        self::assertSame([30, 31], $tags);
    }
}
