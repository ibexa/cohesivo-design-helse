<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\DesignHelse\Controller\StyleguideController;
use Ibexa\DesignHelse\Styleguide\TokenCatalogue;
use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

final class StyleguideTest extends TemplateTestCase
{
    private const TEMPLATE = '@ibexadesign/styleguide/index.html.twig';

    /** Same variables the controller passes, so the test cannot drift from what production renders. */
    private function render_page(): string
    {
        return $this->render(self::TEMPLATE, [
            'scales' => TokenCatalogue::scales(),
            'semantic' => TokenCatalogue::semantic(),
            'state' => TokenCatalogue::state(),
            'fonts' => TokenCatalogue::fonts(),
            'type_scale' => TokenCatalogue::typeScale(),
            'radii' => TokenCatalogue::radii(),
            'shadows' => TokenCatalogue::shadows(),
            'space' => TokenCatalogue::space(),
            'icons' => TokenCatalogue::icons(),
        ]);
    }

    public function testEveryColourTokenHasASwatch(): void
    {
        $html = $this->render_page();
        $colours = [...TokenCatalogue::semantic(), ...TokenCatalogue::state(), ...array_merge(...array_values(TokenCatalogue::scales()))];

        self::assertNotEmpty($colours);
        foreach ($colours as $name) {
            self::assertStringContainsString(sprintf('data-token="%s" data-kind="color"', $name), $html, $name);
        }
    }

    public function testEveryDocumentedTokenIsOnThePage(): void
    {
        $html = $this->render_page();

        foreach (TokenCatalogue::allTokens() as $name) {
            self::assertStringContainsString('<code>' . $name . '</code>', $this->codeSamples($html), $name);
        }
    }

    public function testEveryIconIsRendered(): void
    {
        $html = $this->render_page();

        foreach (TokenCatalogue::icons() as $name) {
            self::assertStringContainsString(sprintf('data-icon="%s"', $name), $html, $name);
        }
        self::assertSame(count(TokenCatalogue::icons()), preg_match_all('#class="styleguide-icon"#', $html));
        self::assertGreaterThanOrEqual(count(TokenCatalogue::icons()), substr_count($html, 'viewBox="0 0 24 24"'));
    }

    public function testButtonsInEveryVariantAndSize(): void
    {
        $html = $this->render_page();

        foreach (['primary', 'secondary', 'ghost'] as $variant) {
            foreach (['sm', 'md', 'lg'] as $size) {
                self::assertStringContainsString(sprintf('btn btn--%s btn--%s', $variant, $size), $html);
            }
        }
    }

    public function testLogoVariantsAndTones(): void
    {
        $html = $this->render_page();

        self::assertSame(4, preg_match_all('#<figure class="styleguide-logo#', $html));
        self::assertStringContainsString('logo--on-dark', $html);
        self::assertStringContainsString('logo--mark', $html);
    }

    public function testComponentSamples(): void
    {
        $html = $this->render_page();

        self::assertStringContainsString('class="prose"', $html);
        self::assertStringContainsString('<nav class="breadcrumbs"', $html);
        self::assertStringContainsString('class="language-switcher"', $html);
        self::assertStringContainsString('fallback-card', $html);
        self::assertStringContainsString('name="robots" content="noindex, nofollow"', $html);
    }

    public function testCardsSectionShowsEveryVariant(): void
    {
        $html = $this->render_page();

        self::assertSame(1, preg_match('#<section class="styleguide__section" aria-labelledby="sg-cards">(.*?)</section>#s', $html, $section));
        self::assertStringContainsString('id="sg-cards"', $section[1]);
        self::assertGreaterThanOrEqual(3, preg_match_all('#<article class="card[ "]#', $section[1]));
        self::assertMatchesRegularExpression('#<article class="card card--accent-\w+#', $section[1]);
        self::assertStringContainsString('card--wide', $section[1]);
        self::assertStringContainsString('card--rail', $section[1]);
        self::assertStringContainsString('card__avatar', $section[1]);
        self::assertStringContainsString('class="listing-grid', $section[1]);
        self::assertStringContainsString('class="section-heading"', $section[1]);
        self::assertStringContainsString('class="empty-state"', $section[1]);
        self::assertStringContainsString('class="meta-row', $section[1]);
        // The styleguide has no content to show: every card carries the image placeholder, never a photo.
        self::assertStringNotContainsString('<img', $section[1]);
    }

    public function testNoHexColourIsWrittenInTheTemplate(): void
    {
        $source = (string)file_get_contents(dirname(__DIR__, 3) . '/src/bundle/Resources/views/themes/helse/styleguide/index.html.twig');

        self::assertSame(0, preg_match('/#[0-9a-fA-F]{3,8}\b(?![\w-])(?!\s*\})/', preg_replace('/\{#.*?#\}|href="#[\w-]+"|uri: \'#[\w-]+\'|href: \'#[\w-]+\'/s', '', $source)));
    }

    public function testControllerRendersTheStyleguideTemplate(): void
    {
        $twig = new Environment(new ArrayLoader(['@ibexadesign/styleguide/index.html.twig' => '{{ scales|length }}-{{ icons|length }}']));
        $response = (new StyleguideController($twig))();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('3-27', $response->getContent());
    }

    /** Names appear as `<code>` produced from data; other markup around them is irrelevant here. */
    private function codeSamples(string $html): string
    {
        preg_match_all('#<code[^>]*>[^<]*</code>#', $html, $m);

        return implode('', array_map(static fn (string $c): string => preg_replace('#<code[^>]*>#', '<code>', $c), $m[0]));
    }
}
