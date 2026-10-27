<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;

final class FallbackTemplatesTest extends TemplateTestCase
{
    private static function field(string $identifier, string $type): object
    {
        return (object)['fieldDefIdentifier' => $identifier, 'fieldTypeIdentifier' => $type];
    }

    /**
     * @return array<string, mixed>
     */
    private static function context(): array
    {
        return [
            'content' => (object)[
                'id' => 57,
                'name' => 'Cardio Care',
                'contentType' => (object)['identifier' => 'article'],
                'fieldsByLanguage' => [
                    self::field('title', 'ibexa_string'),
                    self::field('body', 'ibexa_richtext'),
                    self::field('image', 'ibexa_image'),
                    self::field('seo', 'ibexa_seo'),
                    self::field('related', 'ibexa_object_relation_list'),
                ],
            ],
            'location' => (object)['id' => 42],
        ];
    }

    /**
     * @return array<string, callable>
     */
    private static function functions(string $image = ''): array
    {
        return [
            'ibexa_render_field' => static fn (object $content, string $identifier, array $params = []): string => '<p data-field="' . $identifier . '"></p>',
            'ibexa_field_is_empty' => static fn (): bool => false,
            'prototype_content_field_identifier_first_filled_image_or_asset' => static fn (): ?string => $image !== '' ? $image : null,
        ];
    }

    public function testFullRendersTheNameAsH1InsideThePagelayout(): void
    {
        $html = $this->render('@ibexadesign/_fallback/full.html.twig', self::context(), self::functions());

        self::assertStringStartsWith('<!doctype html>', ltrim($html));
        self::assertMatchesRegularExpression('#<main[^>]*>.*class="fallback[^"]*".*<h1[^>]*>\s*Cardio Care\s*</h1>.*</main>#s', $html);
        self::assertStringContainsString('class="footer', $html);
    }

    public function testFullRendersTextFieldsAndSkipsOthers(): void
    {
        $html = $this->render('@ibexadesign/_fallback/full.html.twig', self::context(), self::functions('image'));

        self::assertStringContainsString('data-field="body"', $html);
        self::assertStringContainsString('data-field="image"', $html);
        self::assertStringNotContainsString('data-field="seo"', $html);
        self::assertStringNotContainsString('data-field="related"', $html);
        // The name is already the h1; a text line repeating it would duplicate the heading.
        self::assertStringNotContainsString('data-field="title"', $html);
    }

    public function testFullWithoutLayoutUsesTheViewBaseLayout(): void
    {
        $html = $this->render(
            '@ibexadesign/_fallback/full.html.twig',
            self::context() + ['no_layout' => true, 'view_base_layout' => 'viewbase.html.twig'],
            self::functions(),
            ['viewbase.html.twig' => '{% block content %}{% endblock %}']
        );

        self::assertStringNotContainsString('<!doctype html>', $html);
        self::assertStringContainsString('Cardio Care', $html);
    }

