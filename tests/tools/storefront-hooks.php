<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

/*
 * Generates tests/fixtures/storefront-hooks.json: the JS hook contract of every in-scope stock storefront template.
 *
 *     php tests/tools/storefront-hooks.php <ibexa-dir> [<output-file>]
 *
 * The storefront's own JavaScript (cart, mini cart, add to cart, shopping lists, checkout) boots from hook classes,
 * `data-*` attributes and element ids in the stock markup. A Helse rewrite of a stock template must keep all of them;
 * StorefrontHookContractTest checks every rewrite Helse ships against this file.
 *
 * Each name is resolved as the `helse` design list does, minus the Helse themes: first the `storefront` theme, then the
 * bundles' `standard` themes (app-level `templates/themes/<theme>` first, as the design engine does). A name no stock
 * theme has is left out: the `<viewtype>/product` views exist only in Creamy, which is not in the design list.
 *
 * The `extends` chain is followed into a bundle path (`@IbexaCart/themes/standard/…`) when the parent is the stock
 * copy of the same template (the storefront theme decorating its standard version). A parent that is another
 * template (`checkout/layout` extending the storefront layout by bundle path) is not merged: its hooks are that
 * template's own, and `@ibexadesign/…` parents are their own entries anyway.
 *
 * Collected per template:
 * - classes: `ibexa-(store|crt|sl|checkout)…` tokens in `class="…"` attributes, in the value of a `class:` hash key
 *   (`attr: {class: …}`, `attr|merge({'class': …})`) and in `{% set …class… = … %}`;
 * - data: `data-*` attribute names, in markup and as hash keys (`'data-item-template': …`);
 * - ids: literal `id="…"` values (no Twig inside).
 */

const TOKEN = '/(?<![\w-])ibexa-(?:store|crt|sl|checkout)[\w-]*/';

/**
 * Inventory A §7 (docs/dev/phase-4-inventory.md), every row except "Out of scope", as `@ibexadesign` logical names.
 *
 * Not listed:
 * - `storefront/layout.html.twig`: Helse maps it onto the Helse pagelayout instead of rewriting it (§7 "mapped to
 *   Helse chrome"); its JS hooks (the notifications container and the modal wrapper) live in
 *   `layout/commerce_foot.html.twig` and are pinned by PagelayoutTest;
 * - `personalized` (a bundle path, `@IbexaPersonalization/blocks/personalized.html.twig`, not a design name) and the
 *   optional `page_builder/blocks/orders` (the `orders` block is Phase 5).
 */
