<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Override;
use PDO;
use PDOException;
use PDOStatement;

/**
 * SQLite that answers as MySQL does where the Database code differs between them.
 */
final class MysqlOnSqlite extends PDO
{
    /** The reads that lock their rows, `SELECT ... FOR UPDATE`, which SQLite runs without that lock. */
    public private(set) int $lockingReads = 0;

    public function __construct()
    {
        parent::__construct('sqlite::memory:');
    }

    /**
     * MySQL commits the open transaction by itself before CREATE, ALTER and DROP.
     */
    #[Override]
    public function exec(string $statement): int|false
    {
        if ($this->inTransaction() && str_starts_with($statement, 'CREATE')) {
            $this->commit();
        }

        return parent::exec($statement);
    }

    #[Override]
    public function getAttribute(int $attribute): mixed
    {
        return $attribute === PDO::ATTR_DRIVER_NAME ? 'mysql' : parent::getAttribute($attribute);
    }

    /**
     * MySQL writes a row of default values `() VALUES ()`, and refuses the `DEFAULT VALUES` of SQLite.
     *
     * @param array<mixed> $options
     */
    #[Override]
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_contains($query, 'DEFAULT VALUES')) {
            throw new PDOException('MySQL has no DEFAULT VALUES.');
        }

        if (str_ends_with($query, ' FOR UPDATE')) {
            ++$this->lockingReads;
        }

        $query = str_replace([' () VALUES ()', ' FOR UPDATE'], [' DEFAULT VALUES', ''], $query);

        return parent::prepare($query, $options);
    }
}
