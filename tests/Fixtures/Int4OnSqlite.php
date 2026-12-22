<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use PDO;

/**
 * SQLite whose statements refuse an integer beyond 32 bits, as an INTEGER column of PostgreSQL does.
 */
final class Int4OnSqlite extends PDO
{
    public function __construct()
    {
        parent::__construct('sqlite::memory:');
        $this->setAttribute(PDO::ATTR_STATEMENT_CLASS, [Int4Statement::class]);
    }
}
