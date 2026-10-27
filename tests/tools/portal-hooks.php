<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

/*
 * Generates tests/fixtures/portal-hooks.json: the JS hook contract of every stock customer portal page.
 *
 *     php tests/tools/portal-hooks.php <ibexa-dir> [<output-file>]
 *
 * The corporate-account scripts (and portal-actions.js, which Helse ships in their place) find the portal's controls by
 * the `ibexa-ca-…` hook classes, `data-*` attributes and element ids of the stock markup. A Helse rewrite of a portal page
 * must keep all of them; PortalHookContractTest checks every rewrite Helse ships against this file.
 *
 * Entries are the leaf pages (docs/dev/phase-5-inventory.md, Part B2): every `customer_portal/**` template of the
 * `corporate` and `standard` themes except the frame and the partials (FRAME, PARTIAL), plus the `corporate_account/**`
 * admin-theme pages the portal controllers render. Each name is resolved as the `corporate` design list does
 * (`corporate`, `admin`, `standard`; app-level `templates/themes/<theme>` first).
 *
 * A page's hooks are its own plus those of every stock `customer_portal/**`, `corporate_account/**` and `common/**`
 * template it includes, embeds or extends (recursively), except the frame: the members page's status buttons live in
 * `corporate_account/common/members_table`, and a Helse rewrite may put them in a partial of its own. The admin-ui
 * templates (`ui/**`, `content/**`) are not followed: their markup is admin-ui widgets Helse replaces.
 *
 * Collected per page, and kept only when corporate-account's own JavaScript (`Resources/public/js/**`) reads it, so the
 * contract is the scripts' hooks and not the stock styling classes (`ibexa-ca-login__actions-headline` styles the stock
 * card; no script reads it):
 * - classes: `ibexa-ca-…` tokens in `class="…"` attributes, in the value of a `class:` or `…_class:` hash key
 *   (`extra_class: 'ibexa-ca-invite-members'`) and in `{% set …class… = … %}`, kept when the token appears in the scripts;
 * - data: `data-*` attribute names, in markup and as hash keys, kept when the scripts name the attribute or read it
 *   through `dataset` (`data-status-change-type` as `statusChangeType`). This leaves out the admin-ui options
 *   (`data-bs-*`, `data-tooltip-*`, `data-click`), which serve scripts Helse does not load;
 * - names: literal `name="…"` attribute values the scripts select (`[name="…"]`), and the names of the stock Symfony forms
 *   the page renders (STOCK_FORMS) when the scripts select `form[name="…"]`;
 * - ids: literal `id="…"` values (no Twig inside) the scripts select (`#<id>`), and the ids Symfony renders for the stock
 *   forms the page renders (`<form name>` or `<form name>_<field path>`) that the scripts select
 *   (`#member_role_change_new_role`, `#company_update_default_shipping_address_address`);
 * - forms: `<form name>` => the stock template variable that renders it, for every stock form of STOCK_FORMS the page
 *   renders. PortalHookContractTest accepts a form-rendered name or id when the rewrite renders that variable (Symfony
 *   derives the form's name and its fields' ids from the form, so rendering the stock form renders them), or the
 *   literal attribute.
 *
 * Not pinned:
 * - SUPERSEDED: stock hooks Helse deliberately replaces by a no-JS equivalent (the address book's
 *   `updateDefaultShippingAddress` radios: Helse posts the stock default-address form from a per-card "Set as default"
 *   button instead, which needs no script);
 * - the hooks only Helse's own portal-actions.js reads (`[data-helse="portal-dialog-open"]`, `[data-helse="portal-dialog-close"]`,
 *   `.portal-dialog__title`, `.portal-dialog__form`, the status dialog's `data-title-*`, `data-question-*`, `data-note-*`, the copy button's
 *   `data-copied-label` and `[data-copy-label]`): they are pinned by tests/js/portal-actions.test.mjs only.
 */

const TOKEN = '/(?<![\w-])ibexa-ca-[\w-]*/';

/** The page frame: Helse's own layouts replace it; never an entry, never followed. */
const FRAME = [
    'customer_portal/layout.html.twig',
    'customer_portal/layout_with_menu.html.twig',
    'customer_portal/menu.html.twig',
    'customer_portal/account/base.html.twig',
    'customer_portal/registration/registration_layout.html.twig',
    'corporate_account/edit.html.twig',
    'corporate_account/create.html.twig',
    'corporate_account/edit_base.html.twig',
    'corporate_account/layout.html.twig',
];

/** `customer_portal/**` partials: their hooks are merged into the pages that include or extend them. */
const PARTIAL = [
    'customer_portal/members/members_active_users.html.twig',
    'customer_portal/members/members_invitation.html.twig',
    'customer_portal/orders/base.html.twig',
    'customer_portal/account/change_password/form_fields.html.twig',
    // The password mail is not a page; Helse renders it through ui/mail (Task 6) and it has no JS.
    'customer_portal/account/forgot_password/mail.html.twig',
];

