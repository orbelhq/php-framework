<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Override;
use PDO;

/**
 * SQLite under the name of PostgreSQL: both read `INSERT ... RETURNING` and quote a name with `"`.
 */
final class PostgresOnSqlite extends PDO
{
    public function __construct()
    {
        parent::__construct('sqlite::memory:');
    }

    #[Override]
    public function getAttribute(int $attribute): mixed
    {
        return $attribute === PDO::ATTR_DRIVER_NAME ? 'pgsql' : parent::getAttribute($attribute);
    }
}
