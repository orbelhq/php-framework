<?php

declare(strict_types=1);

namespace Orbel\Database;

/**
 * One open connection to a database. Each error is a `PDOException` that holds the state of the server, whatever the
 * extension of PHP that speaks to it.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
interface Driver
{
    /**
     * `sqlite`, `pgsql` or `mysql`.
     */
    public function name(): string;

    /**
     * The rows of a query.
     *
     * @param array<array-key, mixed> $values
     *
     * @return list<array<string, mixed>>
     */
    public function select(string $sql, array $values): array;

    /**
     * Runs a statement that changes rows, and tells how many it changed.
     *
     * @param array<array-key, mixed> $values
     */
    public function run(string $sql, array $values): int;

    /**
     * Runs statements that take no value.
     */
    public function runScript(string $sql): void;

    /**
     * The only value of a query that gives a number and takes no value.
     */
    public function number(string $sql): int;

    /**
     * The id that the last `INSERT` gave to its row.
     */
    public function lastId(): int;

    public function begin(): void;

    public function commit(): void;

    public function rollBack(): void;

    public function inTransaction(): bool;

    /**
     * Limits the next statements, in seconds.
     *
     * @param int $seconds when the server stops a statement; 0 for its own limit, if it has one
     * @param int $wait when the driver gives up on a server that says nothing at all
     */
    public function limit(int $seconds, int $wait): void;
}
