<?php

declare(strict_types=1);

namespace Orbel\Data;

use Orbel\Database\DatabaseException;
use Orbel\Database\Dialect;
use Orbel\Domain\RefusedException;
use PDOException;

/**
 * What a write that the database refused means.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Refusal
{
    public const string TAKEN = 'Another row already has one of these values.';

    public const string LINKED = 'Another row depends on this one, or the row that it names does not exist.';

    private const string UNFIT = 'A value does not fit its column, such as a number or a text too large for it.';

    /** The standard states of a value that its column cannot hold: too long, out of range, or no date. */
    private const array UNFITS = ['22001', '22003', '22007', '22008', '22021', '22P02', '22P05'];

    public static function isTaken(PDOException $error): bool
    {
        return array_any(Dialect::cases(), static fn(Dialect $dialect): bool => $dialect->isTaken($error));
    }

    public static function isLinked(PDOException $error): bool
    {
        return array_any(Dialect::cases(), static fn(Dialect $dialect): bool => $dialect->isLinked($error));
    }

    /**
     * Whether the statement names a column that is not there, or that no database could have.
     */
    public static function isUnknownColumn(DatabaseException|PDOException $error): bool
    {
        return $error instanceof DatabaseException
            || array_any(Dialect::cases(), static fn(Dialect $dialect): bool => $dialect->isUnknownColumn($error));
    }

    /**
     * The refusal that the client may read, or the error itself, which is a fault of the code: a missing value, a
     * check of the table, a table that no migration created.
     */
    public static function of(PDOException $error): RefusedException|PDOException
    {
        return match (true) {
            self::isLinked($error) => new RefusedException(self::LINKED, $error),
            in_array($error->errorInfo[0] ?? null, self::UNFITS, true) => new RefusedException(self::UNFIT, $error),
            default => $error,
        };
    }
}
