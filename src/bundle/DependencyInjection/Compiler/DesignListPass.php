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
 * Builds the `portal` and Site Factory design lists from the final `helse` list.
 *
 * Why a compiler pass and not a prepended config: Cohesivo's design lists append. A prepended `portal` list ends up in
 * front of the list the project (or prototype-corporate-portal) defines, so `creamy`, `base` and the `portal` theme
 * stay in the chain behind Helse. The only deterministic override is to rewrite the `ibexa.design.list` parameter after
 * all configuration is merged and before TwigThemePass and AssetThemePass read it (hence priority above 0).
 *
 * `ibexa.design_helse.redefined_designs` names the designs Helse rewrites (default: all four). A project keeps its own
 * list for a design by leaving that name out.
 */
final class DesignListPass implements CompilerPassInterface
{
    public const array DESIGNS = ['portal', 'site_factory_design_light', 'site_factory_design_dark', 'site_factory_design_color'];

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasParameter('ibexa.design.list')) {
            return;
        }

        /** @var array<string, list<string>> $lists */
        $lists = (array)$container->getParameter('ibexa.design.list');
        if (!isset($lists['helse']) || !is_array($lists['helse'])) {
            return;
        }

        /** @var list<string> $helse */
        $helse = array_values($lists['helse']);
        $redefined = $container->hasParameter('ibexa.design_helse.redefined_designs')
            ? (array)$container->getParameter('ibexa.design_helse.redefined_designs')
            : self::DESIGNS;

        $hasStorefront = in_array('storefront', $helse, true);
        $built = [
            'portal' => array_merge(
                array_values(array_diff($helse, ['storefront', 'standard'])),
                ['corporate', 'admin'],
                $hasStorefront ? ['storefront'] : [],
                ['standard']
            ),
            'site_factory_design_light' => $helse,
            'site_factory_design_dark' => array_merge(['helse_variant_dark'], $helse),
            'site_factory_design_color' => array_merge(['helse_variant_color'], $helse),
        ];

        foreach ($built as $name => $list) {
            if (in_array($name, $redefined, true)) {
                $lists[$name] = $list;
            }
        }

        $container->setParameter('ibexa.design.list', $lists);
    }
}
