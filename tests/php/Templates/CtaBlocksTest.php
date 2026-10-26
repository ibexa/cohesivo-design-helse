<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\FakeContent;
use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;

final class CtaBlocksTest extends TemplateTestCase
{
    private const EXTERNAL = '@ibexadesign/blocks/cta_external/image_title_text_button.html.twig';
    private const EXTERNAL_NO_TITLE = '@ibexadesign/blocks/cta_external/image_text_button.html.twig';
    private const OVERLAY = '@ibexadesign/blocks/cta_external/wallpaper_image_with_cta.html.twig';
    private const INTERNAL = '@ibexadesign/blocks/cta_internal/image_title_text_button.html.twig';
    private const INTERNAL_NO_TITLE = '@ibexadesign/blocks/cta_internal/image_text_button.html.twig';
    private const DOWNLOAD = '@ibexadesign/blocks/download/default.html.twig';

    private static function image(int $id = 30): FakeContent
    {
        return FakeContent::create('image', ['image' => ['type' => 'ibexa_image', 'value' => 'x']], ['id' => $id, 'name' => 'Promo', 'locationId' => $id * 10]);
    }

    private static function pdf(?int $size = 2411724): FakeContent
    {
        return FakeContent::create('pdf', [
            'title' => ['value' => 'Toner sheet'],
            'intro' => ['type' => 'ibexa_text', 'value' => 'All about toner'],
            'file' => ['type' => 'ibexa_binaryfile', 'value' => (object)['fileName' => 'toner.pdf', 'fileSize' => $size]],
        ], ['id' => 7, 'name' => 'Toner', 'locationId' => 70]);
    }

    /**
     * @param list<int> $hidden ids `helse_content_from_id()` refuses (deleted, hidden or not readable)
     *
     * @return array<string, callable>
     */
    private static function functions(array $hidden = [], array &$tags = []): array
    {
        $contents = [30 => self::image(30), 40 => FakeContent::create('article', [], ['id' => 40, 'name' => 'Target', 'locationId' => 400]), 7 => self::pdf()];

        return [
            'helse_content_from_id' => static fn (mixed $id): ?object => in_array((int)$id, $hidden, true) ? null : ($contents[(int)$id] ?? null),
            // The real function resolves a content to its main location.
            'ibexa_path' => static fn (object $o): string => '/main/' . $o->contentInfo->mainLocationId,
            'ibexa_http_cache_tag_relation_ids' => static function (mixed $ids) use (&$tags): string {
                $tags[] = $ids;

                return '';
            },
            'prototype_get_binary_download_url_by_content' => static fn (object $c, string $f): string => '/content/download/' . $c->id . '/' . $f,
        ];
    }

    private static function external(array $extra = []): array
    {
        return $extra + ['block_id' => 5, 'image' => self::image(), 'title' => 'Join us', 'text' => 'Because we care.', 'url' => 'https://example.test/join', 'button_text' => 'Sign up'];
    }

    private static function internal(array $extra = []): array
    {
        return $extra + ['block_id' => 6, 'image' => self::image(), 'location' => '40', 'title' => 'Read on', 'text' => 'More inside.', 'button_text' => 'Go'];
    }

    public function testTheTitleIsShownInTheTitleViewsOnly(): void
    {
        foreach ([[self::EXTERNAL, self::EXTERNAL_NO_TITLE, self::external()], [self::INTERNAL, self::INTERNAL_NO_TITLE, self::internal()]] as [$with, $without, $context]) {
            $shown = $this->render($with, $context, self::functions());
            $hidden = $this->render($without, $context, self::functions());

            self::assertStringContainsString('<h2 class="cta__title">', $shown, $with);
            self::assertStringNotContainsString('cta__title', $hidden, $without);
            self::assertStringContainsString('cta__text', $hidden);
        }
        self::assertStringContainsString('<h2 class="cta__title">Join us</h2>', $this->render(self::OVERLAY, self::external(), self::functions()));
    }

    public function testTheSplitCardHasTheImageAndTheEditorLink(): void
    {
        $html = $this->render(self::EXTERNAL, self::external(), self::functions());

        self::assertStringContainsString('block--cta_external', $html);
        self::assertStringContainsString('class="cta cta--split"', $html);
        self::assertStringContainsString('/img/image/helse_card', $html);
        self::assertMatchesRegularExpression('#<a class="btn btn--primary btn--md cta__button" href="https://example.test/join" target="_blank" rel="noopener noreferrer">\s*Sign up#', $html);
    }

