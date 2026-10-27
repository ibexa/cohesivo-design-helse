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
 * `content_card` in `resolved` mode, the port of headless ResolvedContentCard that the Page Builder blocks use.
 */
final class ResolvedCardTest extends TemplateTestCase
{
    private const CARD = '@ibexadesign/components/content_card.html.twig';

    private static function date(string $iso): array
    {
        return ['type' => 'ibexa_date', 'value' => (object)['date' => new \DateTimeImmutable($iso)]];
    }

    private static function article(array $extra = []): FakeContent
    {
        return FakeContent::create('article', [
            'title' => ['value' => 'Short headline'],
            'intro' => ['type' => 'ibexa_text', 'value' => 'The intro text.'],
        ] + $extra, ['name' => 'The full name of the article', 'locationId' => 42]);
    }

    private function resolved(FakeContent $content, array $context = []): string
    {
        return $this->render(self::CARD, ['content' => $content, 'location' => (object)['id' => 42], 'mode' => 'resolved'] + $context);
    }

    public function testAnArticleShowsItsFullNameTheDateOnlyAndTheExploreCta(): void
    {
        $html = $this->resolved(self::article(['date' => self::date('2026-02-01')]));

        self::assertStringContainsString('>The full name of the article</a>', $html);
        self::assertStringNotContainsString('Short headline', $html);
        self::assertStringContainsString('<div class="card__meta">2026-02-01</div>', $html);
        self::assertStringNotContainsString('card.byPrefix', $html);
        self::assertStringContainsString('card-cta', $html);
        self::assertMatchesRegularExpression('#card-cta">landing\.explore#', $html);
        self::assertStringContainsString('The intro text.', $html);
        self::assertStringContainsString('card--accent-brand', $html);
    }

    public function testTheEyebrowIsTheSectionLabelElseTheHumanisedIdentifier(): void
    {
        $translator = new class() implements \Symfony\Contracts\Translation\TranslatorInterface {
            public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
            {
                return 'sectionEyebrow.job_post' === $id ? 'Job post label' : $id;
            }

            public function getLocale(): string
            {
                return 'en';
            }
        };
        $job = FakeContent::create('job_post', [], ['name' => 'Job', 'locationId' => 1]);
        $odd = FakeContent::create('project_information', [], ['name' => 'Info', 'locationId' => 2]);

        $translated = (new class($translator) extends TemplateTestCase {
            public function __construct(private readonly object $t)
            {
                parent::__construct('x');
            }

            protected function translator(): \Symfony\Contracts\Translation\TranslatorInterface
            {
                return $this->t;
            }

            public function go(string $t, array $c): string
            {
                return $this->render($t, $c);
            }
        });

        self::assertMatchesRegularExpression('#Job post label\s*</span>#', $translated->go(self::CARD, ['content' => $job, 'mode' => 'resolved']));
        self::assertMatchesRegularExpression('#Project information\s*</span>#', $translated->go(self::CARD, ['content' => $odd, 'mode' => 'resolved']));
    }

    public function testAContentTypeWithoutAKnownDateFieldUsesTheFirstDateField(): void
    {
        $content = FakeContent::create('event', ['starts' => self::date('2026-05-06')], ['name' => 'Event', 'locationId' => 9]);

        self::assertStringContainsString('2026-05-06', $this->resolved($content));
    }

    public function testAPersonIsAnAvatarWithTheirNameAndNoContactLine(): void
    {
        $person = FakeContent::create('person', [
            'first_name' => ['value' => 'Theodore'], 'last_name' => ['value' => 'Olson'], 'position' => ['value' => 'Head of Research'],
            'email' => ['value' => 't@helse.test'],
        ], ['name' => 'Olson, Theodore', 'locationId' => 7]);
        $html = $this->resolved($person);

        self::assertStringContainsString('card__avatar', $html);
        self::assertStringContainsString('>Olson, Theodore</a>', $html);
        self::assertStringNotContainsString('Head of Research', $html);
        self::assertStringNotContainsString('t@helse.test', $html);
    }

    public function testAnArticleHasNoAvatar(): void
    {
        self::assertStringNotContainsString('card__avatar', $this->resolved(self::article()));
    }

