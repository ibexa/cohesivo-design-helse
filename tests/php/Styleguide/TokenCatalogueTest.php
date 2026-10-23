<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Styleguide;

use Ibexa\DesignHelse\Styleguide\TokenCatalogue;
use PHPUnit\Framework\TestCase;

/**
 * The catalogue lists token names by hand; these tests derive the same names from the SCSS so the two cannot
 * drift: a token added to the SCSS must be documented, and a documented one must still exist.
 */
final class TokenCatalogueTest extends TestCase
{
    private const SCSS = __DIR__ . '/../../../src/bundle/Resources/public/scss/tokens';

    /** Sass map => custom property prefix, for the maps `custom-properties()` turns into `--<prefix><key>`. */
    private const MAPS = [
        '_raw.scss' => [
            'helse-brand' => 'brand-', 'helse-accent' => 'accent-', 'helse-ink' => 'ink-',
            'helse-light' => '', 'helse-dark' => '', 'constant-light' => '', 'constant-dark' => '',
            'radius' => 'radius-', 'helse-shadow' => 'shadow-', 'space' => 'space-',
        ],
    ];

    /** @return list<string> */
    private static function emittedByScss(): array
    {
        $names = [];

        // Literal declarations such as `--foreground: var(--ink-900);` (interpolated names have `#` and do not match).
        foreach (glob(self::SCSS . '/*.scss') ?: [] as $file) {
            preg_match_all('/^\s*(--[a-z0-9-]+)\s*:/m', (string)file_get_contents($file), $m);
            array_push($names, ...$m[1]);
        }

        foreach (self::MAPS as $file => $maps) {
            $source = (string)file_get_contents(self::SCSS . '/' . $file);
            foreach ($maps as $map => $prefix) {
                self::assertSame(1, preg_match('/^\$' . preg_quote($map, '/') . ':\s*\((.*?)^\);/ms', $source, $block), $map);
                // Keys sit at the map's own indentation; nested shadow lists are indented deeper or inline.
                preg_match_all("/^ {4}'?([a-z0-9-]+)'?:/m", $block[1], $keys);
                foreach ($keys[1] as $key) {
                    $names[] = '--' . $prefix . $key;
                }
            }
        }

        // `--text-x--line-height` pairs are written as separate `--leading-x` literals, already matched above.
        $names = array_values(array_unique($names));
        sort($names);

        return $names;
    }

    public function testCatalogueMatchesTheTokensTheScssEmits(): void
    {
        $emitted = self::emittedByScss();
        $documented = TokenCatalogue::allTokens();

        self::assertSame([], array_values(array_diff($emitted, $documented)), 'Emitted by the SCSS but missing from TokenCatalogue');
        self::assertSame([], array_values(array_diff($documented, $emitted)), 'In TokenCatalogue but not emitted by the SCSS');
    }

    public function testCatalogueHasNoDuplicates(): void
    {
        $all = TokenCatalogue::allTokens();

        self::assertSame($all, array_values(array_unique($all)));
    }

    public function testIconsMatchTheIconTemplate(): void
    {
        $source = (string)file_get_contents(__DIR__ . '/../../../src/bundle/Resources/views/themes/helse/components/icon.html.twig');
        self::assertSame(1, preg_match("/\{% set sizes = \{(.*?)\} %\}/", $source, $block));
        preg_match_all("/'([a-z-]+)':\s*\d+/", $block[1], $names);

        self::assertSame($names[1], TokenCatalogue::icons());
    }
}
