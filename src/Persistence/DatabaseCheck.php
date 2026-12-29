<?php

declare(strict_types=1);

namespace Orbel\Persistence;

use Closure;
use LogicException;
use Orbel\Observability\Log;
use Orbel\Persistence\Migration\Migrations;

/** @internal */
final readonly class DatabaseCheck
{
    public function __construct(private Connection $connection, private Migrations $migrations) {}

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
        $this->connection->refuseUnsafeServer();
    }

    public function refuseMissingTable(): void
    {
        if ($this->migrations->arePending($this->connection)) {
            throw new LogicException('The database misses a table. Start the word migrate first (L4).');
        }
    }

    public function warnAboutRights(): void
    {
        if ($this->connection->canDropTables()) {
            Log::warn(
                'database.too_many_rights',
                'The account of DATABASE_URL can delete a table: only migrate and restore need one that can (D16)',
            );
        }
    }
}
