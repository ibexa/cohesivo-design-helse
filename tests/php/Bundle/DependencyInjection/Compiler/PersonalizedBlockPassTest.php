<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Bundle\DependencyInjection\Compiler;

use Ibexa\Bundle\DesignHelse\DependencyInjection\Compiler\PersonalizedBlockPass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class PersonalizedBlockPassTest extends TestCase
{
    private const PARAMETER = 'ibexa.field_type.page.block.config';

    public function testRepointsTheDefaultViewAndKeepsTheRest(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter(self::PARAMETER, [
            'personalized' => [
                'name' => 'Personalized',
                'thumbnail' => 'icon',
                'views' => ['default' => ['name' => 'Default', 'template' => '@IbexaPersonalization/blocks/personalized.html.twig']],
            ],
            'banner' => ['views' => ['default' => ['template' => 'banner']]],
        ]);

        (new PersonalizedBlockPass())->process($container);

        $blocks = $container->getParameter(self::PARAMETER);
        self::assertSame(
            '@ibexadesign/personalization/page_builder/blocks/personalized.html.twig',
            $blocks['personalized']['views']['default']['template']
        );
        self::assertSame('Default', $blocks['personalized']['views']['default']['name']);
        self::assertSame('icon', $blocks['personalized']['thumbnail']);
        self::assertSame('banner', $blocks['banner']['views']['default']['template']);
    }

    public function testDoesNotDefineTheBlockWhenItDoesNotExist(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter(self::PARAMETER, ['banner' => ['views' => ['default' => ['template' => 'banner']]]]);

        (new PersonalizedBlockPass())->process($container);

        self::assertSame(['banner'], array_keys($container->getParameter(self::PARAMETER)));
    }

    public function testDoesNothingWithoutTheParameter(): void
    {
        $container = new ContainerBuilder();

        (new PersonalizedBlockPass())->process($container);

        self::assertFalse($container->hasParameter(self::PARAMETER));
    }
}
