<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Override;
use PDO;
use PDOStatement;

/**
 * A server of PostgreSQL that gives the lock of the migrations, or answers with an error, and keeps the scripts that it
 * is given.
 */
final class PostgresLock extends PDO
{
    /** @var list<string> */
    public array $scripts = [];

    /**
     * @param string $refusal the SQLSTATE of the error, or nothing to give the lock
     */
    public function __construct(private readonly string $refusal = '')
    {
        parent::__construct('sqlite::memory:');
    }

    #[Override]
    public function exec(string $statement): int
    {
        $this->scripts[] = $statement;

        return 0;
    }

    /**
     * @param array<mixed> $options
     */
    #[Override]
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return $this->refusal === ''
            ? parent::prepare('SELECT 1 AS held', $options)
            : throw new SqlError($this->refusal);
    }

    #[Override]
    public function getAttribute(int $attribute): mixed
    {
        return $attribute === PDO::ATTR_DRIVER_NAME ? 'pgsql' : parent::getAttribute($attribute);
    }
}
