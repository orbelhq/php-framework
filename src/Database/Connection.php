<?php

declare(strict_types=1);

namespace Orbel\Database;

use PDO;

/**
 * Where a `Database` runs its statements.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
interface Connection
{
    /**
     * Where a statement that reads runs.
     */
    public function pdo(): PDO;

    /**
     * Where a statement that writes runs.
     *
     * @throws DatabaseException when nothing is written here
     */
    public function writable(): PDO;

    /**
     * Whether a transaction is open. It never connects.
     */
    public function inTransaction(): bool;

    /**
     * Where the reads go that may be a little late.
     */
    public function replica(): self;

    /**
     * Checks the connection before the next statement.
     */
    public function recheck(): void;

    /**
     * Limits the next statements, in seconds; 0 for the limit of the database itself, if it has one.
     */
    public function limit(int $seconds): void;
}
