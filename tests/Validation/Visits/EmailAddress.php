<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

use Orbel\Domain\ValueObject;

final readonly class EmailAddress extends ValueObject
{
    public function __construct(public string $value)
    {
        InvalidEmail::when(preg_match('/\A[^@\s]+@[^@\s]+\.[^@\s.]+\z/', $value) !== 1);
    }
}
