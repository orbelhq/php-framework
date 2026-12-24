<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Override;
use PDO;
use Pdo\Sqlite;

/**
 * SQLite that answers as MySQL does where the Database code differs between them.
 */
final class MysqlOnSqlite extends Sqlite
{
    public function __construct(bool $hasLock = true)
    {
        parent::__construct('sqlite::memory:');
        $this->createFunction('GET_LOCK', static fn(): int => (int) $hasLock);
        $this->createFunction('RELEASE_LOCK', static fn(): int => 1);
    }

    /**
     * SQLite has no session to set. MySQL commits the open transaction by itself before CREATE, ALTER and DROP.
     */
    #[Override]
    public function exec(string $statement): int|false
    {
        if (preg_match('/^(SET|DO) /', $statement) === 1) {
            return 0;
        }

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
}