/** The admin-theme pages the portal controllers render directly (`MembersController`, `ShippingAddressController`). */
const ADMIN_PAGES = [
    'corporate_account/member/create/create_member.html.twig',
    'corporate_account/member/edit/edit_member.html.twig',
    'corporate_account/shipping_address/create/create_shipping_address.html.twig',
    'corporate_account/shipping_address/edit/edit_shipping_address.html.twig',
];

/**
 * The stock Symfony forms the portal pages render and the scripts address: form name => the stock template variable
 * (corporate-account's templates and portal controllers).
 */
const STOCK_FORMS = [
    'member_role_change' => 'change_role_form',
    'ibexa_user_invitation_resend-form' => 'invitation_resend_form',
    'ibexa_user_invitation_reinvite-form' => 'invitation_reinvite_form',
    'company_update_default_shipping_address' => 'default_shipping_form',
];

/** Stock hooks Helse replaces by a no-JS equivalent (see the header): kind => values. */
const SUPERSEDED = ['names' => ['updateDefaultShippingAddress']];

/** Prefixes of the stock templates whose hooks a page inherits through include, embed or extends. */
const FOLLOWED = ['customer_portal/', 'corporate_account/', 'common/'];

/**
 * Theme roots in design-list order (corporate, admin, standard), app level first within each theme.
 *
 * @return list<string>
 */
