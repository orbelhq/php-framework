<?php

declare(strict_types=1);

namespace Orbel\Data;

use Orbel\Domain\RefusedException;
use PDOException;

/**
 * What a write that the database refused means.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Refusal
{
    private const string LINKED = 'Another row depends on this one, or the row that it names does not exist.';

    private const string UNFIT = 'A value does not fit its column, such as a number or a text too large for it.';

    /** The errors of a unique value: PostgreSQL, then MySQL. SQLite has one code for every constraint. */
    private const array TAKEN = ['23505', '1062'];

    /** The errors of a foreign key: PostgreSQL, then MySQL. */
    private const array LINKS = ['23503', '1451', '1452'];

    /** The states of a value that its column cannot hold: too long, out of range, or no date. */
    private const array UNFITS = ['22001', '22003', '22007', '22008', '22021', '22P02', '22P05'];

    public static function isTaken(PDOException $error): bool
    {
        return array_intersect(self::codes($error), self::TAKEN) !== []
            || str_contains($error->getMessage(), 'UNIQUE constraint failed');
    }

    /**
     * The refusal that the client may read, or the error itself, which is a fault of the code: a missing value, a
     * check of the table, a table that no migration created.
     */
    public static function of(PDOException $error): RefusedException|PDOException
    {
        $codes = self::codes($error);
        $isLinked = array_intersect($codes, self::LINKS) !== []
            || str_contains($error->getMessage(), 'FOREIGN KEY constraint failed');

        return match (true) {
            $isLinked => new RefusedException(self::LINKED, $error),
            array_intersect($codes, self::UNFITS) !== [] => new RefusedException(self::UNFIT, $error),
            default => $error,
        };
    }

    /**
     * The standard state of the error, then the code of the driver.
     *
     * @return list<string>
     */
    private static function codes(PDOException $error): array
    {
        return array_values(array_map(
            static fn(mixed $code): string => is_scalar($code) ? (string) $code : '',
            array_slice($error->errorInfo ?? [], 0, 2),
        ));
    }
}
