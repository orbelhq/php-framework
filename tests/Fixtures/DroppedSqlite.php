<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Override;
use PDO;
use PDOException;
use PDOStatement;

/**
 * SQLite whose connection can be lost as that of a server is.
 */
final class DroppedSqlite extends PDO
{
    public bool $isLost = false;

    private const string CHECK = 'SELECT 1';

    /** @var list<string> the questions whether the connection still answers */
    public array $checks = [];

    #[Override]
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if ($query === self::CHECK) {
            $this->checks[] = $query;
        }

        $this->failIfLost();

        return parent::query($query, $fetchMode, ...$fetchModeArgs);
    }

    /**
     * @param array<mixed> $options
     */
    #[Override]
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->failIfLost();

        return parent::prepare($query, $options);
    }

    private function failIfLost(): void
    {
        if ($this->isLost) {
            throw new PDOException('The server closed the connection.');
        }
    }
}
