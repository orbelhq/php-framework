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

        return parent::prepare(str_replace(' () VALUES ()', ' DEFAULT VALUES', $query), $options);
    }
}
