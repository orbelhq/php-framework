<?php

declare(strict_types=1);

namespace Orbel\Persistence\Connection;

use LogicException;
use Orbel\Persistence\Engine\UnsupportedServer;

/** @internal */
final readonly class ServerCheck
{
    public function __construct(private Connection $connection) {}

    public function refuseUnsafe(): void
    {
        $this->refuseUnsupported();
        $danger = $this->connection->ask('the settings of the server', $this->connection->engine->unsafeReason(...));

        if ($danger !== '') {
            throw new LogicException("This database cannot be used: {$danger}.");
        }
    }

    public function refuseUnsupported(): void
    {
        $reason = $this->connection->ask('SELECT version()', $this->connection->engine->unsupportedReason(...));

        if ($reason !== '') {
            throw new UnsupportedServer($reason);
        }
    }

    public function canDropTables(): bool
    {
        return $this->connection->ask('the rights of the account', $this->connection->engine->canDropTables(...));
    }
}
