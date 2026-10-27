<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;
use Twig\Environment;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;

/**
 * The Site Factory designs put a one-file variant theme in front of the Helse list
 * (`site_factory_design_dark` = [helse_variant_dark] + H). Its `layout/design_variant.html.twig` adds attributes to
 * the pagelayout's `<html>`; plain `helse` ships the same file empty.
 */
final class DesignVariantTest extends TemplateTestCase
{
    private const CHILD = 'child.html.twig';

    private ?string $variantTheme = null;

    protected function configureTwig(Environment $twig): void
    {
        if ($this->variantTheme === null) {
            return;
        }

        $loader = $twig->getLoader();
        self::assertInstanceOf(ChainLoader::class, $loader);
        foreach ($loader->getLoaders() as $inner) {
            if ($inner instanceof FilesystemLoader) {
                $inner->prependPath(
                    dirname(__DIR__, 3) . '/src/bundle/Resources/views/themes/' . $this->variantTheme,
                    'ibexadesign'
                );
            }
        }
    }

    private function htmlTag(?string $variantTheme): string
    {
        $this->variantTheme = $variantTheme;
        $html = $this->render(self::CHILD, [], [], [
            self::CHILD => "{% extends '@ibexadesign/pagelayout.html.twig' %}",
        ]);
        self::assertSame(1, preg_match('#<html\b[^>]*>#', $html, $match));

        return $match[0];
    }

    public function testPlainHelseAddsNoVariantAttributes(): void
    {
        $tag = $this->htmlTag(null);

        self::assertSame('<html lang="en">', $tag);
    }

    public function testDarkVariantMarksTheVariantAndDefaultsToDark(): void
    {
        $tag = $this->htmlTag('helse_variant_dark');

        self::assertSame('<html lang="en" data-helse-variant="dark" data-default-theme="dark">', $tag);
    }

    public function testColorVariantMarksTheVariantOnly(): void
    {
        $tag = $this->htmlTag('helse_variant_color');

        self::assertSame('<html lang="en" data-helse-variant="color">', $tag);
    }

    /**
     * Each variant theme holds exactly the one partial: everything else must come from Helse.
     */
    public function testVariantThemesContainOnlyThePartial(): void
    {
        $base = dirname(__DIR__, 3) . '/src/bundle/Resources/views/themes/';
        foreach (['helse_variant_dark', 'helse_variant_color'] as $theme) {
            $files = [];
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base . $theme, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                $files[] = substr($file->getPathname(), strlen($base . $theme) + 1);
            }

            self::assertSame(['layout/design_variant.html.twig'], $files, $theme);
        }
    }
}