const IN_SCOPE = [
    // Layout and components
    'storefront/account_layout.html.twig',
    'storefront/form_fields.html.twig',
    'storefront/order/search_form_fields.html.twig',
    'storefront/knp_menu/account_menu.html.twig',
    'storefront/knp_menu/popup_menu.html.twig',
    'storefront/component/popup_menu.html.twig',
    'storefront/component/currency_switcher.html.twig',
    'storefront/component/region_switcher.html.twig',
    'storefront/component/user_menu.html.twig',
    'storefront/component/user_avatar.html.twig',
    'storefront/component/modal/modal.html.twig',
    'storefront/component/notice_card/notice_card.html.twig',
    'storefront/component/notifications/notification.html.twig',
    'storefront/component/info_box.html.twig',
    'storefront/component/counter_title/counter_title.html.twig',
    'storefront/component/tucked_menu/tucked_menu.html.twig',
    'storefront/csrf_token.html.twig',
    'storefront/component/image_placeholder.svg.twig',
    // Catalog
    'storefront/catalog.html.twig',
    'storefront/category.html.twig',
    'storefront/component/product_grid.html.twig',
    'storefront/component/product_search_filters.html.twig',
    'storefront/component/product_search_sort.html.twig',
    'storefront/component/product_search_query.html.twig',
    // Product
    'storefront/product.html.twig',
    'storefront/component/product_view.html.twig',
    'storefront/component/product_assets.html.twig',
    'storefront/component/product_attributes.html.twig',
    'storefront/component/product_availability/product_availability.html.twig',
    'storefront/component/product_status/product_status.html.twig',
    'storefront/component/price/price.html.twig',
    'storefront/component/discount/discount_badge.html.twig',
    'storefront/component/discount/discount_info.html.twig',
    'storefront/component/discount/discount_price.html.twig',
    'component/discount_badge.html.twig',
    'storefront/product_card.html.twig',
    'storefront/product_assets.html.twig',
    'full/product.html.twig',
    'card/product.html.twig',
    'line/product.html.twig',
    'embed/product.html.twig',
    'widget/product.html.twig',
    'targeting/product.html.twig',
    'carousel/product.html.twig',
    'carousel/product_folder.html.twig',
    'card_tall/product.html.twig',
    'card_dark/product.html.twig',
    'postcard/product.html.twig',
    'teaser/product.html.twig',
    'side_by_side/product.html.twig',
    'portal_widget/product.html.twig',
    'recommendation/product_from_catalog.html.twig',
    'product_catalog/field_type/product.html.twig',
    'product_catalog/richtext/embed/product.html.twig',
    'product_catalog/richtext/embed/product_inline.html.twig',
    'product_catalog/richtext/embed/product_denied.html.twig',
    'product_catalog/richtext/embed/product_inline_denied.html.twig',
    'product_catalog/richtext/embed/product_not_found.html.twig',
    'product_catalog/richtext/embed/product_inline_not_found.html.twig',
    'address/field_type/content_edit_form/address_country_form.html.twig',
    // Cart
    'cart/view.html.twig',
    'cart/component/maincart/maincart.html.twig',
    'cart/component/maincart/maincart_item.html.twig',
    'cart/component/maincart/maincart_empty_cart.html.twig',
    'cart/component/maincart/maincart_entry_violation_status.html.twig',
    'cart/component/summary/summary.html.twig',
    'cart/component/summary/summary_item.html.twig',
    'cart/component/minicart/minicart.html.twig',
    'cart/component/add_to_cart/add_to_cart.html.twig',
    'cart/component/quick_order/quick_order.html.twig',
    'cart/component/quick_order/quick_order_form_fields.html.twig',
    'storefront/quick_order.html.twig',
    // Checkout
    'checkout/layout.html.twig',
    'checkout/step/select_address.html.twig',
    'checkout/step/select_shipping.html.twig',
    'checkout/step/select_billing_address.html.twig',
    'checkout/step/select_payment_method.html.twig',
    'checkout/step/summary.html.twig',
    'checkout/step/complete.html.twig',
    'checkout/component/actions.html.twig',
    'checkout/component/block.html.twig',
    'checkout/component/block_header.html.twig',
    'checkout/component/confirmation_block.html.twig',
    'checkout/component/quick_summary.html.twig',
    'checkout/component/step.html.twig',
    'checkout/component/steps.html.twig',
    'checkout/component/billing_address.html.twig',
    'checkout/component/shipping_address.html.twig',
    'checkout/component/shipping_method.html.twig',
    'checkout/component/payment_method.html.twig',
    'checkout/component/order_summary.html.twig',
    'checkout/component/price_summary.html.twig',
    // Orders
    'storefront/order/list.html.twig',
    'storefront/order/detail.html.twig',
    'storefront/order/detail_item.html.twig',
    'storefront/macro/address.html.twig',
    'order_management/component/status_badge.html.twig',
    // Shopping lists
    'shopping_list/list.html.twig',
    'shopping_list/view.html.twig',
    'shopping_list/update.html.twig',
    'shopping_list/create.html.twig',
    'shopping_list/add.html.twig',
    'shopping_list/no_default_list.html.twig',
    'shopping_list/list_products_table.html.twig',
    'shopping_list/component/modals/delete_shopping_list_confirmation_modal.html.twig',
    'shopping_list/component/add_to_shopping_list/add_to_shopping_list.html.twig',
    'shopping_list/component/shopping_lists_list/shopping_lists_list.html.twig',
    'shopping_list/component/shopping_lists_list/shopping_lists_list_item.html.twig',
    // Page Builder blocks
    'product_catalog/page_builder/blocks/product_collection.html.twig',
    'product_catalog/page_builder/blocks/catalog.html.twig',
    'product_catalog/page_builder/blocks/product_embed.html.twig',
    'personalization/page_builder/blocks/bestsellers.html.twig',
    'personalization/page_builder/blocks/last_purchased.html.twig',
    'personalization/page_builder/blocks/last_viewed.html.twig',
    'personalization/page_builder/blocks/recently_added.html.twig',
    'personalization/page_builder/blocks/dynamic_targeting.html.twig',
    'personalization/page_builder/blocks/pim_block_preview.html.twig',
];

