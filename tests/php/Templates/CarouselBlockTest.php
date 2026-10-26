<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\FakeContent;
use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;

final class CarouselBlockTest extends TemplateTestCase
{
    private const CAROUSEL = '@ibexadesign/blocks/carousel/default.html.twig';

    /** A location as the carousel subscriber hands it over (`locations`). */
    private static function location(int $id, array $flags = []): object
    {
        return (object)($flags + [
            'id' => $id,
            'hidden' => false,
            'invisible' => false,
            'content' => FakeContent::create(
                'article',
                ['title' => ['value' => 'Title ' . $id], 'intro' => ['type' => 'ibexa_text', 'value' => 'Intro ' . $id]],
                ['id' => $id * 10, 'name' => 'Title ' . $id, 'locationId' => $id, 'typeName' => 'Article'],
            ),
        ]);
    }

    /** @return array<string, callable> */
    private static function functions(array &$tags = []): array
    {
        return [
            'ibexa_http_cache_tag_relation_location_ids' => static function (mixed $ids) use (&$tags): string {
                $tags[] = $ids;

                return '';
            },
        ];
    }

    private function carousel(array $context, array &$tags = []): string
    {
        return $this->render(self::CAROUSEL, ['block_id' => 8] + $context, self::functions($tags));
    }

    public function testThreeLocationsRenderThreeSlidesInAnAccessibleCarousel(): void
    {
        $tags = [];
        $html = $this->carousel(['locations' => [self::location(1), self::location(2), self::location(3)]], $tags);

        self::assertStringContainsString('block--carousel', $html);
        self::assertSame(1, preg_match('#<section[^>]* data-helse="carousel"[^>]* aria-roledescription="carousel"#', $html));
        self::assertSame(3, substr_count($html, 'aria-roledescription="slide"'));
        self::assertSame(3, substr_count($html, 'role="group"'));
        self::assertSame(3, substr_count($html, 'card--wide'));
        self::assertStringContainsString('Title 3', $html);
        self::assertSame([[1, 2, 3]], $tags);
    }

    public function testControlsAndDotsShipHiddenForTheScriptToReveal(): void
    {
        $html = $this->carousel(['locations' => [self::location(1), self::location(2), self::location(3)]]);

        self::assertSame(1, preg_match('#<div[^>]* data-carousel-controls[^>]* hidden#', $html));
        self::assertStringContainsString('data-carousel-prev', $html);
        self::assertStringContainsString('data-carousel-next', $html);
        self::assertSame(3, substr_count($html, 'data-carousel-dot'));
        self::assertStringContainsString('data-autoplay="false"', $html);
        self::assertStringNotContainsString('data-carousel-pause', $html);
    }

    public function testShowControlsFalseDropsTheArrowsAndNoControlsMeansNoButtons(): void
    {
        $locations = [self::location(1), self::location(2)];
        foreach ([false, 'false', '0', ''] as $off) {
            $html = $this->carousel(['locations' => $locations, 'show_controls' => $off]);

            self::assertStringNotContainsString('data-carousel-prev', $html, var_export($off, true));
            self::assertStringNotContainsString('data-carousel-next', $html);
            self::assertStringContainsString('data-carousel-dot', $html);

            $html = $this->carousel(['locations' => $locations, 'show_controls' => $off, 'show_indicators' => $off]);

            self::assertStringNotContainsString('<button', $html, var_export($off, true));
            self::assertStringNotContainsString('data-carousel-controls', $html);
        }
        // Select values arrive as strings or booleans; anything not "off" keeps the default of showing them.
        foreach ([true, 'true', '1', null] as $on) {
            self::assertStringContainsString('data-carousel-prev', $this->carousel(['locations' => $locations, 'show_controls' => $on]), var_export($on, true));
        }
    }

    public function testAutoplayAddsThePauseButtonAndTheInterval(): void
    {
        $locations = [self::location(1), self::location(2)];
        foreach ([true, 'true', '1'] as $on) {
            $html = $this->carousel(['locations' => $locations, 'autoplay' => $on, 'autoplay_interval' => '2500']);

            self::assertStringContainsString('data-autoplay="true"', $html, var_export($on, true));
            self::assertStringContainsString('data-interval="2500"', $html);
            self::assertSame(1, preg_match('#<button[^>]* data-carousel-pause[^>]* aria-pressed="false"#', $html));
        }
        foreach ([null, '', 'abc', '0', 12] as $bad) {
            self::assertStringContainsString('data-interval="4000"', $this->carousel(['locations' => $locations, 'autoplay' => true, 'autoplay_interval' => $bad]), var_export($bad, true));
        }
    }

    public function testHiddenAndInvisibleLocationsAreLeftOut(): void
    {
        $tags = [];
        $html = $this->carousel(['locations' => [self::location(1), self::location(2, ['hidden' => true]), self::location(3, ['invisible' => true]), self::location(4)]], $tags);

        self::assertSame(2, substr_count($html, 'aria-roledescription="slide"'));
        self::assertStringNotContainsString('Title 2', $html);
        self::assertStringNotContainsString('Title 3', $html);
        self::assertSame(2, substr_count($html, 'data-carousel-dot'));
        self::assertSame([[1, 4]], $tags);
    }

    public function testNoVisibleLocationsRenderTheWrapperOnly(): void
    {
        foreach ([[], null, [self::location(1, ['hidden' => true])]] as $i => $locations) {
            $html = $this->carousel(['locations' => $locations, 'autoplay' => true]);

            self::assertStringContainsString('block--carousel', $html);
            self::assertStringNotContainsString('<section', $html, (string)$i);
            self::assertStringNotContainsString('<button', $html);
        }
    }

    public function testASingleSlideHasNothingToNavigate(): void
    {
        $html = $this->carousel(['locations' => [self::location(1)], 'autoplay' => true]);

        self::assertSame(1, substr_count($html, 'aria-roledescription="slide"'));
        self::assertStringNotContainsString('<button', $html);
    }
}
