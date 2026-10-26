<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use PHPUnit\Framework\TestCase;

/**
 * The storefront JavaScript (cart, mini cart, add to cart, shopping lists, checkout) is loaded on Helse pages and boots
 * from the stock markup's hook classes, `data-*` attributes and element ids. Every stock template Helse rewrites must
 * keep all of them: `tests/fixtures/storefront-hooks.json` lists them per template (regenerate it with
 * `php tests/tools/storefront-hooks.php <ibexa-dir>`).
 *
 * A rewrite's text is its own source plus every `@ibexadesign/…` template Helse ships that it includes, embeds or imports
 * (recursively): a hook may sit in a shared Helse partial. `extends` is followed only to another fixture template (a
 * rewrite extending its own stock parent's Helse copy, `product_availability` → `product_status`), and the page chrome
 * (CHROME) is never followed: the pagelayout, the storefront layout bridge and `layout/*` would otherwise satisfy any
 * page's hooks with the global header, mini cart and notification container. Twig comments are stripped, and a hook
 * matches as a whole token only (`ibexa-crt-maincart` is not found in `ibexa-crt-maincart__items-container`).
 */
final class StorefrontHookContractTest extends TestCase
{
    private const string THEMES = __DIR__ . '/../../../src/bundle/Resources/views/themes';
    private const string FIXTURE = __DIR__ . '/../../fixtures/storefront-hooks.json';
    private const array HELSE_THEMES = ['helse_commerce', 'helse'];

    /**
     * Fixture templates Helse does not ship yet. Tasks 3-12 remove the names they rewrite; Task 14 asserts it is empty.
     */
    private const array PENDING = [
        'address/field_type/content_edit_form/address_country_form.html.twig',
        'cart/component/add_to_cart/add_to_cart.html.twig',
        'cart/component/maincart/maincart.html.twig',
        'cart/component/maincart/maincart_empty_cart.html.twig',
        'cart/component/maincart/maincart_entry_violation_status.html.twig',
        'cart/component/maincart/maincart_item.html.twig',
        'cart/component/minicart/minicart.html.twig',
        'cart/component/quick_order/quick_order.html.twig',
        'cart/component/quick_order/quick_order_form_fields.html.twig',
        'cart/component/summary/summary.html.twig',
        'cart/component/summary/summary_item.html.twig',
        'cart/view.html.twig',
        'checkout/component/actions.html.twig',
        'checkout/component/billing_address.html.twig',
        'checkout/component/block.html.twig',
        'checkout/component/block_header.html.twig',
        'checkout/component/confirmation_block.html.twig',
        'checkout/component/order_summary.html.twig',
        'checkout/component/payment_method.html.twig',
        'checkout/component/price_summary.html.twig',
        'checkout/component/quick_summary.html.twig',
        'checkout/component/shipping_address.html.twig',
        'checkout/component/shipping_method.html.twig',
        'checkout/component/step.html.twig',
        'checkout/component/steps.html.twig',
        'checkout/layout.html.twig',
        'checkout/step/complete.html.twig',
        'checkout/step/select_address.html.twig',
        'checkout/step/select_billing_address.html.twig',
        'checkout/step/select_payment_method.html.twig',
        'checkout/step/select_shipping.html.twig',
        'checkout/step/summary.html.twig',
        'component/discount_badge.html.twig',
        'full/product.html.twig',
        'order_management/component/status_badge.html.twig',
        'personalization/page_builder/blocks/bestsellers.html.twig',
        'personalization/page_builder/blocks/dynamic_targeting.html.twig',
        'personalization/page_builder/blocks/last_purchased.html.twig',
        'personalization/page_builder/blocks/last_viewed.html.twig',
        'personalization/page_builder/blocks/pim_block_preview.html.twig',
        'personalization/page_builder/blocks/recently_added.html.twig',
        'product_catalog/field_type/product.html.twig',
        'product_catalog/page_builder/blocks/catalog.html.twig',
        'product_catalog/page_builder/blocks/product_collection.html.twig',
        'product_catalog/page_builder/blocks/product_embed.html.twig',
        'product_catalog/richtext/embed/product.html.twig',
        'product_catalog/richtext/embed/product_denied.html.twig',
        'product_catalog/richtext/embed/product_inline.html.twig',
        'product_catalog/richtext/embed/product_inline_denied.html.twig',
        'product_catalog/richtext/embed/product_inline_not_found.html.twig',
        'product_catalog/richtext/embed/product_not_found.html.twig',
        'shopping_list/add.html.twig',
        'shopping_list/component/add_to_shopping_list/add_to_shopping_list.html.twig',
        'shopping_list/component/modals/delete_shopping_list_confirmation_modal.html.twig',
        'shopping_list/component/shopping_lists_list/shopping_lists_list.html.twig',
        'shopping_list/component/shopping_lists_list/shopping_lists_list_item.html.twig',
        'shopping_list/create.html.twig',
        'shopping_list/list.html.twig',
        'shopping_list/list_products_table.html.twig',
        'shopping_list/no_default_list.html.twig',
        'shopping_list/update.html.twig',
        'shopping_list/view.html.twig',
        'storefront/account_layout.html.twig',
        'storefront/catalog.html.twig',
        'storefront/category.html.twig',
        'storefront/component/counter_title/counter_title.html.twig',
        'storefront/component/currency_switcher.html.twig',
        'storefront/component/discount/discount_badge.html.twig',
        'storefront/component/discount/discount_info.html.twig',
        'storefront/component/discount/discount_price.html.twig',
        'storefront/component/image_placeholder.svg.twig',
        'storefront/component/info_box.html.twig',
        'storefront/component/modal/modal.html.twig',
        'storefront/component/notice_card/notice_card.html.twig',
        'storefront/component/notifications/notification.html.twig',
        'storefront/component/popup_menu.html.twig',
        'storefront/component/price/price.html.twig',
        'storefront/component/product_assets.html.twig',
        'storefront/component/product_attributes.html.twig',
        'storefront/component/product_availability/product_availability.html.twig',
        'storefront/component/product_grid.html.twig',
        'storefront/component/product_search_filters.html.twig',
        'storefront/component/product_search_query.html.twig',
        'storefront/component/product_search_sort.html.twig',
        'storefront/component/product_status/product_status.html.twig',
        'storefront/component/product_view.html.twig',
        'storefront/component/region_switcher.html.twig',
        'storefront/component/tucked_menu/tucked_menu.html.twig',
        'storefront/component/user_avatar.html.twig',
        'storefront/component/user_menu.html.twig',
        'storefront/csrf_token.html.twig',
        'storefront/form_fields.html.twig',
        'storefront/knp_menu/account_menu.html.twig',
        'storefront/knp_menu/popup_menu.html.twig',
        'storefront/macro/address.html.twig',
        'storefront/order/detail.html.twig',
        'storefront/order/detail_item.html.twig',
        'storefront/order/list.html.twig',
        'storefront/order/search_form_fields.html.twig',
        'storefront/product.html.twig',
        'storefront/product_assets.html.twig',
        'storefront/product_card.html.twig',
        'storefront/quick_order.html.twig',
    ];

