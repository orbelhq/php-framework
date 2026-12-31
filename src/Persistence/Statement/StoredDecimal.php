<?php

declare(strict_types=1);

namespace Orbel\Persistence\Statement;

use Orbel\Decimal\Decimal;
use Orbel\Decimal\InvalidDecimal;
use RoundingMode;

/**
 * A whole number of millionths: the three databases sort it and add it without a loss, which they do not do with
 * their own numbers. SQLite changes a long one, MySQL and PostgreSQL round it without a word.
 *
 * @internal
 */
final class StoredDecimal
{
    private const int PLACES = 6;

    private const string UNITS = '1000000';

    /** 18 digits always fit in an integer. */
    private const string LIMIT = '1000000000000000000';

    public static function write(Decimal $number): int
    {
        $units = $number->times(new Decimal(self::UNITS));
        $fits = $units->isWhole() && $units->absolute()->isLessThan(new Decimal(self::LIMIT));

        if (!$fits) {
            throw new InvalidDecimal('A stored number has at most 12 digits before the point and 6 after.');
        }

        return (int) $units->value;
    }

    public static function read(int $units): Decimal
    {
        return new Decimal((string) $units)->dividedBy(new Decimal(self::UNITS), self::PLACES, RoundingMode::HalfEven);
    }
}
