<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

use Orbel\Domain\ValueObject;

final readonly class PhoneNumber extends ValueObject
{
    public function __construct(public string $value)
    {
        PhoneNumberInvalid::when(preg_match('/\A\+[1-9]\d{7,14}\z/', $value) !== 1);
    }
}
