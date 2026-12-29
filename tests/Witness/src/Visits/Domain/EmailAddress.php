<?php

declare(strict_types=1);

namespace Witness\Visits\Domain;

use Orbel\Domain\ValueObject;
use Witness\Visits\Domain\Errors\InvalidEmail;

final readonly class EmailAddress extends ValueObject
{
    public function __construct(public string $value)
    {
        InvalidEmail::when(preg_match('/\A[^@\s]+@[^@\s]+\.[^@\s.]+\z/', $value) !== 1);
    }
}
