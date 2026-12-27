<?php

declare(strict_types=1);

namespace Orbel\Database;

use Override;

/**
 * The connection of the reads that may be a little late. While the main database has a transaction open, they are part
 * of it: they see what it wrote. The replica refuses every write, also when it is the main database itself: a mistake
 * shows in development, where most projects have no replica.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ReplicaConnection implements Connection
{
    /**
     * @param Connection $reads the connection to the replica, or the main one when the project has none
     */
    public function __construct(private Connection $main, private Connection $reads) {}

    #[Override]
    public function driver(): Driver
    {
        $driver = ($this->main->inTransaction() ? $this->main : $this->reads)->driver();

        return $driver instanceof SqliteDriver ? $driver->reader() : $driver;
    }

    #[Override]
    public function writable(): never
    {
        throw new DatabaseException('A replica only reads: write with the database that it comes from.');
    }

    #[Override]
    public function inTransaction(): bool
    {
        return $this->main->inTransaction();
    }

    #[Override]
    public function replica(): self
    {
        return $this;
    }

    #[Override]
    public function recheck(): void
    {
        $this->reads->recheck();
    }

    #[Override]
    public function limit(int $seconds): void
    {
        $this->reads->limit($seconds);
    }
}
