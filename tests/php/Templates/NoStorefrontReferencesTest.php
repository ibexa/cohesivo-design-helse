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
 * The `helse` theme must render on installs without the commerce bundles. Any reference to a storefront/cart
 * template or route is only allowed inside an `{% if helse_has_storefront() %}` / `{% if helse_has_wishlist() %}`
 * guard, otherwise Twig fails to compile or route on a content-only install.
 */
final class NoStorefrontReferencesTest extends TestCase
{
    private const NEEDLES = '#@ibexadesign/storefront/|@ibexadesign/cart/|ibexa\.cart|ibexa\.checkout|ibexa\.shopping_list#';

    private const GUARD = '#^\{%-?\s*if\s+[^%]*\bhelse_has_(storefront|wishlist)\(\)#';

    public function testEveryStorefrontReferenceIsGuarded(): void
    {
        $dir = dirname(__DIR__, 3) . '/src/bundle/Resources/views/themes/helse';
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS));

        $checked = 0;
        foreach ($files as $file) {
            if (!str_ends_with($file->getFilename(), '.twig')) {
                continue;
            }
            ++$checked;
            self::assertSame([], self::unguardedReferences((string)file_get_contents($file->getPathname())), $file->getPathname());
        }
        self::assertGreaterThan(0, $checked);
    }

    public function testCheckerAcceptsGuardedReference(): void
    {
        $source = "{% if helse_has_storefront() %}\n  {% if x %}{% endif %}\n  {{ path('ibexa.cart.view') }}\n{% endif %}";
        self::assertSame([], self::unguardedReferences($source));

        $source = "{% if foo and helse_has_wishlist() %}{% include '@ibexadesign/storefront/x.html.twig' %}{% endif %}";
        self::assertSame([], self::unguardedReferences($source));
    }

    public function testCheckerRejectsUnguardedOrClosedGuard(): void
    {
        self::assertSame(['ibexa.cart'], self::unguardedReferences("{{ path('ibexa.cart.view') }}"));
        self::assertSame(
            ['@ibexadesign/cart/'],
            self::unguardedReferences("{% if helse_has_storefront() %}{% endif %}{% include '@ibexadesign/cart/x.html.twig' %}")
        );
        self::assertSame(['ibexa.checkout'], self::unguardedReferences("{% if other() %}{{ path('ibexa.checkout.init') }}{% endif %}"));
    }

    /**
     * Walks `{% if %}`/`{% endif %}` tags up to each needle and reports needles with no open helse guard.
     *
     * @return list<string>
     */
    private static function unguardedReferences(string $source): array
    {
        preg_match_all(self::NEEDLES, $source, $hits, PREG_OFFSET_CAPTURE);

        $unguarded = [];
        foreach ($hits[0] as [$needle, $offset]) {
            preg_match_all('#\{%-?\s*(if|endif)\b[^%]*%\}#', substr($source, 0, $offset), $tags);
            $stack = [];
            foreach ($tags[0] as $i => $tag) {
                if ($tags[1][$i] === 'if') {
                    $stack[] = $tag;
                } else {
                    array_pop($stack);
                }
            }
            $guarded = array_filter($stack, static fn (string $tag): bool => 1 === preg_match(self::GUARD, $tag));
            if ([] === $guarded) {
                $unguarded[] = $needle;
            }
        }

        return $unguarded;
    }
}
