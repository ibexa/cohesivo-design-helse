<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Bundle\DesignHelse\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Gives the front groups (corporate portal, Site Factory sites) Helse's view defaults.
 *
 * Why a pass and not the prepended dist hash: `content_view_defaults` is one parameter per scope, and a parameter in a
 * group replaces the default scope's hash instead of merging into it. corporate-account defines `embed.non_portal_page`
 * for its group, so Helse's `full`, `line`, `embed` and `embed-inline` are merged over that hash here, key by key,
 * and every other key stays. Every other view type of the source hash that the group lacks (`text_linked`,
 * `asset_image`, `content_query_field`) is then added, because the group's hash hides the default scope's entirely.
 * The four rich text denied-embed parameters are copied the same way.
 */
final class FrontGroupDefaultsPass implements CompilerPassInterface
{
    private const array VIEW_TYPES = ['full', 'line', 'embed', 'embed-inline'];
    private const array DENIED = ['content_denied', 'content_inline_denied', 'location_denied', 'location_inline_denied'];
    private const string SOURCE = 'ibexa.site_access.config.site_group.';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasParameter('ibexa.design_helse.front_groups') || !$container->hasParameter('ibexa.site_access.groups')) {
            return;
        }

        $existing = array_keys((array)$container->getParameter('ibexa.site_access.groups'));
        $groups = array_intersect((array)$container->getParameter('ibexa.design_helse.front_groups'), $existing);

        foreach ($groups as $group) {
            $this->mergeViewDefaults($container, (string)$group);
            $this->copyDenied($container, (string)$group);
        }
    }

    private function mergeViewDefaults(ContainerBuilder $container, string $group): void
    {
        $source = self::SOURCE . 'content_view_defaults';
        if (!$container->hasParameter($source)) {
            return;
        }

        /** @var array<string, array<string, mixed>> $helse */
        $helse = (array)$container->getParameter($source);
        $target = 'ibexa.site_access.config.' . $group . '.content_view_defaults';
        /** @var array<string, array<string, mixed>> $merged */
        $merged = $container->hasParameter($target) ? (array)$container->getParameter($target) : [];

        foreach (self::VIEW_TYPES as $viewType) {
            if (isset($helse[$viewType])) {
                $merged[$viewType] = array_replace((array)($merged[$viewType] ?? []), (array)$helse[$viewType]);
            }
        }
        // The group's own keys win; the view types it lacks come from the source hash.
        $merged += $helse;

        $container->setParameter($target, $merged);
    }

    private function copyDenied(ContainerBuilder $container, string $group): void
    {
        foreach (self::DENIED as $name) {
            $source = self::SOURCE . 'fieldtypes.ibexa_richtext.embed.' . $name;
            if ($container->hasParameter($source)) {
                $container->setParameter('ibexa.site_access.config.' . $group . '.fieldtypes.ibexa_richtext.embed.' . $name, $container->getParameter($source));
            }
        }
    }
}
