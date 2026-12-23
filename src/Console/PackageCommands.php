<?php

declare(strict_types=1);

namespace Orbel\Console;

use InvalidArgumentException;

/**
 * The commands that the project and its installed packages declare in their `composer.json`, under
 * `extra.orbel.commands`. Each class is built with the path of the project.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class PackageCommands
{
    /**
     * @return list<Command>
     *
     * @throws InvalidArgumentException when a class that a package declares is not a command
     */
    public static function of(string $basePath): array
    {
        $installed = JsonFile::decoded($basePath . '/vendor/composer/installed.json')['packages'] ?? [];
        $packages = [...(is_array($installed) ? $installed : []), JsonFile::decoded($basePath . '/composer.json')];
        $commands = [];

        foreach ($packages as $package) {
            foreach (self::declared($package) as $class) {
                $commands[] = self::command($class, $basePath);
            }
        }

        return $commands;
    }

    /**
     * @return array<mixed>
     */
    private static function declared(mixed $package): array
    {
        return (array) array_reduce(['extra', 'orbel', 'commands'], LocalReference::at(...), $package);
    }

    private static function command(mixed $class, string $basePath): Command
    {
        return is_string($class) && is_a($class, Command::class, true)
            ? new $class($basePath)
            : throw new InvalidArgumentException(sprintf(
                'extra.orbel.commands: %s is not a command.',
                TerminalJson::encode($class),
            ));
    }
}
