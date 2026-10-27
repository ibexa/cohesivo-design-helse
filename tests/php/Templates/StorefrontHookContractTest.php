<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

/**
 * The storefront JavaScript (cart, mini cart, add to cart, shopping lists, checkout) is loaded on Helse pages and boots
 * from the stock markup's hook classes, `data-*` attributes and element ids. Every stock template Helse rewrites must
 * keep all of them: `tests/fixtures/storefront-hooks.json` lists them per template (regenerate it with
 * `php tests/tools/storefront-hooks.php <ibexa-dir>`). The walk is HookContractTestCase's.
 */
final class StorefrontHookContractTest extends HookContractTestCase
{
    /**
     * Fixture templates Helse does not ship yet. Tasks 3-12 removed the names they rewrote; it is empty since Phase 4
     * (testEveryFixtureTemplateIsShipped). A later fixture regeneration that adds a stock template lists it here.
     */
    private const array PENDING = [];

    protected static function fixtureFile(): string
    {
        return __DIR__ . '/../../fixtures/storefront-hooks.json';
    }

    protected static function pending(): array
    {
        return self::PENDING;
    }

    /** Phase 4 ships a Helse rewrite of every stock storefront template in the fixture. */
    public function testEveryFixtureTemplateIsShipped(): void
    {
        self::assertSame([], self::PENDING);
    }

    public function testFixtureHasTheMaincartHooks(): void
    {
        $maincart = self::fixture()['cart/component/maincart/maincart.html.twig'] ?? null;

        self::assertNotNull($maincart);
        self::assertContains('ibexa-crt-maincart', $maincart['classes']);
        self::assertContains('data-item-template', $maincart['data']);
    }

    public function testWalkSkipsChromeAndFollowsExtendsOnlyToFixtureTemplates(): void
    {
        $source = "{% extends '@ibexadesign/storefront/component/product_status/product_status.html.twig' %}"
            . "{% include '@ibexadesign/components/icon.html.twig' %}{{ include('@ibexadesign/cart/component/summary/summary.html.twig') }}"
            . "{% embed '@ibexadesign/layout/commerce_foot.html.twig' %}{% endembed %}{% include '@ibexadesign/pagelayout.html.twig' %}"
            . "{% from '@ibexadesign/components/_macros.html.twig' import x %}";

        self::assertSame(
            ['cart/component/summary/summary.html.twig', 'components/_macros.html.twig', 'components/icon.html.twig', 'storefront/component/product_status/product_status.html.twig'],
            self::followed($source),
        );
        self::assertSame([], self::followed("{% extends '@ibexadesign/pagelayout.html.twig' %}"));
        self::assertSame([], self::followed("{% extends '@ibexadesign/storefront/layout.html.twig' %}"));
        self::assertSame([], self::followed("{% extends '@ibexadesign/components/card.html.twig' %}"), 'extends to a non-fixture template');
        self::assertSame([], self::followed("{# {% include '@ibexadesign/components/icon.html.twig' %} #}"));
    }

    // The walk's own rules, tested once here (they are HookContractTestCase's, shared with PortalHookContractTest).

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
}
