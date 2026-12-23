<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Filesystem\Files;

/**
 * The names of the SQL files of `database/migrations`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Migrations
{
    /**
     * The next file, numbered after the highest one: `database/migrations/0002_create_orders.sql`.
     */
    public static function next(string $basePath, string $name): string
    {
        $files = Files::matching($basePath . '/database/migrations/*.sql');
        $numbers = array_map(static fn(string $file): int => (int) basename($file), $files);

        return sprintf('database/migrations/%04d_%s.sql', max([0, ...$numbers]) + 1, $name);
    }
}
