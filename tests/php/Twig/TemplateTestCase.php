<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Twig;

use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Translation\IdentityTranslator;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

/**
 * Shared harness for rendering Helse Twig templates without an Ibexa kernel.
 *
 * Loader: namespace `ibexadesign` resolves `views/themes/helse_commerce` first, then `views/themes/helse`,
 * mirroring the design fallback order Ibexa applies at runtime.
 *
 * Translator: IdentityTranslator, so `'some.key'|trans` renders the key itself; assert on keys, not English.
 *
 * Stubs (all HTML-safe, each overridable through `$functions`):
 *  - path/url/ibexa_url/ibexa_path: return the route name, `?` and the sorted params as a query string
 *  - asset: returns its argument; render/controller/encore_entry_*_tags: return ''
 *  - any `prototype_*` function: returns ''
 *  - helse_has_storefront/helse_has_wishlist: false; helse_logo_source: 'svg'; any other `helse_*`: ''
 */
abstract class TemplateTestCase extends TestCase
{
    /**
     * @param array<string, mixed> $context
     * @param array<string, callable> $functions Twig function name => callable, replacing the default stub
     */
    protected function render(string $template, array $context = [], array $functions = []): string
    {
        $base = dirname(__DIR__, 3) . '/src/bundle/Resources/views/themes';
        $loader = new FilesystemLoader();
        $loader->addPath($base . '/helse_commerce', 'ibexadesign');
        $loader->addPath($base . '/helse', 'ibexadesign');

        $twig = new Environment($loader, ['strict_variables' => true, 'cache' => false]);
        $twig->addExtension(new TranslationExtension(new IdentityTranslator()));

        $route = static fn (string $name = '', array $params = []): string => $name . '?' . http_build_query($params);
        $stubs = [
            'path' => $route,
            'url' => $route,
            'ibexa_url' => $route,
            'ibexa_path' => $route,
            'asset' => static fn (string $p = ''): string => $p,
            'render' => static fn (): string => '',
            'controller' => static fn (): string => '',
            'encore_entry_link_tags' => static fn (): string => '',
            'encore_entry_script_tags' => static fn (): string => '',
            'helse_has_storefront' => static fn (): bool => false,
            'helse_has_wishlist' => static fn (): bool => false,
            'helse_logo_source' => static fn (): string => 'svg',
        ];

        foreach ($functions + $stubs as $name => $callable) {
            $twig->addFunction(new TwigFunction($name, $callable, ['is_safe' => ['html']]));
        }

        $twig->registerUndefinedFunctionCallback(
            static fn (string $name): TwigFunction|false => str_starts_with($name, 'prototype_') || str_starts_with($name, 'helse_')
                ? new TwigFunction($name, static fn (): string => '', ['is_safe' => ['html']])
                : false
        );

        return $twig->render($template, $context);
    }
}
