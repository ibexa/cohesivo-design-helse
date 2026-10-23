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
 * Every literal `'key'|trans` in the Helse templates must exist in the English source catalogue, and every
 * translating template must declare the `helse` domain; otherwise visitors see raw keys.
 */
final class TranslationKeysTest extends TestCase
{
    public function testTranslatedKeysExistInEnglishCatalogue(): void
    {
        $resources = dirname(__DIR__, 3) . '/src/bundle/Resources';
        $catalogue = (string)file_get_contents($resources . '/translations/helse.en.xlf');
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($resources . '/views/themes', RecursiveDirectoryIterator::SKIP_DOTS));

        foreach ($files as $file) {
            $source = (string)file_get_contents($file->getPathname());
            if (!preg_match_all("#'([A-Za-z0-9_.]+)'\\|trans\\b#", $source, $m)) {
                continue;
            }
            self::assertStringContainsString("{% trans_default_domain 'helse' %}", $source, $file->getPathname());
            foreach ($m[1] as $key) {
                self::assertStringContainsString('<trans-unit id="' . $key . '"', $catalogue, $key . ' in ' . $file->getFilename());
            }
        }
    }
}
