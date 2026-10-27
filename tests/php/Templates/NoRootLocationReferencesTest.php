<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Core's `ibexa.rootLocation` loads the site root as the current user and throws when that user may not read it, which
 * made every Helse page answer 500 for a storefront customer. The themes read `helse_root_location()` (null-safe,
 * loaded with sudo) instead, and this keeps the global from coming back.
 */
final class NoRootLocationReferencesTest extends TestCase
{
    private const string NEEDLE = '#\bibexa\s*(\.\s*rootLocation\b|\[\s*[\'"]rootLocation[\'"]\s*\])#';

    public function testNoThemeTemplateReadsTheRootLocationGlobal(): void
    {
        $dir = dirname(__DIR__, 3) . '/src/bundle/Resources/views/themes';
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS));

        $checked = 0;
        $offenders = [];
        foreach ($files as $file) {
            if (!str_ends_with($file->getFilename(), '.twig')) {
                continue;
            }
            ++$checked;
            if (self::readsRootLocation((string)file_get_contents($file->getPathname()))) {
                $offenders[] = substr($file->getPathname(), strlen($dir) + 1);
            }
        }

        self::assertGreaterThan(0, $checked);
        self::assertSame([], $offenders, 'use helse_root_location() or the home_href() macro instead of ibexa.rootLocation');
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function sources(): iterable
    {
        yield 'property' => ['{{ ibexa_path(ibexa.rootLocation) }}', true];
        yield 'nested property' => ['{% set info = ibexa.rootLocation.contentInfo ?? null %}', true];
        yield 'subscript' => ["{{ ibexa['rootLocation'].id }}", true];
        yield 'comment' => ['{# ibexa.rootLocation #}', true];
        yield 'helper' => ['{{ helse_root_location().id ?? null }}', false];
        yield 'other global' => ['{{ ibexa.configResolver.getParameter("x") }}', false];
    }

    /**
     * @dataProvider sources
     */
    public function testChecker(string $source, bool $expected): void
    {
        self::assertSame($expected, self::readsRootLocation($source));
    }

    private static function readsRootLocation(string $source): bool
    {
        return 1 === preg_match(self::NEEDLE, $source);
    }
}
