<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Override;
use PDO;
use PDOStatement;

/**
 * A server of PostgreSQL that gives the lock of the migrations, at once or later, and keeps the scripts that it is
 * given.
 */
final class PostgresLock extends PDO
{
    /** @var list<string> */
    public array $scripts = [];

    /**
     * @param int $refusals how many times another process still has the lock
     */
    public function __construct(private int $refusals = 0)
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
        if (!str_contains($query, 'pg_try_advisory_lock')) {
            return parent::prepare('SELECT ?, ?', $options);
        }

        $held = $this->refusals-- > 0 ? 0 : 1;

        return parent::prepare("SELECT {$held} AS held", $options);
    }

    #[Override]
    public function getAttribute(int $attribute): mixed
    {
        return $attribute === PDO::ATTR_DRIVER_NAME ? 'pgsql' : parent::getAttribute($attribute);
    }
}
