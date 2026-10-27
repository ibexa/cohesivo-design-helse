<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Controller;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\DesignHelse\Controller\StyleguideController;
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
        $resolver = new class($design) implements ConfigResolverInterface {
            public function __construct(private readonly string $design)
            {
            }

            public function getParameter(string $paramName, ?string $namespace = null, ?string $scope = null): mixed
            {
                return $this->design;
            }

            public function hasParameter(string $paramName, ?string $namespace = null, ?string $scope = null): bool
            {
                return $paramName === 'design';
            }

            public function setDefaultNamespace(string $defaultNamespace): void
            {
            }

            public function getDefaultNamespace(): string
            {
                return 'ibexa.site_access.config';
            }
        };

        return new StyleguideController(
            new Environment(new ArrayLoader(['@ibexadesign/styleguide/index.html.twig' => 'styleguide'])),
            new IdentityTranslator(),
            $resolver,
            $designList,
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
