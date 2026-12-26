<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Override;
use PDO;

/**
 * SQLite that counts how many times a transaction was asked for.
 */
final class AskedSqlite extends PDO
{
    public private(set) int $asked = 0;

    #[Override]
    public function exec(string $statement): int|false
    {
        $this->asked += (int) ($statement === 'BEGIN IMMEDIATE');

        return parent::exec($statement);
    }
}
