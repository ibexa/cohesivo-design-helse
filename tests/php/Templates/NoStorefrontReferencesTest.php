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
 * template or route is only allowed inside an `{% if helse_has_storefront() %}` / `{% if helse_has_wishlist() %}` /
 * `{% if helse_has_account_wishlist() %}` guard, otherwise Twig fails to compile or route on a content-only install.
 */
final class NoStorefrontReferencesTest extends TestCase
{
    /**
     * Storefront templates and routes, storefront Twig functions (they do not exist without the bundle, so the template
     * would not even compile), the storefront's hook classes and its script entries.
     */
    private const NEEDLES = '#@ibexadesign/storefront/|@ibexadesign/cart/|@ibexadesign/checkout/|@ibexadesign/shopping_list/'
        . '|ibexa\.cart|ibexa\.checkout|ibexa\.shopping_list|ibexa\.storefront\.'
        . '|ibexa_can_be_added_to_cart|ibexa_storefront_|ibexa_checkout_'
        . '|ibexa-store-|ibexa-crt-|ibexa-sl-'
        . "|encore_entry_script_tags\\('ibexa-storefront#";

    private const GUARD = '#^\{%-?\s*if\s+[^%]*\bhelse_has_(storefront|wishlist|account_wishlist)\(\)#';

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

    public function testCheckerAcceptsTheAccountWishlistGuard(): void
    {
        $source = "{% if helse_has_account_wishlist() %}{% include '@ibexadesign/shopping_list/x.html.twig' %}{% endif %}";

        self::assertSame([], self::unguardedReferences($source));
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
     * @return iterable<string, array{string, string}>
     */
    public static function storefrontOnlyReferences(): iterable
    {
        yield 'cart function' => ['{% if ibexa_can_be_added_to_cart(product) %}{% endif %}', 'ibexa_can_be_added_to_cart'];
        yield 'storefront function' => ['{{ ibexa_storefront_get_active_currency().code }}', 'ibexa_storefront_'];
        yield 'checkout function' => ['{{ ibexa_checkout_step_label(step) }}', 'ibexa_checkout_'];
        yield 'store hook class' => ['<div class="ibexa-store-minicart"></div>', 'ibexa-store-'];
        yield 'cart hook class' => ['<span class="ibexa-crt-minicart__counter">0</span>', 'ibexa-crt-'];
        yield 'shopping list hook class' => ['<ul class="ibexa-sl-shopping-lists-list"></ul>', 'ibexa-sl-'];
        yield 'storefront route' => ["{{ path('ibexa.storefront.order.list') }}", 'ibexa.storefront.'];
        yield 'storefront script entry' => ["{{ encore_entry_script_tags('ibexa-storefront-cart-js', null, 'storefront') }}", "encore_entry_script_tags('ibexa-storefront"];
        yield 'checkout template' => ["{% include '@ibexadesign/checkout/component/steps.html.twig' %}", '@ibexadesign/checkout/'];
        yield 'shopping list template' => ["{% include '@ibexadesign/shopping_list/component/x.html.twig' %}", '@ibexadesign/shopping_list/'];
    }

    /**
     * @dataProvider storefrontOnlyReferences
     */
    public function testCheckerRejectsUnguardedStorefrontOnlyReference(string $source, string $needle): void
    {
        self::assertSame([$needle], self::unguardedReferences($source));
        self::assertSame([], self::unguardedReferences('{% if helse_has_storefront() %}' . $source . '{% endif %}'));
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