    public function testAnExternalUrlThatIsNotSafeIsNotLinked(): void
    {
        foreach (["java\tscript:alert(1)", 'javascript:alert(1)', 'data:text/html,x', '', null] as $url) {
            foreach ([self::EXTERNAL, self::OVERLAY] as $template) {
                $html = $this->render($template, self::external(['url' => $url]), self::functions());

                self::assertStringNotContainsString('<a ', $html, var_export($url, true));
                self::assertStringNotContainsString('script:', $html);
                self::assertStringContainsString('<span class="btn btn--primary btn--md cta__button" aria-disabled="true">', $html);
                self::assertStringContainsString('Sign up', $html);
            }
        }
    }

    public function testWithoutAnImageTheCopyIsFullWidth(): void
    {
        foreach ([null, self::image(31)] as $image) {
            // 31 is unknown to helse_content_from_id(), like hidden or deleted content.
            $html = $this->render(self::EXTERNAL, self::external(['image' => $image]), self::functions());

            self::assertStringContainsString('cta cta--full', $html);
            self::assertStringNotContainsString('<img', $html);
            self::assertStringNotContainsString('cta__media', $html);
            self::assertStringContainsString('Join us', $html);
        }
        $hidden = $this->render(self::INTERNAL, self::internal(), self::functions([30]));
        self::assertStringContainsString('cta--full', $hidden);
        self::assertStringNotContainsString('<img', $hidden);
        self::assertStringContainsString('Read on', $hidden);
    }

