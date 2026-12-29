<?php

declare(strict_types=1);

namespace Witness\Visits\Domain;

use Orbel\Domain\ValueObject;
use Witness\Visits\Domain\Errors\InvalidDate;

final readonly class ReminderDay extends ValueObject
{
    public function __construct(public string $value)
    {
        $isWritten = preg_match('/\A(\d{4})-(\d\d)-(\d\d)\z/', $value, $part) === 1;

        InvalidDate::when(!$isWritten || !checkdate((int) $part[2], (int) $part[3], (int) $part[1]));
    }
}
