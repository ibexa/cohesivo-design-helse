<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Page Builder helpers for the block and layout templates.
 */
final class PageBuilderExtension extends AbstractExtension
{
    /** The properties an editor's block style may set: spacing, colour and text, never layout or positioning. */
    private const array ALLOWED_PROPERTIES = [
        'background-color', 'border-radius', 'color', 'font-weight', 'letter-spacing',
        'margin', 'margin-bottom', 'margin-left', 'margin-right', 'margin-top',
        'max-width', 'min-height', 'opacity',
        'padding', 'padding-bottom', 'padding-left', 'padding-right', 'padding-top',
        'text-align', 'text-transform',
    ];

    private const string SAFE_VALUE = '/^[-#a-zA-Z0-9 .,%()\/]+$/D';
    private const int MAX_VALUE_LENGTH = 120;

    public function getFunctions(): array
    {
        return [
            new TwigFunction('helse_block_style', $this->blockStyle(...)),
        ];
    }

    /**
     * Reduces a block's `block_style` to the declarations that are safe to print in a `style` attribute.
     *
     * Page Builder hands the template the style compiled to CSS (`#block-22 { padding: 2rem }`) while a hand-written
     * value is a bare declaration list, so every rule body is read, or the whole string when there is no rule. This is
     * the Twig port of the headless app's `parseBlockStyle` (BlockView.tsx), so a block looks the same on both
     * front ends: a property outside the allow-list, a value with characters beyond `[-#a-zA-Z0-9 .,%()/]`, a value
     * over 120 characters or one containing `url(` is dropped. The result is escaped by the template's autoescaping.
     */
    public function blockStyle(?string $css): string
    {
        if ($css === null || trim($css) === '') {
            return '';
        }

        $bodies = preg_match_all('/\{([^{}]*)\}/', $css, $matches) > 0 ? $matches[1] : [$css];

        $declarations = [];
        foreach ($bodies as $body) {
            foreach (explode(';', $body) as $declaration) {
                $separator = strpos($declaration, ':');
                if ($separator === false || $separator === 0) {
                    continue;
                }

                $property = strtolower(trim(substr($declaration, 0, $separator)));
                $value = trim(substr($declaration, $separator + 1));

                if (!in_array($property, self::ALLOWED_PROPERTIES, true)
                    || $value === ''
                    || mb_strlen($value) > self::MAX_VALUE_LENGTH
                    || str_contains(strtolower($value), 'url(')
                    || preg_match(self::SAFE_VALUE, $value) !== 1
                ) {
                    continue;
                }

                $declarations[$property] = $value;
            }
        }

        return implode('; ', array_map(static fn (string $property, string $value): string => $property . ': ' . $value, array_keys($declarations), $declarations));
    }
}
