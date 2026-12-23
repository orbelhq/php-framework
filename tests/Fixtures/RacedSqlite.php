<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Override;
use PDO;
use PDOStatement;

/**
 * A database where another request writes a row between the check of this one and its `INSERT`, as on a server.
 */
final class RacedSqlite extends PDO
{
    private bool $isRaced = false;

    private bool $isStored = false;

    public function __construct(private readonly string $row)
    {
        parent::__construct('sqlite::memory:');
    }

    /**
     * @param array<mixed> $options
     */
    #[Override]
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!$this->isRaced && str_starts_with($query, 'INSERT')) {
            $this->isRaced = true;

            throw new SqlError('23505');
        }

        return parent::prepare($query, $options);
    }

    #[Override]
    public function exec(string $statement): int|false
    {
        $result = parent::exec($statement);

        if ($statement === 'ROLLBACK' && !$this->isStored) {
            $this->isStored = true;
            parent::exec($this->row);
        }

        return $result;
    }
}
