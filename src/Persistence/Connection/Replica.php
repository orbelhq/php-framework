<?php

declare(strict_types=1);

namespace Orbel\Persistence\Connection;

use Closure;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Engine\UnsupportedServer;
use Orbel\Persistence\Failure;

/**
 * The copy of the main database. It can answer later than the start, and another server can take its place.
 *
 * @internal
 */
final class Replica
{
    private bool $isSupported = false;

    public function __construct(private readonly Connection $connection) {}

    /**
     * Nothing is read again on the main database: it would receive all the heavy reads at once (D17).
     *
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    public function during(Closure $work): mixed
    {
        try {
            $this->refuseUnsupported();

            return $work();
        } catch (UnsupportedServer $refusal) {
            throw ReplicaUnavailable::unsupported($refusal);
        } catch (DatabaseError $error) {
            if ($error->failure !== Failure::ConnectionLost) {
                throw $error;
            }

            $this->isSupported = false;

            throw ReplicaUnavailable::silent($error);
        }
    }

    public function refuseUnsupported(): void
    {
        if ($this->isSupported) {
            return;
        }

        try {
            new ServerCheck($this->connection)->refuseUnsupported();
            $this->isSupported = true;
        } catch (UnsupportedServer $refusal) {
            throw ReplicaUnavailable::unsupported($refusal);
        }
    }
}
