<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Orbel\Database\DatabaseException;
use Orbel\Database\Dialect;
use Orbel\Http\HttpException;
use PDOException;
use Throwable;

/**
 * The `503` of a statement that the database could not answer, which is no fault of the code.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Outage
{
    private const string LOST = 'The API lost its connection to the data. Read what is stored before you send a change '
        . 'again.';

    /**
     * The problem that the client reads, or the error itself when it is none of these.
     */
    public static function of(Throwable $error): Throwable
    {
        return $error instanceof PDOException ? self::met($error) : $error;
    }

    /**
     * Every dialect is asked: a connection that is down does not say which one it has.
     */
    private static function met(PDOException $error): Throwable
    {
        return match (true) {
            // Before a busy database, whose state it can have. Without `Retry-After`: only a person ends it.
            array_any(Dialect::cases(), static fn(Dialect $dialect): bool => $dialect->isRefused($error))
                => new HttpException(503, 'The API has no access to its data.', new DatabaseException(
                    'The database refuses the connection, it is not busy: check DATABASE_URL and DATABASE_READ_URL.',
                    previous: $error,
                )),
            array_any(Dialect::cases(), static fn(Dialect $dialect): bool => $dialect->isBusy($error))
                => new HttpException(503, 'The API is busy. Try again in a moment.', $error)
                    ->withHeaders(['Retry-After' => '1']),
            // Without `Retry-After`: sent again at once, the statement would hold another worker as long.
            array_any(Dialect::cases(), static fn(Dialect $dialect): bool => $dialect->isStopped($error))
                => new HttpException(503, 'The data took too long to answer.', $error),
            // Without `Retry-After`: a client that sends its POST again could make the change twice.
            array_any(Dialect::cases(), static fn(Dialect $dialect): bool => $dialect->isLost($error))
                => new HttpException(503, self::LOST, $error),
            default => $error,
        };
    }
}
