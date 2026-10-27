<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Command;

use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Lets `helse:check:templates --siteaccess=en,site,corporate` through Ibexa's console listener.
 *
 * `Ibexa\Bundle\Core\EventListener\ConsoleCommandListener` (priority 128) throws `InvalidSiteAccessException` for
 * any `--siteaccess` that is not exactly one defined siteaccess, and reads the raw tokens, not the parsed option.
 * Running first, this listener hands the whole list to the command and rewrites the tokens to the first name, so
 * Ibexa's listener sets the scope of the first siteaccess. The check passes every siteaccess to the config
 * resolver explicitly, so the scope Ibexa sets does not matter.
 */
final class SiteAccessListListener implements EventSubscriberInterface
{
    private const string OPTION = '--siteaccess';

    public static function getSubscribedEvents(): array
    {
        return [ConsoleEvents::COMMAND => [['onConsoleCommand', 256]]];
    }

    public function onConsoleCommand(ConsoleCommandEvent $event): void
    {
        $command = $event->getCommand();
        $input = $event->getInput();
        if (!$command instanceof CheckTemplatesCommand || !$input instanceof ArgvInput) {
            return;
        }

        $tokens = (new \ReflectionProperty(ArgvInput::class, 'tokens'))->getValue($input);
        if (!is_array($tokens)) {
            return;
        }

        foreach ($tokens as $index => $token) {
            if ($token === '--') {
                break;
            }
            if (str_starts_with((string)$token, self::OPTION . '=')) {
                $value = substr((string)$token, strlen(self::OPTION) + 1);
                $replace = static fn (string $first): string => self::OPTION . '=' . $first;
            } elseif ($token === self::OPTION && isset($tokens[$index + 1])) {
                $index++;
                $value = (string)$tokens[$index];
                $replace = static fn (string $first): string => $first;
            } else {
                continue;
            }

            $names = array_values(array_filter(array_map('trim', explode(',', $value)), static fn (string $name): bool => $name !== ''));
            if (count($names) > 1) {
                $command->useSiteAccesses($names);
                $tokens[$index] = $replace($names[0]);
                (new \ReflectionProperty(ArgvInput::class, 'tokens'))->setValue($input, $tokens);
            }

            return;
        }
    }
}
