<?php

declare(strict_types=1);

namespace Orbel\Foundation;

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
    /**
     * Nothing changed: no connection, too many of them, a deadlock, or a lock that another one holds for too long.
     * The states of PostgreSQL, then the codes of MySQL, then that of SQLite.
     */
    private const array BUSY = [
        ...['08006', '08004', '40001', '40P01', '53300', '55P03', '57P03'],
        ...['HY000/2002', 'HY000/1040', 'HY000/1205'],
        'HY000/5',
    ];

    /** The connection broke, or the server stopped, before the answer: PostgreSQL, then MySQL. */
    private const array LOST = ['57P01', '57P02', 'HY000/7', 'HY000/2006', 'HY000/2013'];

    /**
     * The problem that the client reads, or the error itself when it is none of these.
     */
    public static function of(Throwable $error): Throwable
    {
        $code = $error instanceof PDOException ? self::code($error) : '';

        return match (true) {
            in_array($code, self::BUSY, true) => new HttpException(503, 'The API is busy. Try again in a moment.')
                ->headers(['Retry-After' => '1'])
                ->causedBy($error),
            // Without `Retry-After`: a client that sends its POST again could make the change twice.
            in_array($code, self::LOST, true) => new HttpException(
                503,
                'The API lost its connection to the data. Read what is stored before you send a change again.',
            )->causedBy($error),
            default => $error,
        };
    }

    /**
     * The standard state of the error; `HY000`, which names none, with the code of the driver.
     */
    private static function code(PDOException $error): string
    {
        $parts = array_filter(array_slice($error->errorInfo ?? [], 0, 2), is_scalar(...));
        $state = (string) ($parts[0] ?? '');

        return $state === 'HY000' ? implode('/', $parts) : $state;
    }
}
