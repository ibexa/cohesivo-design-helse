<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Twig;

use Twig\Error\RuntimeError;

/**
 * The content stubs must be no more lenient than Cohesivo: reading a field the content type does not have throws there
 * (FieldHelper, ibexa_render_field, prototype_image_field_value), so it throws here too, and only ibexa_has_field is a
 * safe probe.
 */
final class FakeContentStubsTest extends TemplateTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function fieldReaders(): iterable
    {
        yield 'ibexa_field_is_empty' => ["{{ ibexa_field_is_empty(content, 'image') ? 'empty' }}"];
        yield 'ibexa_field_value' => ["{{ ibexa_field_value(content, 'image') }}"];
        yield 'ibexa_render_field' => ["{{ ibexa_render_field(content, 'image') }}"];
        yield 'prototype_image_field_value' => ["{{ prototype_image_field_value(content, 'image', 'helse_card').uri }}"];
        yield 'helse_image_value' => ["{{ helse_image_value(content, 'image', 'helse_card').uri }}"];
    }

    /**
     * @dataProvider fieldReaders
     */
    public function testReadingAnUndeclaredFieldThrows(string $source): void
    {
        $content = FakeContent::create('article', ['title' => ['value' => 'x']]);

        try {
            $this->render('probe.html.twig', ['content' => $content], [], ['probe.html.twig' => $source]);
            self::fail('No exception for an undeclared field');
        } catch (RuntimeError $error) {
            self::assertInstanceOf(\InvalidArgumentException::class, $error->getPrevious());
            self::assertStringContainsString("'image'", $error->getPrevious()->getMessage());
        }
    }

    public function testHasFieldIsTheSafeProbe(): void
    {
        $content = FakeContent::create('article', ['title' => ['value' => 'x']]);
        $source = "{{ ibexa_has_field(content, 'image') ? 'yes' : 'no' }}-{{ ibexa_has_field(content, 'title') ? 'yes' : 'no' }}";

        self::assertSame('no-yes', $this->render('probe.html.twig', ['content' => $content], [], ['probe.html.twig' => $source]));
    }

    public function testDeclaredFieldsAreRead(): void
    {
        $content = FakeContent::create('article', ['title' => ['value' => 'Hello', 'html' => '<b>Hello</b>'], 'image' => ['type' => 'ibexa_image']]);
        $source = "{{ ibexa_field_value(content, 'title') }}|{{ ibexa_render_field(content, 'title') }}|{{ ibexa_field_is_empty(content, 'image') ? 'empty' }}|{{ helse_image_value(content, 'image', 'helse_card').uri }}";

        self::assertSame('Hello|<b>Hello</b>|empty|/img/image/helse_card', $this->render('probe.html.twig', ['content' => $content], [], ['probe.html.twig' => $source]));
    }

    public function testOtherObjectsKeepTheLenientStubs(): void
    {
        $source = "{{ ibexa_field_is_empty(content, 'image') ? 'empty' }}|{{ ibexa_render_field(content, 'body') }}";

        self::assertSame('empty|<field:body>', $this->render('probe.html.twig', ['content' => (object)['name' => 'x']], [], ['probe.html.twig' => $source]));
    }
}