/**
 * Theme roots in design-list order (storefront, then standard), app level first within each theme.
 *
 * @return list<string>
 */
function themeRoots(string $project): array
{
    $roots = [];
    foreach (['storefront', 'standard'] as $theme) {
        $app = $project . '/templates/themes/' . $theme;
        if (is_dir($app)) {
            $roots[] = $app;
        }
        $bundles = glob($project . '/vendor/*/*/src/bundle/Resources/views/themes/' . $theme, GLOB_ONLYDIR) ?: [];
        sort($bundles);
        array_push($roots, ...$bundles);
    }

    return $roots;
}

/**
 * `@IbexaCart/themes/standard/x.html.twig` => the file in IbexaCartBundle's `Resources/views`.
 */
function bundleFile(string $project, string $name): ?string
{
    if (preg_match('#^@(\w+)/(.+)$#', $name, $match) !== 1 || $match[1] === 'ibexadesign') {
        return null;
    }
    foreach (glob($project . '/vendor/*/*/src/bundle/' . $match[1] . 'Bundle.php') ?: [] as $bundle) {
        $file = dirname($bundle) . '/Resources/views/' . $match[2];
        if (is_file($file)) {
            return $file;
        }
    }

    return null;
}

/**
 * The value of each `name="…"` attribute, skipping Twig tags so quotes inside `{{ … }}` do not end it.
 *
 * @return list<string>
 */
function attributeValues(string $source, string $name): array
{
    $values = [];
    preg_match_all('/(?<![\w-])' . preg_quote($name, '/') . '=(["\'])/', $source, $matches, PREG_OFFSET_CAPTURE);
    foreach ($matches[0] as $i => [$whole, $offset]) {
        $quote = $matches[1][$i][0];
        $start = $offset + strlen($whole);
        $position = $start;
        $length = strlen($source);
        while ($position < $length && $source[$position] !== $quote) {
            if (substr($source, $position, 2) === '{{' || substr($source, $position, 2) === '{%') {
                $close = strpos($source, $source[$position + 1] === '{' ? '}}' : '%}', $position);
                $position = $close === false ? $length : $close + 2;
                continue;
            }
            ++$position;
        }
        $values[] = substr($source, $start, $position - $start);
    }

    return $values;
}

/**
 * The expression after each `class:` hash key, up to the `,` or `}` that ends it.
 *
 * @return list<string>
 */
function classKeyValues(string $twig): array
{
    $values = [];
    preg_match_all('/(?<![\w-])[\'"]?class[\'"]?\s*:/', $twig, $matches, PREG_OFFSET_CAPTURE);
    foreach ($matches[0] as [$whole, $offset]) {
        $position = $offset + strlen($whole);
        $start = $position;
        $depth = 0;
        $quote = null;
        for ($length = strlen($twig); $position < $length; ++$position) {
            $char = $twig[$position];
            if ($quote !== null) {
                $quote = $char === $quote ? null : $quote;
            } elseif ($char === '"' || $char === "'") {
                $quote = $char;
            } elseif (in_array($char, ['(', '[', '{'], true)) {
                ++$depth;
            } elseif (in_array($char, [')', ']', '}'], true)) {
                if ($depth === 0) {
                    break;
                }
                --$depth;
            } elseif ($char === ',' && $depth === 0) {
                break;
            }
        }
        $values[] = substr($twig, $start, $position - $start);
    }

    return $values;
}

/**
 * @return array{classes: list<string>, data: list<string>, ids: list<string>}
 */