    public function testFullRendersLandingPageFieldWithoutDuplicateHeading(): void
    {
        $context = self::context();
        $context['content']->fieldsByLanguage = [self::field('page', 'ibexa_landing_page')];

        $html = $this->render('@ibexadesign/_fallback/full.html.twig', $context, self::functions());

        self::assertStringContainsString('data-field="page"', $html);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function itemTemplates(): iterable
    {
        yield 'line' => ['line'];
        yield 'card' => ['card'];
        yield 'embed' => ['embed'];
    }

    /**
     * @dataProvider itemTemplates
     */
    public function testItemTemplatesLinkTheName(string $template): void
    {
        $html = $this->render('@ibexadesign/_fallback/' . $template . '.html.twig', self::context(), self::functions('image'));

        self::assertStringContainsString('fallback', $html);
        self::assertMatchesRegularExpression('#<a[^>]+href="/location/42"[^>]*>.*Cardio Care#s', $html);
        self::assertStringNotContainsString('<!doctype html>', $html);
    }

    public function testItemTemplatesTolerateMissingContext(): void
    {
        foreach (['line', 'card', 'embed', 'block', 'any'] as $template) {
            $html = $this->render('@ibexadesign/_fallback/' . $template . '.html.twig', [], self::functions());
            self::assertStringContainsString('fallback', $html, $template);
        }
    }

    public function testPageRendersTheNoteInsideThePagelayout(): void
    {
        // Rendered with no context at all, as prototype-base's ExceptionSubscriber renders exceptions/404.
        $html = $this->render('@ibexadesign/_fallback/page.html.twig');

        self::assertStringStartsWith('<!doctype html>', ltrim($html));
        self::assertMatchesRegularExpression('#<main[^>]*>.*<h1[^>]*>\s*fallback.page.title\s*</h1>.*fallback.any.*</main>#s', $html);
        self::assertStringContainsString('data-fallback-template="@ibexadesign/_fallback/page.html.twig"', $html);
        self::assertStringContainsString('class="footer', $html);
    }

    public function testPageContentCanBeReplacedByAChildTemplate(): void
    {
        // A real template extending a missing `security_pagelayout` (mapped to this fallback) keeps its own content.
        $html = $this->render('child.html.twig', [], [], [
            'child.html.twig' => "{% extends '@ibexadesign/_fallback/page.html.twig' %}{% block content %}<form>LOGIN</form>{% endblock %}",
        ]);

        self::assertStringContainsString('<form>LOGIN</form>', $html);
        self::assertStringNotContainsString('fallback.page.title', $html);
    }

    public function testRichtextPassesTheRenderedTextThrough(): void
    {
        $html = $this->render('@ibexadesign/_fallback/richtext.html.twig', ['content' => '<p>Dose <b>daily</b></p>', 'params' => []]);
        self::assertStringContainsString('<p>Dose <b>daily</b></p>', $html);

        self::assertSame('', trim($this->render('@ibexadesign/_fallback/richtext.html.twig', ['content' => null])));
    }

    /**
     * Ruling R10: the `block` and `any` fallbacks are a note for editors; a visitor sees nothing where a block is missing.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function editorialNotes(): iterable
    {
        yield 'block' => ['block', 'fallback.block.unsupported'];
        yield 'any' => ['any', 'fallback.any'];
    }

    /**
     * @dataProvider editorialNotes
     */
    public function testTheNoteIsHiddenFromVisitors(string $template, string $label): void
    {
        $html = $this->render('@ibexadesign/_fallback/' . $template . '.html.twig', ['block_name' => 'Hero teaser'], ['helse_is_editorial' => static fn (): bool => false]);

        self::assertSame('', trim($html));
    }

    /**
     * @dataProvider editorialNotes
     */
    public function testTheNoteShowsInAnEditorialContext(string $template, string $label): void
    {
        $html = $this->render('@ibexadesign/_fallback/' . $template . '.html.twig', ['block_name' => 'Hero teaser'], ['helse_is_editorial' => static fn (): bool => true]);

        self::assertStringContainsString($label, $html);
    }

    public function testBlockShowsTheBlockName(): void
    {
        $html = $this->render('@ibexadesign/_fallback/block.html.twig', ['block_name' => 'Hero teaser', 'block_class' => 'is-wide'], self::functions());

        self::assertStringContainsString('Hero teaser', $html);
        self::assertStringContainsString('fallback.block.unsupported', $html);
    }

    public function testLayoutFallbackRendersWithoutOptionalContext(): void
    {
        $calls = [];
        $html = $this->render(
            '@ibexadesign/_fallback/layout.html.twig',
            ['zones' => [(object)['id' => 'z1', 'blocks' => [(object)['id' => 'b1']]]]],
            self::functions() + [
                'render_esi' => static function (array $controller) use (&$calls): string {
                    $calls[] = $controller;

                    return '';
                },
            ]
        );

        self::assertStringContainsString('data-ibexa-block-id="b1"', $html);
        // The block loop runs, so every optional `|default` expression is evaluated under strict_variables.
        self::assertCount(1, $calls);
        self::assertSame(
            ['locationId' => null, 'contentId' => null, 'blockId' => 'b1', 'versionNo' => null, 'languageCode' => null],
            $calls[0]['params']
        );
    }

    public function testLayoutRendersEveryZoneWithItsBlocks(): void
    {
        $calls = [];
        $html = $this->render(
            '@ibexadesign/_fallback/layout.html.twig',
            [
                'zones' => [
                    (object)['id' => 'z1', 'blocks' => [(object)['id' => 'b1'], (object)['id' => 'b2']]],
                    (object)['id' => 'z2', 'blocks' => []],
                    (object)['id' => 'z3', 'blocks' => [(object)['id' => 'b3']]],
                ],
                'parameters' => ['location' => null],
                'contentInfo' => (object)['id' => 57, 'mainLocationId' => 42],
                'versionInfo' => (object)['versionNo' => 3],
                'field' => (object)['languageCode' => 'eng-GB'],
            ],
            self::functions() + [
                'render_esi' => static function (array $controller) use (&$calls): string {
                    $calls[] = $controller;

                    return '<div class="esi-' . $controller['params']['blockId'] . '"></div>';
                },
            ]
        );

        foreach (['z1', 'z2', 'z3'] as $zone) {
            self::assertStringContainsString('data-ibexa-zone-id="' . $zone . '"', $html);
        }
        self::assertCount(3, $calls);
        self::assertSame('Ibexa\\Bundle\\FieldTypePage\\Controller\\BlockController::renderAction', $calls[0]['controller']);
        self::assertSame(
            ['locationId' => 42, 'contentId' => 57, 'blockId' => 'b1', 'versionNo' => 3, 'languageCode' => 'eng-GB'],
            $calls[0]['params']
        );
        self::assertStringContainsString('data-ibexa-block-id="b3"', $html);
    }
}