    public function testAnUnknownTypeDefaultsToTheInkAccent(): void
    {
        $html = $this->resolved(FakeContent::create('widget_thing', [], ['name' => 'W', 'locationId' => 3]));

        self::assertStringContainsString('card--accent-ink', $html);
    }

    public function testAContentWithoutALocationIsUnavailableAndHasNoAnchor(): void
    {
        $content = FakeContent::create('article', [], ['name' => 'Orphan', 'locationId' => null]);
        $html = $this->render(self::CARD, ['content' => $content, 'mode' => 'resolved']);

        self::assertStringContainsString('landing.unavailable', $html);
        self::assertDoesNotMatchRegularExpression('#<a[\s>]#', $html);
        self::assertStringNotContainsString('card-cta', $html);
        self::assertStringContainsString('card--unavailable', $html);
        self::assertStringNotContainsString('card--lift', $html);
    }

    public function testACardWrappedByAnEditorLinkStaysExplorableWithoutItsOwnAnchor(): void
    {
        $html = $this->resolved(self::article(), ['unlinked' => true]);

        self::assertDoesNotMatchRegularExpression('#<a[\s>]#', $html);
        self::assertStringContainsString('landing.explore', $html);
        self::assertStringNotContainsString('landing.unavailable', $html);
    }

    public function testARailCardKeepsTheSmallPillAndTheDateInOneFooterLine(): void
    {
        $html = $this->resolved(self::article(['date' => self::date('2026-02-01')]), ['variant' => 'rail']);

        self::assertStringContainsString('card__footer-line', $html);
        self::assertStringContainsString('card-cta card-cta--sm', $html);
        self::assertStringContainsString('2026-02-01', $html);
    }

    public function testKindModeIsUnchanged(): void
    {
        $html = $this->render(self::CARD, ['content' => FakeContent::create('news', [
            'title' => ['value' => 'Long'], 'short_title' => ['value' => 'Short'],
        ], ['name' => 'Long', 'locationId' => 5]), 'location' => (object)['id' => 5]]);

        self::assertStringContainsString('>Short</a>', $html);
        self::assertStringNotContainsString('card-cta', $html);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function blockCallers(): iterable
    {
        $loc = (object)['id' => 5, 'content' => self::article()];
        $item = ['content' => $loc->content, 'location' => $loc];
        $ids = static fn (mixed $v): array => [$loc];
        yield 'card_grid' => ['@ibexadesign/components/card_grid.html.twig', ['items' => [$item]]];
        yield 'hero rail' => ['@ibexadesign/components/hero_collection.html.twig', ['items' => [$item, $item]]];
        yield 'cards_two_columns' => ['@ibexadesign/blocks/collection/cards_two_columns.html.twig', ['block_id' => 1, 'locationlist' => [['locationId' => 5]]]];
        yield 'schedule' => ['@ibexadesign/blocks/schedule/default.html.twig', ['block_id' => 1, 'items' => [$loc, $loc]]];
        yield 'carousel' => ['@ibexadesign/blocks/carousel/default.html.twig', ['block_id' => 1, 'locations' => [$loc]]];
        yield 'embed block' => ['@ibexadesign/blocks/embed.html.twig', ['block_id' => 1, 'contentId' => 5]];
        yield 'embed card' => ['@ibexadesign/embed/_card.html.twig', ['content' => $loc->content, 'location' => $loc, 'kind' => 'article', 'linkParameters' => null]];
    }

    /**
     * @param array<string, mixed> $context
     *
     * @dataProvider blockCallers
     */
    public function testEveryBlockCallerRendersResolvedCards(string $template, array $context): void
    {
        $loc = (object)['id' => 5, 'content' => self::article()];
        $html = $this->render($template, $context, [
            'helse_locations_from_ids' => static fn (mixed $ids): array => [$loc],
            'helse_content_from_id' => static fn (mixed $id): object => $loc->content,
        ]);

        self::assertStringContainsString('>The full name of the article</a>', $html);
        self::assertStringNotContainsString('Short headline', $html);
        self::assertStringContainsString('landing.explore', $html);
    }
}
