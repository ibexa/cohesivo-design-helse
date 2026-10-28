<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Controller;

use Ibexa\DesignHelse\Controller\StyleguideController;
use Ibexa\DesignHelse\SiteAccess\HelseDesign;
use Ibexa\Tests\DesignHelse\SiteAccess\HelseDesignTest;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Yaml\Yaml;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

final class StyleguideControllerTest extends TestCase
{
    private static function controller(string $design, array $designList): StyleguideController
    {
        return new StyleguideController(
            new Environment(new ArrayLoader(['@ibexadesign/styleguide/index.html.twig' => 'styleguide'])),
            new IdentityTranslator(),
            new HelseDesign(HelseDesignTest::resolver($design), $designList),
        );
    }

    public function testADesignWithoutAHelseThemeAnswers404(): void
    {
        $this->expectException(NotFoundHttpException::class);

        (self::controller('admin', ['admin' => ['admin', 'standard'], 'site' => ['helse', 'standard']]))();
    }

    public function testADesignWithAHelseThemeRendersThePage(): void
    {
        self::assertSame('styleguide', (self::controller('site', ['admin' => ['admin', 'standard'], 'site' => ['helse_commerce', 'helse', 'standard']]))()->getContent());
    }

    public function testTheRouteIsOnlyServedOnHelseSiteaccesses(): void
    {
        $routes = Yaml::parseFile(dirname(__DIR__, 3) . '/src/bundle/Resources/config/dist/routes.yaml');

        self::assertSame(['site_group'], $routes['helse.styleguide']['options']['siteaccess_group_whitelist'] ?? null);
    }
}
