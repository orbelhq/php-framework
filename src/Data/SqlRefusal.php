<?php

declare(strict_types=1);

namespace Orbel\Data;

use Closure;
use Orbel\Http\HttpException;
use PDOException;

/**
 * What a statement of a {@see SqlTable} that the database refused means: a 409 for a constraint, a 422 for a value
 * that does not fit its column, no row for an id beyond its column, or the error itself.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class SqlRefusal
{
    /** SQLSTATE of a value out of the range of its column, such as 9999999999 for an INTEGER of PostgreSQL. */
    private const string NUMERIC_OUT_OF_RANGE = '22003';

    /**
     * The SQLSTATE of a value that its column cannot hold: a text too long, a number out of range, a date or a time
     * that is none, then, on PostgreSQL only, a character the encoding refuses or a text that is not of the type of
     * its column. MySQL reports these last two outside class 22, and SQLite never refuses a value: they stay a 500
     * there. The other codes of class 22, such as a division by zero, are errors of the database and stay a 500.
     */
    private const array UNFIT = ['22001', self::NUMERIC_OUT_OF_RANGE, '22007', '22008', '22021', '22P02', '22P05'];

    private const int INT4_MIN = -2_147_483_648;

    private const int INT4_MAX = 2_147_483_647;

    /**
     * A write refused by a constraint of the table (UNIQUE, foreign key, NOT NULL: SQLSTATE class 23) is a 409, such as
     * two requests that create the same email at the same time, after both passed the `unique` rule. A delete that a
     * foreign key refuses is one too. A value that its column cannot hold, such as 9999999999 for an INTEGER of
     * PostgreSQL or a text too long for its VARCHAR, is a 422.
     *
     * @template R
     *
     * @param Closure(): R $write
     *
     * @return R
     */
    public static function guard(Closure $write): mixed
    {
        try {
            return $write();
        } catch (PDOException $error) {
            throw self::refused($error);
        }
    }

    /**
     * The result of a write of the row of this id, or null when the id is beyond the range of an INTEGER id column,
     * which holds no such row; any other refusal is the one of guard().
     *
     * @template R
     *
     * @param Closure(): R $write
     *
     * @return R|null
     */
    public static function unlessMissing(int $id, Closure $write): mixed
    {
        try {
            return $write();
        } catch (PDOException $error) {
            return self::isMissing($id, $error) ? null : throw self::refused($error);
        }
    }

    /**
     * A read with a value out of the range of its column, such as an id over 2,147,483,647 in an INTEGER column of
     * PostgreSQL, matches no row: it gives the result of no row instead of an error. Inside a transaction,
     * PostgreSQL still aborts the transaction: its next statement fails.
     *
     * @template R
     *
     * @param Closure(): R $read
     * @param Closure(): R $none
     *
     * @return R
     */
    public static function reading(Closure $read, Closure $none): mixed
    {
        try {
            return $read();
        } catch (PDOException $error) {
            return self::isOutOfRange($error) ? $none() : throw $error;
        }
    }

    /**
     * Whether the id fits an INTEGER column, the only id column a 64-bit id overflows.
     */
    public static function fitsInt4(int $id): bool
    {
        return $id >= self::INT4_MIN && $id <= self::INT4_MAX;
    }

    /**
     * The answer to a write the database refused, which keeps the error as its cause, or the error itself.
     */
    private static function refused(PDOException $error): HttpException|PDOException
    {
        return self::answer($error)?->causedBy($error) ?? $error;
    }

    /**
     * A 409 for a constraint of the table (SQLSTATE class 23), a 422 for a value that its column cannot hold, such
     * as a number or a text too large for it, else null.
     */
    private static function answer(PDOException $error): ?HttpException
    {
        $code = (string) $error->getCode();

        return match (true) {
            str_starts_with($code, '23') => new HttpException(409, SqlTable::CONFLICT),
            in_array($code, self::UNFIT, true) => new HttpException(422, SqlTable::UNFIT_VALUE),
            default => null,
        };
    }

    private static function isMissing(int $id, PDOException $error): bool
    {
        return self::isOutOfRange($error) && !self::fitsInt4($id);
    }

    private static function isOutOfRange(PDOException $error): bool
    {
        return $error->getCode() === self::NUMERIC_OUT_OF_RANGE;
    }
}
