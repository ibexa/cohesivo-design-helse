<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;

final class PageBuilderLayoutsTest extends TemplateTestCase
{
    /** Every non-dashboard layout id of docs/dev/phase-3-inventory.md section 1. */
    private const LAYOUTS = [
        'homepage', 'default', 'default_contained',
        'left_sidebar', 'left_sidebar_contained', 'right_sidebar', 'right_sidebar_contained',
        'split', 'split_contained', 'three_way', 'three_way_contained',
    ];

    /** @var list<array{controller: string, params: array<string, mixed>}> */
    private array $calls = [];

    /**
     * @param list<int> $blockCounts blocks per zone, in order
     *
     * @return list<object>
     */
    private static function zones(array $blockCounts): array
    {
        $zones = [];
        foreach ($blockCounts as $i => $count) {
            $blocks = [];
            for ($b = 0; $b < $count; ++$b) {
                $blocks[] = (object)['id' => 'b' . $i . $b, 'type' => 'richtext' . $b];
            }
            $zones[] = (object)['id' => (string)(20 + $i), 'name' => 'Zone ' . $i, 'blocks' => $blocks];
        }

        return $zones;
    }

    /**
     * @param array<string, mixed> $context
     */
    private function renderLayout(string $layout, array $context): string
    {
        $this->calls = [];

        return $this->render('@ibexadesign/layouts/' . $layout . '.html.twig', $context, [
            'render_esi' => function (array $controller): string {
                $this->calls[] = $controller;

                return '<div class="esi"></div>';
            },
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function pageContext(array $zones, bool $editorial = false): array
    {
        return [
            'zones' => $zones,
            'parameters' => ['location' => (object)['id' => 42], 'editorial_mode' => $editorial],
            'contentInfo' => (object)['id' => 135, 'mainLocationId' => 99],
            'versionInfo' => (object)['versionNo' => 3],
            'field' => (object)['languageCode' => 'eng-GB'],
        ];
    }

    private static function occurrences(string $html, string $needle): int
    {
        return substr_count($html, $needle);
    }

    public function testHomepageLiveSkipsEmptyZonesAndKeepsTheEditorHooks(): void
    {
        $html = $this->renderLayout('homepage', self::pageContext(self::zones([1, 2, 0, 1, 0])));

        self::assertSame(3, self::occurrences($html, 'data-ibexa-zone-id='));
        foreach (['20', '21', '23'] as $id) {
            self::assertStringContainsString('data-ibexa-zone-id="' . $id . '"', $html);
            self::assertStringContainsString('landing-page__zone landing-page__zone--' . $id . '"', $html);
        }
        self::assertStringNotContainsString('data-ibexa-zone-id="22"', $html);
        self::assertStringNotContainsString('landing__zone--empty', $html);
        self::assertMatchesRegularExpression('/class="landing__zone landing__zone--hero [^"]*" data-ibexa-zone-id="20"/', $html);
        self::assertStringContainsString('landing__zone--muted', $html);
        self::assertStringContainsString('class="landing-page__block block_richtext0" data-ibexa-block-id="b00"', $html);
        self::assertStringContainsString('class="landing-page__block block_richtext1" data-ibexa-block-id="b11"', $html);
        // The block's `id="block-…"` belongs to the wrapper inside the fragment.
        self::assertStringNotContainsString(' id="block-', $html);

        self::assertCount(4, $this->calls);
        self::assertSame('Ibexa\\Bundle\\FieldTypePage\\Controller\\BlockController::renderAction', $this->calls[0]['controller']);
        self::assertSame(
            ['locationId' => 42, 'contentId' => 135, 'blockId' => 'b00', 'versionNo' => 3, 'languageCode' => 'eng-GB'],
            $this->calls[0]['params']
        );
    }

    public function testHomepagePresentationsFollowTheHeadlessTable(): void
    {
        $html = $this->renderLayout('homepage', self::pageContext(self::zones([1, 1, 1, 1, 1])));

        preg_match_all('/landing__zone landing__zone--(\S+)/', $html, $m);
        self::assertSame(['hero', 'band', 'full', 'muted', 'full'], $m[1]);
    }

    public function testHomepageInEditorialModeRendersEmptyZonesAsDropTargets(): void
    {
        $html = $this->renderLayout('homepage', self::pageContext(self::zones([1, 2, 0, 1, 0]), true));

        self::assertSame(5, self::occurrences($html, 'data-ibexa-zone-id='));
        self::assertSame(2, self::occurrences($html, 'landing__zone--empty'));
        self::assertMatchesRegularExpression('/landing__zone--empty [^"]*"\s+data-ibexa-zone-id="22"/', $html);
        self::assertMatchesRegularExpression('/landing__zone--empty [^"]*"\s+data-ibexa-zone-id="24"/', $html);
    }

    public function testSplitWithFewerZonesThanTheLayoutRendersWhatExists(): void
    {
        $html = $this->renderLayout('split', self::pageContext(self::zones([1, 1])));

        self::assertSame(2, self::occurrences($html, 'data-ibexa-zone-id='));
        self::assertSame(1, self::occurrences($html, 'landing__columns--split'));
    }

    public function testEveryLayoutRendersAPageWithoutZonesOrContext(): void
    {
        foreach (self::LAYOUTS as $layout) {
            $html = $this->renderLayout($layout, ['zones' => []]);
            self::assertStringNotContainsString('data-ibexa-zone-id', $html, $layout);
            self::assertStringNotContainsString('landing__columns', $html, $layout);
        }
    }

    public function testThreeWayPutsZonesOneToThreeInOneColumnGrid(): void
    {
        $html = $this->renderLayout('three_way', self::pageContext(self::zones([1, 1, 1, 1])));

        self::assertSame(1, self::occurrences($html, 'landing__columns--three'));
        $grid = substr($html, (int)strpos($html, 'landing__columns--three'));
        foreach (['21', '22', '23'] as $i => $id) {
            self::assertStringContainsString('landing__zone--col-' . ($i + 1), $grid);
            self::assertStringContainsString('data-ibexa-zone-id="' . $id . '"', $grid);
        }
        self::assertStringNotContainsString('data-ibexa-zone-id="20"', $grid);
        self::assertMatchesRegularExpression('/landing__zone--full[^>]*data-ibexa-zone-id="20"/', $html);
    }

    public function testEmptyColumnZoneKeepsItsSlotAndAllEmptyColumnsLeaveNoBand(): void
    {
        $html = $this->renderLayout('left_sidebar', self::pageContext(self::zones([1, 0, 1])));
        self::assertStringContainsString('landing__zone--col-2', $html);
        self::assertStringNotContainsString('landing__zone--col-1', $html);

        $html = $this->renderLayout('left_sidebar', self::pageContext(self::zones([1, 0, 0])));
        self::assertStringNotContainsString('landing__columns', $html);
        self::assertStringNotContainsString('landing__band', $html);
    }

    public function testContainedVariantsContainTheHero(): void
    {
        $page = self::pageContext(self::zones([1, 1, 1]));

        self::assertStringContainsString('landing__zone--full', $this->renderLayout('split', $page));
        $contained = $this->renderLayout('split_contained', $page);
        self::assertStringNotContainsString('landing__zone--full', $contained);
        self::assertStringContainsString('landing__zone--band', $contained);
    }

    public function testDefaultWithoutParametersUsesTheMainLocation(): void
    {
        $html = $this->renderLayout('default', [
            'zones' => self::zones([1, 0, 2]),
            'contentInfo' => (object)['id' => 417, 'mainLocationId' => 99],
        ]);

        self::assertSame(2, self::occurrences($html, 'data-ibexa-zone-id='));
        self::assertCount(3, $this->calls);
        self::assertSame(99, $this->calls[0]['params']['locationId']);
        self::assertSame(417, $this->calls[0]['params']['contentId']);
        self::assertNull($this->calls[0]['params']['versionNo']);
        self::assertNull($this->calls[0]['params']['languageCode']);
    }

    public function testEveryInventoryLayoutHasATemplate(): void
    {
        $dir = dirname(__DIR__, 3) . '/src/bundle/Resources/views/themes/helse/layouts/';
        foreach (self::LAYOUTS as $layout) {
            self::assertFileExists($dir . $layout . '.html.twig');
        }

        // The id list above is the inventory's: keep them in step.
        $inventory = (string)file_get_contents(dirname(__DIR__, 3) . '/docs/dev/phase-3-inventory.md');
        foreach (self::LAYOUTS as $layout) {
            self::assertStringContainsString('`' . $layout . '`', $inventory);
        }
    }
}
