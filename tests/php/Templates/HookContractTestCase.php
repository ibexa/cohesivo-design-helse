<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use PHPUnit\Framework\TestCase;

/**
 * The hook contract of stock templates Helse rewrites: stock JavaScript boots from the stock markup's hook classes,
 * `data-*` attributes and element ids, and a fixture (generated from the stock templates by a tool in `tests/tools/`)
 * lists them per template. Every rewrite Helse ships must keep all of them; the fixture templates Helse does not ship
 * yet are listed in the test's PENDING.
 *
 * A rewrite's text is its own source plus every `@ibexadesign/…` template Helse ships that it includes, embeds or imports
 * (recursively): a hook may sit in a shared Helse partial. `extends` is followed only to another fixture template (a
 * rewrite extending its own stock parent's Helse copy, `product_availability` → `product_status`), and the page chrome
 * (CHROME) is never followed: the pagelayout, the storefront layout bridge and `layout/*` would otherwise satisfy any
 * page's hooks with the global header, mini cart and notification container; a subclass adds its own layouts
 * (extraChrome). Twig comments are stripped, and a hook matches as a whole token only (`ibexa-crt-maincart` is not found in `ibexa-crt-maincart__items-container`).
 */
abstract class HookContractTestCase extends TestCase
{
    private const string THEMES = __DIR__ . '/../../../src/bundle/Resources/views/themes';
    private const array HELSE_THEMES = ['helse_commerce', 'helse'];

    /** The fixture file. */
    abstract protected static function fixtureFile(): string;

    /**
     * Fixture templates Helse does not ship yet.
     *
     * @return list<string>
     */
    abstract protected static function pending(): array;

    /** Twig tags whose `@ibexadesign/…` names are part of the rendered template: [1] tag, [2] its body, [3] include() name. */
    private const string REFERENCE_TAG = '/\{%-?\s*(extends|include|embed|import|from)\b(.*?)-?%\}|\binclude\(\s*([\'"]@ibexadesign\/[^\'"]+[\'"])/s';

    /** Page chrome the walk never enters: names, and prefixes ending in `/`. */
    private const array CHROME = ['pagelayout.html.twig', 'storefront/layout.html.twig', 'layout/'];

    /**
     * More chrome a subclass's walk never enters (its own layouts).
     *
     * @return list<string>
     */
    protected static function extraChrome(): array
    {
        return [];
    }

    /**
     * @return array<string, array{classes: list<string>, data: list<string>, ids: list<string>}>
     */
    protected static function fixture(): array
    {
        $fixture = json_decode((string)file_get_contents(static::fixtureFile()), true, 512, JSON_THROW_ON_ERROR);
        unset($fixture['_source']);

        return $fixture;
    }

    /**
     * @return iterable<string, array{string, array{classes: list<string>, data: list<string>, ids: list<string>}}>
     */
    public static function fixtureEntries(): iterable
    {
        foreach (static::fixture() as $name => $hooks) {
            yield $name => [$name, $hooks];
        }
    }

    /**
     * @dataProvider fixtureEntries
     *
     * @param array{classes: list<string>, data: list<string>, ids: list<string>} $hooks
     */
    public function testShippedRewriteKeepsStockHooks(string $name, array $hooks): void
    {
        if (self::shippedFile($name) === null) {
            self::markTestSkipped(sprintf('Helse does not ship %s yet.', $name));
        }

        $text = self::text($name);
        $missing = [];
        foreach ($hooks as $kind => $values) {
            foreach ($values as $value) {
                if (!self::hasHook($text, $value)) {
                    $missing[] = $kind . ': ' . $value;
                }
            }
        }

        self::assertSame([], $missing, sprintf('The Helse %s drops stock JS hooks.', $name));
    }

    public function testPendingIsExactlyTheUnshippedSet(): void
    {
        $unshipped = array_values(array_filter(
            array_keys(static::fixture()),
            static fn (string $name): bool => self::shippedFile($name) === null,
        ));
        sort($unshipped);
        $pending = static::pending();
        sort($pending);

        self::assertSame($unshipped, $pending, 'PENDING must list exactly the fixture templates Helse does not ship yet.');
    }

