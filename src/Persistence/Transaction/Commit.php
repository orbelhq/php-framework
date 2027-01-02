<?php

declare(strict_types=1);

namespace Orbel\Persistence\Transaction;

use Closure;
use Orbel\Persistence\Connection\Connection;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Failure;

/**
 * Stores a transaction. A program that stops here could say that nothing is stored, when everything is.
 *
 * @internal
 */
final readonly class Commit
{
    /**
     * @param ?Closure(Closure(): void): void $withoutInterruption keeps the limit of a request away from what it runs
     */
    public function __construct(private Connection $connection, private ?Closure $withoutInterruption) {}

    public function run(): void
    {
        $this->withoutInterruption === null ? $this->store() : ($this->withoutInterruption)($this->store(...));
    }

    private function store(): void
    {
        try {
            $this->connection->commit();
        } catch (DatabaseError $error) {
            throw $error->failure === Failure::ConnectionLost
                ? new DatabaseError(Failure::CommitUnknown, $error->cause, 'COMMIT')
                : $error;
        }
    }
}