    /** Twig tags whose `@ibexadesign/…` names are part of the rendered template: [1] tag, [2] its body, [3] include() name. */
    private const string REFERENCE_TAG = '/\{%-?\s*(extends|include|embed|import|from)\b(.*?)-?%\}|\binclude\(\s*([\'"]@ibexadesign\/[^\'"]+[\'"])/s';

    /** Page chrome the walk never enters: names, and prefixes ending in `/`. */
    private const array CHROME = ['pagelayout.html.twig', 'storefront/layout.html.twig', 'layout/'];

    /**
     * @return array<string, array{classes: list<string>, data: list<string>, ids: list<string>}>
     */
    private static function fixture(): array
    {
        $fixture = json_decode((string)file_get_contents(self::FIXTURE), true, 512, JSON_THROW_ON_ERROR);
        unset($fixture['_source']);

        return $fixture;
    }

    /**
     * @return iterable<string, array{string, array{classes: list<string>, data: list<string>, ids: list<string>}}>
     */
    public static function fixtureEntries(): iterable
    {
        foreach (self::fixture() as $name => $hooks) {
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
            array_keys(self::fixture()),
            static fn (string $name): bool => self::shippedFile($name) === null,
        ));
        sort($unshipped);
        $pending = self::PENDING;
        sort($pending);

        self::assertSame($unshipped, $pending, 'PENDING must list exactly the fixture templates Helse does not ship yet.');
    }

    public function testFixtureHasTheMaincartHooks(): void
    {
        $maincart = self::fixture()['cart/component/maincart/maincart.html.twig'] ?? null;

        self::assertNotNull($maincart);
        self::assertContains('ibexa-crt-maincart', $maincart['classes']);
        self::assertContains('data-item-template', $maincart['data']);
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

    public function testTextFollowsShippedReferencesOnly(): void
    {
        $source = "{% include '@ibexadesign/components/icon.html.twig' %}{% include '@ibexadesign/not/shipped.html.twig' %}";

        self::assertSame(['components/icon.html.twig'], self::references($source));
    }

    private static function shippedFile(string $name): ?string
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
    private static function text(string $name): string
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

    private static function hasHook(string $text, string $hook): bool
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
    private static function followed(string $source): array
    {
        preg_match_all(self::REFERENCE_TAG, self::withoutComments($source), $tags, PREG_SET_ORDER);
        $fixture = self::fixture();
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
        foreach (self::CHROME as $chrome) {
            if ($name === $chrome || (str_ends_with($chrome, '/') && str_starts_with($name, $chrome))) {
                return true;
            }
        }

        return false;
    }
}