    public function testHookMatchesWholeTokensOutsideComments(): void
    {
        self::assertFalse(self::hasHook('<div class="ibexa-crt-maincart__items-container"></div>', 'ibexa-crt-maincart'));
        self::assertFalse(self::hasHook('<div data-item-template="x"></div>', 'data-item'));
        self::assertFalse(self::hasHook('{# keeps ibexa-crt-maincart #}<div></div>', 'ibexa-crt-maincart'));
        self::assertTrue(self::hasHook('<div class="ibexa-crt-maincart ibexa-crt-maincart__items-container"></div>', 'ibexa-crt-maincart'));
        self::assertTrue(self::hasHook("{% set attr = {class: 'x ibexa-store-maincart'} %}", 'ibexa-store-maincart'));
        self::assertTrue(self::hasHook('<div data-item-template="x"></div>', 'data-item-template'));
    }

    public function testTextFollowsShippedReferencesOnly(): void
    {
        $source = "{% include '@ibexadesign/components/icon.html.twig' %}{% include '@ibexadesign/not/shipped.html.twig' %}";

        self::assertSame(['components/icon.html.twig'], self::references($source));
    }

    protected static function shippedFile(string $name): ?string
    {
        foreach (self::HELSE_THEMES as $theme) {
            $file = self::THEMES . '/' . $theme . '/' . $name;
            if (is_file($file)) {
                return $file;
            }
        }

        return null;
    }

    /**
     * The template's source and that of every shipped Helse template it references, each once.
     */
    protected static function text(string $name): string
    {
        $seen = [];
        $queue = [$name];
        $text = '';
        while ($queue !== []) {
            $current = array_shift($queue);
            if (isset($seen[$current])) {
                continue;
            }
            $seen[$current] = true;
            $source = self::withoutComments((string)file_get_contents((string)self::shippedFile($current)));
            $text .= $source . "\n";
            array_push($queue, ...self::references($source));
        }

        return $text;
    }

    protected static function hasHook(string $text, string $hook): bool
    {
        return preg_match('/(?<![\w-])' . preg_quote($hook, '/') . '(?![\w-])/', self::withoutComments($text)) === 1;
    }

    private static function withoutComments(string $source): string
    {
        return (string)preg_replace('/\{#.*?#\}/s', '', $source);
    }

    /**
     * Logical names of the shipped templates the walk follows from the source (see followed()).
     *
     * @return list<string>
     */
    private static function references(string $source): array
    {
        return array_values(array_filter(self::followed($source), static fn (string $name): bool => self::shippedFile($name) !== null));
    }

    /**
     * `@ibexadesign/…` names the source includes, embeds or imports, and extends when the parent is a fixture template;
     * never the page chrome. Shipped or not.
     *
     * @return list<string>
     */
    protected static function followed(string $source): array
    {
        preg_match_all(self::REFERENCE_TAG, self::withoutComments($source), $tags, PREG_SET_ORDER);
        $fixture = static::fixture();
        $names = [];
        foreach ($tags as $tag) {
            $isExtends = ($tag[1] ?? '') === 'extends';
            preg_match_all('/[\'"]@ibexadesign\/([^\'"]+)[\'"]/', ($tag[2] ?? '') . ($tag[3] ?? ''), $matches);
            foreach ($matches[1] as $name) {
                if (self::isChrome($name) || ($isExtends && !isset($fixture[$name]))) {
                    continue;
                }
                $names[$name] = true;
            }
        }
        $names = array_keys($names);
        sort($names);

        return $names;
    }

    private static function isChrome(string $name): bool
    {
        foreach ([...self::CHROME, ...static::extraChrome()] as $chrome) {
            if ($name === $chrome || (str_ends_with($chrome, '/') && str_starts_with($name, $chrome))) {
                return true;
            }
        }

        return false;
    }
}
