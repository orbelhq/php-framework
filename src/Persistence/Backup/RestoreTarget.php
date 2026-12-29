<?php

declare(strict_types=1);

namespace Orbel\Persistence\Backup;

use Orbel\Persistence\Engine\OpenConnection;
use Orbel\Persistence\Engine\ScalarQuery;
use RuntimeException;

/** @internal */
final class RestoreTarget
{
    public static function refuseTables(OpenConnection $server, string $countTables, string $name): void
    {
        if (ScalarQuery::value($server, $countTables) !== '0') {
            throw new RuntimeException(
                "The database {$name} already has tables. Give the address of an empty one (G6).",
            );
        }
    }
}
