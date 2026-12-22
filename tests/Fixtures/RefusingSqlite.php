<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use PDO;

/**
 * SQLite whose server refuses every INSERT with one SQLSTATE, as PostgreSQL or MySQL refuse a value.
 */
final class RefusingSqlite extends PDO
{
    public function __construct(string $sqlState)
    {
        parent::__construct('sqlite::memory:');
        $this->setAttribute(PDO::ATTR_STATEMENT_CLASS, [RefusingStatement::class, [$sqlState]]);
    }
}
