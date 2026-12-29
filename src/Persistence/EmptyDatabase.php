<?php

declare(strict_types=1);

namespace Orbel\Persistence;

use PDO;
use RuntimeException;

/** @internal */
final class EmptyDatabase
{
    public static function check(PDO $server, string $countTables, string $name): void
    {
        if (ScalarQuery::value($server, $countTables) !== '0') {
            throw new RuntimeException(
                "The database {$name} already has tables. Give the address of an empty one (G6).",
            );
        }
    }
}
