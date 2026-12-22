<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Database\Database;
use PDO;

/**
 * A database server that can close its last connection; the tables of SQLite stay in their file.
 */
final class LosableServer
{
    public int $opened = 0;

    public DroppedSqlite $last;

    public function __construct(private readonly string $file)
    {
        $this->last = $this->open();
    }

    public function database(): Database
    {
        return new Database($this->connect(...));
    }

    private function connect(): PDO
    {
        ++$this->opened;

        return $this->last = $this->open();
    }

    private function open(): DroppedSqlite
    {
        return new DroppedSqlite('sqlite:' . $this->file);
    }
}
