<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Orbel\Domain\Error\Invalid;
use Orbel\Number\InvalidNumber;

/** @internal */
final class ErrorCode
{
    public static function of(Invalid|InvalidNumber $refusal): string
    {
        return $refusal instanceof InvalidNumber ? 'invalid_number' : $refusal->errorCode();
    }
}
