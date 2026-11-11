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
 * Points the user pages whose stock values are bundle paths at Helse's templates, for the Helse groups only.
 *
 * The stock values (`@IbexaUser/user_settings/*`, `@IbexaUser/forgot_password/mail/...`) are bundle paths the design
 * engine cannot override. The settings and mail settings are plain parameters, not semantic keys, so they are set here,
 * after every bundle has set its own. Never at the default scope: a siteaccess of another design would render a Helse
 * template it does not have. For each Helse group (`site_group` and the configured front groups):
 * - a group that has its own value keeps it (corporate-account sets the portal's);
 * - otherwise the group gets Helse's value, unless one of its siteaccesses already has a value from its own scope or
 *   from another group (`site` is in `site_group` and `storefront_group`, and Cohesivo takes the FIRST group with a value,
 *   so a `site_group` value would shadow the storefront's list). Then only the other siteaccesses of the group get it,
 *   at their own scope.
 */
final class UserTemplatesPass implements CompilerPassInterface
{
    public const array TEMPLATES = [
        'user_settings.templates.list' => '@ibexadesign/user/settings/list.html.twig',
        'user_settings.templates.update' => '@ibexadesign/user/settings/update.html.twig',
        'user_forgot_password.templates.mail' => '@ibexadesign/user/forgot_password/mail.html.twig',
    ];

    private const string PREFIX = 'ibexa.site_access.config.';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasParameter('ibexa.site_access.groups')) {
            return;
        }

        /** @var array<string, list<string>> $members */
        $members = array_map(static fn (mixed $list): array => array_values((array)$list), (array)$container->getParameter('ibexa.site_access.groups'));
        $frontGroups = $container->hasParameter('ibexa.design_helse.front_groups') ? (array)$container->getParameter('ibexa.design_helse.front_groups') : [];
        $groups = array_values(array_filter(array_unique(['site_group', ...$frontGroups]), static fn (string $group): bool => isset($members[$group])));

        foreach (self::TEMPLATES as $key => $template) {
            foreach ($groups as $group) {
                $this->assign($container, $members, $group, $key, $template);
            }
        }
    }

    /**
     * @param array<string, list<string>> $members group => siteaccesses
     */
    private function assign(ContainerBuilder $container, array $members, string $group, string $key, string $template): void
    {
        if ($container->hasParameter(self::PREFIX . $group . '.' . $key)) {
            return;
        }

        $free = [];
        foreach ($members[$group] as $siteAccess) {
            if (!$this->hasValueElsewhere($container, $members, $group, $siteAccess, $key)) {
                $free[] = $siteAccess;
            }
        }

        if (count($free) === count($members[$group])) {
            $container->setParameter(self::PREFIX . $group . '.' . $key, $template);

            return;
        }
        foreach ($free as $siteAccess) {
            $container->setParameter(self::PREFIX . $siteAccess . '.' . $key, $template);
        }
    }

    /**
     * @param array<string, list<string>> $members
     */
    private function hasValueElsewhere(ContainerBuilder $container, array $members, string $group, string $siteAccess, string $key): bool
    {
        if ($container->hasParameter(self::PREFIX . $siteAccess . '.' . $key)) {
            return true;
        }
        foreach ($members as $other => $list) {
            if ($other !== $group && in_array($siteAccess, $list, true) && $container->hasParameter(self::PREFIX . $other . '.' . $key)) {
                return true;
            }
        }

        return false;
    }
}
