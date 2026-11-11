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
 * The views every content type without its own template ends up in: full/default and full/qualifio_campaign.
 */
final class DefaultViewsTest extends TemplateTestCase
{
    private function view(string $template, FakeContent $content, array $functions = []): string
    {
        return $this->render('@ibexadesign/full/' . $template . '.html.twig', ['content' => $content, 'location' => (object)['id' => 42]], $functions);
    }

    public function testRendersTheFilledFieldsButNotTheSeoField(): void
    {
        $html = $this->view('default', FakeContent::create('video', [
            'name' => ['value' => 'Heart talk'],
            'file' => ['type' => 'ibexa_binaryfile', 'value' => (object)['fileName' => 'talk.mp4'], 'html' => '<a>talk.mp4</a>'],
            'body_text' => ['type' => 'ibexa_richtext', 'value' => (object)['xml' => 'x'], 'html' => '<p>Watch.</p>'],
            'seo' => ['type' => 'ibexa_seo', 'value' => (object)['title' => 'x']],
        ], ['name' => 'Heart talk', 'typeName' => 'Video']));

        self::assertMatchesRegularExpression('#<h1 class="generic-view__title">Heart talk</h1>#', $html);
        self::assertMatchesRegularExpression('#class="tag__dot"[^>]*></span>Video</span>#', $html, 'the content type name, translated by Cohesivo');
        self::assertStringContainsString('<a>talk.mp4</a>', $html);
        self::assertStringContainsString('<p>Watch.</p>', $html);
        self::assertStringContainsString('<h2 class="sr-only">File</h2>', $html);
        self::assertStringContainsString('<h2 class="sr-only">Body text</h2>', $html);
        self::assertStringNotContainsString('seo', strtolower($html), 'no SEO field and no identifier (type) debug label');
        self::assertStringNotContainsString('ibexa_', $html);
    }

    public function testFieldsKeepDefinitionOrder(): void
    {
        $html = $this->view('default', FakeContent::create('chart', [
            'name' => ['value' => 'Q3'],
            'zeta' => ['value' => 'z', 'html' => 'ZZZ'],
            'alpha' => ['value' => 'a', 'html' => 'AAA'],
        ], ['name' => 'Q3']));

        self::assertLessThan(strpos($html, 'AAA'), strpos($html, 'ZZZ'));
    }

    public function testTheFirstImageIsTheHeroAndIsNotRepeated(): void
    {
        $html = $this->view('default', FakeContent::create('image', [
            'name' => ['value' => 'Scan'],
            'image' => ['type' => 'ibexa_image', 'value' => (object)['id' => 1], 'html' => '<img-field>'],
            'caption' => ['value' => 'c', 'html' => 'A caption'],
        ], ['name' => 'Scan']));

        self::assertStringContainsString('<figure class="generic-view__figure">', $html);
        self::assertStringContainsString('src="/img/image/helse_hero"', $html);
        self::assertStringNotContainsString('<img-field>', $html);
        self::assertStringContainsString('A caption', $html);
    }

    public function testAnUnavailableImageLeavesNoFigureAndNoField(): void
    {
        $html = $this->view('default', FakeContent::create('image', [
            'name' => ['value' => ''],
            'image' => ['type' => 'ibexa_image_asset', 'value' => (object)['id' => 1], 'html' => '<img-field>'],
        ], ['name' => 'Scan']), ['helse_image_value' => static fn (): ?object => null]);

        self::assertStringNotContainsString('<figure', $html);
        self::assertStringNotContainsString('<img-field>', $html);
        self::assertStringNotContainsString('generic-view__field', $html);
    }

    /**
     * The page content only: the pagelayout around it has headings of its own (the search overlay's dialog title).
     */
    private static function main(string $html): string
    {
        $start = strpos($html, '<main');
        $end = strpos($html, '</main>');
        self::assertNotFalse($start);
        self::assertNotFalse($end);

        return substr($html, $start, $end - $start);
    }

    public function testAFieldThatRendersNothingLeavesNoWrapper(): void
    {
        $html = $this->view('default', FakeContent::create('pdf', [
            'name' => ['value' => ''],
            'related' => ['type' => 'ibexa_object_relation_list', 'value' => [1], 'empty' => false, 'html' => "  \n "],
        ], ['name' => 'Report']));

        self::assertStringNotContainsString('generic-view__field', $html);
        self::assertStringNotContainsString('<h2', self::main($html));
    }

    public function testOnlyANameRendersTheHeadingAndNoFieldList(): void
    {
        $html = $this->view('default', FakeContent::create('tag', [
            'name' => ['value' => ''],
        ], ['name' => 'Cardiology']));

        self::assertStringContainsString('Cardiology</h1>', $html);
        self::assertStringNotContainsString('generic-view__field', $html);
        self::assertStringNotContainsString('<h2', self::main($html));
        self::assertStringNotContainsString('<figure', $html);
        self::assertStringContainsString('<main', $html, 'rendered inside the pagelayout');
    }

    public function testQualifioCampaignShowsTheNameAndTheFrame(): void
    {
        $html = $this->view('qualifio_campaign', FakeContent::create('qualifio_campaign', [
            'name' => ['value' => 'Quiz'],
            'url' => ['type' => 'ibexa_url', 'value' => (object)['link' => 'https://helse.qualifio.com/c/9']],
        ], ['name' => 'Quiz']));

        self::assertStringContainsString('Quiz</h1>', $html);
        self::assertStringContainsString('<iframe class="rt-frame__iframe" src="https://helse.qualifio.com/c/9"', $html);
        self::assertStringContainsString('title="richtext.campaignTitle"', $html);
    }

    public function testQualifioCampaignWithoutAUsableUrlShowsThePlaceholder(): void
    {
        foreach ([[], ['link' => 'javascript:alert(1)']] as $link) {
            $fields = ['name' => ['value' => 'Quiz']] + ($link === [] ? [] : ['url' => ['type' => 'ibexa_url', 'value' => (object)$link]]);
            $html = $this->view('qualifio_campaign', FakeContent::create('qualifio_campaign', $fields, ['name' => 'Quiz']));

            self::assertStringNotContainsString('<iframe', $html);
            self::assertStringContainsString('richtext.campaignUnavailable', $html);
        }
    }
}
