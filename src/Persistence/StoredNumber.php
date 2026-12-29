<?php

declare(strict_types=1);

namespace Orbel\Persistence;

use Orbel\Number\InvalidNumber;
use Orbel\Number\Number;
use RoundingMode;

/**
 * A whole number of millionths: the three databases sort it and add it without a loss, which they do not do with
 * their own numbers. SQLite changes a long one, MySQL and PostgreSQL round it without a word.
 *
 * @internal
 */
final class StoredNumber
{
    private const int PLACES = 6;

    private const string UNITS = '1000000';

    /** 18 digits always fit in an integer. */
    private const string LIMIT = '1000000000000000000';

    public static function write(Number $number): int
    {
        $units = $number->times(new Number(self::UNITS));
        $fits = $units->isWhole() && $units->absolute()->isLessThan(new Number(self::LIMIT));

        if (!$fits) {
            throw new InvalidNumber('A stored number has at most 12 digits before the point and 6 after.');
        }

        return (int) $units->value;
    }

    public static function read(int $units): Number
    {
        return new Number((string) $units)->dividedBy(new Number(self::UNITS), self::PLACES, RoundingMode::HalfEven);
    }
}
