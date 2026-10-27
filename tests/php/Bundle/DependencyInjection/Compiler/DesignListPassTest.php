<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Bundle\DependencyInjection\Compiler;

use Ibexa\Bundle\DesignHelse\DependencyInjection\Compiler\DesignListPass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class DesignListPassTest extends TestCase
{
    private const V6D_PORTAL = ['portal', 'creamy_commerce', 'creamy', 'corporate', 'admin', 'base', 'storefront', 'standard'];

    /**
     * @param list<string> $helse
     * @param array<string, list<string>> $extra
     * @param list<string>|null $redefined
     */
    private function processed(array $helse, array $extra = ['portal' => self::V6D_PORTAL], ?array $redefined = null): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('ibexa.design.list', ['helse' => $helse] + $extra);
        if ($redefined !== null) {
            $container->setParameter('ibexa.design_helse.redefined_designs', $redefined);
        }
        (new DesignListPass())->process($container);

        return $container;
    }

    /**
     * @return array<string, list<string>>
     */
    private function lists(ContainerBuilder $container): array
    {
        return $container->getParameter('ibexa.design.list');
    }

    public function testPortalFollowsHelseWithTheStorefront(): void
    {
        $lists = $this->lists($this->processed(['prospect', 'helse_commerce', 'helse', 'storefront', 'standard']));

        self::assertSame(['prospect', 'helse_commerce', 'helse', 'corporate', 'admin', 'storefront', 'standard'], $lists['portal']);
    }

    public function testPortalWithoutTheStorefront(): void
    {
        $lists = $this->lists($this->processed(['helse', 'standard']));

        self::assertSame(['helse', 'corporate', 'admin', 'standard'], $lists['portal']);
    }

    public function testSiteFactoryLists(): void
    {
        $helse = ['helse_commerce', 'helse', 'storefront', 'standard'];
        $lists = $this->lists($this->processed($helse));

        self::assertSame($helse, $lists['site_factory_design_light']);
        self::assertSame(['helse_variant_dark', ...$helse], $lists['site_factory_design_dark']);
        self::assertSame(['helse_variant_color', ...$helse], $lists['site_factory_design_color']);
    }

    public function testMissingDesignsAreCreated(): void
    {
        $lists = $this->lists($this->processed(['helse', 'standard'], []));

        self::assertSame(['helse', 'corporate', 'admin', 'standard'], $lists['portal']);
        self::assertSame(['helse', 'standard'], $lists['site_factory_design_light']);
    }

    public function testDesignsLeftOutOfRedefinedDesignsKeepTheirInput(): void
    {
        $sf = ['site_factory_design_dark' => ['mine', 'standard'], 'site_factory_design_light' => ['x']];
        $lists = $this->lists($this->processed(['helse', 'standard'], ['portal' => self::V6D_PORTAL] + $sf, ['portal', 'site_factory_design_color']));

        self::assertSame(['mine', 'standard'], $lists['site_factory_design_dark']);
        self::assertSame(['x'], $lists['site_factory_design_light']);
        self::assertSame(['helse', 'corporate', 'admin', 'standard'], $lists['portal']);
        self::assertSame(['helse_variant_color', 'helse', 'standard'], $lists['site_factory_design_color']);
    }

    public function testOnlyThePortalRedefinedLeavesTheSiteFactoryListsAlone(): void
    {
        $input = ['site_factory_design_light' => ['x'], 'site_factory_design_dark' => ['y']];
        $lists = $this->lists($this->processed(['helse', 'standard'], ['portal' => self::V6D_PORTAL] + $input, ['portal']));

        self::assertSame(['helse', 'corporate', 'admin', 'standard'], $lists['portal']);
        self::assertSame(['x'], $lists['site_factory_design_light']);
        self::assertSame(['y'], $lists['site_factory_design_dark']);
        self::assertArrayNotHasKey('site_factory_design_color', $lists);
    }

    public function testCreamyAndBaseNeverAppear(): void
    {
        $lists = $this->lists($this->processed(['helse_commerce', 'helse', 'storefront', 'standard']));

        foreach (['portal', 'site_factory_design_light', 'site_factory_design_dark', 'site_factory_design_color'] as $name) {
            foreach (['creamy', 'creamy_commerce', 'base', 'portal'] as $theme) {
                self::assertNotContains($theme, $lists[$name], $name);
            }
        }
    }

    public function testRecordsTheRedefinedDefaultWhenUnset(): void
    {
        $container = $this->processed(['helse', 'standard']);

        self::assertSame(['helse', 'corporate', 'admin', 'standard'], $this->lists($container)['portal']);
    }

    public function testNoHelseDesignLeavesEverythingAlone(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('ibexa.design.list', ['portal' => self::V6D_PORTAL]);
        (new DesignListPass())->process($container);

        self::assertSame(['portal' => self::V6D_PORTAL], $container->getParameter('ibexa.design.list'));
    }
}
