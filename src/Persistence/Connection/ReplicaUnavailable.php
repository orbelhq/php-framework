<?php

declare(strict_types=1);

namespace Orbel\Persistence\Connection;

use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Engine\UnsupportedServer;
use RuntimeException;

/** @internal */
final class ReplicaUnavailable extends RuntimeException
{
    public static function unsupported(UnsupportedServer $refusal): self
    {
        $sentence = "The copy of DATABASE_REPLICA_URL cannot be used: {$refusal->reason}.";

        return new self($sentence, previous: $refusal);
    }

    public static function silent(DatabaseError $error): self
    {
        return new self('The copy of DATABASE_REPLICA_URL does not answer.', previous: $error);
    }

    public static function refused(DatabaseError $error): self
    {
        return new self('The copy refuses the address of DATABASE_REPLICA_URL.', previous: $error);
    }
}
