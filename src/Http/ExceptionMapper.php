<?php

declare(strict_types=1);

namespace Orbel\Http;

use Orbel\Domain\Error\Conflict;
use Orbel\Domain\Error\DomainError;
use Orbel\Domain\Error\Missing;
use Orbel\Number\InvalidNumber;
use Orbel\Validation\ErrorCode;
use Throwable;

/** @internal */
final class ExceptionMapper
{
    /** `null` when nobody expected this error. */
    public static function of(Throwable $error): ?Problem
    {
        return match (true) {
            $error instanceof Problem => $error,
            $error instanceof Missing => self::business(404, $error),
            $error instanceof Conflict => self::business(409, $error),
            $error instanceof DomainError => self::business(422, $error),
            $error instanceof InvalidNumber => new Problem(422, ErrorCode::of($error), $error->getMessage()),
            default => null,
        };
    }

    /** @param 404|409|422 $status */
    private static function business(int $status, DomainError $error): Problem
    {
        return new Problem($status, $error->errorCode(), $error->getMessage());
    }
}
