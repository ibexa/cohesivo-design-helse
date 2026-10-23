<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\FakeContent;
use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;
use Pagerfanta\Adapter\ArrayAdapter;
use Pagerfanta\Pagerfanta;

/**
 * The shared content components other than the card: image, tag list, meta row, section heading, empty state and
 * pagination.
 */
final class ContentComponentsTest extends TemplateTestCase
{
    private const DIR = '@ibexadesign/components/';

    public function testImageRendersTheVariationWithItsDimensions(): void
    {
        $content = FakeContent::create('article', ['image' => ['type' => 'ibexa_image', 'value' => (object)['id' => 'x']]]);
        $html = $this->render(self::DIR . 'image.html.twig', ['content' => $content, 'field' => 'image', 'alias' => 'helse_hero', 'class' => 'hero__image']);

        self::assertStringContainsString('<img class="hero__image" src="/img/image/helse_hero" width="800" height="600" alt="alt" loading="lazy" decoding="async">', $html);
    }

    public function testImageLoadingCanBeEager(): void
    {
        $content = FakeContent::create('article', ['image' => ['type' => 'ibexa_image', 'value' => (object)['id' => 'x']]]);
        $html = $this->render(self::DIR . 'image.html.twig', ['content' => $content, 'field' => 'image', 'loading' => 'eager']);

        self::assertStringContainsString('src="/img/image/helse_card"', $html);
        self::assertStringContainsString('loading="eager"', $html);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function missingImages(): iterable
    {
        $content = FakeContent::create('article', [
            'image' => ['type' => 'ibexa_image', 'value' => null],
            'title' => ['value' => 'x'],
        ]);

        yield 'null field' => [['content' => $content, 'field' => null]];
        yield 'empty field' => [['content' => $content, 'field' => 'image']];
        yield 'field not on the type' => [['content' => $content, 'field' => 'photo']];
        yield 'no content' => [['content' => null, 'field' => 'image']];
    }

    /**
     * @dataProvider missingImages
     *
     * @param array<string, mixed> $params
     */
    public function testImageFallsBackToThePlaceholderIcon(array $params): void
    {
        $html = $this->render(self::DIR . 'image.html.twig', $params);

        self::assertStringNotContainsString('<img', $html);
        self::assertStringContainsString('class="icon image-placeholder"', $html);
        self::assertStringContainsString('width="28"', $html);
    }

    public function testImageUriMissingFallsBackToThePlaceholder(): void
    {
        $content = FakeContent::create('article', ['image' => ['type' => 'ibexa_image_asset', 'value' => (object)['destinationContentId' => null], 'empty' => false]]);
        $html = $this->render(
            self::DIR . 'image.html.twig',
            ['content' => $content, 'field' => 'image'],
            ['helse_image_value' => static fn (): object => (object)['uri' => null, 'alternativeText' => null, 'width' => null, 'height' => null]],
        );

        self::assertStringNotContainsString('<img', $html);
        self::assertStringContainsString('image-placeholder', $html);
    }

    public function testImageAssetToUnavailableContentFallsBackToThePlaceholder(): void
    {
        // helse_image_value() returns null when the asset's content is trashed, deleted or not readable.
        $content = FakeContent::create('article', ['image' => ['type' => 'ibexa_image_asset', 'value' => (object)['destinationContentId' => 404]]]);
        $html = $this->render(self::DIR . 'image.html.twig', ['content' => $content, 'field' => 'image'], ['helse_image_value' => static fn (): ?object => null]);

        self::assertStringNotContainsString('<img', $html);
        self::assertStringContainsString('image-placeholder', $html);
    }

    public function testTagListCapsAndCountsTheRest(): void
    {
        $html = $this->render(self::DIR . 'tag_list.html.twig', ['tags' => ['A', 'B', 'C', 'D'], 'max' => 2]);

        self::assertSame(2, substr_count($html, 'class="tag"'));
        self::assertStringContainsString('<span class="tag-list__more">+2</span>', $html);
        self::assertSame(4, substr_count($this->render(self::DIR . 'tag_list.html.twig', ['tags' => ['A', 'B', 'C', 'D']]), 'class="tag"'));
        self::assertSame('', trim($this->render(self::DIR . 'tag_list.html.twig', ['tags' => []])));
    }

    public function testTagLabelsAreEscaped(): void
    {
        $html = $this->render(self::DIR . 'tag_list.html.twig', ['tags' => ['<b>x</b>']]);

        self::assertStringContainsString('&lt;b&gt;x&lt;/b&gt;', $html);
    }

    public function testMetaRowSkipsEmptyItemsAndSeparatesTheRest(): void
    {
        $html = $this->render(self::DIR . 'meta_row.html.twig', ['items' => ['Jane Doe', null, '', '  ', '4 min read'], 'tone' => 'dark']);

        self::assertStringContainsString('class="meta-row meta-row--dark"', $html);
        self::assertSame(2, substr_count($html, 'class="meta-row__item"'));
        self::assertSame(1, substr_count($html, 'class="meta-row__dot"'));
        self::assertSame('', trim($this->render(self::DIR . 'meta_row.html.twig', ['items' => [null, '']])));
    }

    public function testSectionHeading(): void
    {
        $html = $this->render(self::DIR . 'section_heading.html.twig', ['eyebrow' => 'eyebrow.explore', 'heading' => 'heading.inThisSection', 'count' => '9 items']);

        self::assertStringContainsString('<span class="section-heading__eyebrow">eyebrow.explore</span>', $html);
        self::assertStringContainsString('<h2 class="section-heading__title section-heading__title--2">heading.inThisSection</h2>', $html);
        self::assertStringContainsString('<p class="section-heading__count">9 items</p>', $html);

        $bare = $this->render(self::DIR . 'section_heading.html.twig', ['heading' => 'Team', 'level' => 3]);
        self::assertStringContainsString('<h3 class="section-heading__title section-heading__title--3">Team</h3>', $bare);
        self::assertStringNotContainsString('section-heading__eyebrow', $bare);
        self::assertStringNotContainsString('section-heading__count', $bare);
    }

    public function testEmptyStateDefaultsTheHeading(): void
    {
        $html = $this->render(self::DIR . 'empty_state.html.twig', ['body' => 'empty.section']);

        self::assertStringContainsString('<p class="empty-state__heading">listing.emptyHeading</p>', $html);
        self::assertStringContainsString('<p class="empty-state__body">empty.section</p>', $html);
        self::assertStringContainsString('<p class="empty-state__heading">Custom</p>', $this->render(self::DIR . 'empty_state.html.twig', ['heading' => 'Custom', 'body' => 'b']));
    }

    private static function pager(int $page, int $items = 30): Pagerfanta
    {
        $pager = new Pagerfanta(new ArrayAdapter(range(1, $items)));
        $pager->setMaxPerPage(10);
        $pager->setCurrentPage($page);

        return $pager;
    }

    public function testPaginationRendersNothingOnASinglePage(): void
    {
        self::assertSame('', trim($this->render(self::DIR . 'pagination.html.twig', ['pager' => self::pager(1, 8)])));
    }

    public function testPaginationMiddlePageLinksBothWays(): void
    {
        $html = $this->render(self::DIR . 'pagination.html.twig', ['pager' => self::pager(2)]);

        self::assertStringContainsString('<nav class="pagination" aria-label="pagination.label">', $html);
        // Page 1 is the canonical URL, without a page parameter.
        self::assertStringContainsString('<a class="pagination__link" href="/en/listing" rel="prev">', $html);
        self::assertStringContainsString('<a class="pagination__link" href="/en/listing?page=3" rel="next">', $html);
        self::assertStringContainsString('pagination.page', $html);
        self::assertStringContainsString('<span class="pagination__total">pagination.ofTotal</span>', $html);
        self::assertStringNotContainsString('aria-disabled', $html);
    }

    public function testPaginationDisablesTheMissingDirection(): void
    {
        $first = $this->render(self::DIR . 'pagination.html.twig', ['pager' => self::pager(1)]);
        self::assertMatchesRegularExpression('#<span class="pagination__link pagination__link--disabled" aria-disabled="true">.*pagination\.previous#s', $first);
        self::assertStringContainsString('href="/en/listing?page=2" rel="next"', $first);

        $last = $this->render(self::DIR . 'pagination.html.twig', ['pager' => self::pager(3)]);
        self::assertMatchesRegularExpression('#aria-disabled="true">\s*pagination\.next#s', $last);
    }

    public function testPaginationKeepsQueryParametersAndUsesTheGivenPageParameter(): void
    {
        $html = $this->render(self::DIR . 'pagination.html.twig', [
            'pager' => self::pager(2),
            'route_params' => ['search[query]' => 'heart & care'],
            'page_param' => 'search[page]',
        ]);

        self::assertStringContainsString('href="/en/listing?search%5Bquery%5D=heart%20%26%20care"', $html);
        self::assertStringContainsString('href="/en/listing?search%5Bquery%5D=heart%20%26%20care&amp;search%5Bpage%5D=3"', $html);
    }
}
