<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Orbel\Decimal\InvalidDecimal;
use Orbel\Domain\Error\Invalid;

/** @internal */
final class ErrorCode
{
    public static function of(Invalid|InvalidDecimal $refusal): string
    {
        return $refusal instanceof InvalidDecimal ? 'invalid_decimal' : $refusal->errorCode();
    }
}
