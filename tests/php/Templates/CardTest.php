<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\FakeContent;
use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;

final class CardTest extends TemplateTestCase
{
    private const CARD = '@ibexadesign/components/card.html.twig';
    private const GRID = '@ibexadesign/components/listing_grid.html.twig';
    private const TAGS = ['Cardiology', 'Prevention', 'Research', 'Nutrition', 'Sleep'];

    private static function article(): FakeContent
    {
        return FakeContent::create('article', [
            'title' => ['value' => 'Cardio care'],
            'image' => ['type' => 'ibexa_image', 'value' => (object)['id' => 'img']],
        ], ['name' => 'Cardio care', 'id' => 57, 'locationId' => 42]);
    }

    /**
     * @param array<string, mixed> $params
     */
    private function card(array $params = []): string
    {
        return $this->render(self::CARD, $params + [
            'href' => '/location/42',
            'title' => 'Cardio care',
            'eyebrow' => 'eyebrow.article',
            'icon' => 'article',
            'image' => ['content' => self::article(), 'field' => 'image'],
            'snippet' => 'Five habits for a healthier heart.',
            'meta' => ['15 January 2026', '4 min read'],
            'tags' => self::TAGS,
        ]);
    }

    public function testDefaultVariantRendersTheCardShell(): void
    {
        $html = $this->card();

        self::assertMatchesRegularExpression('#<article class="card card--accent-brand card--lift"#', $html);
        self::assertStringContainsString('<img class="card__image" src="/img/image/helse_card"', $html);
        self::assertStringContainsString('width="800" height="600" alt="alt"', $html);
        self::assertMatchesRegularExpression('#class="card__eyebrow card__eyebrow--brand".*eyebrow\.article\s*</span>#s', $html);
        self::assertMatchesRegularExpression('#<h3 class="card__title"><a class="card__link" href="/location/42">Cardio care</a></h3>#', $html);
        self::assertStringContainsString('<p class="card__snippet">Five habits for a healthier heart.</p>', $html);
        self::assertSame(3, substr_count($html, 'class="tag"'));
        self::assertStringContainsString('+2', $html);
        self::assertStringContainsString('15 January 2026 · 4 min read', $html);
        // One link for the whole card: the title's, stretched over it by CSS.
        self::assertSame(1, substr_count($html, '<a '));
    }

    public function testRailHasNoSnippetAndAtMostTwoTags(): void
    {
        $html = $this->card(['variant' => 'rail']);

        self::assertStringContainsString('card--rail', $html);
        self::assertStringNotContainsString('card__snippet', $html);
        self::assertSame(2, substr_count($html, 'class="tag"'));
        self::assertStringContainsString('+3', $html);
    }

    public function testWideVariantHasItsModifier(): void
    {
        $html = $this->card(['variant' => 'wide']);

        self::assertStringContainsString('card--wide', $html);
        self::assertStringContainsString('card__snippet', $html);
        self::assertSame(3, substr_count($html, 'class="tag"'));
    }

    public function testWithoutImageOrAvatarTheMediaSlotShowsThePlaceholder(): void
    {
        $html = $this->card(['image' => null]);

        self::assertStringContainsString('class="card__media"', $html);
        self::assertStringContainsString('image-placeholder', $html);
        self::assertStringNotContainsString('<img', $html);
    }

    public function testAnEmptyImageFieldAlsoShowsThePlaceholder(): void
    {
        $content = FakeContent::create('article', ['image' => ['type' => 'ibexa_image', 'value' => null]]);
        $html = $this->card(['image' => ['content' => $content, 'field' => 'image']]);

        self::assertStringContainsString('image-placeholder', $html);
        self::assertStringNotContainsString('<img', $html);
    }

    public function testAvatarReplacesTheMediaSlot(): void
    {
        $person = FakeContent::create('person', ['image' => ['type' => 'ibexa_image_asset', 'value' => (object)['destinationContentId' => 9]]]);
        $html = $this->card(['image' => null, 'avatar' => ['content' => $person, 'field' => 'image'], 'footer_cta' => 'card.viewProfile']);

        self::assertStringContainsString('class="card__avatar card__avatar--brand"', $html);
        self::assertStringContainsString('src="/img/image/helse_thumb"', $html);
        self::assertStringNotContainsString('card__media', $html);
        self::assertMatchesRegularExpression('#class="card-cta[^"]*">card\.viewProfile#', $html);
    }

    public function testAccentEyebrowUsesTheOnTintToken(): void
    {
        $html = $this->card(['accent' => 'accent']);
        self::assertStringContainsString('card__eyebrow--accent', $html);

        $scss = (string)file_get_contents(dirname(__DIR__, 3) . '/src/bundle/Resources/public/scss/components/_card.scss');
        self::assertSame(1, preg_match('/\.card__eyebrow--accent\s*\{([^}]*)\}/', $scss, $rule), 'no .card__eyebrow--accent rule');
        self::assertStringContainsString('var(--accent-on-tint)', $rule[1]);
        self::assertStringNotContainsString('--accent-500', $rule[1]);
    }

    public function testOptionalPartsAreLeftOut(): void
    {
        $html = $this->render(self::CARD, ['title' => 'Bare']);

        self::assertStringContainsString('<h3 class="card__title">Bare</h3>', $html);
        self::assertStringNotContainsString('<a ', $html);
        foreach (['card__eyebrow', 'card__snippet', 'tag-list', 'card__meta', 'card-cta'] as $part) {
            self::assertStringNotContainsString($part, $html, $part);
        }
    }

    public function testHoverLiftCanBeTurnedOff(): void
    {
        self::assertStringNotContainsString('card--lift', $this->card(['hover_lift' => false]));
    }

    public function testListingGridStaggersRevealUpToSixSteps(): void
    {
        $items = array_map(static fn (int $i): string => '<p>item ' . $i . '</p>', range(1, 8));
        $html = $this->render(self::GRID, ['items' => $items]);

        self::assertSame(8, substr_count($html, 'class="listing-grid__item reveal"'));
        self::assertStringContainsString('style="--reveal-delay: 0ms"><p>item 1</p>', $html);
        self::assertStringContainsString('style="--reveal-delay: 120ms"><p>item 3</p>', $html);
        self::assertStringContainsString('style="--reveal-delay: 360ms"><p>item 7</p>', $html);
        self::assertStringContainsString('style="--reveal-delay: 360ms"><p>item 8</p>', $html);
        self::assertStringContainsString('listing-grid--cols-3', $html);
    }

    public function testListingGridWithoutReveal(): void
    {
        $html = $this->render(self::GRID, ['items' => ['<p>a</p>'], 'reveal' => false, 'columns' => 2]);

        self::assertStringNotContainsString('reveal', $html);
        self::assertStringContainsString('listing-grid--cols-2', $html);
        self::assertSame('', trim($this->render(self::GRID, ['items' => []])));
    }

    public function testThePlaceholderImageHasNoHexColoursAndFollowsTheTheme(): void
    {
        $svg = $this->render('@ibexadesign/storefront/component/image_placeholder.svg.twig', ['width' => 400, 'height' => 300]);

        self::assertDoesNotMatchRegularExpression('/#[0-9a-f]{3,8}\b/i', $svg);
        self::assertStringContainsString('currentColor', $svg);
        self::assertStringContainsString('var(--surface-muted', $svg);
        self::assertStringContainsString('var(--ink-400', $svg);
        self::assertStringContainsString('color-scheme: light dark', $svg, 'a standalone image has no page tokens, so it falls back to the system colours of the scheme');
    }
}
