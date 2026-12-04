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
 * Points the `default` view of the `personalized` Page Builder block (ibexa/personalization) at Helse's template.
 *
 * Why a pass and not a config file: the stock view names a bundle path the design engine cannot override, so the
 * template has to be replaced. The block is only defined when ibexa/personalization is installed. A dist or prepended
 * `ibexa_fieldtype_page.blocks.personalized` hash would define a block without name or thumbnail on every other
 * install, which breaks the Page Builder, and a prepended hash loses against the bundle's own definition. Here the
 * merged block definitions are changed, and only when the block exists.
 */
final class PersonalizedBlockPass implements CompilerPassInterface
{
    private const string PARAMETER = 'ibexa.field_type.page.block.config';
    private const string BLOCK = 'personalized';
    private const string TEMPLATE = '@ibexadesign/personalization/page_builder/blocks/personalized.html.twig';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasParameter(self::PARAMETER)) {
            return;
        }

        $blocks = (array)$container->getParameter(self::PARAMETER);
        if (!isset($blocks[self::BLOCK]['views']['default'])) {
            return;
        }

        $blocks[self::BLOCK]['views']['default']['template'] = self::TEMPLATE;
        $container->setParameter(self::PARAMETER, $blocks);
    }
}