    public function testTheOverlayWithoutAnImageIsStillReadable(): void
    {
        $html = $this->render(self::OVERLAY, self::external(['image' => null]), self::functions());

        self::assertStringContainsString('cta--overlay', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringContainsString('Because we care.', $html);
    }

    public function testTheOverlayHasTheImageAGradientAndTheCopy(): void
    {
        $html = $this->render(self::OVERLAY, self::external(), self::functions());

        self::assertStringContainsString('/img/image/helse_hero', $html);
        self::assertStringContainsString('cta__scrim', $html);
        self::assertStringContainsString('href="https://example.test/join"', $html);
    }

    public function testAnEmptyBlockIsTheWrapperOnly(): void
    {
        $html = $this->render(self::EXTERNAL, ['block_id' => 5, 'image' => null, 'title' => '', 'text' => null, 'url' => 'https://example.test', 'button_text' => 'x'], self::functions());

        self::assertStringContainsString('class="block block--cta_external"', $html);
        self::assertStringNotContainsString('cta', str_replace('block--cta_external', '', $html));
    }

    public function testTheInternalCtaLinksToTheMainLocationOfTheContent(): void
    {
        $tags = [];
        $html = $this->render(self::INTERNAL, self::internal(), self::functions([], $tags));

        self::assertStringContainsString('block--cta_internal', $html);
        self::assertMatchesRegularExpression('#<a class="btn btn--primary btn--md cta__button" href="/main/400">\s*Go#', $html);
        self::assertStringNotContainsString('target=', $html);
        self::assertContains(40, $tags);
        self::assertContains(30, $tags);
    }

    public function testTheInternalCtaToMissingContentIsNotLinked(): void
    {
        foreach (['40', '999', 'abc', '', null] as $location) {
            $html = $this->render(self::INTERNAL, self::internal(['location' => $location]), self::functions($location === '40' ? [40] : []));

            self::assertStringNotContainsString('<a ', $html, var_export($location, true));
            self::assertStringContainsString('<span class="btn btn--primary btn--md cta__button" aria-disabled="true">', $html);
            self::assertStringContainsString('landing.unavailable', $html);
            self::assertStringContainsString('Read on', $html);
        }
    }

    public function testTheDefaultButtonLabelsComeFromTheCatalogue(): void
    {
        self::assertStringContainsString('landing.explore', $this->render(self::EXTERNAL, self::external(['button_text' => '']), self::functions()));
        self::assertStringContainsString('landing.cta', $this->render(self::INTERNAL, self::internal(['button_text' => null]), self::functions()));
    }

    public function testTheDownloadBlockIsACardWithTheFileAndAButton(): void
    {
        $html = $this->render(self::DOWNLOAD, ['block_id' => 8, 'content' => self::pdf(), 'align' => 'left', 'button_size' => 'regular', 'button_style' => 'solid', 'button_color' => 'primary'], self::functions());

        self::assertStringContainsString('block--download', $html);
        self::assertStringContainsString('download--left', $html);
        self::assertStringContainsString('download__icon', $html);
        self::assertMatchesRegularExpression('#download__eyebrow">eyebrow\.pdf</span>#', $html);
        self::assertStringContainsString('<h3 class="download__title">Toner sheet</h3>', $html);
        self::assertStringContainsString('All about toner', $html);
        self::assertStringContainsString('toner.pdf · 2.3 file.unit.mb', $html);
        self::assertMatchesRegularExpression('#<a class="btn btn--primary btn--md download__button download__button--primary" href="/content/download/7/file" download>.*download\.cta#s', $html);
    }

    public function testDownloadWithoutContentIsTheWrapperOnly(): void
    {
        foreach ([null, self::pdf()] as $content) {
            $html = $this->render(self::DOWNLOAD, ['block_id' => 8, 'content' => $content, 'align' => 'left', 'button_size' => 'regular', 'button_style' => 'solid', 'button_color' => 'primary'], self::functions($content === null ? [] : [7]));

            self::assertStringContainsString('class="block block--download"', $html);
            self::assertStringNotContainsString('download__', $html);
        }
    }

    public function testDownloadWithoutAFileIsNotALink(): void
    {
        $content = FakeContent::create('pdf', ['file' => ['type' => 'ibexa_binaryfile', 'value' => null]], ['id' => 7, 'name' => 'Toner', 'locationId' => 70]);
        $html = $this->render(self::DOWNLOAD, ['block_id' => 8, 'content' => $content, 'align' => 'left', 'button_size' => 'regular', 'button_style' => 'solid', 'button_color' => 'primary'], ['helse_content_from_id' => static fn (): object => $content] + self::functions());

        self::assertStringNotContainsString('<a ', $html);
        self::assertStringContainsString('<span class="btn btn--primary btn--md download__button download__button--primary" aria-disabled="true">', $html);
        self::assertStringContainsString('landing.unavailable', $html);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function selects(): iterable
    {
        yield 'sm' => ['button_size', 'sm', 'btn--sm'];
        yield 'regular' => ['button_size', 'regular', 'btn--md'];
        yield 'xl' => ['button_size', 'xl', 'btn--lg'];
        yield 'solid' => ['button_style', 'solid', 'btn--primary'];
        yield 'bordered' => ['button_style', 'bordered', 'btn--secondary'];
        yield 'transparent' => ['button_style', 'transparent', 'btn--ghost'];
        yield 'primary' => ['button_color', 'primary', 'download__button--primary'];
        yield 'dark-grey' => ['button_color', 'dark-grey', 'download__button--dark'];
        yield 'center' => ['align', 'center', 'download--center'];
        yield 'right' => ['align', 'right', 'download--right'];
        yield 'left' => ['align', 'left', 'download--left'];
    }

    /**
     * @dataProvider selects
     */
    public function testEverySelectValueMapsToItsClass(string $attribute, string $value, string $class): void
    {
        $context = ['block_id' => 8, 'content' => self::pdf(), 'align' => 'left', 'button_size' => 'regular', 'button_style' => 'solid', 'button_color' => 'primary'];
        $html = $this->render(self::DOWNLOAD, [$attribute => $value] + $context, self::functions());

        self::assertStringContainsString($class, $html);
    }

    public function testAnUnknownSelectValueFallsBackToTheDefaults(): void
    {
        $html = $this->render(self::DOWNLOAD, ['block_id' => 8, 'content' => self::pdf(), 'align' => 'diagonal', 'button_size' => 'huge', 'button_style' => 'neon', 'button_color' => 'pink'], self::functions());

        self::assertStringContainsString('download--left', $html);
        self::assertStringContainsString('btn btn--primary btn--md download__button download__button--primary', $html);
    }

    public function testARelativeUrlStaysInTheTabAndHasNoExternalArrow(): void
    {
        foreach ([self::EXTERNAL, self::EXTERNAL_NO_TITLE, self::OVERLAY] as $template) {
            $html = $this->render($template, self::external(['url' => '/en/contact']), self::functions());

            self::assertStringContainsString('href="/en/contact"', $html, $template);
            self::assertStringNotContainsString('target="_blank"', $html, $template);
            self::assertStringNotContainsString('cta__button-icon', $html, $template);
        }
    }

    public function testAnAbsoluteUrlOpensANewTabWithTheExternalArrow(): void
    {
        foreach ([self::EXTERNAL, self::EXTERNAL_NO_TITLE, self::OVERLAY] as $template) {
            $html = $this->render($template, self::external(['url' => 'HTTPS://example.test/join']), self::functions());

            self::assertStringContainsString('target="_blank" rel="noopener noreferrer"', $html, $template);
            self::assertStringContainsString('cta__button-icon', $html, $template);
        }
    }
}
