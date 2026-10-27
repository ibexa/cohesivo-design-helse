<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Bundle\DependencyInjection\Compiler;

use Ibexa\Bundle\DesignHelse\DependencyInjection\Compiler\FrontGroupDefaultsPass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class FrontGroupDefaultsPassTest extends TestCase
{
    private const DENIED = ['content_denied', 'content_inline_denied', 'location_denied', 'location_inline_denied'];

    private function container(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('ibexa.site_access.groups', ['site_group' => ['site'], 'corporate_group' => ['corporate']]);
        $container->setParameter('ibexa.design_helse.front_groups', ['corporate_group', 'site_factory_group_light']);
        $container->setParameter('ibexa.site_access.config.site_group.content_view_defaults', [
            'full' => ['default' => ['template' => '@ibexadesign/full/default.html.twig', 'match' => []]],
            'line' => ['default' => ['template' => '@ibexadesign/line/default.html.twig', 'match' => []]],
            'embed' => ['default' => ['template' => '@ibexadesign/embed/default.html.twig', 'match' => []]],
            'embed-inline' => ['default' => ['template' => '@ibexadesign/embed_inline/default.html.twig', 'match' => []]],
            'text_linked' => ['default' => ['template' => 'core_text_linked', 'match' => []]],
        ]);
        foreach (self::DENIED as $name) {
            $container->setParameter('ibexa.site_access.config.site_group.fieldtypes.ibexa_richtext.embed.' . $name, ['template' => '@ibexadesign/' . $name]);
        }

        return $container;
    }

    public function testMergesHelseOverTheGroupAndKeepsOtherKeys(): void
    {
        $container = $this->container();
        $container->setParameter('ibexa.site_access.config.corporate_group.content_view_defaults', [
            'embed' => ['non_portal_page' => ['template' => '@corporate/embed.html.twig', 'match' => ['x']]],
            'full' => ['landing' => ['template' => '@corporate/landing.html.twig', 'match' => []]],
            'other_view' => ['default' => ['template' => 'keep', 'match' => []]],
        ]);

        (new FrontGroupDefaultsPass())->process($container);

        $defaults = $container->getParameter('ibexa.site_access.config.corporate_group.content_view_defaults');
        self::assertArrayHasKey('non_portal_page', $defaults['embed']);
        self::assertSame('@ibexadesign/embed/default.html.twig', $defaults['embed']['default']['template']);
        self::assertSame('@ibexadesign/full/default.html.twig', $defaults['full']['default']['template']);
        self::assertArrayHasKey('landing', $defaults['full']);
        self::assertSame('keep', $defaults['other_view']['default']['template']);
        self::assertArrayHasKey('line', $defaults);
        self::assertArrayHasKey('embed-inline', $defaults);
        self::assertArrayNotHasKey('text_linked', $defaults);
        self::assertSame(
            ['template' => '@ibexadesign/content_denied'],
            $container->getParameter('ibexa.site_access.config.corporate_group.fieldtypes.ibexa_richtext.embed.content_denied')
        );
    }

    public function testCreatesTheHashWhenTheGroupHasNone(): void
    {
        $container = $this->container();

        (new FrontGroupDefaultsPass())->process($container);

        $defaults = $container->getParameter('ibexa.site_access.config.corporate_group.content_view_defaults');
        self::assertSame(['full', 'line', 'embed', 'embed-inline'], array_keys($defaults));
    }

    public function testAGroupNotInTheSiteaccessGroupsIsUntouched(): void
    {
        $container = $this->container();

        (new FrontGroupDefaultsPass())->process($container);

        self::assertFalse($container->hasParameter('ibexa.site_access.config.site_factory_group_light.content_view_defaults'));
        self::assertFalse($container->hasParameter('ibexa.site_access.config.site_factory_group_light.fieldtypes.ibexa_richtext.embed.content_denied'));
    }

    public function testWithoutTheHelseDefaultsNothingHappens(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('ibexa.site_access.groups', ['corporate_group' => ['corporate']]);
        $container->setParameter('ibexa.design_helse.front_groups', ['corporate_group']);

        (new FrontGroupDefaultsPass())->process($container);

        self::assertFalse($container->hasParameter('ibexa.site_access.config.corporate_group.content_view_defaults'));
    }
}
