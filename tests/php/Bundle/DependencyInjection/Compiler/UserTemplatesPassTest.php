<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\Bundle\DesignHelse\DependencyInjection\Compiler;

use Ibexa\Bundle\DesignHelse\DependencyInjection\Compiler\UserTemplatesPass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class UserTemplatesPassTest extends TestCase
{
    private const string LIST = 'user_settings.templates.list';
    private const string UPDATE = 'user_settings.templates.update';
    private const string MAIL = 'user_forgot_password.templates.mail';

    /**
     * @param array<string, list<string>> $groups
     * @param array<string, string> $parameters
     */
    private static function process(array $groups, array $parameters = [], ?array $frontGroups = null): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('ibexa.site_access.groups', $groups);
        $container->setParameter('ibexa.design_helse.front_groups', $frontGroups ?? ['corporate_group', 'site_factory_group_light', 'site_factory_group_dark', 'site_factory_group_color']);
        foreach ($parameters as $name => $value) {
            $container->setParameter('ibexa.site_access.config.' . $name, $value);
        }
        (new UserTemplatesPass())->process($container);

        return $container;
    }

    private static function value(ContainerBuilder $container, string $scope, string $key): ?string
    {
        $name = 'ibexa.site_access.config.' . $scope . '.' . $key;

        return $container->hasParameter($name) ? (string)$container->getParameter($name) : null;
    }

    public function testTheHelseGroupsGetHelsesTemplatesAndTheDefaultScopeNothing(): void
    {
        $container = self::process(['site_group' => ['en', 'fr'], 'site_factory_group_dark' => [], 'admin_group' => ['admin']]);

        foreach (['site_group', 'site_factory_group_dark'] as $group) {
            self::assertSame('@ibexadesign/user/settings/list.html.twig', self::value($container, $group, self::LIST), $group);
            self::assertSame('@ibexadesign/user/settings/update.html.twig', self::value($container, $group, self::UPDATE), $group);
            self::assertSame('@ibexadesign/user/forgot_password/mail.html.twig', self::value($container, $group, self::MAIL), $group);
        }
        foreach (['default', 'admin_group', 'admin', 'en'] as $scope) {
            foreach ([self::LIST, self::UPDATE, self::MAIL] as $key) {
                self::assertNull(self::value($container, $scope, $key), "$scope $key");
            }
        }
    }

    public function testAGroupOrSiteaccessOfAnotherDesignGetsNothing(): void
    {
        // `mine` is a project group with its own design: not site_group, not a front group.
        $container = self::process(['site_group' => ['en'], 'mine' => ['shop']]);

        foreach ([self::LIST, self::UPDATE, self::MAIL] as $key) {
            self::assertNull(self::value($container, 'mine', $key));
            self::assertNull(self::value($container, 'shop', $key));
        }
    }

    public function testAGroupKeepsItsOwnValue(): void
    {
        $container = self::process(['corporate_group' => ['corporate']], ['corporate_group.' . self::MAIL => '@ibexadesign/customer_portal/account/forgot_password/mail.html.twig']);

        self::assertSame('@ibexadesign/customer_portal/account/forgot_password/mail.html.twig', self::value($container, 'corporate_group', self::MAIL));
        self::assertSame('@ibexadesign/user/settings/list.html.twig', self::value($container, 'corporate_group', self::LIST));
    }

    public function testASiteaccessWithAValueFromAnotherGroupIsNotShadowed(): void
    {
        // `site` is in site_group (first) and storefront_group; Cohesivo takes the first group with a value, so a
        // site_group value would hide the storefront's list. The other siteaccesses get Helse's at their own scope.
        $container = self::process(
            ['site_group' => ['site', 'en'], 'storefront_group' => ['site']],
            ['storefront_group.' . self::LIST => '@ibexadesign/storefront/user_settings_list.html.twig']
        );

        self::assertNull(self::value($container, 'site_group', self::LIST));
        self::assertNull(self::value($container, 'site', self::LIST));
        self::assertSame('@ibexadesign/user/settings/list.html.twig', self::value($container, 'en', self::LIST));
        // Keys nobody else sets go on the group.
        self::assertSame('@ibexadesign/user/forgot_password/mail.html.twig', self::value($container, 'site_group', self::MAIL));
    }

    public function testEveryTemplateIsShipped(): void
    {
        $themes = dirname(__DIR__, 5) . '/src/bundle/Resources/views/themes/helse/';
        foreach (UserTemplatesPass::TEMPLATES as $key => $template) {
            self::assertFileExists($themes . substr($template, strlen('@ibexadesign/')), $key);
        }
    }

    public function testWithoutGroupsNothingHappens(): void
    {
        $container = new ContainerBuilder();
        (new UserTemplatesPass())->process($container);

        self::assertFalse($container->hasParameter('ibexa.site_access.config.site_group.' . self::LIST));
    }
}