function hooks(string $source): array
{
    $texts = attributeValues($source, 'class');
    preg_match_all('/\{\{.*?\}\}|\{%.*?%\}/s', $source, $tags);
    foreach ($tags[0] as $tag) {
        array_push($texts, ...classKeyValues($tag));
        if (preg_match('/^\{%-?\s*set\s+\w*class\w*\s*=(.*)%\}$/s', $tag, $set) === 1) {
            $texts[] = $set[1];
        }
    }

    $classes = [];
    foreach ($texts as $text) {
        preg_match_all(TOKEN, $text, $tokens);
        foreach ($tokens[0] as $token) {
            // `'ibexa-store-btn--' ~ type` builds a class; the literal prefix is not one.
            if (!str_ends_with($token, '-') && !str_ends_with($token, '_')) {
                $classes[$token] = true;
            }
        }
    }

    preg_match_all('/(?<=\s)(data-[a-z0-9][a-z0-9-]*)(?=\s*=|\s|\/?>)|[\'"](data-[a-z0-9][a-z0-9-]*)[\'"]\s*:/', $source, $data);
    $dataNames = array_filter([...$data[1], ...$data[2]], static fn (string $name): bool => $name !== '');

    preg_match_all('/(?<![\w-])id="([^"{}]+)"/', $source, $ids);

    return [
        'classes' => array_keys($classes),
        'data' => array_values(array_unique($dataNames)),
        'ids' => array_values(array_unique($ids[1])),
    ];
}

/**
 * The file and every same-named stock parent it extends by bundle path.
 *
 * @return list<string>
 */
function chain(string $project, string $file, string $logicalName): array
{
    $files = [$file];
    while (preg_match('/\{%-?\s*extends\s+[\'"](@\w+\/[^\'"]+)[\'"]/', (string)file_get_contents($file), $match) === 1) {
        $parent = bundleFile($project, $match[1]);
        if ($parent === null || preg_replace('#^@\w+/themes/[^/]+/#', '', $match[1]) !== $logicalName) {
            break;
        }
        $files[] = $file = $parent;
    }

    return $files;
}

function storefrontVersion(string $project): string
{
    $installed = json_decode((string)file_get_contents($project . '/vendor/composer/installed.json'), true, 512, JSON_THROW_ON_ERROR);
    foreach ($installed['packages'] ?? $installed as $package) {
        if (($package['name'] ?? null) === 'ibexa/storefront') {
            return 'ibexa/storefront ' . $package['version'] . (isset($package['source']['reference']) ? ' (' . substr($package['source']['reference'], 0, 12) . ')' : '');
        }
    }

    throw new RuntimeException('ibexa/storefront is not installed in ' . $project);
}

$project = rtrim($argv[1] ?? '', '/');
if ($project === '' || !is_dir($project . '/vendor')) {
    fwrite(STDERR, "Usage: php tests/tools/storefront-hooks.php <ibexa-dir> [<output-file>]\n");
    exit(1);
}
$output = $argv[2] ?? dirname(__DIR__) . '/fixtures/storefront-hooks.json';

$roots = themeRoots($project);
$fixture = [];
$skipped = [];
foreach (IN_SCOPE as $name) {
    $file = null;
    foreach ($roots as $root) {
        if (is_file($root . '/' . $name)) {
            $file = $root . '/' . $name;
            break;
        }
    }
    if ($file === null) {
        $skipped[] = $name;
        continue;
    }

    $merged = ['classes' => [], 'data' => [], 'ids' => []];
    foreach (chain($project, $file, $name) as $source) {
        foreach (hooks((string)file_get_contents($source)) as $kind => $values) {
            $merged[$kind] = [...$merged[$kind], ...$values];
        }
    }
    foreach ($merged as $kind => $values) {
        $values = array_values(array_unique($values));
        sort($values);
        $merged[$kind] = $values;
    }
    $fixture[$name] = $merged;
}
ksort($fixture);

$json = json_encode(['_source' => storefrontVersion($project)] + $fixture, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
file_put_contents($output, $json . "\n");

fwrite(STDOUT, sprintf("%d templates written to %s\n", count($fixture), $output));
fwrite(STDOUT, sprintf("%d names resolve to no stock file and were left out:\n  %s\n", count($skipped), implode("\n  ", $skipped)));
