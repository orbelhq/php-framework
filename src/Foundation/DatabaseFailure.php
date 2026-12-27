<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Orbel\Database\DatabaseException;
use Orbel\Database\Dialect;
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
    private const string TAKEN = 'Another row already has one of these values.';

    private const string LINKED = 'Another row depends on this one, or the row that it names does not exist.';

    private const string UNFIT = 'A value does not fit its column, such as a number or a text too large for it.';

    /** The standard states of a value too long for its column, or out of its range. */
    private const array UNFITS = ['22001', '22003'];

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
        $refusal = $cause instanceof PDOException ? self::refusal($cause) : null;

        return match (true) {
            !$cause instanceof PDOException => null,
            $refusal === null => Outage::of($cause, $error),
            default => new RefusedException($refusal, $error),
        };
    }

    /**
     * What the client reads of a row that the database refused, or null for any other error.
     */
    private static function refusal(PDOException $error): ?string
    {
        $isTaken = static fn(Dialect $dialect): bool => $dialect->isTaken($error);
        $isLinked = static fn(Dialect $dialect): bool => $dialect->isLinked($error);

        return match (true) {
            array_any(Dialect::cases(), $isTaken) => self::TAKEN,
            array_any(Dialect::cases(), $isLinked) => self::LINKED,
            in_array($error->errorInfo[0] ?? null, self::UNFITS, true) => self::UNFIT,
            default => null,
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
