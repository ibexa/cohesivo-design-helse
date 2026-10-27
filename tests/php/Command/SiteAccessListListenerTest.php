<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Command;

use Ibexa\DesignHelse\Command\CheckTemplatesCommand;
use Ibexa\DesignHelse\Command\SiteAccessListListener;
use Ibexa\DesignHelse\Coverage\TemplateReferenceCollector;
use Ibexa\Tests\DesignHelse\Coverage\ArrayConfigResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\NullOutput;
use Twig\Loader\ArrayLoader;

/**
 * Ibexa's own console listener (priority 128) rejects any `--siteaccess` that is not one siteaccess name, so the
 * comma list of `helse:check:templates` has to be taken out of the input before it runs.
 */
final class SiteAccessListListenerTest extends TestCase
{
    private function command(): CheckTemplatesCommand
    {
        return new CheckTemplatesCommand(new TemplateReferenceCollector(new ArrayConfigResolver([])), new ArrayLoader(), null, 'en', sys_get_temp_dir());
    }

    private function dispatch(Command $command, InputInterface $input): void
    {
        (new SiteAccessListListener())->onConsoleCommand(new ConsoleCommandEvent($command, $input, new NullOutput()));
    }

    public function testSubscribesBeforeIbexasListener(): void
    {
        $priority = SiteAccessListListener::getSubscribedEvents()[ConsoleEvents::COMMAND][0][1];

        self::assertGreaterThan(128, $priority);
    }

    /**
     * @dataProvider arguments
     *
     * @param list<string> $argv
     */
    public function testReplacesTheListWithItsFirstSiteaccessAndHandsTheListToTheCommand(array $argv): void
    {
        $command = $this->command();
        $input = new ArgvInput($argv);

        $this->dispatch($command, $input);

        self::assertSame('en', $input->getParameterOption('--siteaccess'));
        self::assertSame(['en', 'site', 'corporate'], $command->siteAccesses(null));
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function arguments(): iterable
    {
        yield 'equals' => [['console', 'helse:check:templates', '--siteaccess=en,site,corporate', '--strict']];
        yield 'separate value' => [['console', 'helse:check:templates', '--siteaccess', 'en,site,corporate']];
    }

    public function testLeavesASingleSiteaccessAndOtherCommandsAlone(): void
    {
        $command = $this->command();
        $input = new ArgvInput(['console', 'helse:check:templates', '--siteaccess=en']);
        $this->dispatch($command, $input);
        self::assertSame('en', $input->getParameterOption('--siteaccess'));
        self::assertSame(['fallback'], $command->siteAccesses('fallback'));

        $other = new ArgvInput(['console', 'cache:clear', '--siteaccess=en,site']);
        $this->dispatch(new Command('cache:clear'), $other);
        self::assertSame('en,site', $other->getParameterOption('--siteaccess'));
    }
}
