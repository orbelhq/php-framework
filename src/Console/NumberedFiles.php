<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Filesystem\Files;

/**
 * The files of a project that run in the order of their numbers.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
enum NumberedFiles: string
{
    case Migrations = 'database/migrations/*.sql';
    case Seeds = 'database/seeds/*.php';

    /**
     * The next file, numbered after the highest one: `database/migrations/0002_create_orders.sql`.
     */
    public function next(string $basePath, string $name): string
    {
        $files = Files::matching($basePath . '/' . $this->value);
        $numbers = array_map(static fn(string $file): int => (int) basename($file), $files);

        return str_replace('*', sprintf('%04d_%s', max([0, ...$numbers]) + 1, $name), $this->value);
    }

    /**
     * The name that a command gives to its file.
     *
     * @param string $example the whole command, shown when the name is missing or refused
     *
     * @throws UsageException when it is not in snake_case
     */
    public static function nameFrom(Arguments $arguments, string $example): string
    {
        $name = $arguments->first() ?? '';

        if (preg_match('/^[a-z][a-z0-9_]*\z/', $name) !== 1) {
            throw new UsageException('Give a name in snake_case: ' . $example);
        }

        return $name;
    }
}
