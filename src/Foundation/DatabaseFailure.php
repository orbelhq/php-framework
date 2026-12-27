<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Orbel\Data\Refusal;
use Orbel\Database\DatabaseException;
use Orbel\Domain\RefusedException;
use Orbel\Http\HttpException;
use Orbel\Http\ProblemDetails;
use PDOException;
use Throwable;

/**
 * What an error of the database means for the client, also when a library such as an ORM wrapped it in its own.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class DatabaseFailure
{
    /**
     * The refusal or the outage that the client reads, or the error itself when it is neither.
     */
    public static function of(Throwable $error): Throwable
    {
        return self::under($error, $error) ?? $error;
    }

    /**
     * The meaning of the first error of the driver that has one, from this cause down, unless an error above it already
     * says what it means. One may hide another: MySQL ends the transaction of a deadlock, and the library then fails to
     * roll it back.
     *
     * @param Throwable $error the one that the code met, which the log keeps whole
     */
    private static function under(?Throwable $cause, Throwable $error): RefusedException|HttpException|null
    {
        return match (true) {
            $cause === null, self::isMeant($cause) => null,
            default => self::meaning($cause, $error) ?? self::under($cause->getPrevious(), $error),
        };
    }

    private static function meaning(Throwable $cause, Throwable $error): RefusedException|HttpException|null
    {
        return match (true) {
            !$cause instanceof PDOException => null,
            Refusal::isTaken($cause) => new RefusedException(Refusal::TAKEN, $error),
            Refusal::isLinked($cause) => new RefusedException(Refusal::LINKED, $error),
            default => Outage::of($cause, $error),
        };
    }

    /**
     * Whether it is a refusal, an answer of HTTP or a fault that Orbel names, and no longer the failure under it.
     */
    private static function isMeant(Throwable $error): bool
    {
        return $error instanceof HttpException
            || $error instanceof DatabaseException
            || ProblemDetails::status($error) < 500;
    }
}
