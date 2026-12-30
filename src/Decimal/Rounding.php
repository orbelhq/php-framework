<?php

declare(strict_types=1);

namespace Orbel\Decimal;

use LogicException;
use RoundingMode;

/** @internal */
trait Rounding
{
    /** A number has at least one digit before the point. */
    private const int MAX_PLACES = self::DIGITS - 1;

    public function rounded(int $places, RoundingMode $rounding): self
    {
        self::checkPlaces($places);

        return self::of($this->exact->round($places, $rounding));
    }

    private static function checkPlaces(int $places): void
    {
        if ($places < 0 || $places > self::MAX_PLACES) {
            throw new LogicException('A result has from 0 to ' . self::MAX_PLACES . " decimals, not {$places}.");
        }
    }
}
