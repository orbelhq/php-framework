<?php

declare(strict_types=1);

namespace Orbel\Persistence\Connection;

use Closure;
use LogicException;
use Orbel\Observability\Log;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Migration\Migrations;

/** @internal */
final readonly class DatabaseCheck
{
    public function __construct(
        private Connection $connection,
        private ReadSide $reads,
        private Migrations $migrations,
    ) {}

    /**
     * A database that does not answer stops no start, and one that refuses its address does (Y2).
     *
     * @param Closure(): void $checks
     */
    public function tolerateSilence(Closure $checks): void
    {
        try {
            $checks();
        } catch (DatabaseError $error) {
            if (!$this->connection->engine->isTemporary($error->cause)) {
                throw $error;
            }

            Log::exception($error);
        }
    }

    public function refuseUnsafeServer(): void
    {
        new ServerCheck($this->connection)->refuseUnsafe();
    }

    /** A copy that does not answer stops no start (D17). */
    public function refuseUnsupportedCopy(): void
    {
        try {
            $this->reads->refuseUnsupportedCopy();
        } catch (DatabaseError $error) {
            if (!$this->connection->engine->isTemporary($error->cause)) {
                throw ReplicaUnavailable::refused($error);
            }

            Log::exception(ReplicaUnavailable::silent($error));
        }
    }

    public function close(): void
    {
        $this->reads->close();
    }

    /** A server starts without them, and says that it is not ready. */
    public function hasPendingMigrations(): bool
    {
        return $this->migrations->arePending($this->reads);
    }

    public function refuseMissingTable(): void
    {
        if ($this->hasPendingMigrations()) {
            throw new LogicException('The database misses a table. Start the word migrate first (L4).');
        }
    }

    public function warnAboutRights(): void
    {
        if (new ServerCheck($this->connection)->canDropTables()) {
            Log::warn(
                'database.too_many_rights',
                'The account of DATABASE_URL can delete a table: only migrate and restore need one that can (D16)',
            );
        }
    }
}
