<?php

declare(strict_types=1);

namespace Orbel\Tests\Contracts;

use Orbel\Database\Database;
use Override;
use PHPUnit\Framework\TestCase;

/**
 * A test that runs the same on each engine: a subclass gives the database.
 */
abstract class SqlTestCase extends TestCase
{
    /** The tables that a test creates, those that name another one first. */
    private const array TABLES = [
        'note_links', 'notes', 'tickets', 'migrations', 'sessions', 'idempotency_keys', 'counters',
    ];

    /** The type of an id, by driver. */
    private const array ID = [
        'mysql' => 'INT AUTO_INCREMENT PRIMARY KEY',
        'pgsql' => 'SERIAL PRIMARY KEY',
        'sqlite' => 'INTEGER PRIMARY KEY',
    ];

    protected Database $database;

    abstract protected static function open(): Database;

    #[Override]
    protected function setUp(): void
    {
        $this->database = static::open();
        $this->dropTables();
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->dropTables();
    }

    private function dropTables(): void
    {
        foreach (self::TABLES as $table) {
            $this->database->runScript('DROP TABLE IF EXISTS ' . $table);
        }
    }

    protected function id(): string
    {
        return self::ID[$this->database->driver()] ?? '';
    }
}
