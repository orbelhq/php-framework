<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Domain\Error\Conflict;
use Orbel\Domain\Error\DomainError;
use Orbel\Domain\Error\Missing;
use Orbel\Http\Message\Problem;
use Orbel\Number\InvalidNumber;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Failure;
use Orbel\Persistence\InvalidCursor;
use Orbel\Persistence\NotFound;
use Orbel\Persistence\ReplicaUnavailable;
use Orbel\Persistence\StaleObject;
use Orbel\Security\ConcurrencyLimitReached;
use Orbel\Security\WeakPassword;
use Orbel\Validation\ErrorCode;
use Throwable;

/** @internal */
final class ExceptionMapper
{
    /** `null` when nobody expected this error. */
    public static function of(Throwable $error): ?Problem
    {
        return match (true) {
            $error instanceof Problem => $error,
            $error instanceof DomainError => self::business($error),
            default => self::technical($error),
        };
    }

    /** The caller only has to wait, and somebody has to look at the database. */
    public static function isOutage(Throwable $error): bool
    {
        return $error instanceof ReplicaUnavailable
            || ($error instanceof DatabaseError && $error->failure === Failure::ConnectionLost);
    }

    private static function business(DomainError $error): Problem
    {
        $status = match (true) {
            $error instanceof Missing => 404,
            $error instanceof Conflict => 409,
            default => 422,
        };

        return new Problem($status, $error->errorCode(), $error->getMessage());
    }

    private static function technical(Throwable $error): ?Problem
    {
        return match (true) {
            $error instanceof NotFound => new Problem(404, "{$error->thing}_not_found", $error->getMessage()),
            $error instanceof InvalidNumber => new Problem(422, ErrorCode::of($error), $error->getMessage()),
            $error instanceof WeakPassword => new Problem(422, 'weak_password', $error->getMessage()),
            $error instanceof ConcurrencyLimitReached => Problem::busy(),
            $error instanceof InvalidCursor => new Problem(422, 'invalid_cursor', $error->getMessage()),
            $error instanceof StaleObject => self::stale($error),
            $error instanceof DatabaseError && self::isBusy($error) => Problem::busy(),
            self::isOutage($error) => Problem::busy(),
            default => null,
        };
    }

    private static function stale(StaleObject $error): Problem
    {
        $status = $error->isAnnounced ? 412 : 409;

        return new Problem($status, 'conflict', 'It changed in the meantime. Read it again.');
    }

    private static function isBusy(DatabaseError $error): bool
    {
        return in_array($error->failure, [Failure::LockTimeout, Failure::Deadlock], true);
    }
}
