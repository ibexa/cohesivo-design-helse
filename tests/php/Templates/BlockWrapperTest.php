<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;

final class BlockWrapperTest extends TemplateTestCase
{
    private const CHILD = "{% extends '@ibexadesign/blocks/_block.html.twig' %}{% set block_type = 'double_line_text' %}{% block block_content %}<p>inner</p>{% endblock %}";

    /**
     * @param array<string, mixed> $context
     */
    private function renderChild(array $context): string
    {
        return $this->render('child.html.twig', $context, [], ['child.html.twig' => self::CHILD]);
    }

    public function testWrapsTheContentWithTypeClassIdAndAllowedStyle(): void
    {
        $html = $this->renderChild(['block_id' => 22, 'block_class' => 'my-class', 'block_style' => 'margin-top: 1rem; z-index: 9']);

        self::assertStringContainsString('class="block block--double_line_text my-class"', $html);
        self::assertStringContainsString('id="block-22"', $html);
        self::assertStringContainsString('style="margin-top: 1rem"', $html);
        self::assertStringNotContainsString('z-index', $html);
        self::assertStringContainsString('<p>inner</p>', $html);
    }

    public function testNoStyleAttributeWhenTheStyleIsEmptyOrRejected(): void
    {
        foreach (['', null, 'position: fixed', '</style><script>alert(1)</script>'] as $style) {
            $html = $this->renderChild(['block_id' => 22, 'block_class' => '', 'block_style' => $style]);

            self::assertStringNotContainsString('style=', $html, var_export($style, true));
            self::assertStringContainsString('class="block block--double_line_text"', $html);
        }
    }

    public function testRendersWithoutAnyBlockVariable(): void
    {
        $html = $this->renderChild([]);

        self::assertStringContainsString('class="block block--double_line_text"', $html);
        self::assertStringNotContainsString('style=', $html);
    }

    public function testEscapesHostileClassAndStyle(): void
    {
        $html = $this->renderChild(['block_id' => 1, 'block_class' => '"><script>alert(1)</script>', 'block_style' => 'color: red']);

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('style="color: red"', $html);
    }
}
