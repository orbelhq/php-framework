<?php

declare(strict_types=1);

namespace Orbel\Persistence\Engine;

use Closure;
use Orbel\Persistence\Backup\Backup;
use Orbel\Persistence\Failure;
use Orbel\Persistence\Isolation;
use Orbel\Persistence\Statement\PageCursor;
use Orbel\Persistence\Statement\Statement;

/** @internal */
interface Engine
{
    public const int STATEMENT_SECONDS = 10;

    public const string ANOTHER_MIGRATE = 'Another migrate has been running for an hour. Look at it first (L4).';

    public function name(): string;

    /** Whether each transaction that writes waits for the end of all the others. */
    public function hasOneWriter(): bool;

    /** The same database, for statements that need more time. */
    public function withStatementLimit(int $seconds): self;

    /** This connection only writes in a transaction that begins to write, or during a migration (D2). */
    public function open(): OpenConnection;

    /** @return list<string> */
    public function begin(Isolation $isolation): array;

    public function commit(): string;

    /**
     * Runs a read that is alone.
     *
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    public function read(OpenConnection $server, Closure $work): mixed;

    /** The lines after this one, found with the index of the column. */
    public function after(string $column, string $side, PageCursor $last): Statement;

    /** The clock that all the servers of a project share, in UTC. */
    public function currentTime(): string;

    public function forUpdate(): string;

    /** Leaves the lines that another transaction holds. */
    public function forUpdateSkipLocked(): string;

    public function insertOrIgnore(string $insert): string;

    /** Empty when the core is made for this server (D11). */
    public function unsupportedReason(OpenConnection $server): string;

    /** Empty when it keeps what it said it stored (D8). */
    public function unsafeReason(OpenConnection $server): string;

    /** Gives the `name` of each table that this account sees. */
    public function tableNames(): string;

    public function canDropTables(OpenConnection $server): bool;

    /** @param Closure(): void $work */
    public function migrate(OpenConnection $server, Closure $work): void;

    /**
     * Keeps the lines that a migration writes with the record of its statement, so a cut never writes them twice.
     *
     * @param Closure(): void $work
     */
    public function together(OpenConnection $server, Closure $work): void;

    /**
     * One by one when a failure cannot undo them, all of it when it can.
     *
     * @return list<string>
     */
    public function steps(string $migration): array;

    public function backup(): Backup;

    /** Whether the server can answer later. Otherwise it refuses this address, and waiting changes nothing. */
    public function isTemporary(SqlError $error): bool;

    public function failure(SqlError $error): Failure;

    public function key(OpenConnection $server, SqlError $error): string;
}
