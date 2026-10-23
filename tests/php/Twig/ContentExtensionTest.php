<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Twig;

use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\Content\Field;
use Ibexa\DesignHelse\Twig\ContentExtension;
use PHPUnit\Framework\TestCase;
use Twig\TwigFunction;

final class ContentExtensionTest extends TestCase
{
    private function seoRenderer(): object
    {
        return new class() {
            public function renderSeoFields(Content $content): string
            {
                return '<meta name="x">';
            }
        };
    }

    private function content(array $fields = []): Content
    {
        $content = $this->createStub(Content::class);
        $content->method('getField')->willReturnCallback(
            static fn (string $identifier): ?Field => isset($fields[$identifier]) ? new Field(['fieldDefIdentifier' => $identifier, 'value' => $fields[$identifier]]) : null
        );

        return $content;
    }

    /**
     * @return array<string, callable>
     */
    private function functions(ContentExtension $extension): array
    {
        $functions = [];
        foreach ($extension->getFunctions() as $function) {
            self::assertInstanceOf(TwigFunction::class, $function);
            $functions[$function->getName()] = $function->getCallable();
        }

        return $functions;
    }

    public function testSeoMetaIsEmptyWithSeoDisabled(): void
    {
        $functions = $this->functions(new ContentExtension(false, $this->seoRenderer()));

        self::assertSame('', $functions['helse_seo_meta']($this->content()));
    }

    public function testSeoMetaIsEmptyWithoutRendererService(): void
    {
        $functions = $this->functions(new ContentExtension(true, null));

        self::assertSame('', $functions['helse_seo_meta']($this->content()));
    }

    public function testSeoMetaIsEmptyWithoutContent(): void
    {
        $functions = $this->functions(new ContentExtension(true, $this->seoRenderer()));

        self::assertSame('', $functions['helse_seo_meta'](null));
    }

    public function testSeoMetaDelegatesToTheRenderer(): void
    {
        $functions = $this->functions(new ContentExtension(true, $this->seoRenderer()));

        self::assertSame('<meta name="x">', $functions['helse_seo_meta']($this->content()));
    }

    public function testSeoMetaDropsTheRenderersTitleTag(): void
    {
        $renderer = new class() {
            public function renderSeoFields(Content $content): string
            {
                return "<title></title>\n<meta name=\"x\">";
            }
        };
        $functions = $this->functions(new ContentExtension(true, $renderer));

        self::assertSame('<meta name="x">', $functions['helse_seo_meta']($this->content()));
    }

    public function testSeoMetaIsHtmlSafe(): void
    {
        foreach ((new ContentExtension(true, null))->getFunctions() as $function) {
            if ($function->getName() === 'helse_seo_meta') {
                self::assertSame(['html'], $function->getSafe(new \Twig\Node\Node()));
            }
        }
    }

    public function testMetaDescriptionTakesTheFirstNonEmptyField(): void
    {
        $functions = $this->functions(new ContentExtension(false, null));
        $content = $this->content([
            'seo_description' => new \Ibexa\Core\FieldType\TextLine\Value('   '),
            'intro' => new \Ibexa\Core\FieldType\TextLine\Value("  Intro <b>text</b>\n here "),
        ]);

        self::assertSame('Intro text here', $functions['helse_meta_description']($content));
    }

    public function testMetaDescriptionIsEmptyWhenNothingMatchesOrContentIsNull(): void
    {
        $functions = $this->functions(new ContentExtension(false, null));

        self::assertSame('', $functions['helse_meta_description']($this->content()));
        self::assertSame('', $functions['helse_meta_description'](null));
    }
}