function themeRoots(string $project): array
{
    $roots = [];
    foreach (['corporate', 'admin', 'standard'] as $theme) {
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
 * @param list<string> $roots
 */
function resolve(array $roots, string $name): ?string
{
    foreach ($roots as $root) {
        if (is_file($root . '/' . $name)) {
            return $root . '/' . $name;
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
 * The expression after each `class:` (or `extra_class:`, `…class:`) hash key, up to the `,` or `}` that ends it.
 *
 * @return list<string>
 */
function classKeyValues(string $twig): array
{
    $values = [];
    preg_match_all('/(?<![\w-])[\'"]?\w*class[\'"]?\s*:/', $twig, $matches, PREG_OFFSET_CAPTURE);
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
    $source = (string)preg_replace('/\{#.*?#\}/s', '', $source);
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
            // `'ibexa-ca-x--' ~ type` builds a class; the literal prefix is not one.
            if (!str_ends_with($token, '-') && !str_ends_with($token, '_')) {
                $classes[$token] = true;
            }
        }
    }

    preg_match_all('/(?<=\s)(data-[a-z0-9][a-z0-9-]*)(?=\s*=|\s|\/?>)|[\'"](data-[a-z0-9][a-z0-9-]*)[\'"]\s*:/', $source, $data);
    $dataNames = array_filter([...$data[1], ...$data[2]], static fn (string $name): bool => $name !== '');

    preg_match_all('/(?<![\w-])id="([^"{}]+)"/', $source, $ids);
    preg_match_all('/(?<![\w-])name="([^"{}]+)"/', $source, $names);

    return [
        'classes' => array_keys($classes),
        'data' => array_values(array_unique($dataNames)),
        'ids' => array_values(array_unique($ids[1])),
        'names' => array_values(array_unique($names[1])),
    ];
}

/**
 * The `@ibexadesign/…` names a source includes, embeds or extends that the walk follows.
 *
 * @return list<string>
 */
function followedNames(string $source): array
{
    preg_match_all('/[\'"]@ibexadesign\/([^\'"]+\.twig)[\'"]/', (string)preg_replace('/\{#.*?#\}/s', '', $source), $matches);
    $names = [];
    foreach ($matches[1] as $name) {
        if (in_array($name, FRAME, true)) {
            continue;
        }
        foreach (FOLLOWED as $prefix) {
            if (str_starts_with($name, $prefix)) {
                $names[] = $name;
                break;
            }
        }
    }

    return array_values(array_unique($names));
}

/**
 * The page and every followed stock template under it, each once.
 *
 * @param list<string> $roots
 *
 * @return list<string>
 */
function walk(array $roots, string $name): array
{
    $files = [];
    $queue = [$name];
    $seen = [];
    while ($queue !== []) {
        $current = array_shift($queue);
        if (isset($seen[$current])) {
            continue;
        }
        $seen[$current] = true;
        $file = resolve($roots, $current);
        if ($file === null) {
            continue;
        }
        $files[] = $file;
        array_push($queue, ...followedNames((string)file_get_contents($file)));
    }

    return $files;
}

/**
 * The concatenated source of corporate-account's scripts.
 */
function scripts(string $project): string
{
    $dir = $project . '/vendor/ibexa/corporate-account/src/bundle/Resources/public/js';
    $text = '';
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $file) {
        if (str_ends_with($file->getFilename(), '.js')) {
            $text .= file_get_contents($file->getPathname()) . "\n";
        }
    }

    return $text;
}

/**
 * The `dataset` keys the scripts read: `btn.dataset.link` and `const { userId, companyId } = btn.dataset`.
 *
 * @return list<string>
 */
function datasetKeys(string $scripts): array
{
    preg_match_all('/\bdataset\.(\w+)/', $scripts, $direct);
    preg_match_all('/\{([^{}]*)\}\s*=\s*[\w.]*\.dataset\b/', $scripts, $destructured);
    $keys = $direct[1];
    foreach ($destructured[1] as $list) {
        foreach (explode(',', $list) as $key) {
            $keys[] = trim(explode(':', $key)[0]);
        }
    }

    return array_values(array_unique(array_filter($keys)));
}

/**
 * The ids the scripts select: `'#member_role_change_new_role'`, `` `#${…}` `` aside.
 *
 * @return list<string>
 */
function selectedIds(string $scripts): array
{
    preg_match_all('/[\'"`]#([A-Za-z_][\w-]*)/', $scripts, $ids);

    return array_values(array_unique($ids[1]));
}

/**
 * Whether the scripts use the hook: a class token, a `data-*` name (literally or as its `dataset` key) or an id.
 */
function scriptsUse(string $scripts, string $kind, string $hook): bool
{
    $whole = static fn (string $needle): bool => preg_match('/(?<![\w-])' . preg_quote($needle, '/') . '(?![\w-])/', $scripts) === 1;

    return match ($kind) {
        'classes' => $whole($hook),
        'data' => $whole($hook) || in_array(lcfirst(str_replace(' ', '', ucwords(str_replace('-', ' ', substr($hook, 5))))), datasetKeys($scripts), true),
        'ids' => in_array($hook, selectedIds($scripts), true),
        'names' => str_contains($scripts, '[name="' . $hook . '"]'),
    };
}

function packageVersion(string $project, string $package): string
{
    $installed = json_decode((string)file_get_contents($project . '/vendor/composer/installed.json'), true, 512, JSON_THROW_ON_ERROR);
    foreach ($installed['packages'] ?? $installed as $entry) {
        if (($entry['name'] ?? null) === $package) {
            return $package . ' ' . $entry['version'] . (isset($entry['source']['reference']) ? ' (' . substr($entry['source']['reference'], 0, 12) . ')' : '');
        }
    }

    throw new RuntimeException($package . ' is not installed in ' . $project);
}

$project = rtrim($argv[1] ?? '', '/');
if (str_ends_with($project, '/vendor')) {
    $project = substr($project, 0, -strlen('/vendor'));
}
if ($project === '' || !is_dir($project . '/vendor')) {
    fwrite(STDERR, "Usage: php tests/tools/portal-hooks.php <ibexa-dir> [<output-file>]\n");
    exit(1);
}
$output = $argv[2] ?? dirname(__DIR__) . '/fixtures/portal-hooks.json';

$roots = themeRoots($project);
$scripts = scripts($project);

// Every customer_portal/** page of the corporate and standard themes, by logical name.
$pages = [];
foreach ($roots as $root) {
    if (!is_dir($root . '/customer_portal')) {
        continue;
    }
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/customer_portal', FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        $name = substr($file->getPathname(), strlen($root) + 1);
        if (str_ends_with($name, '.twig') && !in_array($name, FRAME, true) && !in_array($name, PARTIAL, true)) {
            $pages[$name] = true;
        }
    }
}
foreach (ADMIN_PAGES as $name) {
    $pages[$name] = true;
}

$fixture = [];
foreach (array_keys($pages) as $name) {
    $merged = ['classes' => [], 'data' => [], 'ids' => [], 'names' => []];
    $files = walk($roots, $name);
    if ($files === []) {
        fwrite(STDERR, sprintf("%s resolves to no stock file\n", $name));
        exit(1);
    }
    $text = '';
    foreach ($files as $source) {
        $text .= preg_replace('/\{#.*?#\}/s', '', (string)file_get_contents($source)) . "\n";
        foreach (hooks((string)file_get_contents($source)) as $kind => $values) {
            $merged[$kind] = [...$merged[$kind], ...$values];
        }
    }
    foreach ($merged as $kind => $values) {
        $values = array_filter(array_unique($values), static fn (string $hook): bool => scriptsUse($scripts, $kind, $hook)
            && !in_array($hook, SUPERSEDED[$kind] ?? [], true));
        $merged[$kind] = $values;
    }

    // The stock forms the page renders: their name, and the ids of their fields, when the scripts select them.
    $forms = [];
    foreach (STOCK_FORMS as $form => $variable) {
        if (preg_match('/(?<![\w-])' . preg_quote($variable, '/') . '(?![\w-])/', $text) !== 1) {
            continue;
        }
        $forms[$form] = $variable;
        if (str_contains($scripts, 'form[name="' . $form . '"]')) {
            $merged['names'][] = $form;
        }
        foreach (selectedIds($scripts) as $id) {
            if ($id === $form || str_starts_with($id, $form . '_')) {
                $merged['ids'][] = $id;
            }
        }
    }
    foreach ($merged as $kind => $values) {
        $values = array_values(array_unique($values));
        sort($values);
        $merged[$kind] = $values;
    }
    ksort($forms);
    $fixture[$name] = $merged + ['forms' => $forms];
}
ksort($fixture);

$json = json_encode(['_source' => packageVersion($project, 'ibexa/corporate-account')] + $fixture, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
file_put_contents($output, $json . "\n");

fwrite(STDOUT, sprintf("%d templates written to %s\n", count($fixture), $output));
